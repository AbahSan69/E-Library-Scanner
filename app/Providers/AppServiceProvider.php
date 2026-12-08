<?php

namespace App\Providers;

use App\Services\LibrarySettingService;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->app->singleton(LibrarySettingService::class, fn () => new LibrarySettingService());
    }

    public function boot()
    {
        Paginator::useBootstrap();

        View::composer('*', function ($view) {
            $data = $view->getData();
            if (!array_key_exists('prefix', $data)) {
                $roleId = (int) optional(auth()->user())->role_id;
                $prefix = $roleId === 2 ? 'petugas' : ($roleId === 3 ? 'auditor' : 'admin');
                $view->with('prefix', $prefix);
            }
        });

        $excelTmp = storage_path('framework/cache/laravel-excel');
        if (!is_dir($excelTmp)) {
            @mkdir($excelTmp, 0775, true);
        }
    }
}
