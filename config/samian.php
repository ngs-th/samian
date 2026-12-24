<?php

/*
 * Samian application limits (E01-REQ-35). Defaults follow the E01-S9 ticket.
 * Each can be overridden with an environment variable. An empty, zero,
 * negative or non-numeric value falls back to its default.
 */

$positive = static function (string $key, int $default): int {
    $raw = env($key);

    // env() turns "true", "false" and "null" into a boolean or null, which
    // filter_var() would read as 1 or as nothing. Only integer text counts.
    if (! is_string($raw)) {
        return $default;
    }

    return (int) filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['default' => $default, 'min_range' => 1]]);
};

return [

    'login_throttle' => [
        // Failed logins per normalized email plus client IP.
        'per_email_and_ip' => $positive('SAMIAN_LOGIN_MAX_PER_EMAIL_IP', 5),
        // Failed logins per client IP across all emails.
        'per_ip' => $positive('SAMIAN_LOGIN_MAX_PER_IP', 30),
        'decay_seconds' => 60,
    ],

    'workspace_switch_throttle' => [
        // Shared by POST /choose-workspace and POST /t/{tenant}/switch, per user.
        'per_user' => $positive('SAMIAN_SWITCH_MAX_PER_USER', 30),
        'decay_seconds' => 60,
    ],

];
