<?php

namespace App\Providers;

use App\Core\Outlet\MenuBuilder;
use App\Core\Outlet\ModuleResolver;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class ModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ModuleResolver::class);
        $this->app->singleton(MenuBuilder::class);
    }

    public function boot(): void
    {
        $base = app_path('Modules');

        // Semua view modul terdaftar (namespace = nama folder huruf kecil)
        foreach (glob($base.'/*', GLOB_ONLYDIR) as $dir) {
            $this->loadViewsFrom($dir.'/Views', strtolower(basename($dir)));
        }

        Gate::before(function ($user, $ability) {
            return ($user instanceof User && $user->hasPermission($ability)) ? true : null;
        });
        // Spec Role Manajemen: gabungan permission untuk halaman yang dibuka beberapa role dengan hak berbeda.
        Gate::define('users.access', fn (User $u) => $u->hasPermission('users.manage') || $u->hasPermission('users.create') || $u->hasPermission('users.activate'));
        Gate::define('tariffs.access', fn (User $u) => $u->hasPermission('tariffs.manage') || $u->hasPermission('tariffs.approve'));
        Gate::define('bi.view', fn (User $u) => $u->hasPermission('reports.outlet.view'));

        $router = $this->app->make('router');
        $router->pushMiddlewareToGroup('web', \App\Http\Middleware\EnsureUserIsActive::class);
        $router->pushMiddlewareToGroup('api', \App\Http\Middleware\CheckAppVersion::class);

        $resolver = $this->app->make(ModuleResolver::class);

        // Rute selalu ada: login/logout & halaman placeholder
        Route::middleware('web')->group($base.'/Auth/routes.php');
        Route::middleware('web')->group($base.'/Placeholder/routes.php');

        foreach ($resolver->enabled() as $module) {
            $web = "$base/$module/routes.php";
            $api = "$base/$module/api.php";
            if (is_file($web)) {
                Route::middleware('web')->group($web);
            }
            if (is_file($api)) {
                Route::prefix('api')->middleware('throttle:60,1')->group($api);
            }
        }

        // Halaman publik booking hanya di cloud (modul OnlineBooking)
    }
}
