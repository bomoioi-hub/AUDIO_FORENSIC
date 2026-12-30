<?php

namespace App\Providers;

use App\Models\Evidence;
use App\Models\ForensicCase;
use App\Models\InstitutionSetting;
use App\Models\Report;
use App\Models\User;
use App\Policies\CasePolicy;
use App\Policies\EvidencePolicy;
use App\Policies\ReportPolicy;
use App\Services\Settings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Settings::class);
        $this->app->scoped('afai.shared', fn ($app) => ['setting' => $app->make(Settings::class),
            'institution' => rescue(fn () => InstitutionSetting::current(), fn () => (new InstitutionSetting)->forceFill(['name' => 'Instansi Pemeriksa']), false)]);
    }

    public function boot(): void
    {
        Model::preventLazyLoading(false);
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
        Paginator::useBootstrapFive();
        Password::defaults(fn () => Password::min(10)->letters()->numbers());

        Gate::policy(ForensicCase::class, CasePolicy::class);
        Gate::policy(Evidence::class, EvidencePolicy::class);
        Gate::policy(Report::class, ReportPolicy::class);
        foreach (config('afai.permissions') as $group) {
            foreach (array_keys($group) as $name) {
                Gate::define($name, fn (User $u) => $u->is_active && $u->hasPermission($name));
            }
        }

        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(120)->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('register', fn (Request $r) => Limit::perHour(30)->by($r->ip()));
        RateLimiter::for('upload', fn (Request $r) => Limit::perMinute(600)->by($r->ip()));
        RateLimiter::for('verify', fn (Request $r) => Limit::perMinute(60)->by($r->ip()));

        View::composer('*', fn ($view) => $view->with(app('afai.shared')));
    }
}
