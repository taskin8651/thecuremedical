@extends('site.layout')
@php
  $verified = (bool) $product->is_verified;
  $cartUnavailable = public_cart_unavailable_reason($product);
  $imgs = $product->getMedia('images');
  $first = $product->primaryImage();
  $facts = [
    'Generic name' => $product->generic_name, 'Composition' => $product->composition, 'Strength' => $product->strength, 'Form' => $product->dosage_form,
    'Pack size' => $product->pack_size, 'Pack type' => $product->pack_type, 'Manufacturer' => $product->manufacturer, 'Shelf life' => $product->shelf_life,
  ];
@endphp
@section('title', $product->name)
@section('description', \Illuminate\Support\Str::limit(strip_tags((string) ($product->short_description ?: $product->description)), 155))
@section('og_image', $first?->getUrl() ?: (setting_url('og_image') ?? ''))
@section('content')
<div class="product-heading">
  @include('site.partials.hero', ['crumbs' => ['Products' => route('site.products'), $product->name => null], 'heading' => $product->name, 'lead' => null])
</div>
<section class="section-sm product-detail"><div class="container">
<div class="product-overview">
  <div>
    <div class="pd-media">@if ($first)<img id="mainImg" src="{{ $first->getUrl() }}" alt="{{ $product->name }}" fetchpriority="high">@else<i class="bi bi-capsule" aria-hidden="true"></i>@endif</div>
    @if ($imgs->count() > 1)
      <div class="pd-gallery" role="group" aria-label="Product photos">
        @foreach ($imgs as $m)
          <button class="pd-gallery-thumb" type="button" data-image-url="{{ $m->getUrl() }}" aria-label="Show photo {{ $loop->iteration }} of {{ $imgs->count() }}" aria-pressed="{{ $m->id === $first?->id ? 'true' : 'false' }}">
            <img src="{{ $m->hasGeneratedConversion('thumb') ? $m->getUrl('thumb') : $m->getUrl() }}" alt="" width="72" height="72" loading="lazy">
          </button>
        @endforeach
      </div>
      <script>
        document.querySelectorAll('.pd-gallery-thumb').forEach(function (thumb) {
          thumb.addEventListener('click', function () {
            var main = document.getElementById('mainImg');
            if (main) main.src = thumb.dataset.imageUrl;
            document.querySelectorAll('.pd-gallery-thumb').forEach(function (item) { item.setAttribute('aria-pressed', item === thumb ? 'true' : 'false'); });
          });
        });
      </script>
    @endif
  </div>
  <div class="product-summary">
    @if ($product->category)<a class="badge-c" href="{{ route('site.products', ['category' => $product->category->slug]) }}">{{ $product->category->name }}</a>@endif
    @if ($product->brand)<p class="text-muted-c mb-2">by {{ $product->brand->name }}</p>@endif
    <div class="d-flex flex-wrap gap-2 mb-3">
      @if ($product->requires_prescription)<span class="badge-c badge-warn"><i class="bi bi-file-earmark-medical"></i> Prescription required</span>@endif
      @if ($verified)<span class="badge-c"><i class="bi bi-patch-check"></i> Details verified by the store</span>@endif
    </div>
    @if ($product->short_description)<p class="lead" style="font-size:1.05rem">{{ $product->short_description }}</p>@endif
    <div class="product-actions">
      @if (! $cartUnavailable)
        <form method="POST" action="{{ route('cart.items.store', $product->id) }}" class="product-actions__cart">@csrf<label class="visually-hidden" for="productQuantity">Quantity</label><input id="productQuantity" class="form-control" type="number" name="quantity" value="1" min="1" max="1000" required><button class="btn-cure" type="submit"><i class="bi bi-bag-plus"></i> Add to cart</button></form>
      @elseif (! $product->requires_prescription)
        <button class="btn-cure product-actions__wide" type="button" disabled title="{{ $cartUnavailable }}"><i class="bi bi-bag-plus"></i> Add to cart</button>
      @endif
      <a class="btn-cure product-actions__wide" href="{{ route('site.contact', ['product' => $product->name]) }}"><i class="bi bi-chat-left-text"></i> Enquire about this product</a>
      <a class="btn-cure-outline" href="tel:{{ \App\Support\Settings::tel() }}"><i class="bi bi-telephone"></i> Call the store</a>
      @if (setting('whatsapp_number'))<a class="btn-cure-outline" target="_blank" rel="noopener" href="{{ \App\Support\Settings::whatsapp('Hello, is '.$product->name.' available?') }}"><i class="bi bi-whatsapp"></i> WhatsApp</a>@endif
    </div>
    @if ($cartUnavailable && ! $product->requires_prescription)
      <div class="notice info mb-3"><i class="bi bi-info-circle"></i><div>{{ $cartUnavailable }} You can still contact the store to ask about availability.</div></div>
    @endif
    @if ($product->requires_prescription)<div class="notice mb-3"><i class="bi bi-shield-exclamation"></i><div>This medicine can only be supplied with a valid prescription. Please visit the store with your prescription. Do not send prescriptions through this website.</div></div>@endif
  </div>
</div>

<div class="product-information">
  <ul class="nav nav-pills pd-tabs mb-3" role="tablist" aria-label="Product details">
    <li class="nav-item" role="presentation"><button class="nav-link active" id="tabDesc" data-bs-toggle="pill" data-bs-target="#tDesc" type="button" role="tab" aria-controls="tDesc" aria-selected="true">Description</button></li>
    <li class="nav-item" role="presentation"><button class="nav-link" id="tabInfo" data-bs-toggle="pill" data-bs-target="#tInfo" type="button" role="tab" aria-controls="tInfo" aria-selected="false">Product information</button></li>
  </ul>
  <div class="tab-content">
    <div class="tab-pane fade show active" id="tDesc" role="tabpanel" aria-labelledby="tabDesc"><div class="prose">@if ($product->description){!! markdown_safe($product->description) !!}@else<p class="text-muted-c">No description yet. Please ask the store for details.</p>@endif</div></div>
    <div class="tab-pane fade" id="tInfo" role="tabpanel" aria-labelledby="tabInfo">
      @if ($verified)
        <dl class="product-facts">@foreach ($facts as $l => $v)@if ($v)<dt class="text-muted-c">{{ $l }}</dt><dd>{{ $v }}</dd>@endif @endforeach
          @if ($product->storage_conditions)<dt class="text-muted-c">Storage</dt><dd>{{ $product->storage_conditions }}</dd>@endif
          @if ($product->side_effects)<dt class="text-muted-c">Possible side effects</dt><dd>{!! nl2br(e($product->side_effects)) !!}</dd>@endif
          @if ($product->contraindications)<dt class="text-muted-c">Cautions</dt><dd>{!! nl2br(e($product->contraindications)) !!}</dd>@endif</dl>
        <div class="notice info"><i class="bi bi-info-circle"></i><div>General information only. It is not medical advice. Always read the pack and ask the pharmacist or your doctor how to use a medicine.</div></div>
      @else
        <div class="notice"><i class="bi bi-hourglass-split"></i><div>The medical details for this product are still being checked by the store. Please ask the pharmacist.</div></div>
      @endif
    </div>
  </div>
</div>

@if ($related->isNotEmpty())
<div class="mt-5"><h2 class="h4 mb-3">More from {{ $product->category?->name ?? 'the catalogue' }}</h2>
  <div class="product-grid product-grid--related">@foreach ($related as $p)@include('site.partials.product-card', ['p' => $p])@endforeach</div></div>
@endif
</div></section>
@push('head')
<script type="application/ld+json">{!! json_encode(array_filter(['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $product->name, 'description' => strip_tags((string) $product->short_description), 'image' => $first?->getUrl(), 'brand' => $product->brand ? ['@type' => 'Brand', 'name' => $product->brand->name] : null]), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endpush
@endsection
