<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\Booking\Application\BookingSourceRowPolicy;
use App\Modules\Booking\Infrastructure\Persistence\BookingSourceRow;
use App\Modules\Catalog\Application\ProductPolicy;
use App\Modules\Catalog\Infrastructure\Persistence\Product;
use App\Modules\Identity\Application\UserPolicy;
use App\Modules\Payments\Application\PaymentRequestPolicy;
use App\Modules\Payments\Infrastructure\Persistence\PaymentRequest;
use App\Modules\Reporting\Application\AuditLogPolicy;
use App\Modules\Reporting\Application\VideoMetricPolicy;
use App\Modules\Reporting\Infrastructure\Persistence\AuditLog;
use App\Modules\Reporting\Infrastructure\Persistence\VideoMetric;
use App\Shared\Concerns\AuditObserver;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Gate::policy(BookingSourceRow::class, BookingSourceRowPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(Product::class, ProductPolicy::class);
        Product::observe(AuditObserver::class);
        Gate::policy(PaymentRequest::class, PaymentRequestPolicy::class);
        Gate::policy(VideoMetric::class, VideoMetricPolicy::class);
        PaymentRequest::observe(AuditObserver::class);
        foreach (['Booking' => 'Booking', 'Content' => 'Video', 'Payments' => 'Payment', 'Creators' => 'Creator'] as $module => $model) {
            $class = "App\\Modules\\{$module}\\Infrastructure\\Persistence\\{$model}";
            Gate::policy($class, "App\\Modules\\{$module}\\Application\\{$model}Policy");
            $class::observe(AuditObserver::class);
        }
    }
}
