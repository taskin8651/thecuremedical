@extends('site.layout')
@php
  $pageNumber = $products->currentPage();
  $catalogueParams = array_filter(['category' => $current?->slug, 'page' => $pageNumber > 1 ? $pageNumber : null], static fn ($value) => $value !== null);
  $catalogueTitle = $current?->name ?? 'Pharmacy Products';
@endphp
@section('canonical', new \Illuminate\Support\HtmlString(route('site.products', $catalogueParams)))
@if ($q !== '' || $sort !== 'name' || $pageNumber > $products->lastPage())
  @section('noindex', '1')
@endif
@section('title', $catalogueTitle.($pageNumber > 1 ? ' – Page '.$pageNumber : ''))
@section('description', \Illuminate\Support\Str::limit(strip_tags((string) $current?->description), 155) ?: 'Browse '.($current?->name ?? 'the pharmacy catalogue').' at '.setting('business_name').'. Call the store to confirm availability.')
@section('content')
<div data-catalogue-heading>
  @include('site.partials.hero', ['crumbs' => ['Products' => null], 'heading' => $current ? $current->name : 'Products', 'lead' => 'Please confirm availability with the store before you visit.'])
</div>
<section class="section-sm" data-catalogue><div class="container">
  <form method="GET" action="{{ route('site.products') }}" role="search" id="catalogue-filters" class="catalogue-search mb-4">
    <label class="visually-hidden" for="pq">Search the catalogue</label>
    <div class="catalogue-search__fields">
      <input id="pq" type="search" name="q" value="{{ $q }}" class="form-control" maxlength="100" placeholder="Search by product, brand, or category" autocomplete="off" aria-controls="catalogue-results">
      <button class="btn-cure btn-sm-c" type="submit" aria-label="Search catalogue"><i class="bi bi-search" aria-hidden="true"></i></button>
    </div>
  </form>
  <div class="catalogue-layout">
  <aside><div class="filter-card">
    <fieldset>
      <legend class="h6">Categories</legend>
      <ul class="filter-list">
        <li>
          <input class="visually-hidden" type="radio" name="category" id="category-all" value="" form="catalogue-filters" @checked(! $current)>
          <label for="category-all">All products</label>
        </li>
        @if ($current && $current->parent_id)
          <li>
            <input class="visually-hidden" type="radio" name="category" id="category-current" value="{{ $current->slug }}" form="catalogue-filters" checked>
            <label for="category-current">{{ $current->name }}</label>
          </li>
        @endif
        @foreach ($categories as $category)
          <li>
            <input class="visually-hidden" type="radio" name="category" id="category-{{ $category->id }}" value="{{ $category->slug }}" form="catalogue-filters" @checked($current?->id === $category->id)>
            <label for="category-{{ $category->id }}">{{ $category->name }} <small>({{ $category->products_count }})</small></label>
          </li>
        @endforeach
      </ul>
    </fieldset>
  </div></aside>
  <div class="catalogue-content">
    <div class="catalogue-sort">
      <label for="sort" class="small text-muted-c">Sort</label>
      <select id="sort" name="sort" form="catalogue-filters" class="form-select form-select-sm">
        <option value="name" @selected($sort === 'name')>Name</option>
        <option value="new" @selected($sort === 'new')>Newest</option>
        <option value="popular" @selected($sort === 'popular')>Most viewed</option>
      </select>
      <noscript><button type="submit" form="catalogue-filters" class="btn-cure btn-sm-c">Apply filters</button></noscript>
    </div>
    <p class="small text-muted-c mb-2" data-catalogue-status role="status" hidden></p>
    <div id="catalogue-results" tabindex="-1">
      @include('site.partials.catalogue-results')
    </div>
  </div>
</div></div></section>
@endsection
