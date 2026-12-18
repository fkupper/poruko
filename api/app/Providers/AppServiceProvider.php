<?php

namespace App\Providers;

use App\Models\LedgerUser;
use App\Observers\LedgerUserObserver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        LedgerUser::observe(LedgerUserObserver::class);

        Route::bind('mcpToken', function (string $value): PersonalAccessToken {
            $token = ctype_digit($value)
                ? PersonalAccessToken::query()->find((int) $value)
                : null;

            if (!$token instanceof PersonalAccessToken) {
                abort(404, 'MCP key not found.');
            }

            return $token;
        });

        // Before authentication: slows down key guessing from a single address.
        RateLimiter::for('mcp-ip', function (Request $request): Limit {
            return $this->app->environment('testing')
                ? Limit::none()
                : Limit::perMinute(120)->by('mcp-ip|' . $request->ip());
        });

        // After authentication: caps how fast one MCP key can act.
        RateLimiter::for('mcp', function (Request $request): Limit {
            $token = $request->user()?->currentAccessToken();
            $key = $token instanceof PersonalAccessToken
                ? 'mcp-key|' . $token->getKey()
                : 'mcp-ip|' . $request->ip();

            return $this->app->environment('testing')
                ? Limit::none()
                : Limit::perMinute(60)->by($key);
        });

        RateLimiter::for('api', function (Request $request): Limit {
            return $this->app->environment('testing')
                ? Limit::none()
                : Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('login', function (Request $request): Limit {
            $email = (string) $request->input('email', '');

            return Limit::perMinute(5)->by(mb_strtolower($email) . '|' . $request->ip());
        });

        RateLimiter::for('two-factor', function (Request $request): Limit {
            $pending = $request->hasSession() ? $request->session()->get('login.id') : null;
            $key = $pending ?? $request->ip();

            return Limit::perMinute(5)->by((string) $key);
        });
    }
}
