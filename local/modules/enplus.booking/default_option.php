<?php
declare(strict_types=1);

// Default values for module options (L-01..L-07 and other settings)
// Change via admin panel → Module settings, NOT by editing this file
$enplus_booking_default_option = [
    // Booking limits
    'limit_max_cards'       => 6,     // L-01: max active cards per owner
    'limit_horizon_days'    => 7,     // L-02: booking horizon T+N days
    'limit_active_bookings' => 1,     // L-03: one active booking per user
    'limit_form_timeout'    => 1800,  // L-04: form TTL in seconds (30 min)
    'limit_deadline_hour'   => 16,    // L-05: today booking deadline (16:00 MSK)

    // Issue window (physical regulation, not enforced by system)
    'issue_window_start'    => '14:00', // L-06
    'issue_window_end'      => '18:00', // L-06

    // Return deadline
    'return_deadline_hour'  => 12,    // L-07: return by 12:00 next workday

    // Contacts (fill before testing notifications, OQ-4)
    'contact_name'          => '',    // Responsible person name
    'contact_email'         => '',    // Responsible person email
    'backup_email'          => '',    // Backup admin email
    'issue_location'        => '',    // Card issue location (OQ-4)
    'return_location'       => '',    // Card return location; issue location is used when empty

    // Access roles (empty until real Bitrix group IDs are configured on the server)
    'access_r2_group_ids'   => '',    // CSV of additional R2/R3 Bitrix group IDs

    // Phase 2
    'vk_emails'             => '[]',  // JSON array of VK group emails
    'archive_days'          => 7,     // Days before archiving expired bookings

    // Mail localization
    'mail_site_id'          => 's1',  // Bitrix site LID used by mail events and templates
    'mail_language_id'      => 'ru',  // Bitrix LANGUAGE_ID used by mail event types and queue

    // Public page authentication
    'login_page_url'         => '/auth/', // Local login path; absolute and protocol-relative URLs are rejected
    'login_redirect_param'   => 'redirect', // Query parameter containing the encoded local return URI

    // Agent control
    'use_cagent_scheduler'  => 'Y',   // Y = register CAgent jobs; N = external CLI cron only
    'mail_cron_max_batches' => 40,    // Maximum CEvent::ExecuteEvents calls per CLI run
    'agent_dry_run'         => 'N',   // Y = dry run (no actual sends/changes)
    'agent_notif_last_run'  => '',    // Heartbeat: last notification agent run
    'agent_overdue_last_run'=> '',    // Heartbeat: last overdue agent run
];
