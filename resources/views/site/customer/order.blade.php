@extends('site.layout')
@section('title', 'Order '.$order->order_number)
@section('content')
@php
  $progress = $order->customerProgress();
  $pickup = $order->isStorePickup();
  $stage = $progress['stage'];
  $stepCount = count($progress['steps']);
  $placedAt = $order->placed_at ?? $order->created_at;
@endphp
@include('site.partials.hero', ['crumbs' => ['My orders' => route('customer.orders.index'), $order->order_number => null], 'heading' => 'Order '.$order->order_number, 'lead' => $placedAt ? 'Placed '.$placedAt->format('d M Y, h:i A') : null])
<section class="section-sm"><div class="container">
  @if (session('status'))<div class="notice info mb-3"><i class="bi bi-info-circle"></i><div>{{ session('status') }}</div></div>@endif
  <section class="form-card mb-4" aria-labelledby="order-progress-heading">
    <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
      <h2 class="h5 mb-0" id="order-progress-heading">Order progress</h2>
      <span class="badge-c {{ $stage === null || $progress['deliveryFailed'] ? 'badge-warn' : '' }}">{{ $progress['label'] }}</span>
    </div>
    <p class="text-muted-c mb-2">{{ $progress['description'] }}</p>
    @if ($stage !== null)
      <div class="progress my-3" role="progressbar" aria-label="Order progress" aria-valuenow="{{ $stage + 1 }}" aria-valuemin="0" aria-valuemax="{{ $stepCount }}" aria-valuetext="{{ $progress['label'] }}">
        <div class="progress-bar bg-success" style="width: {{ 100 * ($stage + 1) / $stepCount }}%"></div>
      </div>
      <ol class="row row-cols-2 row-cols-md-5 list-unstyled g-2 mb-0">
        @foreach ($progress['steps'] as $index => $label)
          <li class="col small {{ $index <= $stage ? 'fw-semibold' : 'text-muted-c' }}" @if ($index === $stage) aria-current="step" @endif>
            @if ($index < $stage)
              <i class="bi bi-check-circle-fill text-success" aria-hidden="true"></i>
            @elseif ($index === $stage)
              <i class="bi bi-{{ $progress['deliveryFailed'] ? 'exclamation-circle-fill text-warning' : 'record-circle-fill text-success' }}" aria-hidden="true"></i>
            @else
              <i class="bi bi-circle" aria-hidden="true"></i>
            @endif
            {{ $label }}
          </li>
        @endforeach
      </ol>
    @endif
  </section>

  <div class="row g-4">
    <div class="col-lg-8"><div class="form-card">
      <h2 class="h5">Items</h2>
      @foreach ($order->items as $item)
        @php($product = $item->product)
        <div class="d-flex align-items-center gap-3 py-3 border-bottom">
          @if ($product && $product->is_active && ! $product->trashed() && ($image = $product->imageUrl()))
            <div class="cart-thumb"><img src="{{ $image }}" alt="" loading="lazy"></div>
          @endif
          <div class="flex-grow-1">
            @if ($product && $product->is_active && ! $product->trashed())
              <a class="fw-semibold text-reset" href="{{ route('site.product', $product->slug) }}">{{ $item->product_name }}</a>
            @else
              <strong>{{ $item->product_name }}</strong>
            @endif
            <div class="small text-muted-c">Qty {{ $item->quantity }}@unless ($order->awaitingPrice()) &middot; {{ money($item->unit_price) }} each @endunless</div>
          </div>
          @unless ($order->awaitingPrice())<strong>{{ money($item->line_total) }}</strong>@endunless
        </div>
      @endforeach
      @unless ($order->awaitingPrice())
        <div class="d-flex justify-content-between mt-3"><span>Subtotal</span><span>{{ money($order->subtotal) }}</span></div>
        @if ($order->discount_total > 0)<div class="d-flex justify-content-between"><span>Discount</span><span>-{{ money($order->discount_total) }}</span></div>@endif
        @unless ($pickup)<div class="d-flex justify-content-between"><span>Delivery charge</span><span>{{ money($order->shipping_total) }}</span></div>@endunless
        <div class="d-flex justify-content-between border-top mt-2 pt-2"><strong>Total</strong><strong>{{ money($order->grand_total) }}</strong></div>
      @endunless
    </div></div>

    <aside class="col-lg-4">
      <div class="form-card mb-3">
        <h2 class="h5">{{ $pickup ? 'Store pickup' : 'Home delivery' }}</h2>
        @if ($pickup)
          <p class="mb-1">{{ setting('business_name') }}<br>{{ setting('address') }}</p>
        @else
          <p class="mb-1">{{ $order->shipping_name }}<br>{{ $order->shipping_phone }}<br>{{ $order->shipping_address }}<br>{{ $order->shipping_pincode }}</p>
          @if ($order->shippingZone)<p class="small text-muted-c mb-1">{{ $order->shippingZone->name }}</p>@endif
        @endif
        @if ($order->estimated_delivery && $stage !== null && $stage < $stepCount - 1)
          <p class="small mt-2 mb-0"><strong>{{ $pickup ? 'Estimated pickup' : 'Estimated delivery' }}</strong> {{ $order->estimated_delivery->format('d M Y') }}</p>
        @endif
        <hr>
        <h3 class="h6">Payment</h3>
        <p class="mb-1">{{ match ($order->payment_method) {
            'cod' => 'Cash on delivery',
            'store' => 'Pay at store',
            default => 'Payment method to be confirmed',
        } }}</p>
        <p class="small text-muted-c mb-0">{{ \App\Models\Order::PAYMENT_STATUSES[$order->payment_status] ?? $order->payment_status }}</p>
      </div>
      @if ($order->status === 'pending' && $order->payment_status === 'unpaid' && ! $order->payments_exists)
        <div class="form-card mb-3">
          <p class="small text-muted-c">You can cancel while the store is reviewing your order.</p>
          <form method="POST" action="{{ route('customer.orders.cancel', $order->order_number) }}" data-confirm="Cancel this pending order?">
            @csrf
            <button class="btn-cure-outline text-danger" type="submit">Cancel order</button>
          </form>
        </div>
      @endif
      <div class="d-flex flex-wrap gap-2">
        <a class="btn-cure-outline" href="{{ route('customer.orders.index') }}">Back to my orders</a>
        <a class="btn-cure-outline" href="tel:{{ \App\Support\Settings::tel() }}">Call the store</a>
      </div>
    </aside>
  </div>
</div></section>
@endsection
