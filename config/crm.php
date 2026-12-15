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
| `modules` lists the sidebar modules whose users may change that data:
| a save is accepted when the signed-in user has Add, Edit or Delete
| permission on at least one of them (same permission matrix as the
| Users & Roles screen). Super Admins may change everything.
|
*/

return [

    'settings_table' => 'app_settings',

    'collections' => [
        // Students & academics
        'students' => ['table' => 'students', 'type' => 'list', 'unique' => 'stId',
            'modules' => ['students', 'admissions', 'academics', 'idCards', 'alumni', 'fees', 'discounts', 'studentLedger', 'custody']],
        'attendance' => ['table' => 'student_attendance', 'type' => 'map', 'modules' => ['attendance']],
        'custodyItems' => ['table' => 'custody_items', 'type' => 'list', 'modules' => ['custody']],
        'custodyEvents' => ['table' => 'custody_events', 'type' => 'list', 'modules' => ['custody']],

        // Accounts & fees
        'invoices' => ['table' => 'invoices', 'type' => 'list', 'unique' => 'invoiceNo',
            'modules' => ['fees', 'studentLedger', 'discounts', 'reminders', 'students', 'admissions', 'idCards', 'academics']],
        'payments' => ['table' => 'payments', 'type' => 'list', 'link' => 'invoiceId', 'modules' => ['fees', 'studentLedger']],
        'receiptLinks' => ['table' => 'receipt_links', 'type' => 'map', 'modules' => ['fees', 'studentLedger']],

        // Admissions
        'admissions' => ['table' => 'admissions', 'type' => 'list', 'modules' => ['admissions', 'marketing']],

        // Employees / HR
        'staff' => ['table' => 'staff', 'type' => 'list', 'modules' => ['staff', 'empAttendance', 'empLeave', 'empLoans']],
        'staffAttendance' => ['table' => 'staff_attendance', 'type' => 'map', 'modules' => ['empAttendance', 'empLeave']],
        'staffLeaves' => ['table' => 'staff_leaves', 'type' => 'list', 'modules' => ['empLeave']],
        'staffLoans' => ['table' => 'staff_loans', 'type' => 'list', 'modules' => ['empLoans']],

        // Certificate & training
        'nonDegreePrograms' => ['table' => 'training_programs', 'type' => 'list', 'modules' => ['trainingPrograms', 'finance']],
        'nonDegreeParticipants' => ['table' => 'training_participants', 'type' => 'list', 'modules' => ['trainingPrograms', 'finance']],
        'nonDegreeTransactions' => ['table' => 'training_transactions', 'type' => 'list',
            'modules' => ['trainingPrograms', 'projects', 'finance', 'inventory', 'marketing', 'institutionExpenses']],

        // Projects, inventory, marketing
        'cpiProjects' => ['table' => 'projects', 'type' => 'list', 'modules' => ['projects', 'finance']],
        'inventoryItems' => ['table' => 'inventory_items', 'type' => 'list', 'modules' => ['inventory', 'marketing']],
        'inventoryMoves' => ['table' => 'inventory_moves', 'type' => 'list', 'modules' => ['inventory', 'marketing']],
        'marketingContacts' => ['table' => 'marketing_contacts', 'type' => 'list', 'modules' => ['marketing', 'admissions']],
        'marketingCampaigns' => ['table' => 'marketing_campaigns', 'type' => 'list', 'modules' => ['marketing']],
        'marketingActivities' => ['table' => 'marketing_activities', 'type' => 'list', 'modules' => ['marketing']],
        'marketingTouches' => ['table' => 'marketing_touches', 'type' => 'list', 'modules' => ['marketing', 'admissions']],

        // Institutional expenses
        'institutionExpenses' => ['table' => 'institution_expenses', 'type' => 'list',
            'modules' => ['institutionExpenses', 'inventory', 'marketing', 'finance']],
        'institutionExpensePayments' => ['table' => 'institution_expense_payments', 'type' => 'list',
            'modules' => ['institutionExpenses', 'inventory', 'marketing', 'finance']],

        // Users, roles & audit (Super Admin only, see super_only_keys)
        'roleUsers' => ['table' => 'role_users', 'type' => 'list', 'modules' => []],
        'permissionAudit' => ['table' => 'permission_audit', 'type' => 'list', 'modules' => []],
    ],

    // Settings rows: which modules may change them. Unlisted keys need Settings.
    'setting_modules' => [
        'fees' => ['settings', 'fees'],
        'feePolicy' => ['settings', 'fees'],
        'attendanceCalendar' => ['attendance', 'settings'],
        'idCardSettings' => ['idCards', 'settings'],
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

    // How often an open page fetches other users' changes (seconds).
    'poll_seconds' => (int) env('CRM_POLL_SECONDS', 15),

    // Built-in roles (custom roles live in the customRoles setting).
    'builtin_roles' => ['super', 'admin', 'accounts', 'admission', 'teacher'],

];
