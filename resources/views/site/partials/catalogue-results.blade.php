<p class="text-muted-c mb-3" data-product-count>{{ number_format($products->total()) }} {{ \Illuminate\Support\Str::plural('product', $products->total()) }}</p>
<div class="row g-3 g-lg-4">
  @forelse ($products as $p)
    <div class="col-6 col-xl-4">@include('site.partials.product-card', ['p' => $p])</div>
  @empty
    <div class="col-12"><div class="form-card text-center">
      <i class="bi bi-search fs-1 text-muted-c" aria-hidden="true"></i>
      <h2 class="h5 mt-2">No products found</h2>
      <p class="text-muted-c">Try another search, or ask the store about the product you need.</p>
      <a class="btn-cure" href="{{ route('site.contact') }}">Send an enquiry</a>
    </div></div>
  @endforelse
</div>
@if ($products->hasPages())
  <div class="mt-4" data-catalogue-pagination>{{ $products->links() }}</div>
@endif
