<?php

namespace App\Providers;

use App\Database\SQLiteConnection;
use App\Engine\NodeRegistry;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Connection::resolverFor('sqlite', fn ($pdo, $database, $prefix, $config) => new SQLiteConnection($pdo, $database, $prefix, $config));

        $this->app->singleton(NodeRegistry::class, function () {
            $registry = new NodeRegistry;
            foreach (config('openflow.providers') as $provider) {
                (new $provider)->register($registry);
            }

            return $registry;
        });
    }

    public function boot(): void
    {
        RateLimiter::for('auth', fn (Request $r) => Limit::perMinute(10)->by($r->ip().'|'.strtolower((string) $r->input('email'))));
        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(240)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('webhook', fn (Request $r) => Limit::perMinute(config('openflow.webhook_per_minute'))->by($r->route('token')));
    }
}
