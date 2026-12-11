<?php

namespace Modules\WebsiteAdmin\Http\Controllers;

use App\Models\User;
use App\Support\ModuleAccess;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Modules\Core\Support\CredentialStamp;

final class OriginalShopController extends Controller
{
    private function bridgePath(string $suffix): string
    {
        return config('vira.original_shop.bridge_path', storage_path('app/private/original-shop-bridge')).'/'.$suffix;
    }

    public function enter(Request $request)
    {
        abort_if(app()->environment('production'), 404);
        abort_unless(config('vira.original_shop.enabled'), 404);
        abort_unless($request->user()?->is_active, 403);
        abort_unless($request->user()->can('website.manage') || $request->user()->can('storefront.manage'), 403);
        $section = $request->query('section', 'information');
        $section = ['general' => 'information', 'branding' => 'information', 'seo' => 'others'][$section] ?? $section;
        abort_unless(in_array($section, ['information', 'socials', 'sms', 'gateways', 'others'], true), 404);
        $directory = $this->bridgePath('tickets');
        File::ensureDirectoryExists($directory, 0700);
        $ticket = bin2hex(random_bytes(32));
        file_put_contents($directory.'/'.$ticket.'.json', json_encode([
            'user_id' => $request->user()->id, 'session_id' => $request->session()->getId(),
            'created_at' => time(), 'section' => $section,
            'credential_stamp' => CredentialStamp::for($request->user()),
        ], JSON_THROW_ON_ERROR), LOCK_EX);

        return redirect()->away('http://127.0.0.1:8029/_vira/enter?ticket='.$ticket)->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function verify(Request $request)
    {
        abort_unless(config('vira.original_shop.enabled'), 404);
        $secretPath = $this->bridgePath('secret');
        abort_unless(is_file($secretPath) && hash_equals(trim(file_get_contents($secretPath)), (string) $request->header('X-Vira-Bridge')), 403);
        $lease = (string) $request->header('X-Vira-Lease');
        abort_unless(preg_match('/\A[a-f0-9]{64}\z/', $lease), 403);
        $path = $this->bridgePath('leases/'.$lease.'.json');
        abort_unless(is_file($path), 403);
        $grant = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        abort_unless(time() - $grant['created_at'] <= (int) config('session.lifetime', 120) * 60, 403);
        abort_unless(config('session.driver') === 'database', 503);
        $session = DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
            ->where('id', $grant['session_id'])->where('user_id', $grant['user_id'])
            ->where('last_activity', '>=', time() - (int) config('session.lifetime', 120) * 60)->exists();
        $actor = User::find($grant['user_id']);
        abort_unless($session && $actor?->is_active
            && hash_equals(CredentialStamp::for($actor), (string) ($grant['credential_stamp'] ?? ''))
            && app(ModuleAccess::class)->available('WebsiteAdmin') && app(ModuleAccess::class)->available('Storefront')
            && ($actor->can('website.manage') || $actor->can('storefront.manage'))
            && ($actor->can('website.access') || $actor->can('storefront.manage')), 403);

        return response()->json(['id' => $actor->id, 'owner' => $actor->hasRole('owner'), 'erp' => $actor->can('panel.access') && app(ModuleAccess::class)->available('Core')])->header('Cache-Control', 'no-store');
    }
}
