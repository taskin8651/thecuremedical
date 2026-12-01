@extends('admin.layouts.app')
@section('title', $order->order_number)
@php
  $deliveryAddress = $order->isStorePickup() ? '' : implode(', ', array_filter([$order->shipping_address, $order->shipping_pincode], fn ($value) => filled($value)));
  $hasDeliveryPin = ! $order->isStorePickup() && $order->shipping_latitude !== null && $order->shipping_longitude !== null;
  $destination = $hasDeliveryPin ? $order->shipping_latitude.','.$order->shipping_longitude : $deliveryAddress;
@endphp
@if ($hasDeliveryPin)
  @push('head')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="anonymous">
  @endpush
@endif
@section('content')
<div class="page-head">
  <div><h1>{{ $order->order_number }}</h1><p class="sub">Placed {{ ($order->placed_at ?? $order->created_at)->format('d M Y, h:i A') }}</p></div>
  <div class="page-actions">
    <a class="btn-c-outline" href="{{ route('admin.orders.index') }}"><i class="bi bi-arrow-left"></i> Back</a>
    @unless ($order->awaitingPrice())<a class="btn-c-outline" href="{{ route('admin.orders.invoice', $order->id) }}" target="_blank" rel="noopener"><i class="bi bi-printer"></i> Invoice</a>@endunless
    @can('delete', $order)@if (in_array($order->status, ['pending', 'cancelled'], true) && $order->payments->isEmpty())
      <form method="POST" action="{{ route('admin.orders.destroy', $order->id) }}" data-confirm="Delete this order?">@csrf @method('DELETE')<button class="btn-c-danger" type="submit"><i class="bi bi-trash3"></i> Delete</button></form>
    @endif @endcan
  </div>
</div>
<div class="row g-3">
  <div class="col-lg-8">
    @if ($order->awaitingPrice())
    <div class="card-c mb-3"><div class="card-body-c">
      <h2 class="section-title">{{ $order->status === 'pending' ? 'Awaiting price and availability' : 'Requested items' }}</h2>
      @php($canPrice = $order->status === 'pending' && auth()->user()->can('update', $order))
      @if ($canPrice)
        <p>Check supplier availability and agree on the final price with the customer before confirming.</p>
        <form method="POST" action="{{ route('admin.orders.status', $order->id, false) }}" data-once>
          @csrf
          <input type="hidden" name="status" value="confirmed">
      @endif
      <div class="table-wrap">
        <table class="table-c">
          <thead><tr><th>Item</th><th>Qty</th>@if ($canPrice)<th>Unit price (₹, incl. GST)</th>@endif</tr></thead>
          <tbody>
          @foreach ($order->items as $item)
            <tr>
              <td><strong>{{ $item->product_name }}</strong>@if ($item->sku)<div class="small text-muted">{{ $item->sku }}</div>@endif</td>
              <td>{{ $item->quantity }}</td>
              @if ($canPrice)
                <td><input class="form-control" type="number" name="prices[{{ $item->id }}]" aria-label="Unit price for {{ $item->product_name }}" value="{{ old('prices.'.$item->id) }}" min="0.01" max="9999999.99" step="0.01" required></td>
              @endif
            </tr>
          @endforeach
          </tbody>
        </table>
      </div>
      @if ($canPrice)
          @if ($order->shipping_address !== 'Store pickup')
            <label class="form-label mt-3" for="shipping_total">Delivery charge (₹)</label>
            <input id="shipping_total" class="form-control" type="number" name="shipping_total" value="{{ old('shipping_total') }}" min="0" max="9999999.99" step="0.01"
              @if (! $order->shippingZone?->is_active) required placeholder="Enter 0 for free delivery" @else placeholder="Use delivery area rate" @endif>
          @endif
          <button class="btn-c mt-3" type="submit"><i class="bi bi-check2"></i> Save prices and confirm</button>
        </form>
      @endif
    </div></div>
    @else
    <div class="card-c mb-3"><div class="table-wrap"><table class="table-c">
      <thead><tr><th>Item</th><th class="text-end">Qty</th><th class="text-end">Price</th><th class="text-end">Total</th></tr></thead>
      <tbody>@foreach ($order->items as $i)<tr><td><strong>{{ $i->product_name }}</strong>@if ($i->sku)<div class="small text-muted">{{ $i->sku }}</div>@endif</td><td class="text-end">{{ $i->quantity }}</td><td class="text-end">{{ money($i->unit_price) }}</td><td class="text-end">{{ money($i->line_total) }}</td></tr>@endforeach</tbody>
      <tfoot>
        <tr><td colspan="3" class="text-end text-muted">Subtotal</td><td class="text-end">{{ money($order->subtotal) }}</td></tr>
        @if ($order->discount_total > 0)<tr><td colspan="3" class="text-end text-muted">Discount{{ $order->coupon ? ' ('.$order->coupon->code.')' : '' }}</td><td class="text-end">- {{ money($order->discount_total) }}</td></tr>@endif
        <tr><td colspan="3" class="text-end text-muted">Shipping{{ $order->shippingZone ? ' ('.$order->shippingZone->name.')' : '' }}</td><td class="text-end">{{ money($order->shipping_total) }}</td></tr>
        <tr><td colspan="3" class="text-end fw-bold">Total</td><td class="text-end fw-bold">{{ money($order->grand_total) }}</td></tr>
        <tr><td colspan="4" class="text-end small text-muted">Prices include GST of {{ money($order->tax_total) }}.</td></tr>
      </tfoot>
    </table></div></div>

    <div class="card-c"><div class="card-head"><h2>Payments</h2>@if (feature('payments') && $outstanding > 0)@can('payments.create')<a class="btn-c btn-sm-c" href="{{ route('admin.payments.create') }}"><i class="bi bi-plus"></i> Record payment</a>@endcan @endif</div>
      @forelse ($order->payments as $p)
        <div class="list-row"><div><strong>{{ ucfirst($p->type) }} &middot; {{ money($p->amount) }}</strong><div class="small text-muted">{{ $p->method }} &middot; {{ ($p->paid_at ?? $p->created_at)->format('d M Y') }}{{ $p->transaction_reference ? ' &middot; '.$p->transaction_reference : '' }}</div></div><span class="pill {{ ['verified' => 'pill-success', 'pending' => 'pill-warning', 'failed' => 'pill-danger'][$p->status] ?? 'pill-muted' }}">{{ \App\Models\Payment::STATUSES[$p->status] ?? $p->status }}</span></div>
      @empty<div class="empty-state"><i class="bi bi-credit-card"></i>No payments recorded.</div>@endforelse
      <div class="p-3 small text-muted">Balance due (verified payments only): <strong>{{ money($outstanding) }}</strong></div>
    </div>
    @endif
  </div>

  <div class="col-lg-4">
    <div class="card-c mb-3"><div class="card-body-c">
      <div class="section-title">Status</div>
      <p class="mb-2"><span class="pill pill-info">{{ \App\Models\Order::STATUSES[$order->status] ?? $order->status }}</span> <span class="pill {{ $order->payment_status === 'paid' ? 'pill-success' : 'pill-muted' }}">{{ \App\Models\Order::PAYMENT_STATUSES[$order->payment_status] ?? $order->payment_status }}</span></p>
      <p class="small text-muted">{{ $order->is_sourced ? 'Supplier-fulfilled order' : ($deducted ? 'Stock deducted for this order' : 'Stock not yet deducted') }}</p>
      @can('update', $order)
      @if ($next || $order->status !== 'delivered')
      <form method="POST" action="{{ route('admin.orders.status', $order->id) }}" data-once>
        @csrf
        <label class="form-label" for="status">Move to</label>
        <select id="status" name="status" class="form-select mb-2">
          <option value="{{ $order->status }}">Keep as {{ \App\Models\Order::STATUSES[$order->status] ?? $order->status }}</option>
          @foreach ($next as $s)
            @continue($s === 'confirmed' && $order->awaitingPrice())
            <option value="{{ $s }}">{{ \App\Models\Order::STATUSES[$s] }}</option>
          @endforeach
        </select>
        <label class="form-label" for="delivery_status">Delivery</label>
        <select id="delivery_status" name="delivery_status" class="form-select mb-2">@foreach (\App\Models\Order::DELIVERY_STATUSES as $k => $l)<option value="{{ $k }}" @selected($order->delivery_status === $k)>{{ $l }}</option>@endforeach</select>
        <label class="form-label" for="estimated_delivery">Estimated delivery</label>
        <input id="estimated_delivery" type="date" name="estimated_delivery" value="{{ $order->estimated_delivery?->format('Y-m-d') }}" class="form-control mb-2">
        <label class="form-label" for="notes">Notes</label>
        <textarea id="notes" name="notes" rows="2" class="form-control mb-3" maxlength="500">{{ $order->notes }}</textarea>
        <button class="btn-c" type="submit"><i class="bi bi-check2"></i> Update order</button>
      </form>
      @endif
      @endcan
    </div></div>
    <div class="card-c"><div class="card-body-c">
      <div class="section-title">Customer &amp; delivery</div>
      <dl class="dl" style="grid-template-columns:100px 1fr">
        <dt>Customer</dt><dd>@if ($order->customer)@can('customers.view')<a href="{{ route('admin.customers.show', $order->customer_id) }}">{{ $order->customer->name }}</a>@else{{ $order->customer->name }}@endcan @else Walk-in @endif</dd>
        <dt>Payment</dt><dd>{{ $order->payment_method === 'cod' ? 'Cash on delivery' : ($order->payment_method === 'store' ? 'Pay at store' : 'Not specified') }}</dd>
        <dt>Name</dt><dd>{{ $order->shipping_name ?: '-' }}</dd>
        <dt>Phone</dt><dd>{{ $order->shipping_phone ?: '-' }}</dd>
        <dt>Address</dt><dd>{!! nl2br(e($order->shipping_address ?: '-')) !!}{{ $order->shipping_pincode ? ' - '.$order->shipping_pincode : '' }}</dd>
        <dt>Delivery</dt><dd>{{ \App\Models\Order::DELIVERY_STATUSES[$order->delivery_status] ?? $order->delivery_status }}</dd>
      </dl>
      @if ($destination !== '')
        <div class="d-flex flex-wrap gap-2">
          @if ($deliveryAddress !== '')
            <button type="button" id="copy-delivery-address" class="btn-c-outline btn-sm-c" data-address="{{ $deliveryAddress }}" hidden><i class="bi bi-copy"></i> Copy address</button>
          @endif
          <a class="btn-c-outline btn-sm-c" href="https://www.google.com/maps/dir/?api=1&amp;destination={{ rawurlencode($destination) }}" target="_blank" rel="noopener noreferrer"><i class="bi bi-sign-turn-right"></i> Get directions</a>
        </div>
        <p id="copy-delivery-status" class="small text-muted mb-0" role="status"></p>
      @endif
      @if ($hasDeliveryPin)
        <div class="section-title mt-4">Delivery map</div>
        <div id="delivery-map" class="border rounded overflow-hidden" style="height: 260px; isolation: isolate" aria-label="Map showing the saved delivery pin"
          data-latitude="{{ $order->shipping_latitude }}" data-longitude="{{ $order->shipping_longitude }}" hidden></div>
        <p id="delivery-map-status" class="small text-muted mb-0" role="status" hidden>Map preview unavailable. Use Get directions to open the saved pin.</p>
        <noscript><p class="small text-muted mb-0">Use Get directions to open the saved delivery pin.</p></noscript>
      @endif
    </div></div>
  </div>
</div>
@endsection

@if ($destination !== '')
  @push('scripts')
    @if ($hasDeliveryPin)
      <script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="anonymous"></script>
    @endif
    <script src="{{ asset('admin/js/order-delivery.js') }}?v={{ filemtime(public_path('admin/js/order-delivery.js')) }}"></script>
  @endpush
@endif
