<?php

declare(strict_types=1);

// Isolated defaults for [ASSUMED D-xx] items (docs/SPEC.md §3). Change here, not in code.
return [
    // D-15: months after the offboarding end date before personal data is anonymised.
    // The live value is a spatie/laravel-settings setting; this is its seed default.
    'anonymize_after_months' => 2,

    // D-08: leave carry-over between years is a per-country policy option, off by default.
    'leave_carry_over_default' => false,

    // D-08/BR-18: prorated leave rounds to the nearest half day.
    'leave_rounding_step' => 0.5,

    // D-08: default working week (ISO weekdays, 1 = Monday), configurable per country.
    'default_working_days' => [1, 2, 3, 4, 5],

    // D-72: the daily job that reminds the approver and escalates a request still pending near its start date.
    'leave_reminder' => [
        'days_before' => 2,         // remind the approver when a request is still pending this many days before it starts
        'run_at' => '09:00',        // time of the daily run, in the timezone below
        'timezone' => 'Europe/Tirane',
    ],

    // D-84: the twice-daily job that approves leave nobody decided before its first day passed.
    'leave_auto_approve' => [
        'enabled' => true,          // false brings back D-72: a request nobody decides stays pending and overdue
        'first_run_hour' => 1,      // the two daily runs, in the timezone below (hour 0-23), 12 hours apart
        'second_run_hour' => 13,
        'timezone' => 'Europe/Tirane',
    ],

    // D-81: the daily job that reminds an assignee of a task that is almost due.
    'task_due_reminder' => [
        'days_before' => 1,         // remind this many days before the due date (the leave reminder uses 2, D-72)
        'run_at' => '09:00',        // time of the daily run, in the timezone below
        'timezone' => 'Europe/Tirane',
    ],

    // D-100: the daily reminder about the previous working day with missing hours, and the weekly summary for managers.
    'missing_hours_reminder' => [
        'run_at' => '09:00',        // time of the daily run, in the timezone below
        'timezone' => 'Europe/Tirane',
    ],
    'missing_hours_summary' => [
        'weekday' => 1,             // day of the weekly run, 0 (Sunday) to 6 (Saturday); 1 is Monday
        'run_at' => '09:30',        // time of the weekly run, in the timezone below
        'timezone' => 'Europe/Tirane',
    ],

    // D-76: the daily job that emails a thank-you to a person on their last working day.
    'offboarding_thanks' => [
        'run_at' => '09:00',        // time of the daily run, in the timezone below
        'timezone' => 'Europe/Tirane',
    ],

    // D-42: longest span (in calendar days) one leave request may cover; a guard against typos such as a wrong year.
    'leave_max_request_days' => 366,

    // D-48: choices offered in the HR form. The columns stay free text (D-19): an old or imported value outside
    // these lists is still shown and kept. Change the lists here.
    'source_of_hire_options' => [
        'Referral', 'LinkedIn', 'Company website', 'Job board', 'Recruitment agency', 'University or campus',
        'Social media', 'Walk-in', 'Internal transfer', 'Other',
    ],
    'emergency_contact_relationships' => [
        'Spouse', 'Partner', 'Mother', 'Father', 'Brother', 'Sister', 'Son', 'Daughter', 'Grandparent', 'Friend', 'Other',
    ],

    // D-52: expense receipts live on a private disk; one image or PDF per expense.
    'expenses' => [
        'disk' => 'local',
        'receipt_max_kb' => 5120,
    ],

    // BR-04: maximum minutes one user may log per calendar date.
    'max_log_minutes_per_day' => 24 * 60,

    // D-78: the dashboard shows the leave balance of this one leave type (leave_types.name); sick leave and the
    // other balance types are not added to it. No such type, or an inactive one, shows "—".
    'dashboard' => [
        'leave_type' => 'annual_leave',
    ],

    // D-79: the Hierarchy page stops this many levels below a root; a manager cycle can never run it away.
    'hierarchy_max_depth' => 20,

    // D-89: the org chart opens this many levels below each top person; deeper levels open on a click.
    'hierarchy_open_levels' => 2,

    // D-01: technology level scale.
    'technology_level_min' => 1,
    'technology_level_max' => 10,

    // ADR-0005 / D-26: two-factor authentication (TOTP). These are the seed defaults; the superadmin
    // changes them live on the Two-factor settings page (security settings group).
    'two_factor' => [
        'enabled' => true,          // global switch: users may enrol in 2FA
        'required' => false,        // when true, every user must enrol after the grace period
        'grace_days' => 14,         // days users have to enrol once 2FA becomes required
    ],

    // BR-33: exports run on the queue and are written to the private disk.
    'exports' => [
        'disk' => 'local',
        'keep_days' => 7,       // files are deleted this many days after completion
    ],

    // D-38: the session key that holds the impersonator's user id while someone acts as another user.
    // Matches the default of lab404/laravel-impersonate ('impersonated_by'); keep them in sync.
    'impersonation' => [
        'session_key' => 'impersonated_by',
    ],

    // D-61: the optional country lookup on the "New country" form (ADR-0011). Only the typed name leaves the app.
    'country_directory' => [
        'base_url' => env('COUNTRY_DIRECTORY_URL', 'https://countries.dev'),
        'timeout' => 5,         // seconds; a slow answer is treated as no answer
        'cache_hours' => 24,
    ],

    // D-58: the first superadmin, always created by SuperadminSeeder. The defaults match the seeded
    // superadmin@test.com login of RoleUsersSeeder; set both variables on every real deployment.
    'superadmin' => [
        'email' => env('SUPERADMIN_EMAIL', 'superadmin@test.com'),
        'password' => env('SUPERADMIN_PASSWORD', '12345678'),
    ],

    // D-91: Financials. A person's hourly cost is their monthly salary divided by the working time of the month
    // (working days minus public holidays, times the hours below). A person with no country uses the fallback.
    'financials' => [
        'hours_per_working_day' => 8,
        'fallback_hours_per_month' => 160,
    ],

    // D-99: the daily working time in minutes. Everyone who is not part-time (and a part-time person with none
    // recorded yet) is expected to log the default. A part-time person picks one of the listed values.
    'working_time' => [
        'default_daily_minutes' => 480,
        'part_time_daily_minutes' => [60, 120, 180, 240, 300, 360, 420],
    ],

    // D-93: the MCP endpoint (/mcp). The budget is per access token; D-95 adds one per IP before authentication.
    'mcp' => [
        'requests_per_minute' => 60,
        'requests_per_minute_per_ip' => 600,
    ],
];
