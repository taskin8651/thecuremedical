@extends('site.layout')
@section('title', 'Checkout')
@section('content')
@include('site.partials.hero', ['crumbs' => ['Cart' => route('cart.index'), 'Checkout' => null], 'heading' => 'Request an order', 'lead' => 'Choose home delivery or store pickup.'])
<section class="section-sm"><div class="container">
  @if (session('status'))<div class="notice info mb-3"><i class="bi bi-info-circle"></i><div>{{ session('status') }}</div></div>@endif
  @if ($errors->any())<div class="notice danger mb-3"><i class="bi bi-exclamation-circle"></i><div>{{ $errors->first() }}</div></div>@endif
  @if (! $canOrder)
    <div class="form-card"><div class="notice info"><i class="bi bi-shield-check"></i><div>Online checkout is disabled by the store. No order or payment has been taken. Please call the store to confirm availability.</div></div><a class="btn-cure mt-3" href="tel:{{ \App\Support\Settings::tel() }}">Call the store</a> <a class="btn-cure-outline mt-3" href="{{ route('cart.index') }}">Back to cart</a></div>
  @else
  <form method="POST" action="{{ route('checkout.store') }}" class="row g-4">@csrf
    <input type="hidden" name="cart_id" value="{{ $cart->id }}">
    <div class="col-lg-7">
      <fieldset class="form-card mb-3">
        <legend class="h5">How would you like to receive your order?</legend>
        <div class="form-check border rounded-3 p-3 ps-5 mb-2">
          <input class="form-check-input" type="radio" name="fulfillment" id="delivery" value="delivery" required @checked(old('fulfillment') === 'delivery')>
          <label class="form-check-label w-100" for="delivery"><strong>Home delivery</strong><span class="d-block small text-muted-c">Enter your delivery address. The store will check availability for your PIN code.</span></label>
        </div>
        <div class="form-check border rounded-3 p-3 ps-5">
          <input class="form-check-input" type="radio" name="fulfillment" id="pickup" value="pickup" required @checked(old('fulfillment') === 'pickup')>
          <label class="form-check-label w-100" for="pickup"><strong>I will pick up at the store</strong><span class="d-block small text-muted-c">We will contact you when the order is ready.</span></label>
        </div>
      </fieldset>
      <div class="form-card mb-3"><h2 class="h5">Contact details</h2>
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label" for="shipping_name">Full name</label><input class="form-control" id="shipping_name" name="shipping_name" value="{{ old('shipping_name', $customer->name) }}" required maxlength="150"></div>
          <div class="col-md-6"><label class="form-label" for="shipping_phone">Phone</label><input class="form-control" id="shipping_phone" name="shipping_phone" value="{{ old('shipping_phone', $customer->phone) }}" required maxlength="30" autocomplete="tel"></div>
          <div class="col-12"><label class="form-label" for="notes">Note for the store (optional)</label><textarea class="form-control" id="notes" name="notes" rows="2" maxlength="500">{{ old('notes') }}</textarea></div>
        </div>
      </div>
      @php
        $oldLatitude = is_scalar(old('shipping_latitude')) ? (string) old('shipping_latitude') : '';
        $oldLongitude = is_scalar(old('shipping_longitude')) ? (string) old('shipping_longitude') : '';
      @endphp
      <fieldset class="form-card mb-3" id="delivery-address">
        <legend class="h5">Delivery address</legend>
        <div class="row g-3">
          <div class="col-12"><label class="form-label" for="shipping_address">House or flat number, street and landmark</label><textarea class="form-control" id="shipping_address" name="shipping_address" rows="2" maxlength="500" autocomplete="shipping street-address" data-delivery-required>{{ old('shipping_address', $customer->address) }}</textarea></div>
          <div class="col-md-6"><label class="form-label" for="shipping_city">City</label><input class="form-control" id="shipping_city" name="shipping_city" value="{{ old('shipping_city', $customer->city) }}" maxlength="100" autocomplete="shipping address-level2" data-delivery-required></div>
          <div class="col-md-6"><label class="form-label" for="shipping_pincode">PIN code</label><input class="form-control" id="shipping_pincode" name="shipping_pincode" value="{{ $shippingPincode }}" maxlength="12" autocomplete="shipping postal-code" inputmode="numeric" data-delivery-required></div>
          @if ($zones->isNotEmpty())
            <div class="col-12"><label class="form-label" for="shipping_zone_id">Delivery area</label><select class="form-select" id="shipping_zone_id" name="shipping_zone_id" data-delivery-required><option value="">Choose delivery area</option>@foreach ($zones as $zone)<option value="{{ $zone->id }}" @selected((string) old('shipping_zone_id') === (string) $zone->id)>{{ $zone->name }}</option>@endforeach</select></div>
          @endif
          <div class="col-12" id="delivery-location" hidden>
            <button type="button" id="use-current-location" class="btn-cure-outline btn-sm-c"
              @if (filled(config('services.geoapify.key'))) data-address-lookup="{{ route('checkout.address.lookup', [], false) }}" @endif><i class="bi bi-geo-alt"></i> Use my current location</button>
            <p id="delivery-location-status" class="form-text mb-0" role="status">Optional. Share a pin to help the store find your delivery address.</p>
            @if (filled(config('services.geoapify.key')))
              <p class="form-text mb-0">Using your current location sends it to <a href="https://www.geoapify.com/">Geoapify</a> to look up your address. © <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>.</p>
            @endif
          </div>
          <input type="hidden" id="shipping_latitude" name="shipping_latitude" value="{{ $oldLatitude }}">
          <input type="hidden" id="shipping_longitude" name="shipping_longitude" value="{{ $oldLongitude }}">
          <div class="col-12" id="delivery-coordinates" hidden>
            <button type="button" id="remove-delivery-location" class="btn btn-link px-0" hidden>Remove location</button>
          </div>
        </div>
      </fieldset>
      <div class="form-card"><h2 class="h5">Payment</h2>
        <div class="form-check border rounded-3 p-3 ps-5 mb-2"><input class="form-check-input" type="radio" name="payment_method" id="pay_store" value="store" @checked(old('payment_method', 'store') === 'store')><label class="form-check-label w-100" for="pay_store"><strong>Pay at store</strong><span class="d-block small text-muted-c">Cash or UPI when you collect your order.</span></label></div>
        <div class="form-check border rounded-3 p-3 ps-5"><input class="form-check-input" type="radio" name="payment_method" id="pay_cod" value="cod" @checked(old('payment_method') === 'cod')><label class="form-check-label w-100" for="pay_cod"><strong>Cash on delivery</strong><span class="d-block small text-muted-c">Payment is collected by the store at delivery.</span></label></div>
        <p class="small text-muted-c mt-3 mb-0">The store confirms the final amount before payment at pickup or delivery.</p>
      </div>
    </div>
    <aside class="col-lg-5"><div class="form-card"><h2 class="h5">Order summary</h2>
      @foreach ($cart->items as $item)<div class="py-2 border-bottom">{{ $item->product?->name ?? 'Product no longer available' }} <span class="text-muted-c">× {{ $item->quantity }}</span></div>@endforeach
      <p class="small text-muted-c mt-3">The store will contact you to confirm availability, item prices and any delivery charge.</p>
      <div class="form-check mt-3"><input class="form-check-input" type="checkbox" id="terms" name="terms" value="1" @checked(old('terms')) required><label class="form-check-label small" for="terms">I agree to the <a href="{{ route('site.terms') }}">terms</a>. Product availability and fulfillment are subject to store confirmation.</label></div>
      <button type="submit" class="btn-cure w-100 mt-3">Send order request</button>
      <a class="btn-cure-outline w-100 mt-2 text-center" href="{{ route('cart.index') }}">Back to cart</a>
    </div></aside>
  </form>
  @endif
</div></section>
@endsection

@if ($canOrder)
  @push('scripts')
    <script src="{{ asset('assets/js/checkout-location.js') }}?v={{ filemtime(public_path('assets/js/checkout-location.js')) }}"></script>
  @endpush
@endif
