<?php

namespace App\Support\Session;

use App\Support\StoreBusy;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Session rows in the central store (E01-REQ-40, E01-REQ-48).
 *
 * - A row is updated only while its payload still equals the value this request
 *   read or last saved. A row that moved on is never written over.
 * - A new row is inserted, never turned into an update.
 * - A change to the critical part of the session (login, bound workspace, epoch,
 *   token, new messages) is retried once when the store is busy, then refused.
 *   A change to only `_previous`, the activity time, or already shown flash
 *   messages may be skipped with a log line instead.
 *
 * A refused write throws SessionNotSaved. The request then ends with a 503 that
 * says what happened, so a session that was not stored never looks stored.
 */
final class SamianSessionHandler extends DatabaseSessionHandler
{
    /** Pause before the one retry of a critical write on a busy store. */
    private const RETRY_PAUSE_MICROSECONDS = 200_000;

    /** @var array<string, array{payload: string, data: string}> the row as this request last read or saved */
    private array $known = [];

    public function read($sessionId): string|false
    {
        $session = (object) $this->getQuery()->find($sessionId);

        if (! isset($session->payload)) {
            // A row that is gone must not stay remembered: a later write would then fail as "row moved on".
            unset($this->known[$sessionId]);

            return '';
        }

        $data = base64_decode($session->payload);
        $this->known[$sessionId] = ['payload' => $session->payload, 'data' => $data];
        $this->exists = true;

        return $this->expired($session) ? '' : $data;
    }

    public function write($sessionId, $data): bool
    {
        $payload = $this->getDefaultPayload($data);
        $known = $this->known[$sessionId] ?? null;

        if ($known === null) {
            return $this->insertNewRow($sessionId, $payload, $data);
        }

        return $this->updateKnownRow($sessionId, $known, $payload, $data);
    }

    public function destroy($sessionId): bool
    {
        try {
            return parent::destroy($sessionId);
        } catch (Throwable $e) {
            if (! StoreBusy::isBusy($e)) {
                throw $e;
            }

            throw new SessionNotSaved('session destroy refused: store busy', previous: $e);
        }
    }

    private function insertNewRow(string $sessionId, array $payload, string $data): bool
    {
        $this->attemptWrite(function () use ($sessionId, $payload): int {
            try {
                $this->getQuery()->insert(Arr::set($payload, 'id', $sessionId));
            } catch (UniqueConstraintViolationException $e) {
                throw new SessionNotSaved('session row already exists', previous: $e);
            }

            return 1;
        });

        $this->remember($sessionId, $payload['payload'], $data);

        return true;
    }

    /**
     * @param  array{payload: string, data: string}  $known
     */
    private function updateKnownRow(string $sessionId, array $known, array $payload, string $data): bool
    {
        $critical = $this->criticalChanged($known['data'], $data);
        $update = fn (): int => $this->getQuery()
            ->where('id', $sessionId)
            ->where('payload', $known['payload'])
            ->update($payload);

        try {
            $updated = $critical ? $this->attemptWrite($update) : $update();
        } catch (Throwable $e) {
            if ($e instanceof SessionNotSaved || ! StoreBusy::isBusy($e)) {
                throw $e;
            }

            return $this->skipOrRefuse($critical, 'store busy', $e);
        }

        if ($updated === 1) {
            $this->remember($sessionId, $payload['payload'], $data);

            return true;
        }

        // The row moved on or went away since this request read it. Writing now
        // would overwrite the newer row, so only a change that does not matter is skipped.
        return $this->skipOrRefuse($critical, 'row changed by another request');
    }

    /**
     * Runs a critical write, retried once when the store is busy. A second
     * busy error is a refusal.
     */
    private function attemptWrite(callable $write): int
    {
        try {
            return $write();
        } catch (Throwable $e) {
            if ($e instanceof SessionNotSaved || ! StoreBusy::isBusy($e)) {
                throw $e;
            }
        }

        usleep(self::RETRY_PAUSE_MICROSECONDS);

        try {
            return $write();
        } catch (Throwable $e) {
            if ($e instanceof SessionNotSaved || ! StoreBusy::isBusy($e)) {
                throw $e;
            }

            throw new SessionNotSaved('session write refused: store busy', previous: $e);
        }
    }

    private function skipOrRefuse(bool $critical, string $reason, ?Throwable $previous = null): bool
    {
        if ($critical) {
            throw new SessionNotSaved('session write refused: '.$reason, previous: $previous);
        }

        // Only the activity time, _previous, or shown flash messages differ. The row keeps its newer state.
        Log::info('session save skipped (non-critical): '.$reason);

        return true;
    }

    private function remember(string $sessionId, string $payload, string $data): void
    {
        $this->known[$sessionId] = ['payload' => $payload, 'data' => $data];
    }

    /**
     * True when the critical part of the session differs between the two saved
     * values. Activity time (a column) and `_previous` are left out. A flash
     * message that was already shown is erased on save, and that erase does not
     * count. A new flash message does count, as a new message must be saved.
     * An unreadable value counts as a change, so it is refused.
     */
    private function criticalChanged(string $before, string $after): bool
    {
        $old = $this->values($before);
        $new = $this->values($after);

        if ($old === null || $new === null) {
            return true;
        }

        $shown = is_array($old['_flash']['old'] ?? null) ? $old['_flash']['old'] : [];

        foreach ($shown as $key) {
            if (is_string($key)) {
                unset($old[$key]);
            }
        }

        // Compared as serialized strings: an object unserialized here is a new instance each time, so `!==` would always differ.
        return serialize(self::withoutFrame($old)) !== serialize(self::withoutFrame($new));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function values(string $data): ?array
    {
        if ($data === '') {
            return [];
        }

        // With SESSION_ENCRYPT the handler receives the encrypted value, so it is opened first. The default
        // decrypt is needed: the encrypter serializes the already serialized session once more.
        if (config('session.encrypt')) {
            if ($this->container === null) {
                return null;
            }

            try {
                $data = (string) $this->container->make(Encrypter::class)->decrypt($data);
            } catch (Throwable) {
                return null;
            }
        }

        $values = @unserialize($data, ['allowed_classes' => false]);

        return is_array($values) ? $values : null;
    }

    /**
     * The rows this request last read or saved. WorkspaceActivator keeps a copy
     * so a rolled-back switch can put it back.
     *
     * @return array<string, array{payload: string, data: string}>
     */
    public function knownState(): array
    {
        return $this->known;
    }

    /**
     * @param  array<string, array{payload: string, data: string}>  $state
     */
    public function restoreKnownState(array $state): void
    {
        $this->known = $state;
    }

    /**
     * The session values without `_previous` and the flash bookkeeping, which
     * the framework rewrites on every save. Flash messages keep their values at
     * the top level, so a new one still shows as a change.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function withoutFrame(array $values): array
    {
        unset($values['_previous'], $values['_flash']);

        // Key order must not count as a change.
        ksort($values);

        return $values;
    }
}
