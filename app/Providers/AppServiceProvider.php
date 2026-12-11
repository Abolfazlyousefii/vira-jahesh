<?php

namespace App\Providers;

use App\Http\Responses\WorkspaceLoginResponse;
use App\Models\User;
use App\Support\ProductionSecurityProfile;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Modules\Core\Observers\UserSecurityObserver;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        app(ProductionSecurityProfile::class)->apply();
        $this->app->singleton(LoginResponseContract::class, WorkspaceLoginResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }
        User::observe(UserSecurityObserver::class);
    }
}
