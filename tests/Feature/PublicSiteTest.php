<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Enquiry;
use App\Support\Settings;
use Database\Seeders\SiteContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\Helpers;
use Tests\TestCase;

class PublicSiteTest extends TestCase
{
    use RefreshDatabase, Helpers;

    public function test_public_pages_render_from_the_database(): void
    {
        $this->seed(SiteContentSeeder::class);
        foreach (['/', '/about', '/services', '/gallery', '/contact', '/faq', '/categories', '/products', '/blog', '/privacy', '/terms', '/refund'] as $uri) {
            $this->get($uri)->assertOk();
        }
        $this->get('/')->assertSee('Everything for everyday care')->assertSee('077804 04602')
            ->assertSeeInOrder(['class="home-hero"', 'id="products"', 'id="categories"', 'id="brands"', 'id="testimonials"'], false);
    }

    public function test_homepage_sections_can_be_hidden_from_settings(): void
    {
        $this->seed(SiteContentSeeder::class);
        $this->get('/')->assertSee('id="categories"', false);
        Settings::set('show_categories', '0');
        Settings::flush();
        $this->get('/')->assertDontSee('id="categories"', false);
    }

    public function test_homepage_notice_defaults_to_install_and_supports_custom_content(): void
    {
        $this->get('/')->assertOk()->assertSee('Install our app')->assertSee('data-install-notice="1"', false);
        $this->get('/products')->assertOk()->assertDontSee('id="storefront-notice"', false);

        Storage::fake('public');
        $this->actingAs($this->staff('Manager'));
        $editUrl = route('admin.content.homepage', ['tab' => 'notice']);
        $this->get($editUrl)->assertOk()->assertSee('Notice description')->assertSee('Notice image');
        $data = [
            'tab' => 'notice', 'notice_enabled' => '1', 'notice_install_app' => '0',
            'notice_title' => 'Store update', 'notice_description' => 'See our opening hours.',
            'notice_link' => 'https://example.com/hours', 'notice_link_label' => 'View hours',
        ];
        $this->from($editUrl)->put(route('admin.content.homepage.update'), array_replace($data, ['notice_link' => 'javascript:alert(1)']))
            ->assertSessionHasErrors('notice_link');
        $this->put(route('admin.content.homepage.update'), $data + ['notice_image' => UploadedFile::fake()->image('notice.jpg')])
            ->assertRedirect($editUrl)->assertSessionHasNoErrors();
        Storage::disk('public')->assertExists(setting('notice_image'));
        $this->get('/')->assertOk()->assertSee('Store update')->assertSee('See our opening hours.')
            ->assertSee('href="https://example.com/hours"', false)->assertSee('View hours')->assertSee(setting_url('notice_image'))
            ->assertSee('data-install-notice="0"', false)->assertDontSee('data-notice-install>', false);

        $this->put(route('admin.content.homepage.update'), array_replace($data, ['notice_enabled' => '0']))->assertRedirect($editUrl);
        $this->get('/')->assertOk()->assertDontSee('id="storefront-notice"', false);
    }

    public function test_catalogue_prices_stay_hidden_and_medical_details_require_verification(): void
    {
        $p = $this->product(['name' => 'Sample Tablet', 'slug' => 'sample-tablet', 'mrp' => 55, 'composition' => 'SECRET-COMPOSITION', 'is_verified' => false]);
        $this->get('/products/sample-tablet')->assertOk()->assertDontSee('55.00')->assertDontSee('SECRET-COMPOSITION')->assertSee('still being checked');

        Settings::set('show_prices', '1');
        Settings::flush();
        $this->get('/products/sample-tablet')->assertDontSee('55.00');

        $p->forceFill(['is_verified' => true])->save();
        $this->get('/products/sample-tablet')->assertSee('SECRET-COMPOSITION')->assertDontSee('55.00');
    }

    public function test_inactive_products_are_not_public(): void
    {
        $this->product(['name' => 'Hidden One', 'slug' => 'hidden-one', 'is_active' => false]);
        $this->get('/products/hidden-one')->assertNotFound();
        $this->get('/products')->assertDontSee('Hidden One');
    }

    public function test_live_search_suggests_only_public_matches_and_treats_wildcards_as_text(): void
    {
        $category = Category::create(['name' => 'First Aid']);
        $this->product(['name' => 'Safe%_Care', 'slug' => 'safe-care', 'category_id' => $category->id]);
        $this->product(['name' => 'Inactive Bandage', 'category_id' => $category->id, 'is_active' => false]);
        $this->product(['name' => 'Pending Tablet', 'generic_name' => 'First Aid', 'is_verified' => false]);

        $this->getJson(route('site.products.suggestions', ['q' => 'First Aid']))
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.name', 'Safe%_Care')
            ->assertJsonPath('0.category', 'First Aid')->assertJsonPath('0.url', route('site.product', 'safe-care'));
        $this->getJson(route('site.products.suggestions', ['q' => '%_']))
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.name', 'Safe%_Care');
    }

    public function test_live_catalogue_filters_combine_search_category_and_sort(): void
    {
        $category = Category::create(['name' => 'First Aid']);
        $this->product(['name' => 'Bandage A', 'category_id' => $category->id]);
        $this->product(['name' => 'Bandage B', 'category_id' => $category->id]);
        $this->product(['name' => 'Bandage C']);

        $response = $this->getJson(route('site.products', [
            'q' => 'Bandage', 'category' => $category->slug, 'sort' => 'new',
        ]))->assertOk()->assertJsonPath('heading', 'First Aid');

        $html = $response->json('html');
        $this->assertStringContainsString('2 products', $html);
        $this->assertStringNotContainsString('Bandage C', $html);
        $this->assertLessThan(strpos($html, 'Bandage A'), strpos($html, 'Bandage B'));
    }

    public function test_enquiry_is_saved_and_honeypot_blocks_bots(): void
    {
        $this->post('/enquiry', ['type' => 'availability', 'name' => 'Asha', 'phone' => '9876543210', 'message' => 'Do you have this item in stock?'])->assertSessionHas('enquiry_success');
        $this->assertDatabaseHas('enquiries', ['name' => 'Asha', 'status' => 'new', 'source' => 'website']);

        $this->post('/enquiry', ['type' => 'general', 'name' => 'Bot', 'phone' => '9876543210', 'message' => 'Buy cheap stuff now', 'company_website' => 'http://spam.test']);
        $this->assertSame(1, Enquiry::query()->count());
    }

    public function test_enquiry_validates_input(): void
    {
        $this->post('/enquiry', ['type' => 'general', 'name' => '', 'phone' => 'abc', 'message' => 'short'])->assertSessionHasErrors(['name', 'phone', 'message']);
    }

    public function test_enquiry_message_html_is_stripped(): void
    {
        $this->post('/enquiry', ['type' => 'general', 'name' => 'Asha', 'phone' => '9876543210', 'message' => '<script>alert(1)</script>Hello there friend']);
        $this->assertStringNotContainsString('<script>', Enquiry::query()->firstOrFail()->message);
    }

    public function test_cart_and_account_screens_say_they_are_unavailable(): void
    {
        foreach (['/cart', '/checkout', '/account/login', '/account/orders', '/wishlist', '/compare'] as $uri) {
            $this->get($uri)->assertOk()->assertSee('not available');
        }
    }

    public function test_sitemap_and_robots_follow_settings(): void
    {
        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /admin')->assertSee('Sitemap:');
        $this->get('/sitemap.xml')->assertOk()->assertSee('<urlset', false);
        Settings::set('robots_index', '0');
        Settings::flush();
        $this->get('/robots.txt')->assertSee('Disallow: /');
        $this->get('/sitemap.xml')->assertNotFound();
    }
}
