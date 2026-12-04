@extends('site.layout')
@section('title', 'Your cart')
@section('content')
@include('site.partials.hero', ['crumbs' => ['Cart' => null], 'heading' => 'Your cart', 'lead' => 'Review your selected products before checkout.'])
<section class="section-sm"><div class="container">
  @if (session('status'))<div class="notice info mb-3" role="status"><i class="bi bi-check-circle"></i><div>{{ session('status') }}</div></div>@endif
  @if (session('error'))<div class="notice danger mb-3"><i class="bi bi-exclamation-circle"></i><div>{{ session('error') }}</div></div>@endif
  @if ($errors->any())<div class="notice danger mb-3"><i class="bi bi-exclamation-circle"></i><div>{{ $errors->first() }}</div></div>@endif

  @if ($cart->items->isEmpty())
    <div class="form-card text-center py-5"><i class="bi bi-bag fs-1 text-muted-c"></i><h2 class="h4 mt-2">Your cart is empty</h2><p class="text-muted-c">Browse the catalogue and add eligible products to your cart.</p><a class="btn-cure" href="{{ route('site.products') }}">Browse products</a></div>
  @else
    <div class="row g-4 align-items-start">
      <div class="col-lg-8"><div class="form-card p-0">
        @foreach ($cart->items as $item)
          @php
            $product = $item->product;
            $name = $product?->name ?? 'Product no longer available';
            $thumbnail = $product?->imageUrl('thumb');
            $requestable = $product?->canBeRequested();
          @endphp
          <div class="cart-row">
            <div class="cart-thumb">@if ($thumbnail)<img src="{{ $thumbnail }}" alt="">@else<i class="bi bi-capsule" aria-hidden="true"></i>@endif</div>
            <div class="cart-row-details">
              <strong>{{ $name }}</strong>
              @if ($product?->brand)<div class="small text-muted-c">{{ $product->brand->name }}</div>@endif
              @if (! $requestable)<div class="small text-danger">This item can no longer be ordered online. Remove it to continue.</div>@endif
            </div>
            @if ($requestable)
              <div class="cart-row-quantity">
                <form method="POST" action="{{ route('cart.items.update', $item->id) }}" class="cart-stepper" aria-label="Quantity for {{ $name }}" data-cart-stepper>
                  @csrf @method('PATCH')
                  <button type="submit" name="quantity" value="{{ $item->quantity - 1 }}" data-cart-step="-1" aria-label="Decrease quantity for {{ $name }}" @disabled($item->quantity <= 1)>&minus;</button>
                  <span aria-live="polite"><span class="visually-hidden">Quantity </span><span data-cart-quantity>{{ $item->quantity }}</span></span>
                  <button type="submit" name="quantity" value="{{ $item->quantity + 1 }}" data-cart-step="1" aria-label="Increase quantity for {{ $name }}" @disabled($item->quantity >= 1000)>+</button>
                </form>
                <div class="small text-danger" data-cart-quantity-error role="alert" hidden></div>
              </div>
            @else
              <span class="cart-row-quantity small">Qty: {{ $item->quantity }}</span>
            @endif
            <form class="cart-row-remove" method="POST" action="{{ route('cart.items.destroy', $item->id) }}">
              @csrf @method('DELETE')
              <button class="btn-icon text-danger" type="submit" aria-label="Remove {{ $name }}"><i class="bi bi-trash" aria-hidden="true"></i></button>
            </form>
          </div>
        @endforeach
      </div></div>
      <aside class="col-lg-4"><div class="form-card">
        <h2 class="h5">Order summary</h2>
        <div class="d-flex justify-content-between"><span>Items</span><span data-cart-total>{{ $cart->items->sum('quantity') }}</span></div>
        <p class="small text-muted-c mt-2">The store will confirm availability and the final price after you submit your request.</p>
        @if ($canOrder)
          <a class="btn-cure w-100 mt-3 text-center" href="{{ route('checkout.create') }}">Continue to checkout</a>
        @else
          <div class="notice info mt-3"><i class="bi bi-info-circle"></i><div>Online checkout is currently unavailable. Please call the store to confirm products and availability.</div></div>
          <a class="btn-cure-outline w-100 mt-2 text-center" href="tel:{{ \App\Support\Settings::tel() }}">Call the store</a>
        @endif
        <a class="btn-cure-outline w-100 mt-2 text-center" href="{{ route('site.products') }}">Continue shopping</a>
      </div></aside>
    </div>
    @push('scripts')
      <script defer src="{{ asset('assets/js/cart.js') }}?v={{ filemtime(public_path('assets/js/cart.js')) }}"></script>
    @endpush
  @endif
</div></section>
@endsection
