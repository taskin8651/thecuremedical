@if ($heroProducts->isNotEmpty())
  <div class="container pt-4 pb-3">
    <h1 class="h2 mb-2">{{ setting('business_name') }} – Pharmacy in Bihar Sharif</h1>
    <p class="mb-0">
      @if (setting('address')){{ setting('address') }}. @endif
      <a href="{{ route('site.contact') }}">Get directions and contact details</a>
    </p>
  </div>
  <section class="home-hero" id="heroSlider" aria-label="Featured products" @if ($heroProducts->count() > 1) aria-roledescription="carousel" @endif>
    <div class="home-hero__slides" id="heroSlides">
      @foreach ($heroProducts as $product)
        @php $photo = $product->imageUrl(); @endphp
        <article class="home-hero__panel" @if (! $loop->first) hidden @endif aria-roledescription="slide" aria-label="{{ $loop->iteration }} of {{ $loop->count }}">
          <div class="home-hero__intro">
            <p class="home-hero__eyebrow">{{ $product->category?->name ?: (setting('hero_eyebrow') ?: 'Featured products') }}</p>
            <h2 class="home-hero__heading">{{ $product->name }}</h2>
            @if ($product->brand)<p class="home-hero__brand">{{ $product->brand->name }}</p>@endif
          </div>
          <a class="home-hero__visual home-hero__visual--product" href="{{ route('site.product', $product->slug) }}" aria-label="View {{ $product->name }}">
            @if ($photo)
              <img src="{{ $photo }}" width="640" height="640" alt="" @if ($loop->first) fetchpriority="high" @else loading="lazy" @endif>
            @else
              <i class="bi bi-capsule" aria-hidden="true"></i>
            @endif
          </a>
          <div class="home-hero__details">
            <p>{{ \Illuminate\Support\Str::limit(strip_tags($product->short_description ?: setting('hero_subtitle') ?: ''), 150) }}</p>
            <div class="home-hero__actions">
              <a class="home-hero__button" href="{{ route('site.product', $product->slug) }}">View product <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
              <a class="home-hero__button home-hero__button--secondary" href="{{ route('site.products') }}">All products</a>
            </div>
          </div>
        </article>
      @endforeach
    </div>
    @if ($heroProducts->count() > 1)
      <div class="home-hero__controls" data-hero-controls hidden>
        <button class="home-hero__control" type="button" data-hero-rotation aria-label="Pause slideshow" aria-controls="heroSlides" hidden><i class="bi bi-pause-fill" aria-hidden="true"></i></button>
        <div class="home-hero__dots" role="group" aria-label="Choose featured product">
          @foreach ($heroProducts as $product)
            <button type="button" data-hero-dot aria-label="Show {{ $product->name }}" @if ($loop->first) aria-current="true" @endif></button>
          @endforeach
        </div>
        <div class="home-hero__arrows">
          <button class="home-hero__control" type="button" data-hero-step="-1" aria-label="Previous featured product" aria-controls="heroSlides"><i class="bi bi-chevron-left" aria-hidden="true"></i></button>
          <button class="home-hero__control" type="button" data-hero-step="1" aria-label="Next featured product" aria-controls="heroSlides"><i class="bi bi-chevron-right" aria-hidden="true"></i></button>
        </div>
        <span class="visually-hidden" role="status" data-hero-status></span>
      </div>
    @endif
  </section>
@else
  @php
    $tel = \App\Support\Settings::tel();
    $heroImage = setting_url('hero_image');
    $primaryUrl = setting('hero_btn1_url') ?: 'tel:'.$tel;
    $secondaryUrl = setting('hero_btn2_url') ?: \App\Support\Settings::whatsapp('Hello, I would like to make an enquiry.');
    $firstHour = trim(strtok((string) setting('opening_hours'), "\n"));
    $area = \Illuminate\Support\Str::before(\Illuminate\Support\Str::after((string) setting('address'), ', '), ', Bihar') ?: setting('address');
  @endphp
  <section class="home-hero" aria-labelledby="heroTitle">
    <div class="home-hero__panel">
      <div class="home-hero__intro">
        @if (setting('hero_eyebrow'))<p class="home-hero__eyebrow">{{ setting('hero_eyebrow') }}</p>@endif
        <h1 id="heroTitle" class="home-hero__heading">{{ setting('hero_title') }} @if (setting('hero_highlight'))<span>{{ setting('hero_highlight') }}</span>@endif</h1>
      </div>
      <div class="home-hero__visual home-hero__visual--photo">
        <img src="{{ $heroImage ?: asset('assets/images/pharmacy-hero.webp') }}" alt="{{ $heroImage ? setting('business_name') : '' }}" width="1040" height="1040" fetchpriority="high">
      </div>
      <div class="home-hero__details">
        @if (setting('hero_subtitle'))<p>{{ setting('hero_subtitle') }}</p>@endif
        <div class="home-hero__actions">
          @if (setting('hero_btn1_label'))<a class="home-hero__button" href="{{ $primaryUrl }}"><i class="bi bi-telephone" aria-hidden="true"></i> {{ setting('hero_btn1_label') }}</a>@endif
          @if (setting('hero_btn2_label'))<a class="home-hero__button home-hero__button--secondary" href="{{ $secondaryUrl }}" @if (str_starts_with($secondaryUrl, 'http')) target="_blank" rel="noopener" @endif><i class="bi bi-whatsapp" aria-hidden="true"></i> {{ setting('hero_btn2_label') }}</a>@endif
        </div>
        <ul class="home-hero__facts">
          @if (setting('google_rating'))<li><i class="bi bi-star-fill" aria-hidden="true"></i><span>{{ setting('google_rating') }} on Google ({{ setting('google_reviews') }} reviews)</span></li>@endif
          @if ($firstHour)<li><i class="bi bi-clock" aria-hidden="true"></i><span>{{ $firstHour }}</span></li>@endif
          @if ($area)<li><i class="bi bi-geo-alt" aria-hidden="true"></i><span>{{ $area }}</span></li>@endif
        </ul>
      </div>
    </div>
  </section>
@endif
