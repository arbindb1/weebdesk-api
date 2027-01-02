<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();
    }

    /**
     * Named limiters for the public API. Each request must pass every limit in its list.
     */
    protected function configureRateLimiting(): void
    {
        // Guests choose their own UUID, so an IP cap stops rotating UUIDs to dodge the limit.
        // Reads the header itself: middleware priority may run throttle before guest.uuid.
        RateLimiter::for('arcade', function (Request $request): array {
            $uuid = $request->header('X-Guest-UUID');
            $guest = is_string($uuid) && Str::isUuid($uuid) ? strtolower($uuid) : 'ip:'.$request->ip();

            return [
                Limit::perMinute(config('rate_limits.arcade.per_guest'))->by('arcade:guest:'.$guest),
                Limit::perMinute(config('rate_limits.arcade.per_ip'))->by('arcade:ip:'.$request->ip()),
            ];
        });

        // Multiplayer and pass-and-play. The network ceiling is a multiple of the per-player
        // limit: enough for a full party on one Wi-Fi, but rotating UUIDs still hits a wall.
        foreach (['auth', 'lobby', 'play', 'poll', 'complete'] as $bucket) {
            RateLimiter::for("game-{$bucket}", function (Request $request) use ($bucket): array {
                $uuid = $request->header('X-Guest-UUID');
                $player = is_string($uuid) && Str::isUuid($uuid) ? strtolower($uuid) : 'ip:'.$request->ip();
                $perPlayer = config("rate_limits.game.{$bucket}");

                return [
                    Limit::perMinute($perPlayer)->by("game:{$bucket}:player:{$player}"),
                    Limit::perMinute($perPlayer * config('rate_limits.game.players_per_ip'))->by("game:{$bucket}:network:".$request->ip()),
                ];
            });
        }

        // Stops password guessing. Keyed by email + IP so nobody can lock out another player.
        RateLimiter::for('auth', function (Request $request): array {
            $email = $request->input('email');
            $account = is_string($email) ? hash('sha256', mb_strtolower(trim($email))) : 'none';

            return [
                Limit::perMinute(config('rate_limits.auth.per_account'))->by("auth:account:{$account}:".$request->ip()),
                Limit::perMinute(config('rate_limits.auth.per_ip'))->by('auth:ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('community', fn (Request $request): Limit => Limit::perMinute(config('rate_limits.community.per_minute'))
            ->by('community:'.($request->user('sanctum')?->getAuthIdentifier() ?? $request->ip())));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
