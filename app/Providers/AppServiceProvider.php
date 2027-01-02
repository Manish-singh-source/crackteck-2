<?php

namespace App\Providers;

use App\Contracts\PaymentGatewayInterface;
use App\Models\CouponUsage;
use App\Models\ParentCategory;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestProduct;
use App\Models\ServiceRequestProductRequestPart;
use App\Observers\CouponUsageObserver;
use App\Observers\ServiceRequestObserver;
use App\Observers\ServiceRequestProductObserver;
use App\Observers\ServiceRequestProductRequestPartObserver;
use App\Services\FirebaseStorageService;
use App\Services\Payments\RazorpayGateway;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Razorpay\Api\Api;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(FirebaseStorageService::class, function () {
            return new FirebaseStorageService;
        });

        $this->app->singleton(Api::class, function () {
            return new Api(
                config('services.razorpay.key_id'),
                config('services.razorpay.key_secret')
            );
        });

        $this->app->bind(PaymentGatewayInterface::class, RazorpayGateway::class);

        $this->app->singleton('firebase.storage', function ($app) {
            return $app->make(FirebaseStorageService::class);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        ServiceRequest::observe(ServiceRequestObserver::class);
        ServiceRequestProduct::observe(ServiceRequestProductObserver::class);
        ServiceRequestProductRequestPart::observe(ServiceRequestProductRequestPartObserver::class);
        CouponUsage::observe(CouponUsageObserver::class);
        \App\Services\CustomerEventNotices::register();
        // Accounts audit log: changes made by the apps, the gateway and the older pages
        foreach (array_keys(\App\Observers\AccountsAuditObserver::TYPES) as $model) {
            $model::observe(\App\Observers\AccountsAuditObserver::class);
        }

        Gate::before(function ($user, $ability) {
            return \App\Support\PanelPermission::isSuperAdmin($user) ? true : null;
        });

        // @canroute('leads.index') ... @endcanroute  -> shows the block only if the staff member may open that route
        Blade::if('canroute', fn (string ...$routes) => \App\Support\PanelPermission::allowsRoute(...$routes));
        // @canpanel('Warehouse') ... @endcanpanel -> top-bar panel links
        Blade::if('canpanel', fn (string $panel) => \App\Support\PanelPermission::allowsPanel($panel));

        // Admin panels: staff login + role permission required
        Route::middleware(['web', 'auth:staff_web', 'panel.permission'])
            ->group(base_path('routes/e-commerce.php'));

        Route::middleware(['web', 'auth:staff_web', 'panel.permission'])
            ->group(base_path('routes/warehouse.php'));

        Route::middleware('web')
            ->group(base_path('routes/frontend.php'));

        Route::middleware('web')
            ->group(base_path('routes/offline.php'));

        Paginator::useBootstrapFive();
        Paginator::useBootstrapFour();

        View::composer('crm.layouts.sidebar', function ($view) {
            $view->with('unreadAmcCount', app(\App\Services\AmcUnreadService::class)->count());
        });

        // Share parent categories with the master layout
        View::composer('e-commerce.layouts.sidebar', function ($view) {
            $view->with('unreadCounts', app(\App\Services\EcommerceUnreadService::class)->counts());
        });

        View::composer('frontend.layout.master', function ($view) {
            $categories = ParentCategory::where('status', 'active')
                ->orderBy('sort_order', 'asc')
                ->get(['id', 'name', 'slug', 'image']);
            $view->with('categories', $categories);
        });
    }
}
