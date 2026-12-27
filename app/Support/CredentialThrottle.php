<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * The login limits, taken before any password check (E01-REQ-35, E01-REQ-39).
 * Login and the registration form share the same counters, so neither form is a
 * way around the other (E01-REQ-49).
 */
final class CredentialThrottle
{
    /**
     * Takes one slot on the per-IP counter and one on the email counter. Every
     * request that reaches a password check holds both, so parallel requests
     * cannot all reach it. Known and unknown emails count the same.
     *
     * @param  bool  $busy  set when the refusal came from a busy store, not from a full counter
     * @return list<ThrottleSlot>|null the slots taken, or null when the attempt must be refused
     */
    public static function take(string $email, string $ip, bool &$busy = false): ?array
    {
        [$emailKey, $ipKey] = self::keys($email, $ip);
        $limits = config('samian.login_throttle');
        $decay = (int) $limits['decay_seconds'];

        // A locked email takes no IP slot (E01-REQ-39). Once its counter is
        // already full, refuse on a plain read before the per-IP slot is taken,
        // so a locked address does not use up the IP limit of other users. A
        // request that arrives while the counter is still below its limit takes
        // its IP slot as usual, and a busy read decides nothing; the locked
        // reservation below still has the final say.
        if (ThrottleReservation::alreadyFull($emailKey, (int) $limits['per_email_and_ip'])) {
            return null;
        }

        // The per-IP slot is taken first (E01-REQ-39). An address already over
        // its IP limit gets no email counter at all, so random emails from one
        // address can add at most the per-IP limit of new email rows per window.
        $ipSlot = ThrottleReservation::reserve($ipKey, $decay);

        if ($ipSlot->exceeds((int) $limits['per_ip'])) {
            $busy = ! $ipSlot->taken();
            ThrottleReservation::release($ipSlot);

            return null;
        }

        $emailSlot = ThrottleReservation::reserve($emailKey, $decay);

        if ($emailSlot->exceeds((int) $limits['per_email_and_ip'])) {
            // Refused before any check, so this attempt is not counted. Give back
            // only this request's own slots, and only in the window they were
            // taken in (E01-REQ-35). A slot from a window that has ended stays
            // counted there and never lowers the new window.
            $busy = ! $emailSlot->taken();
            ThrottleReservation::release($emailSlot);
            ThrottleReservation::release($ipSlot);

            return null;
        }

        return [$emailSlot, $ipSlot];
    }

    /**
     * A correct password gives back only the slots this request took, in the
     * window they were taken in. The counter is not cleared: the key lowercases
     * more than the account lookup does (non-ASCII letters too), so clearing it
     * would let one account's success reset another account's failures
     * (E01-REQ-35). Failures only count.
     *
     * @param  list<ThrottleSlot>  $slots
     */
    public static function giveBack(array $slots): void
    {
        foreach ($slots as $slot) {
            ThrottleReservation::release($slot);
        }
    }

    /**
     * Hashed keys: the normalized email plus IP, and the IP alone. Keys never
     * hold a plain email address.
     *
     * @return array{0: string, 1: string}
     */
    private static function keys(string $email, string $ip): array
    {
        $email = Str::lower(trim($email));

        return [
            'login:email-ip:'.hash('sha256', $email.'|'.$ip),
            'login:ip:'.hash('sha256', $ip),
        ];
    }
}
