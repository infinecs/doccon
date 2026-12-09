<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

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
        // Listeners in app/Listeners are discovered automatically. Registering them here
        // as well would run them twice.

        $this->serveLivewireFromSubfolder();
    }

    /**
     * Livewire calls /livewire/... at the top of the domain. When the site lives in a
     * subfolder (APP_URL=https://example.com/doccon), point it at the subfolder instead.
     */
    protected function serveLivewireFromSubfolder(): void
    {
        $subfolder = rtrim((string) parse_url((string) config('app.url'), PHP_URL_PATH), '/');

        if ($subfolder === '') {
            return;
        }

        config(['livewire.asset_url' => $subfolder.'/livewire/'.(config('app.debug') ? 'livewire.js' : 'livewire.min.js')]);

        Livewire::setUpdateRoute(fn ($handle) => Route::post($subfolder.'/livewire/update', $handle)->middleware('web'));
    }
}
