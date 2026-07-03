<?php

namespace App\Providers;

use App\Services\Payment\MpesaC2bService;
use App\Services\Payment\MpesaDarajaGateway;
use App\Services\Payment\PaymentGateway;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;

/**
 * Binds the swappable PaymentGateway contract to the M-Pesa (Daraja) driver,
 * constructed from config('services.mpesa'). Mirrors SmsServiceProvider.
 */
class PaymentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PaymentGateway::class, function ($app) {
            return new MpesaDarajaGateway(
                $app->make(HttpFactory::class),
                (array) config('services.mpesa', []),
            );
        });

        // C2B (customer → courier till) shares the same Daraja app credentials.
        $this->app->singleton(MpesaC2bService::class, function ($app) {
            return new MpesaC2bService(
                $app->make(HttpFactory::class),
                (array) config('services.mpesa', []),
            );
        });
    }
}
