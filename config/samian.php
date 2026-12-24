<?php

/*
 * Samian application limits (E01-REQ-35). Defaults follow the E01-S9 ticket.
 * Each can be overridden with an environment variable. An empty, zero,
 * negative or non-numeric value falls back to its default.
 */

$positive = static fn (string $key, int $default): int => (int) filter_var(
    env($key, $default),
    FILTER_VALIDATE_INT,
    ['options' => ['default' => $default, 'min_range' => 1]],
);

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
