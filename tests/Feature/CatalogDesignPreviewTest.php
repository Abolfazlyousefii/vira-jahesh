<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Catalog\Models\Product;
use Tests\TestCase;

class CatalogDesignPreviewTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/panel/catalog/preview';

    public function test_preview_is_read_only_and_does_not_render_live_product_data(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        Product::create(['name' => 'محصول واقعی خارج از دمو', 'sku' => '009998121']);
        $this->get(self::URL)->assertOk()->assertSee('دموی تعاملی')->assertSee('افزودن کالا')
            ->assertDontSee('محصول واقعی خارج از دمو');
        $this->post(self::URL)->assertStatus(405);
        $this->assertSame(1, Product::count());
        $this->get('/panel/catalog')->assertOk()->assertDontSee('viraCatalogPreview');
    }

    public function test_preview_is_private_and_respects_module_and_management_grants(): void
    {
        $this->seed();
        $this->get(self::URL)->assertRedirect('/login');
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['panel.access', 'catalog.view']);
        $this->actingAs($viewer)->get(self::URL)->assertForbidden();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        config(['vira.modules.Catalog.enabled' => false]);
        $this->get(self::URL)->assertNotFound();
    }
}
