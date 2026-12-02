<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Public catalogue. Medical details only appear after verification.
 */
class CatalogueController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:160'],
            'sort' => ['nullable', 'in:name,new,popular'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $search = trim($filters['q'] ?? '');
        $sort = $filters['sort'] ?? 'name';
        $query = $this->matchingProducts($search)->with(['category', 'brand', 'media']);
        $category = null;
        if (isset($filters['category'])) {
            $category = Category::query()->active()->where('slug', $filters['category'])->first();
            if ($category) {
                $ids = $category->children()->pluck('id')->push($category->id);
                $query->where(fn ($w) => $w->whereIn('category_id', $ids)->orWhereIn('subcategory_id', $ids));
            }
        }
        match ($sort) {
            'new' => $query->latest('id'),
            'popular' => $query->orderByDesc('views')->orderBy('name'),
            default => $query->orderBy('name'),
        };

        $products = $query->orderBy('id')->paginate(100)->withQueryString();
        if ($request->expectsJson()) {
            return response()->json([
                'html' => view('site.partials.catalogue-results', ['products' => $products])->render(),
                'heading' => $category?->name ?? 'Products',
            ])->header('Cache-Control', 'private, no-store');
        }

        return view('site.products', [
            'products' => $products,
            'categories' => Category::query()->active()->topLevel()->withCount(['products' => fn ($p) => $p->where('is_active', true)])->orderBy('sort_order')->get(),
            'current' => $category,
            'q' => $search,
            'sort' => $sort,
        ]);
    }

    public function suggestions(Request $request)
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);
        $search = $data['q'];
        $products = $this->matchingProducts($search)->with(['category', 'brand', 'media'])
            ->orderByRaw("CASE WHEN name LIKE ? ESCAPE '!' THEN 0 ELSE 1 END", [$this->escapeSearch($search).'%'])
            ->orderBy('name')->orderBy('id')->limit(8)->get();

        return response()->json($products->map(fn (Product $product) => [
            'name' => $product->name,
            'category' => $product->category?->name ?? $product->brand?->name,
            'image' => $product->imageUrl(),
            'url' => route('site.product', $product->slug),
        ]));
    }

    private function matchingProducts(string $search): Builder
    {
        $query = Product::query()->active();
        if ($search === '') {
            return $query;
        }

        $like = '%'.$this->escapeSearch($search).'%';

        return $query->where(fn (Builder $matches) => $matches
            ->whereRaw("name LIKE ? ESCAPE '!'", [$like])
            ->orWhere(fn (Builder $verified) => $verified->where('is_verified', true)
                ->whereRaw("generic_name LIKE ? ESCAPE '!'", [$like]))
            ->orWhereHas('brand', fn (Builder $brand) => $brand->whereRaw("name LIKE ? ESCAPE '!'", [$like]))
            ->orWhereHas('category', fn (Builder $category) => $category->whereRaw("name LIKE ? ESCAPE '!'", [$like]))
            ->orWhereHas('subcategory', fn (Builder $category) => $category->whereRaw("name LIKE ? ESCAPE '!'", [$like])));
    }

    private function escapeSearch(string $search): string
    {
        return strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']);
    }

    public function show(Request $request, string $slug)
    {
        $product = Product::query()->active()->with(['category', 'brand', 'media'])->where('slug', $slug)->firstOrFail();

        $key = 'viewed_product_'.$product->id;
        if (! $request->session()->has($key)) {
            DB::table('products')->where('id', $product->id)->increment('views');
            $request->session()->put($key, true);
        }

        $related = Product::query()->active()->with(['category', 'media'])->where('id', '!=', $product->id)
            ->when($product->category_id, fn ($q) => $q->where('category_id', $product->category_id))->inRandomOrder()->limit(4)->get();

        return view('site.product', ['product' => $product, 'related' => $related]);
    }
}
