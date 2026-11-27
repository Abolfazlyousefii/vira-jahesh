<?php

namespace App\Http\Controllers;

use App\Actions\Fortify\UpdateUserPassword;
use App\Support\WorkspaceDestinationResolver;
use Illuminate\Http\Request;

class OwnProfileController extends Controller
{
    private function authorizeManagement(Request $request): void
    {
        $destinations = app(WorkspaceDestinationResolver::class)->for($request->user());
        abort_unless($destinations['erp'] || $destinations['website'], 403);
    }

    public function show(Request $request)
    {
        $this->authorizeManagement($request);

        return response()->view('account.profile', ['user' => $request->user()])->header('Cache-Control', 'no-store');
    }

    public function name(Request $request)
    {
        $this->authorizeManagement($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:120']], [], ['name' => 'نام نمایشی']);
        $request->user()->forceFill(['name' => $data['name']])->save();

        return redirect()->route('account.profile')->with('account_status', 'نام شما به‌روز شد.');
    }

    public function password(Request $request, UpdateUserPassword $action)
    {
        $this->authorizeManagement($request);
        $action->update($request->user(), $request->only('current_password', 'password', 'password_confirmation'));

        return redirect()->route('account.profile')->with('account_status', 'رمز ورود شما تغییر کرد.');
    }
}
