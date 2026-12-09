<?php

namespace App\Providers;

use App\Services\Payments\PaystackGateway;
use App\Sms\{ArkeselSmsSender,LogSmsSender,NullSmsSender,SmsSender};
use App\Models\Permission;
use App\Services\Payments\HubtelGateway;
use App\Services\Payments\MobileMoneyGateway;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\{Log,DB};
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The mobile-money provider the order system uses. Swap this binding to change provider.
        $this->app->bind(MobileMoneyGateway::class, HubtelGateway::class);

        // Online orders: Paystack for mobile money, and the SMS driver chosen by SMS_DRIVER.
        $this->app->singleton(PaystackGateway::class, fn () => new PaystackGateway(
            config('paystack.secret_key'),
            config('paystack.webhook_secret'),
            config('paystack.base_url'),
            (int) config('paystack.timeout', 20),
        ));

        $this->app->bind(SmsSender::class, fn () => match (config('sms.driver')) {
            'arkesel' => new ArkeselSmsSender(config('sms.arkesel.api_key'), (string) config('sms.sender'), (string) config('sms.arkesel.base_url')),
            'log' => new LogSmsSender,
            default => new NullSmsSender,
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {

        // Log::info('Database query logging is enabled.');
        DB::whenQueryingForLongerThan(200,function ($connection, $query) {

            Log::warning('Slow query detected: ',[
                "sql"=>$query->sql, "binding"=>$query->bindings,"time_ms"=>$query->time,
                "connection"=>$connection->getName(),
                ]);
                
        });
        if (config('app.env') === 'production' && ! app()->runningInConsole()) {
            URL::forceScheme('https');
        }
        // Custom Blade directive for permission checking
        Blade::if('haspermission', function ($action, $module) {
            $user = Auth::user();

            if (! $user || ! $user->role) {
                return false;
            }

            $permission = Permission::where('role_id', $user->role_id)
                ->whereHas('module', function ($query) use ($module) {
                    $query->where('name', $module);
                })
                ->first();

            if (! $permission) {
                return false;
            }

            $permissionField = 'can_'.$action;

            return $permission->$permissionField ?? false;
        });

        // Check if user has role
        Blade::if('hasrole', function ($roleName) {
            $user = Auth::user();

            return $user && $user->role && $user->role->name === $roleName;
        });
    }
}
