<?php

use App\Http\Middleware\EnsureTenantBound;
use App\Http\Middleware\NoStoreWriteOutcome;
use App\Http\Middleware\RejectCrossOriginWrites;
use App\Http\Middleware\ReserveRateLimit;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\SamianStartSession;
use App\Http\Middleware\VerifyWriteToken;
use App\Support\Session\SessionNotSaved;
use App\Support\Session\StoreOutcome;
use App\Support\Session\StoreRefusal;
use App\Support\Session\StoreUnavailable;
use App\Support\StoreBusy;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(NoStoreWriteOutcome::class);
        $middleware->replaceInGroup('web', PreventRequestForgery::class, VerifyWriteToken::class);
        $middleware->trimStrings(except: ['request_id', 'tenant_id']);

        // Refuses a request with a 503 when the central store cannot finish it (E01-REQ-40).
        $middleware->replaceInGroup('web', StartSession::class, SamianStartSession::class);

        $middleware->alias([
            'reserve.throttle' => ReserveRateLimit::class,
        ]);

        $middleware->web(append: [
            RejectCrossOriginWrites::class,
            ResolveTenant::class,
            EnsureTenantBound::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // A refusal is an expected outcome, not a crash, so it is not reported in full. Its cause can hold
        // SQL with session values, so StoreRefusal logs only the outcome and the cause's class.
        $exceptions->dontReport([StoreUnavailable::class, SessionNotSaved::class]);

        // The route pipeline turns an exception into a response before the session middleware sees it,
        // so every refusal is rendered here as the 503 page that states its outcome (E01-REQ-40).
        $exceptions->render(fn (StoreUnavailable $e, Request $request) => StoreRefusal::respond(
            $request,
            $e->outcome,
            $e->getPrevious(),
        ));

        // A session write refused inside a request, such as a destroy during login, logout or regenerate.
        // Nothing was stored, unless the account rows were written first (Register), which makes it CREATED.
        $exceptions->render(fn (SessionNotSaved $e, Request $request) => StoreRefusal::respond(
            $request,
            $request->attributes->get(StoreOutcome::ACCOUNT_CREATED) === true ? StoreOutcome::Created : StoreOutcome::NotDone,
            $e,
        ));

        // Any other busy store error inside a request. A read changed nothing; a write may have partly landed.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! StoreBusy::isBusy($e)) {
                return null;
            }

            return StoreRefusal::respond(
                $request,
                $request->isMethodSafe() ? StoreOutcome::NotDone : StoreOutcome::Unknown,
                $e,
            );
        });
    })->create();
