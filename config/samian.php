<?php

/*
 * Samian application limits (E01-REQ-35). Defaults follow the E01-S9 ticket
 * and can be overridden with environment variables. Winston's ADR-0005
 * amendment takes precedence when it sets other values.
 */

return [

    'login_throttle' => [
        // Failed logins per normalized email plus client IP.
        'per_email_and_ip' => (int) env('SAMIAN_LOGIN_MAX_PER_EMAIL_IP', 5),
        // Failed logins per client IP across all emails.
        'per_ip' => (int) env('SAMIAN_LOGIN_MAX_PER_IP', 30),
        'decay_seconds' => 60,
    ],

    'workspace_switch_throttle' => [
        // Shared by POST /choose-workspace and POST /t/{tenant}/switch, per user.
        'per_user' => (int) env('SAMIAN_SWITCH_MAX_PER_USER', 30),
        'decay_seconds' => 60,
    ],

];
