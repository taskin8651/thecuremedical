<p class="text-muted-c mb-3" data-product-count>{{ number_format($products->total()) }} {{ \Illuminate\Support\Str::plural('product', $products->total()) }}</p>
@if ($products->isNotEmpty())
  <div class="product-grid">
    @foreach ($products as $p)@include('site.partials.product-card', ['p' => $p])@endforeach
  </div>
@else
    <div class="form-card text-center">
      <i class="bi bi-search fs-1 text-muted-c" aria-hidden="true"></i>
      <h2 class="h5 mt-2">No products found</h2>
      <p class="text-muted-c">Try another search, or ask the store about the product you need.</p>
      <a class="btn-cure" href="{{ route('site.contact') }}">Send an enquiry</a>
    </div>
@endif
@if ($products->hasPages())
  <div class="mt-4" data-catalogue-pagination>{{ $products->onEachSide(1)->links() }}</div>
@endif
