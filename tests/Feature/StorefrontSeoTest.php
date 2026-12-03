<?php

namespace Tests\Feature;

use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\Helpers;
use Tests\TestCase;

class StorefrontSeoTest extends TestCase
{
    use RefreshDatabase, Helpers;

    public function test_robots_route_advertises_the_sitemap_without_a_static_override(): void
    {
        $this->assertFileDoesNotExist(public_path('robots.txt'));
        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: '.route('site.sitemap'), false);
        $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>'.route('site.home').'</loc>', false);
    }

    public function test_home_and_contact_identify_the_same_local_pharmacy(): void
    {
        foreach (['/', '/contact'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            $this->assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $match));
            $pharmacy = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);

            $this->assertSame('Pharmacy', $pharmacy['@type']);
            $this->assertSame(route('site.home').'#pharmacy', $pharmacy['@id']);
            $this->assertSame('Bihar Sharif', $pharmacy['address']['addressLocality']);
            $this->assertSame('803118', $pharmacy['address']['postalCode']);
        }
    }

    public function test_catalogue_category_and_pagination_have_distinct_canonicals(): void
    {
        $category = Category::query()->create(['name' => 'First Aid', 'slug' => 'first-aid', 'is_active' => true]);
        for ($count = 0; $count < 101; $count++) {
            $this->product(['category_id' => $category->id]);
        }

        $url = route('site.products', ['category' => $category->slug, 'page' => 2]);
        $this->get($url)
            ->assertOk()
            ->assertSee('<link rel="canonical" href="'.e($url).'">', false)
            ->assertDontSee('content="noindex,follow"', false);

        $this->get(route('site.products', ['q' => 'unmatched-search-term']))
            ->assertOk()
            ->assertSee('content="noindex,follow"', false);
    }
}
