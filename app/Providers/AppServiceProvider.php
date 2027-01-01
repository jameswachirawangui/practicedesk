<?php

namespace App\Providers;

use App\Models\Engagement;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::define('partner', fn (User $u) => $u->isPartner());
        Gate::define('lead', fn (User $u) => $u->leads());
        // Change an engagement and see its fee.
        Gate::define('run', fn (User $u, Engagement $e) => $u->isPartner() || ($u->isManager() && $e->manager_id === $u->id));
        Gate::define('see', fn (User $u, Engagement $e) => Engagement::visibleTo($u)->whereKey($e->id)->exists());

        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by(Str::lower((string) $r->input('email')).'|'.$r->ip()),
            Limit::perMinute(30)->by($r->ip()),
        ]);
    }
}
