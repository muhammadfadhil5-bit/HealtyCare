<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\View;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Catat mode server saat login; sesi dikeluarkan kalau mode diganti (EnsureAccountMatchesMode).
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, function () {
            if (app()->bound('session') && request()->hasSession()) {
                request()->session()->put('login_mode', config('erp.mode'));
            }
        });
        // Tanggal di layar, pesan, dan tiket memakai bahasa Indonesia (mis. "Sabtu, 05 Desember 2026").
        \Illuminate\Support\Carbon::setLocale('id');

        View::composer('layouts.app', function ($view) {
            $view->with('connectionStatus', app(\App\Core\Sync\ConnectionStatus::class)->forSidebar());
        });
    }
}
