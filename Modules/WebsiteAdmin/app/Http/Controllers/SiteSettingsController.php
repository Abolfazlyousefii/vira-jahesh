<?php

namespace Modules\WebsiteAdmin\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Storefront\Actions\SaveSiteProfile;
use Modules\Storefront\Models\SiteProfile;
use Modules\Storefront\Support\SiteSettings;

final class SiteSettingsController extends Controller
{
    private function authorizeManagement(Request $request): void
    {
        abort_unless($request->user()->can('website.manage') || $request->user()->can('storefront.manage'), 403);
    }

    public function edit(Request $request)
    {
        $this->authorizeManagement($request);
        if (config('vira.original_shop.enabled')) {
            return app(OriginalShopController::class)->enter($request);
        }

        $section = $request->query('section', 'general');
        abort_unless(array_key_exists($section, SiteSettings::sections()) || in_array($section, ['sms', 'gateways', 'others'], true), 404);

        return view('websiteadmin::settings', ['settings' => SiteProfile::values(), 'sections' => SiteSettings::sections(), 'section' => $section]);
    }

    public function update(Request $request)
    {
        $this->authorizeManagement($request);
        abort_if(config('vira.original_shop.enabled'), 409, 'تنظیمات را از پنل اصلی فروشگاه ذخیره کنید.');
        $request->validate(['section' => ['sometimes', 'in:'.implode(',', array_keys(SiteSettings::sections()))]], [], ['section' => 'بخش تنظیمات']);
        $section = $request->input('section', 'general');
        $rules = $labels = [];
        foreach (SiteSettings::sections()[$section]['fields'] as $key => [$label, $type, $max]) {
            $labels[$key] = $label;
            $rules[$key] = match ($type) {
                'file' => ['nullable', 'image', 'mimes:jpeg,png,webp,gif', 'max:5120'],
                'url' => ['nullable', 'url:http,https', 'max:500'],
                'indexing' => ['sometimes', 'in:on,off'],
                default => [$key === 'title' ? 'required' : 'nullable', $type === 'email' ? 'email' : 'string', 'max:'.$max],
            };
        }
        if ($section === 'branding') {
            foreach (['logo', 'icon'] as $key) {
                $rules['remove_'.$key] = ['sometimes', 'boolean'];
                $labels['remove_'.$key] = 'حذف '.$labels[$key];
            }
        }
        $values = $request->validate($rules, [], $labels);
        app(SaveSiteProfile::class)->handle($request->user(), $values);

        return redirect()->route('website.settings', $section === 'general' ? [] : ['section' => $section])->with('notice', 'تنظیمات ذخیره و در فروشگاه اعمال شد.');
    }
}
