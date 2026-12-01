<?php

namespace App\Providers;

use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped instances are flushed between requests and queued jobs,
        // so a tenant can never leak from one unit of work into the next.
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        $this->configureModels();
        $this->configureRateLimiting();

        Date::use(CarbonImmutable::class);
        DB::prohibitDestructiveCommands($this->app->isProduction());
        Password::defaults(fn () => Password::min(10)->letters()->numbers());
    }

    /**
     * Guard against N+1 queries and silent attribute mistakes.
     *
     * Outside production every violation throws, so the tests catch it.
     * In production a lazy load is only logged, so a live request never fails.
     */
    private function configureModels(): void
    {
        $strict = ! $this->app->isProduction();

        Model::preventLazyLoading();
        Model::preventSilentlyDiscardingAttributes($strict);
        Model::preventAccessingMissingAttributes($strict);

        Model::handleLazyLoadingViolationUsing($strict ? null : function (Model $model, string $relation): void {
            Log::warning('Lazy loading detected.', ['model' => $model::class, 'relation' => $relation]);
        });
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(config('coldchain.rate_limits.api'))
            ->by($request->user()?->getAuthIdentifier() ?: $request->ip()));

        RateLimiter::for('auth', function (Request $request) {
            $account = strtolower($request->string('company').'|'.$request->string('email'));
            $limit = config('coldchain.rate_limits.auth');

            return [
                Limit::perMinute($limit)->by('account:'.sha1($account).'|'.$request->ip()),
                Limit::perMinute($limit * 4)->by('auth-ip:'.$request->ip()),
            ];
        });

        // Limited per API key, plus per IP so that random keys cannot bypass the limit.
        RateLimiter::for('readings', function (Request $request) {
            $limit = config('coldchain.rate_limits.readings');

            return [
                Limit::perMinute($limit)->by('key:'.hash('sha256', (string) $request->header('X-Api-Key'))),
                Limit::perMinute($limit * 2)->by('readings-ip:'.$request->ip()),
            ];
        });
    }
}
