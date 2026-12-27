<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * E01-REQ-61: emails that differ only by ASCII letter case are one Account.
 * Stored addresses are trimmed and lowercased, and a unique index on
 * lower(email) refuses a variant from any writer.
 *
 * Accounts that already share an address are never merged or removed here:
 * the migration stops, changes nothing, and names the user ids to resolve.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection('central');

        $db->transaction(function () use ($db): void {
            $shared = $db->select('SELECT group_concat(id) AS ids FROM users GROUP BY lower(trim(email)) HAVING count(*) > 1');

            if ($shared !== []) {
                // Ids only: an address must not reach the logs.
                throw new RuntimeException('USERS_EMAIL_CASE_COLLISION: these user ids share one address, resolve each group by hand, then migrate again: '
                    .implode(' | ', array_column($shared, 'ids')));
            }

            $db->statement('UPDATE users SET email = lower(trim(email)) WHERE email <> lower(trim(email))');
            $db->statement('CREATE UNIQUE INDEX users_email_lower_unique ON users (lower(email))');
        });
    }

    public function down(): void
    {
        DB::connection('central')->statement('DROP INDEX IF EXISTS users_email_lower_unique');
    }
};
