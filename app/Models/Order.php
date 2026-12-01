<?php

namespace App\Models;

use App\Support\Notifier;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use SoftDeletes, Auditable;

    public const STATUSES = ['pending' => 'Pending', 'confirmed' => 'Confirmed', 'processing' => 'Processing', 'shipped' => 'Shipped', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled', 'refunded' => 'Refunded'];
    public const PAYMENT_STATUSES = ['unpaid' => 'Unpaid', 'paid' => 'Paid', 'partially_refunded' => 'Partially refunded', 'refunded' => 'Refunded', 'failed' => 'Failed'];
    public const DELIVERY_STATUSES = ['pending' => 'Pending', 'packed' => 'Packed', 'out_for_delivery' => 'Out for delivery', 'delivered' => 'Delivered', 'failed' => 'Failed'];

    protected $guarded = [];

    protected $casts = ['placed_at' => 'datetime', 'estimated_delivery' => 'date', 'grand_total' => 'float', 'subtotal' => 'float', 'discount_total' => 'float', 'shipping_total' => 'float', 'tax_total' => 'float',
        'is_sourced' => 'boolean', 'priced_at' => 'datetime', 'shipping_latitude' => 'decimal:7', 'shipping_longitude' => 'decimal:7'];

    public function awaitingPrice(): bool
    {
        return $this->is_sourced && $this->priced_at === null;
    }

    public function isStorePickup(): bool
    {
        return $this->shipping_address === 'Store pickup';
    }

    public function customerProgress(): array
    {
        $pickup = $this->isStorePickup();
        $steps = ['Order placed', 'Confirmed', 'Preparing', $pickup ? 'Ready for pickup' : 'On the way', $pickup ? 'Collected' : 'Delivered'];
        $stage = match (true) {
            in_array($this->status, ['cancelled', 'refunded'], true) => null,
            $this->status === 'pending' => 0,
            $this->status === 'delivered' || $this->delivery_status === 'delivered' => 4,
            $this->status === 'shipped' || ($pickup ? $this->delivery_status === 'packed' : $this->delivery_status === 'out_for_delivery') => 3,
            $this->status === 'processing' || $this->delivery_status === 'packed' => 2,
            default => 1,
        };
        $deliveryFailed = ! $pickup && $this->delivery_status === 'failed' && in_array($stage, [1, 2, 3], true);
        $label = match (true) {
            $stage === null => self::STATUSES[$this->status],
            $deliveryFailed => 'Delivery attempt failed',
            $stage === 0 && $this->awaitingPrice() => 'Awaiting price and availability',
            ! $pickup && $stage === 3 && $this->delivery_status === 'out_for_delivery' => 'Out for delivery',
            default => $steps[$stage],
        };
        $description = match (true) {
            $deliveryFailed => 'Delivery could not be completed. Contact the store to arrange the next attempt.',
            $this->status === 'cancelled' => 'This order was cancelled.',
            $this->status === 'refunded' => 'This order was refunded.',
            $stage === 0 && $this->awaitingPrice() => 'The store will contact you about availability and the final price before confirming.',
            $stage === 0 => 'The store will review your request before confirming.',
            $stage === 1 => 'The store confirmed your order and will prepare your items.',
            $stage === 2 => $pickup ? 'The store is preparing your items for pickup.' : 'The store is getting your items ready to dispatch.',
            $stage === 3 => $pickup ? 'Your items are ready to collect from the store.' : 'Your order is on its way to the delivery address.',
            default => $pickup ? 'Your order has been collected.' : 'Your order has been delivered.',
        };

        return ['steps' => $steps, 'stage' => $stage, 'label' => $label, 'description' => $description, 'deliveryFailed' => $deliveryFailed];
    }

    protected static function booted(): void
    {
        static::created(fn (Order $o) => Notifier::toPermission('orders.view', $o->is_sourced ? 'New order request' : 'New order', $o->order_number, route('admin.orders.show', $o->id), 'bi-receipt'));
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function coupon()
    {
        return $this->belongsTo(Coupon::class);
    }

    public function shippingZone()
    {
        return $this->belongsTo(ShippingZone::class);
    }
}
