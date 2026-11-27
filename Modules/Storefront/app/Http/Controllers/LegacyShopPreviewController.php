<?php

namespace Modules\Storefront\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Catalog\Actions\ProductDirectory;
use Modules\Storefront\Support\LegacyShopPreviewWidget;
use Modules\Storefront\Support\LegacyShopTheme;

final class LegacyShopPreviewController extends Controller
{
    public function home(LegacyShopTheme $theme, ProductDirectory $directory)
    {
        if (! $theme->ready()) {
            return view('storefront::shop', ['product' => null, 'search' => '', 'products' => $directory->search('', true)->paginate(12)]);
        }

        return $this->renderHome($directory);
    }

    private function renderHome(ProductDirectory $directory)
    {
        return view('front::index', [
            ...$this->layoutData(),
            'widgets' => collect([
                new LegacyShopPreviewWidget('main-slider'),
                new LegacyShopPreviewWidget('products-default-block'),
                new LegacyShopPreviewWidget('middle-banners'),
                new LegacyShopPreviewWidget('sevices-sliders'),
            ]),
            'previewProducts' => $directory->search('', true)->limit(12)->get(),
        ]);
    }

    public function index(LegacyShopTheme $theme, ProductDirectory $directory)
    {
        $theme->ensureAvailable();

        return $this->renderHome($directory);
    }

    public function products(Request $request, LegacyShopTheme $theme, ProductDirectory $directory)
    {
        if (request()->routeIs('storefront.preview.*')) {
            $theme->ensureAvailable();
        }
        $search = $request->validate(['q' => 'nullable|string|max:160'])['q'] ?? '';

        return view($theme->ready() ? 'front::catalog.index' : 'storefront::shop', [
            'product' => null,
            ...$this->layoutData(),
            'products' => $directory->search($search, true)->paginate(12)->withQueryString(),
            'search' => $search,
        ]);
    }

    public function product(int $id, LegacyShopTheme $theme, ProductDirectory $directory)
    {
        if (request()->routeIs('storefront.preview.*')) {
            $theme->ensureAvailable();
        }
        $product = $directory->search('', true)->findOrFail($id);

        return view($theme->ready() ? 'front::catalog.show' : 'storefront::shop', [
            ...$this->layoutData($product->name),
            'product' => $product,
            'siblings' => $directory->publicSiblings($product),
        ]);
    }

    private function layoutData(?string $pageTitle = null): array
    {
        return [
            'current_local' => ['direction' => 'rtl'],
            'title' => $pageTitle ?? 'فروشگاه',
            'menus' => collect(),
            'cart' => null,
            'footer_links' => [],
            'links' => collect(),
        ];
    }
}
