<?php

namespace App\Providers;

use App\Mail\GmailApiTransport;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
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
        // Links, redirects and the Xendit return URLs must stay on HTTPS in production.
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        Mail::extend('gmail', fn (array $config) => new GmailApiTransport($config));
    }
}
