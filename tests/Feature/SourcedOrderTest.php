<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ShippingZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Concerns\Helpers;
use Tests\TestCase;

class SourcedOrderTest extends TestCase
{
    use Helpers, RefreshDatabase;

    public function test_cart_quantity_buttons_save_without_a_separate_update_button(): void
    {
        $this->enable('ordering');
        $product = $this->product(['name' => 'Cart item', 'is_verified' => true]);
        $this->post(route('cart.items.store', $product))->assertRedirect(route('cart.index'));
        $item = Cart::query()->firstOrFail()->items()->firstOrFail();

        $this->get(route('cart.index'))->assertOk()->assertSee('Increase quantity for Cart item')
            ->assertSee('Decrease quantity for Cart item')->assertDontSee('>Update</button>', false);
        $this->from(route('cart.index'))->patch(route('cart.items.update', $item), ['quantity' => 2])
            ->assertRedirect(route('cart.index'));
        $this->assertSame(2, $item->fresh()->quantity);

        $this->postJson(route('cart.items.update', $item), ['_method' => 'PATCH', 'quantity' => 3])
            ->assertOk()->assertExactJson(['quantity' => 3, 'count' => 3]);
        $this->assertSame(3, $item->fresh()->quantity);
        $this->patchJson(route('cart.items.update', $item), ['quantity' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors('quantity');
        $this->assertSame(3, $item->fresh()->quantity);
    }

    public function test_customer_can_request_unpriced_products_and_admin_prices_the_order_without_stock(): void
    {
        $this->enable('ordering', 'payments');
        $manager = $this->staff('Manager');
        $product = $this->product(['sku' => 'REQUEST-001', 'is_verified' => true, 'mrp' => null, 'stock_quantity' => 0, 'gst_rate' => 5]);
        $second = $this->product(['is_verified' => true, 'mrp' => 77.43, 'stock_quantity' => 0]);
        $zone = ShippingZone::query()->create(['name' => 'Local delivery', 'pincodes' => '803101', 'charge' => 35, 'free_above' => 500, 'is_active' => true]);
        $customer = Customer::query()->create(['name' => 'Request Customer', 'email' => 'request@example.test', 'email_verified_at' => now(), 'password' => bcrypt('secret'), 'status' => 'active', 'pincode' => '800001']);

        $this->get(route('site.products'))->assertOk()->assertSee('Add to cart')->assertDontSee('77.43')->assertDontSee('Out of stock');
        $this->get(route('site.product', $product->slug))->assertOk()->assertSee('Add to cart');
        $this->post(route('cart.items.store', $product->id), ['quantity' => 2])->assertRedirect(route('cart.index'));
        $this->post(route('cart.items.store', $second->id), ['quantity' => 1])->assertRedirect(route('cart.index'));
        $this->get(route('cart.index'))->assertOk()->assertDontSee('77.43')->assertSee('final price');

        $this->actingAs($customer, 'customer');
        $this->get(route('checkout.create'))->assertOk()->assertSee('Send order request')->assertDontSee('77.43')->assertDontSee('Subtotal')
            ->assertSee('Use my current location')->assertSee('Local delivery')
            ->assertSee('type="hidden" id="shipping_latitude"', false)->assertDontSee('>Latitude<', false);
        $cart = Cart::query()->where('customer_id', $customer->id)->firstOrFail();
        $this->post(route('checkout.store'), [
            'cart_id' => $cart->id, 'fulfillment' => 'delivery', 'shipping_name' => 'Request Customer',
            'shipping_phone' => '9999999999', 'shipping_address' => 'Main Road', 'shipping_city' => 'Bihar Sharif',
            'shipping_pincode' => '803101', 'shipping_zone_id' => $zone->id, 'payment_method' => 'cod', 'terms' => 1,
            'shipping_latitude' => '25.1987654', 'shipping_longitude' => '85.5123456',
        ])->assertRedirect();
        $order = Order::query()->firstOrFail();
        $this->assertTrue($order->awaitingPrice());
        $this->assertSame('pending', $order->status);
        $this->assertSame('25.1987654', $order->shipping_latitude);
        $this->assertSame('85.5123456', $order->shipping_longitude);
        $this->assertSame('Main Road, Bihar Sharif', $order->shipping_address);
        $this->assertSame('checked_out', $cart->fresh()->status);
        $this->get(route('customer.orders.show', $order->order_number))
            ->assertOk()->assertSee('Awaiting price and availability')->assertDontSee(money(0))
            ->assertSee('role="progressbar"', false)->assertSee('aria-valuenow="1"', false)
            ->assertDontSee('25.1987654')->assertDontSee('85.5123456');

        $this->actingAs($manager);
        $edit = route('admin.orders.show', $order->id);
        $status = route('admin.orders.status', $order->id);
        $this->get($edit)->assertOk()->assertSee('Save prices and confirm')->assertDontSee('Invoice')
            ->assertSee('Delivery map')->assertSee('data-latitude="25.1987654"', false)
            ->assertSee('data-longitude="85.5123456"', false)->assertSee('destination=25.1987654%2C85.5123456')
            ->assertSee('Copy address')->assertSee('leaflet@1.9.4/dist/leaflet.js');
        $this->get(route('admin.orders.invoice', $order->id))->assertNotFound();
        $this->post(route('admin.payments.store'), [
            'order_id' => $order->id, 'method' => 'Cash', 'amount' => 15, 'paid_at' => now()->subMinute()->format('Y-m-d\TH:i'),
        ])->assertSessionHas('error', 'Confirm the order price before recording a payment.');

        $items = $order->items()->pluck('id', 'product_id');
        $this->from($edit)->post($status, ['status' => 'confirmed', 'prices' => [$items[$product->id] => '99.99']])
            ->assertRedirect($edit)->assertSessionHas('error', 'Enter a unit price for every item in this order.');
        $this->assertTrue($order->fresh()->awaitingPrice());
        $this->assertSame('pending', $order->fresh()->status);

        $this->post($status, [
            'status' => 'confirmed', 'prices' => [$items[$product->id] => '99.99', $items[$second->id] => '40.00'], 'shipping_total' => '25.00',
        ])->assertSessionHas('success');
        $order->refresh();
        $this->assertFalse($order->awaitingPrice());
        $this->assertSame('confirmed', $order->status);
        $this->assertEqualsWithDelta(264.98, $order->grand_total, 0.001);
        $this->assertEqualsWithDelta(9.52, $order->tax_total, 0.001);
        $this->assertEqualsWithDelta(199.98, $order->items()->findOrFail($items[$product->id])->line_total, 0.001);
        $this->assertNull($product->fresh()->mrp);
        $this->assertSame(0, $product->fresh()->stock_quantity);
        $this->assertDatabaseCount('inventory_transactions', 0);
        $this->get(route('admin.orders.invoice', $order->id))->assertOk()->assertSee('264.98');

        $this->actingAs($customer, 'customer');
        $this->get(route('customer.orders.show', $order->order_number))->assertOk()->assertSee('264.98')->assertSee('Confirmed');
        $this->post(route('customer.orders.cancel', $order->order_number))->assertForbidden();
    }

    public function test_cart_keeps_prescription_and_verification_checks(): void
    {
        $this->enable('ordering');
        $rx = $this->product(['is_verified' => true, 'requires_prescription' => true]);
        $unverified = $this->product(['is_verified' => false]);

        foreach ([$rx, $unverified] as $product) {
            $this->post(route('cart.items.store', $product->id))->assertSessionHasErrors('product');
        }
        $this->assertDatabaseCount('cart_items', 0);
    }

    public function test_customer_tracking_shows_delivery_pickup_and_terminal_statuses(): void
    {
        $customer = Customer::query()->create([
            'name' => 'Tracking Customer', 'email' => 'tracking@example.test', 'email_verified_at' => now(),
            'password' => bcrypt('secret'), 'status' => 'active',
        ]);
        $this->actingAs($customer, 'customer');
        $order = Order::create([
            'customer_id' => $customer->id, 'order_number' => 'ORD-TRACKING', 'status' => 'shipped',
            'shipping_address' => 'Main Road', 'delivery_status' => 'out_for_delivery',
            'estimated_delivery' => '2026-12-08', 'payment_method' => 'cod',
        ]);
        $url = route('customer.orders.show', $order->order_number);
        $this->get($url)->assertOk()->assertSee('Out for delivery')->assertSee('aria-valuenow="4"', false)
            ->assertSee('Estimated delivery')->assertSee('08 Dec 2026')->assertSee('Main Road')->assertSee('Cash on delivery');
        $this->get(route('customer.orders.index'))->assertOk()->assertSee('Out for delivery');

        $order->update(['delivery_status' => 'failed']);
        $this->get($url)->assertOk()->assertSee('Delivery attempt failed')->assertDontSee('aria-valuenow="5"', false);

        $order->update(['shipping_address' => 'Store pickup', 'status' => 'processing', 'delivery_status' => 'packed']);
        $this->get($url)->assertOk()->assertSee('Ready for pickup')->assertSee('Estimated pickup')->assertDontSee('Out for delivery');
        $order->update(['status' => 'delivered', 'delivery_status' => 'delivered']);
        $this->get($url)->assertOk()->assertSee('Your order has been collected.')->assertSee('aria-valuenow="5"', false);

        $order->update(['status' => 'cancelled']);
        $this->get($url)->assertOk()->assertSee('This order was cancelled.')->assertDontSee('role="progressbar"', false);
    }

    public function test_checkout_accepts_manual_delivery_address_and_only_keeps_valid_coordinate_pairs_for_delivery(): void
    {
        $this->enable('ordering');
        $product = $this->product(['is_verified' => true]);
        $customer = Customer::query()->create([
            'name' => 'Manual Address Customer', 'email' => 'manual@example.test', 'email_verified_at' => now(),
            'password' => bcrypt('secret'), 'status' => 'active',
        ]);
        $this->actingAs($customer, 'customer');
        $this->post(route('cart.items.store', $product->id))->assertRedirect(route('cart.index'));
        $cart = Cart::where('customer_id', $customer->id)->firstOrFail();
        $zone = ShippingZone::query()->create(['name' => 'Local delivery', 'pincodes' => '803101', 'charge' => 20, 'is_active' => true]);
        $details = [
            'cart_id' => $cart->id, 'fulfillment' => 'delivery', 'shipping_name' => $customer->name,
            'shipping_phone' => '9999999999', 'shipping_address' => 'House 12, Main Road', 'shipping_city' => 'Bihar Sharif',
            'shipping_pincode' => '803101', 'shipping_zone_id' => $zone->id, 'payment_method' => 'cod', 'terms' => 1,
        ];

        $this->post(route('checkout.store'), $details + ['shipping_latitude' => '25.2'])->assertSessionHasErrors('shipping_longitude');
        $this->post(route('checkout.store'), $details + ['shipping_latitude' => '91', 'shipping_longitude' => '181'])
            ->assertSessionHasErrors(['shipping_latitude', 'shipping_longitude']);
        $this->post(route('checkout.store'), ['shipping_address' => '', 'shipping_latitude' => '25.2', 'shipping_longitude' => '85.5'] + $details)
            ->assertSessionHasErrors('shipping_address');
        $this->assertDatabaseCount('orders', 0);

        $this->post(route('checkout.store'), $details)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['shipping_address' => 'House 12, Main Road, Bihar Sharif', 'shipping_latitude' => null, 'shipping_longitude' => null]);

        $this->post(route('cart.items.store', $product->id))->assertRedirect(route('cart.index'));
        $activeCart = Cart::where('customer_id', $customer->id)->where('status', 'active')->firstOrFail();
        $this->post(route('checkout.store'), [
            'cart_id' => $activeCart->id, 'fulfillment' => 'pickup', 'payment_method' => 'store',
            'shipping_latitude' => '25.2', 'shipping_longitude' => '85.5',
        ] + $details)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['shipping_address' => 'Store pickup', 'shipping_latitude' => null, 'shipping_longitude' => null]);

        $this->actingAs($this->staff('Manager'));
        $deliveryOrder = Order::where('shipping_address', 'House 12, Main Road, Bihar Sharif')->firstOrFail();
        $this->get(route('admin.orders.show', $deliveryOrder->id))->assertOk()->assertDontSee('id="delivery-map"', false)
            ->assertSee('destination=House%2012%2C%20Main%20Road%2C%20Bihar%20Sharif%2C%20803101')->assertSee('Copy address');
        $pickupOrder = Order::where('shipping_address', 'Store pickup')->firstOrFail();
        $this->get(route('admin.orders.show', $pickupOrder->id))->assertOk()->assertDontSee('Get directions')->assertDontSee('Copy address');
    }

    public function test_checkout_requires_an_explicit_choice_and_allows_delivery_requests_without_configured_areas(): void
    {
        $this->enable('ordering');
        $product = $this->product(['is_verified' => true]);
        $customer = Customer::query()->create([
            'name' => 'Delivery Customer', 'email' => 'delivery@example.test', 'email_verified_at' => now(),
            'password' => bcrypt('secret'), 'status' => 'active',
        ]);
        $this->actingAs($customer, 'customer');
        $this->post(route('cart.items.store', $product->id))->assertRedirect(route('cart.index'));
        $cart = Cart::where('customer_id', $customer->id)->firstOrFail();
        $this->get(route('checkout.create'))->assertOk()->assertSee('Home delivery')->assertSee('Use my current location')
            ->assertSee('id="pickup" value="pickup" required', false)->assertDontSee('id="pickup" value="pickup" required checked', false)
            ->assertDontSee('id="shipping_zone_id"', false);

        $contact = ['cart_id' => $cart->id, 'shipping_name' => $customer->name, 'shipping_phone' => '9999999999', 'terms' => 1, 'payment_method' => 'store'];
        $this->post(route('checkout.store'), $contact)->assertSessionHasErrors('fulfillment');
        $delivery = ['fulfillment' => 'delivery', 'payment_method' => 'cod', 'shipping_latitude' => '25.2', 'shipping_longitude' => '85.5'] + $contact;
        $this->post(route('checkout.store'), $delivery)->assertSessionHasErrors(['shipping_address', 'shipping_city', 'shipping_pincode']);
        $this->assertDatabaseCount('orders', 0);
        $this->post(route('checkout.store'), $delivery + [
            'shipping_address' => 'House 12, Main Road', 'shipping_city' => 'Bihar Sharif', 'shipping_pincode' => '803101',
        ])->assertSessionHasNoErrors();

        $order = Order::query()->firstOrFail();
        $this->assertSame('pending', $order->status);
        $this->assertNull($order->shipping_zone_id);
        $this->assertSame('25.2000000', $order->shipping_latitude);
        $this->assertSame('85.5000000', $order->shipping_longitude);

        $this->actingAs($this->staff('Manager'));
        $status = route('admin.orders.status', $order->id);
        $prices = ['status' => 'confirmed', 'prices' => [$order->items()->firstOrFail()->id => '45.00']];
        $this->post($status, $prices)->assertSessionHas('error', 'Enter a delivery charge for this order. Use 0 for free delivery.');
        $this->assertSame('pending', $order->fresh()->status);
        $this->post($status, $prices + ['shipping_total' => 0])->assertSessionHas('success');
        $this->assertSame('confirmed', $order->fresh()->status);
    }

    public function test_address_lookup_returns_editable_address_fields_and_falls_back_when_unavailable(): void
    {
        $this->enable('ordering');
        $customer = Customer::query()->create([
            'name' => 'Lookup Customer', 'email' => 'lookup@example.test', 'email_verified_at' => now(),
            'password' => bcrypt('secret'), 'status' => 'active',
        ]);
        $this->actingAs($customer, 'customer');
        $url = route('checkout.address.lookup');
        $pin = ['shipping_latitude' => '25.2', 'shipping_longitude' => '85.5'];
        config(['services.geoapify.key' => null]);
        Http::preventStrayRequests();
        Http::fake(['https://api.geoapify.com/v1/geocode/reverse*' => Http::sequence()
            ->push(['results' => [['street' => 'Main Road', 'housenumber' => '12', 'city' => 'Bihar Sharif', 'postcode' => '803101', 'country_code' => 'in']]])
            ->push(['results' => [['address_line1' => 'Station Road', 'city' => '', 'municipality' => 'Bihar Sharif', 'postcode' => '803101', 'country_code' => 'in', 'result_type' => 'street']]])
            ->push(['results' => []])
            ->push(['results' => [['name' => 'Bihar Sharif', 'country_code' => 'in', 'result_type' => 'city']]])
            ->push(['results' => [['postcode' => '803101', 'country_code' => 'in', 'result_type' => 'postcode']]])
            ->pushStatus(403)]);

        $this->postJson($url, $pin)->assertStatus(503)->assertJsonPath('message', 'Address autofill is not configured for this store.');
        config(['services.geoapify.key' => 'test-api-key']);
        $this->postJson($url, ['shipping_latitude' => '91'] + $pin)->assertUnprocessable();
        Http::assertNothingSent();

        $this->postJson($url, $pin)->assertOk()
            ->assertExactJson(['address' => '12 Main Road', 'city' => 'Bihar Sharif', 'pincode' => '803101']);
        $this->postJson($url, $pin)->assertOk()
            ->assertExactJson(['address' => 'Station Road', 'city' => 'Bihar Sharif', 'pincode' => '803101']);
        $this->postJson($url, $pin)->assertOk()
            ->assertExactJson(['address' => '', 'city' => 'Bihar Sharif', 'pincode' => '803101']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'type=city'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'type=postcode'));
        $this->postJson($url, $pin)->assertStatus(502)->assertJsonPath('message', 'The address lookup service could not complete the request.');
        Http::assertSentCount(6);
    }
}
