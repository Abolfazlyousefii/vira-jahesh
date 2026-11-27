<?php

use App\Http\Middleware\ViraBridgeGate;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;

Route::get('/_vira/enter', function (Request $request) {
    $ticket = (string) $request->query('ticket');
    abort_unless(preg_match('/\A[a-f0-9]{64}\z/', $ticket), 403);
    $root = dirname(base_path()).'/original-shop-bridge';
    $path = $root.'/tickets/'.$ticket.'.json';
    $lease = $root.'/leases/'.$ticket.'.json';
    abort_unless(is_file($path), 403);
    $grant = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    abort_unless(time() - $grant['created_at'] <= 30 && $grant['created_at'] <= time() + 5, 403);
    abort_unless(@rename($path, $lease), 403);
    $identity = ViraBridgeGate::identity($ticket);
    abort_unless($identity, 403);
    $user = User::withoutEvents(fn () => User::firstOrCreate(['username' => 'vira-staff-'.$identity['id']], [
        'first_name' => 'مدیر', 'last_name' => 'ویرا', 'level' => $identity['owner'] ? 'creator' : 'admin',
        'password' => Hash::make(bin2hex(random_bytes(40))), 'verified_at' => now(),
    ]));
    if (! $identity['owner']) {
        $user->roles()->sync([Role::firstOrFail()->id]);
    }
    Auth::login($user);
    $request->session()->regenerate();
    $request->session()->put('vira_lease', $ticket);
    $request->session()->put('auth.password_confirmed_at', time());

    return redirect()->route('admin.settings.'.$grant['section'])->header('Referrer-Policy', 'no-referrer');
})->name('vira.bridge');
