<?php

namespace Modules\Storefront\Actions;

use App\Models\User;
use App\Support\ModuleAccess;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Storefront\Models\SiteProfile;
use Modules\Storefront\Support\SiteSettings;

final class SaveSiteProfile
{
    public function handle(User $actor, array $values): SiteProfile
    {
        abort_unless(app(ModuleAccess::class)->available('WebsiteAdmin') && app(ModuleAccess::class)->available('Storefront'), 404);
        abort_unless($actor->can('website.manage') || $actor->can('storefront.manage'), 403);
        $allowed = array_intersect_key($values, array_flip(SiteSettings::keys()));
        $created = [];
        try {
            foreach (['logo', 'icon'] as $key) {
                if (($allowed[$key] ?? null) instanceof UploadedFile) {
                    $allowed[$key] = $allowed[$key]->store('site-branding', 'public');
                    $created[] = $allowed[$key];
                } else {
                    unset($allowed[$key]);
                }
                if (! empty($values['remove_'.$key])) {
                    $allowed[$key] = '';
                }
            }

            return DB::transaction(function () use ($allowed) {
                SiteProfile::query()->insertOrIgnore(['id' => 1, 'settings' => '{}']);
                $profile = SiteProfile::query()->lockForUpdate()->findOrFail(1);
                $profile->update(['settings' => array_replace($profile->settings ?? [], array_map(fn ($value) => $value ?? '', $allowed))]);

                return $profile;
            });
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($created);
            throw $exception;
        }
    }
}
