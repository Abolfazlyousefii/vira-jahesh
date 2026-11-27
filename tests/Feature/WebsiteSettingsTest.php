<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Storefront\Models\SiteProfile;
use Tests\TestCase;

class WebsiteSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_original_settings_sections_preserve_each_other_and_reject_executable_links(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner)->put('/site-admin/settings', ['title' => 'فروشگاه من', 'phone' => '02112345678'])->assertRedirect();
        $this->put('/site-admin/settings', ['section' => 'socials', 'instagram' => 'https://www.instagram.com/example', 'info_scripts' => '<script>alert(1)</script>'])->assertRedirect();
        $this->assertSame('فروشگاه من', SiteProfile::values()['title']);
        $this->assertSame('https://www.instagram.com/example', SiteProfile::values()['instagram']);
        $this->assertArrayNotHasKey('info_scripts', SiteProfile::find(1)->settings);
        $this->get('/')->assertOk()->assertSee('https://www.instagram.com/example');
        $this->put('/site-admin/settings', ['section' => 'socials', 'instagram' => 'javascript:alert(1)'])->assertSessionHasErrors('instagram');
        $this->put('/site-admin/settings', ['section' => 'gateways', 'is_active' => '1'])->assertSessionHasErrors('section');
    }

    public function test_brand_upload_uses_validated_same_origin_media_and_blocks_svg(): void
    {
        Storage::fake('public');
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner)->put('/site-admin/settings', [
            'section' => 'branding', 'logo' => UploadedFile::fake()->image('brand.png'),
        ])->assertRedirect();
        $path = SiteProfile::values()['logo'];
        Storage::disk('public')->assertExists($path);
        $this->assertStringStartsWith('/storage/', SiteProfile::mediaUrl('logo'));
        $this->put('/site-admin/settings', ['section' => 'branding', 'icon' => UploadedFile::fake()->create('bad.svg', 1, 'image/svg+xml')])->assertSessionHasErrors('icon');
        $this->assertSame($path, SiteProfile::values()['logo']);
    }

    public function test_indexing_settings_apply_to_public_responses_independently(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->get('/')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->actingAs($owner)->put('/site-admin/settings', ['section' => 'seo', 'keywords' => 'فروشگاه', 'allow_indexing_main_page' => 'on', 'allow_indexing_product_page' => 'off'])->assertRedirect();
        $this->get('/')->assertHeader('X-Robots-Tag', 'index, follow');
        $this->get('/shop')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_storefront_is_the_main_site_and_vira_marketing_is_preserved(): void
    {
        config(['vira.shop_preview.stage_path' => storage_path('framework/testing/missing-shop')]);
        $this->get('/')->assertOk()->assertSee('فروشگاه')->assertDontSee('مراحل راه‌اندازی');
        $this->get('/vira')->assertOk()->assertSee('مراحل راه‌اندازی');
        $this->get('/site-admin/settings')->assertRedirect('/login');
    }

    public function test_manager_saves_only_website_settings_and_public_title_changes(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner)->put('/site-admin/settings', [
            'title' => 'فروشگاه آزمایشی', 'description' => 'معرفی فروشگاه',
            'phone' => '02112345678', 'email' => 'store@example.test',
            'address' => 'نشانی آزمایشی', 'footer' => 'حقوق فروشگاه محفوظ است',
            'panel_access' => true,
        ])->assertRedirect('/site-admin/settings');
        $this->assertSame('فروشگاه آزمایشی', SiteProfile::findOrFail(1)->settings['title']);
        $this->assertArrayNotHasKey('panel_access', SiteProfile::findOrFail(1)->settings);
        $this->get('/')->assertOk()->assertSee('فروشگاه آزمایشی')->assertSee('02112345678')->assertSee('حقوق فروشگاه محفوظ است');
    }

    public function test_view_only_staff_and_disabled_storefront_cannot_mutate_settings(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $user->assignRole('website_operator');
        $this->actingAs($user)->put('/site-admin/settings', ['title' => 'ممنوع'])->assertForbidden();
        $this->assertDatabaseCount('storefront_site_profiles', 0);
        $user->givePermissionTo('website.manage');
        config(['vira.modules.Storefront.enabled' => false]);
        $this->put('/site-admin/settings', ['title' => 'ممنوع'])->assertNotFound();
        $this->get('/')->assertNotFound();
    }

    public function test_invalid_settings_return_persian_errors_without_writing(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $user->assignRole('owner');
        $this->actingAs($user)->from('/site-admin/settings')->put('/site-admin/settings', [
            'title' => '', 'email' => 'invalid',
        ])->assertSessionHasErrors(['title', 'email']);
        $this->assertDatabaseCount('storefront_site_profiles', 0);
    }
}
