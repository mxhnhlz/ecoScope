<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\Number;
use Illuminate\Support\ServiceProvider;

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
        // Собственный шаблон постраничной навигации и русский формат чисел (1 234,5).
        Paginator::defaultView('partials.pagination');
        Number::useLocale('ru');
    }
}
