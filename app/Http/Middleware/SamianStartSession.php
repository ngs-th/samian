<?php

namespace App\Http\Middleware;

use App\Support\Session\SessionNotSaved;
use App\Support\Session\StoreOutcome;
use App\Support\Session\StoreUnavailable;
use App\Support\StoreBusy;
use Closure;
use Illuminate\Cache\DatabaseLock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Replaces the framework's StartSession in the web group (E01-REQ-40, E01-REQ-48).
 *
 * - The session lock is taken before any work. If it cannot be taken, the
 *   request is refused with a 503 and nothing runs.
 * - The final save is refused with a 503 that states the real result, never a
 *   500 from an unhandled busy error.
 * - Old session rows are no longer deleted by a random request. The scheduler
 *   runs samian:session-prune-expired in small batches instead.
 */
final class SamianStartSession extends StartSession
{
    protected function handleRequestWhileBlocking(Request $request, $session, Closure $next)
    {
        if (! $request->route() instanceof Route) {
            return;
        }

        $lockFor = $request->route() && $request->route()->locksFor()
            ? $request->route()->locksFor()
            : $this->manager->defaultRouteBlockLockSeconds();

        $lock = $this->cache($this->manager->blockDriver())
            ->lock('session:'.$session->getId(), $lockFor)
            ->betweenBlockedAttemptsSleepFor(50);

        try {
            $lock->block(
                $request->route()->waitsFor() ?? $this->manager->defaultRouteBlockWaitSeconds()
            );
        } catch (Throwable $e) {
            // The lock was not taken, so no work has started. Refuse now (E01-REQ-40).
            if ($e instanceof LockTimeoutException || StoreBusy::isBusy($e)) {
                throw new StoreUnavailable(StoreOutcome::NotDone, $e);
            }

            throw $e;
        }

        try {
            return $this->handleStatefulRequest($request, $session, $next);
        } finally {
            $this->releaseLock($lock);
        }
    }

    protected function handleStatefulRequest(Request $request, $session, Closure $next)
    {
        try {
            $request->setLaravelSession($this->startSession($request, $session));
        } catch (Throwable $e) {
            if (StoreBusy::isBusy($e)) {
                throw new StoreUnavailable(StoreOutcome::NotDone, $e);
            }

            throw $e;
        }

        $before = $this->sessionState($request);

        $this->collectGarbage($session);

        // An exception from the rest of the request has already become a response: the route pipeline
        // renders it (bootstrap/app.php) before it reaches this middleware. A refused request is marked,
        // and its session changes are not saved, so the 503 never hides a write that landed.
        $response = $next($request);

        if ($request->attributes->get(StoreOutcome::REFUSED) === true) {
            return $response;
        }

        $this->storeCurrentUrl($request, $session);

        $this->addCookieToResponse($response, $session);

        try {
            $this->saveSession($request);
        } catch (SessionNotSaved $e) {
            // Logout already removed the stored session. Only the new anonymous one is lost, and the next
            // request makes another, so the logout stands (E01-REQ-50).
            if ($request->attributes->get(StoreOutcome::SIGNED_OUT) === true) {
                Log::info('session save skipped after logout');

                return $response;
            }

            throw new StoreUnavailable($this->outcome($request, $before, $this->sessionState($request)), $e);
        }

        return $response;
    }

    /**
     * Old database rows are removed by samian:session-prune-expired on the
     * scheduler. Other drivers keep the framework's own cleanup.
     */
    protected function collectGarbage(Session $session)
    {
        if (config('session.driver') !== 'database') {
            parent::collectGarbage($session);
        }
    }

    private function releaseLock($lock): void
    {
        try {
            // DatabaseLock::release() reports a busy store as success outside a transaction, which would
            // hide the failure. Inside a transaction the error comes through.
            $lock instanceof DatabaseLock
                ? DB::connection($lock->getConnectionName())->transaction(fn () => $lock->release())
                : $lock->release();
        } catch (Throwable $e) {
            if (! StoreBusy::isBusy($e)) {
                throw $e;
            }

            // A lost release keeps this session refused until the lock expires (accepted limit, 15 seconds).
            // Only the class is logged: the message can carry the lock key, which holds the session id.
            Log::warning('session lock release refused', ['cause' => $e::class]);
        }
    }

    /**
     * @return array{loggedIn: bool, tenant: mixed}
     */
    private function sessionState(Request $request): array
    {
        $session = $request->session();

        return [
            'loggedIn' => $session->has(Auth::guard()->getName()),
            'tenant' => $session->get('tenant_id'),
        ];
    }

    /**
     * @param  array{loggedIn: bool, tenant: mixed}  $before
     * @param  array{loggedIn: bool, tenant: mixed}  $after
     */
    private function outcome(Request $request, array $before, array $after): StoreOutcome
    {
        // The account rows were written before the session was saved, so a login
        // message would wrongly suggest nothing was created (E01-S11 review).
        if ($request->attributes->get(StoreOutcome::ACCOUNT_CREATED) === true) {
            return StoreOutcome::Created;
        }

        if (! $before['loggedIn'] && $after['loggedIn']) {
            return StoreOutcome::LoginNotSaved;
        }

        // A logout deletes the old row first, so a refused save leaves the outcome unclear.
        if ($before['loggedIn'] && ! $after['loggedIn']) {
            return StoreOutcome::Unknown;
        }

        if ($before['tenant'] !== $after['tenant'] && $after['tenant'] !== null) {
            return StoreOutcome::SwitchFailed;
        }

        return StoreOutcome::Unknown;
    }
}
