<?php

/*
|--------------------------------------------------------------------------
| CPI CRM data collections
|--------------------------------------------------------------------------
|
| Each key of the browser-side `db` object that holds many records gets its
| own MySQL table, one row per record:
|
|   list => an array of records (row order kept in `position`,
|           `record_key` is the record's `id`)
|   map  => an object of key => value pairs (`record_key` is the key,
|           e.g. "ST260001|2026-12-01" for attendance)
|
| Every other key (fees, feePolicy, roleMatrix, idCardSettings, ...) is
| stored as one row in the `app_settings` table.
|
| `unique` names a field that must not repeat (invoice no., student ST ID);
| `link` names a field kept in an indexed column (payment → invoice).
|
| Who may see and change each collection: config/crm_access.php.
|
*/

return [

    'settings_table' => 'app_settings',

    'collections' => [
        // Students & academics
        'students' => ['table' => 'students', 'type' => 'list', 'unique' => 'stId'],
        'attendance' => ['table' => 'student_attendance', 'type' => 'map'],
        'custodyItems' => ['table' => 'custody_items', 'type' => 'list', 'owner' => 'studentId'],
        'custodyEvents' => ['table' => 'custody_events', 'type' => 'list', 'owner' => 'studentId'],

        // Accounts & fees
        'invoices' => ['table' => 'invoices', 'type' => 'list', 'unique' => 'invoiceNo', 'owner' => 'studentId'],
        'payments' => ['table' => 'payments', 'type' => 'list', 'link' => 'invoiceId'],
        'receiptLinks' => ['table' => 'receipt_links', 'type' => 'map'],

        // Admissions
        'admissions' => ['table' => 'admissions', 'type' => 'list'],

        // Employees / HR
        'staff' => ['table' => 'staff', 'type' => 'list'],
        'staffAttendance' => ['table' => 'staff_attendance', 'type' => 'map'],
        'staffLeaves' => ['table' => 'staff_leaves', 'type' => 'list'],
        'staffLoans' => ['table' => 'staff_loans', 'type' => 'list'],

        // Certificate & training
        'nonDegreePrograms' => ['table' => 'training_programs', 'type' => 'list'],
        'nonDegreeParticipants' => ['table' => 'training_participants', 'type' => 'list'],
        'nonDegreeTransactions' => ['table' => 'training_transactions', 'type' => 'list'],

        // Projects, inventory, marketing
        'cpiProjects' => ['table' => 'projects', 'type' => 'list'],
        'inventoryItems' => ['table' => 'inventory_items', 'type' => 'list'],
        'inventoryMoves' => ['table' => 'inventory_moves', 'type' => 'list'],
        'marketingContacts' => ['table' => 'marketing_contacts', 'type' => 'list'],
        'marketingCampaigns' => ['table' => 'marketing_campaigns', 'type' => 'list'],
        'marketingActivities' => ['table' => 'marketing_activities', 'type' => 'list'],
        'marketingTouches' => ['table' => 'marketing_touches', 'type' => 'list'],

        // Institutional expenses
        'institutionExpenses' => ['table' => 'institution_expenses', 'type' => 'list'],
        'institutionExpensePayments' => ['table' => 'institution_expense_payments', 'type' => 'list'],

        // Users, roles & audit (Super Admin only, see super_only_keys)
        'roleUsers' => ['table' => 'role_users', 'type' => 'list'],
        'permissionAudit' => ['table' => 'permission_audit', 'type' => 'list'],
    ],

    // Written by the app itself on load (schema version flags): any signed-in user.
    'open_keys' => ['version', 'demo'],

    // Users, roles and permissions: only a Super Admin may change these.
    'super_only_keys' => ['roleUsers', 'roleMatrix', 'userOverrides', 'customRoles', 'permissionAudit'],

    // First start of an empty database: fill it with sample students/bills/staff?
    // Keep false in production so the institute starts with clean data.
    'sample_data' => (bool) env('CRM_SAMPLE_DATA', true),

    // One-time /setup page (create the first Super Admin without a terminal).
    // Works only while CRM_SETUP_TOKEN is set and no account has a password yet.
    'setup_token' => env('CRM_SETUP_TOKEN'),

    // Daily database backups (storage/app/backups); how many to keep.
    'backup_keep' => (int) env('CRM_BACKUP_KEEP', 14),

    // Second copy of every backup (another disk or a synced folder), so one failure cannot take both.
    'backup_copy_dir' => env('CRM_BACKUP_COPY_DIR'),

    // Set: backups are encrypted with this password (cpi:backup-open reads them). Keep a copy of it off the server.
    'backup_password' => env('CRM_BACKUP_PASSWORD'),

    // Two-step sign-in (authenticator app). Off: never asked for, and its pages and links are hidden.
    'two_factor' => (bool) env('CRM_TWO_FACTOR', false),

    // With it on: Super Admins must set it up before they can work.
    'require_two_factor' => (bool) env('CRM_REQUIRE_2FA', true),

    // Antivirus program for uploaded documents: full path of MpCmdRun.exe, clamscan or clamdscan. Empty = off.
    'virus_scanner' => env('CRM_VIRUS_SCANNER'),

    // Encrypted inside the stored records (App\Support\Sealed).
    'sealed' => [
        'students' => ['phone', 'profile.nid', 'profile.fatherPhone', 'profile.motherPhone', 'profile.guardianPhone', 'alumni.contactPhone'],
        'custodyEvents' => ['recipientPhone'],
        'staff' => ['phone', 'emergencyContact'],
        'admissions' => ['phone'],
        'nonDegreeParticipants' => ['phone'],
        'marketingContacts' => ['phone'],
    ],

    // Days the activity log is kept.
    'activity_days' => (int) env('CRM_ACTIVITY_DAYS', 365),

    // How often an open page fetches other users' changes (seconds).
    'poll_seconds' => (int) env('CRM_POLL_SECONDS', 15),

    // Built-in roles (custom roles live in the customRoles setting).
    'builtin_roles' => ['super', 'admin', 'accounts', 'admission', 'teacher'],

];
