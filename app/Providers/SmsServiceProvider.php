<?php

namespace App\Providers;

use App\Services\Sms\AdvantaSmsGateway;
use App\Services\Sms\SmsGateway;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;

class SmsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SmsGateway::class, function ($app) {
            return new AdvantaSmsGateway(
                $app->make(HttpFactory::class),
                rtrim((string) config('services.advanta.base_url'), '/'),
            );
        });
    }
}
