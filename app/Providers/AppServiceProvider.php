<?php

namespace App\Providers;

use App\Auth\Authenticator;
use App\Auth\LocalAuthenticator;
use App\Models\User;
use App\Services\ReportReading\NullReportReader;
use App\Services\ReportReading\ReportReader;
use App\Services\TargetProgress;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One per request, so everything on a page reads each school year's records and targets once.
        $this->app->scoped(TargetProgress::class);

        $this->app->bind(Authenticator::class, function ($app) {
            $provider = config('extrack.auth_provider');

            return match ($provider) {
                'local' => $app->make(LocalAuthenticator::class),
                default => throw new RuntimeException(
                    "The auth provider [{$provider}] is not implemented yet. Set AUTH_PROVIDER=local."
                ),
            };
        });

        $this->app->bind(ReportReader::class, function ($app) {
            $reader = config('extrack.report_reader');

            return match ($reader) {
                'null' => $app->make(NullReportReader::class),
                default => throw new RuntimeException(
                    "The report reader [{$reader}] is not implemented yet. Set EXTRACK_REPORT_READER=null."
                ),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Abilities that are not about one record are read straight from config('extrack.permissions').
        foreach (['manage_reference', 'view_activity', 'manage_targets'] as $ability) {
            Gate::define($ability, fn (User $user) => $user->hasAbility($ability));
        }

        // Plain-HTML pagination (ul.pagination), styled by resources/css/app.css; the app has no Tailwind.
        Paginator::defaultView('pagination::default');
        Paginator::defaultSimpleView('pagination::simple-default');
    }
}
