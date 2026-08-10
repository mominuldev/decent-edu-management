<?php

namespace App\Providers;

use Anthropic\Client as AnthropicClient;
use App\Models\Cms\Event as EventModel;
use App\Models\Cms\Notice;
use App\Models\Cms\Page;
use App\Models\Cms\Post;
use App\Models\Cms\Term;
use App\Models\Hr\Employee;
use App\Models\Students\Student;
use App\Models\User;
use App\Services\Ai\ToolRegistry;
use App\Services\Cms\Blocks\BlockRegistry;
use App\Services\Sms\LogSmsGateway;
use App\Services\Sms\SmsGatewayInterface;
use App\Support\BranchContext;
use App\Support\Permissions;
use App\Support\PortalContext;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One active-branch context per request, shared across scope + middleware.
        $this->app->scoped(BranchContext::class);

        // Same shape for the portal: the scoped student, resolved once by EnsurePortalScope.
        $this->app->scoped(PortalContext::class);

        // No real SMS gateway is configured for this project — see LogSmsGateway docblock.
        $this->app->bind(SmsGatewayInterface::class, LogSmsGateway::class);

        // CMS block type registry — projects can register extra types here.
        $this->app->singleton(BlockRegistry::class);

        // Claude API client. Resolved lazily so the rest of the application
        // boots fine without a key — only the assistant needs one, and it
        // reports the missing key as a clear 503 rather than a constructor
        // failure on an unrelated request.
        $this->app->singleton(AnthropicClient::class, function () {
            $key = config('ai.key');

            abort_if(blank($key), 503, 'The assistant is not configured: no Claude API key is set.');

            return new AnthropicClient(apiKey: $key);
        });

        $this->app->singleton(ToolRegistry::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Stable polymorphic type aliases (attendance device maps, CMS blocks/menus/terms/seo).
        Relation::morphMap([
            'student' => Student::class,
            'employee' => Employee::class,
            'page' => Page::class,
            'post' => Post::class,
            'notice' => Notice::class,
            'event' => EventModel::class,
            'term' => Term::class,
        ]);

        // Ledger posting is wired by Laravel's listener discovery, which registers every handle()
        // in app/Listeners against its type-hinted event:
        //   FeeCollected  -> PostFeeCollectionToLedger   (receipt posts a receive voucher)
        //   PayrollApproved -> PostPayrollToLedger       (approval posts a payment voucher)
        // Both run in-request rather than queued, so the response reflects a GL that already
        // balances. They are deliberately NOT re-registered here: listing them again registered
        // each listener twice, and every fee collection posted two identical vouchers.

        // The SPA (same origin as the API) owns the reset-password screen, not a Blade view.
        ResetPassword::createUrlUsing(fn (User $notifiable, string $token) => rtrim(config('app.url'), '/')
            .'/reset-password?token='.$token.'&email='.urlencode($notifiable->email));

        // Super Admin bypasses every permission:/role: check — branch scoping already
        // guarantees row-level isolation, so this doesn't widen access across branches.
        Gate::before(fn (User $user) => $user->hasRole('Super Admin') ? true : null);

        // `<module>.manage` implies `<module>.view`.
        //
        // Done at the Gate rather than by back-filling grants, so an installation that upgrades
        // without re-running the seeder keeps working: a role holding only `fees.manage` still
        // passes a `fees.view` check. Spatie's permission middleware resolves through `canAny()`,
        // so this covers route gates, policies and `$user->can()` alike.
        //
        // Returns null, never false, when it has no opinion — a `false` from a `before` callback
        // is a hard denial that would override the ordinary permission check. And it asks
        // `hasPermissionTo()` rather than `can()`: `can()` re-enters the Gate, which would call
        // this callback again, forever.
        Gate::before(function (User $user, string $ability) {
            $implied = Permissions::impliedBy($ability);

            if ($implied === null) {
                return null;
            }

            // Throws when the permission has never been defined (a fresh database, a module whose
            // permissions were not seeded). That is "no opinion", not "denied".
            try {
                return $user->hasPermissionTo($implied, 'web') ? true : null;
            } catch (PermissionDoesNotExist) {
                return null;
            }
        });

        // ->uncompromised() calls the HaveIBeenPwned API — skip it outside production so local
        // dev/tests don't depend on outbound network access.
        Password::defaults(fn () => app()->environment('production')
            ? Password::min(8)->mixedCase()->numbers()->uncompromised()
            : Password::min(8)->mixedCase()->numbers());

        // Named limiters for the routes doc 08 flags as needing rate limits beyond login
        // (paid SMS sends, heavy report generation, bulk imports).
        RateLimiter::for('sms', fn (Request $r) => Limit::perMinute(20)->by($r->user()?->id ?? $r->ip()));
        RateLimiter::for('reports', fn (Request $r) => Limit::perMinute(30)->by($r->user()?->id ?? $r->ip()));
        RateLimiter::for('bulk-import', fn (Request $r) => Limit::perMinute(5)->by($r->user()?->id ?? $r->ip()));

        // The payment callback is public and unauthenticated. Keyed by IP because the provider,
        // not the payer, is the caller — generous enough for genuine retries and IPN storms.
        RateLimiter::for('payment-callback', fn (Request $r) => Limit::perMinute(120)->by($r->ip()));

        // Assistant turns are the most expensive request this application makes.
        // Per-user here; the per-branch daily ceiling lives in AssistantService.
        RateLimiter::for('ai', fn (Request $r) => Limit::perMinute(15)->by($r->user()?->id ?? $r->ip()));

        // Throws on any lazy-loaded relation outside prod so N+1s surface in dev/tests
        // instead of silently costing extra queries per row in production.
        Model::preventLazyLoading(! app()->isProduction());
    }
}
