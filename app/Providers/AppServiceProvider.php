<?php

namespace App\Providers;

use App\Audit\AuditEvent;
use App\Authorization\ArrayManifest;
use App\Authorization\PermissionRegistry;
use App\Models\Organization;
use App\Models\User;
use App\Policies\AuditEventPolicy;
use App\Policies\OrganizationPolicy;
use App\Policies\UserPolicy;
use App\Tenancy\TenantAwareUserProvider;
use App\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);

        $this->app->singleton(PermissionRegistry::class, function ($app) {
            $manifests = [];
            foreach (config('modules.core') as $module => $def) {
                $manifests[] = new ArrayManifest($module, $def['permissions'], $def['roles'] ?? []);
            }
            foreach (config('modules.manifests') as $class) {
                $manifests[] = $app->make($class);
            }

            return new PermissionRegistry($manifests);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Jede Berechtigung ist als Gate verfügbar: $user->can('users.manage')
        foreach ($this->app->make(PermissionRegistry::class)->keys() as $key) {
            Gate::define($key, fn (User $user) => $user->hasPermission($key));
        }

        Gate::policy(Organization::class, OrganizationPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(AuditEvent::class, AuditEventPolicy::class);

        Auth::provider('tenant-eloquent', fn ($app, array $config) => new TenantAwareUserProvider($app['hash'], $config['model']));

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute((int) config('security.rate_limits.login'))->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()));
        RateLimiter::for('mfa', fn (Request $request) => Limit::perMinute((int) config('security.rate_limits.mfa'))->by(($request->hasSession() ? $request->session()->getId() : '').'|'.$request->ip()));
        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute((int) config('security.rate_limits.password_reset'))->by($request->ip()));
        // Allgemeine Grenze für die API: je angemeldetem Benutzer, sonst je IP
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute((int) config('security.rate_limits.api'))->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
        // QR-Auflösung (öffentlich erreichbar, Aufzählung von Geräten verhindern); wird von der Gerätemodul-Route verwendet
        RateLimiter::for('qr', fn (Request $request) => Limit::perMinute((int) config('security.rate_limits.qr'))->by($request->ip()));
    }
}
