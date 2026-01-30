<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;
use App\Models\{Invoice, Client, ClientPaymentCuit, ServiceType, Payment, Location, Service};
use App\Policies\{ClientPaymentCuitPolicy, InvoicePolicy, ClientPolicy, ServiceTypePolicy, PaymentPolicy, LocationPolicy, ServicePolicy};

class AuthServiceProvider extends ServiceProvider
{
    protected $policies = [
        Invoice::class     => InvoicePolicy::class,
        Client::class      => ClientPolicy::class,
        ServiceType::class => ServiceTypePolicy::class,
        Payment::class     => PaymentPolicy::class,
        Location::class    => LocationPolicy::class,
        Service::class     => ServicePolicy::class,
        ClientPaymentCuit ::class => ClientPaymentCuitPolicy::class,
    ];

    public function boot(): void
    {
        Gate::before(function ($user, string $ability) {
            return $user?->hasRole('Super Admin') ? true : null;
        });
    }
}
