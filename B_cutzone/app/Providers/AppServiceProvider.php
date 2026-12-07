<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(\App\Services\Sms\SmsSender::class, function () {
            if (config('sms.driver') === 'ippanel') {
                $c = config('sms.ippanel');

                return new \App\Services\Sms\IppanelSmsSender(
                    $c['base_url'],
                    (string) $c['api_key'],
                    (string) $c['from_number'],
                    $c['patterns'],
                );
            }

            return new \App\Services\Sms\LogSmsSender();
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
