<?php

/*
|--------------------------------------------------------------------------
| Who may see and change which data
|--------------------------------------------------------------------------
|
| Checked on the server for everyone except Super Admins (App\Services\CrmAccess).
| "module.op" uses the same matrix as the Users & Roles screen.
|
|   read    module names: View on any of them sends the data to the page
|   linked  module names that only get the rows they created through another
|           module (e.g. Marketing sees marketing expenses, not salaries)
|   create / edit / delete   permissions, any one is enough ([] = Super Admin only)
|   fields  permissions of single fields; other fields need `edit`
|
| A screen that writes to a new place must be listed here, or its save is refused.
|
*/

$void = fn (string ...$p) => ['voided' => $p, 'voidedAt' => $p];

return [

    'collections' => [
        'students' => [
            'read' => ['students', 'studentAccounts', 'completed', 'disabledStudents', 'custody', 'idCards', 'attendance', 'academics',
                'alumni', 'fees', 'discounts', 'studentLedger', 'reminders', 'admissions', 'reports'],
            'create' => ['students.create', 'studentAccounts.create', 'admissions.edit'],
            'edit' => ['students.edit'],
            'delete' => ['students.delete'],
            'fields' => [
                'semester' => ['students.edit', 'academics.edit'],
                'status' => ['students.edit', 'academics.edit', 'idCards.edit', 'disabledStudents.edit'],
                'results' => ['academics.edit'],
                'promotionHistory' => ['academics.edit'],
                'alumni' => ['alumni.edit', 'academics.edit'],
                'admissionConfirmed' => ['students.edit', 'idCards.edit'],
                'confirmedAt' => ['students.edit', 'idCards.edit'],
                'lifecycleHistory' => ['disabledStudents.edit'],
                'disabledInfo' => ['disabledStudents.edit'],
                'discounts' => ['discounts.edit'],
                'customFees' => ['studentLedger.edit'],
                'semesterFeeStartMonth' => ['studentLedger.edit'],
            ],
            // Not allowed on a new student without the permission above.
            'guard_on_create' => ['results', 'promotionHistory', 'alumni', 'lifecycleHistory', 'disabledInfo', 'discounts', 'customFees'],
            // The page fills these in when missing; not a change by the user.
            'defaults' => ['discounts', 'promotionHistory', 'semesterFeeStartMonth', 'admissionConfirmed', 'confirmedAt', 'stId', 'alumni', 'createdBy'],
        ],
        'attendance' => [
            'read' => ['attendance', 'academics', 'reports'],
            'create' => ['attendance.create', 'attendance.edit'], 'edit' => ['attendance.edit'], 'delete' => ['attendance.edit', 'attendance.delete'],
        ],
        'custodyItems' => [
            'read' => ['custody'],
            'create' => ['custody.create'], 'edit' => ['custody.edit'], 'delete' => ['custody.delete'],
            'defaults' => ['editHistory'],
        ],
        'custodyEvents' => [
            'read' => ['custody'],
            'create' => ['custody.create', 'custody.edit'], 'edit' => [], 'delete' => [],
        ],

        'invoices' => [
            'read' => ['fees', 'discounts', 'studentLedger', 'reminders', 'reports'],
            'create' => ['fees.create'], 'edit' => ['fees.edit'], 'delete' => ['fees.delete'],
            'fields' => [
                'fineAmount' => ['fees.edit', 'fees.create'],
                'discountAmount' => ['fees.edit', 'discounts.edit'],
                'adjustments' => ['fees.edit', 'fees.create', 'discounts.edit'],
            ],
            'defaults' => ['adjustments', 'invoiceNo'],
        ],
        'payments' => [
            'read' => ['fees', 'discounts', 'studentLedger', 'reminders', 'reports'],
            'create' => ['fees.create'], 'edit' => ['fees.edit'], 'delete' => ['fees.delete'],
        ],
        'receiptLinks' => [
            'read' => ['fees', 'studentLedger'],
            'create' => ['fees.create', 'fees.edit'], 'edit' => ['fees.create', 'fees.edit'], 'delete' => ['fees.create', 'fees.edit'],
        ],

        'admissions' => [
            'read' => ['admissions', 'marketing'],
            'create' => ['admissions.create'], 'edit' => ['admissions.edit'], 'delete' => ['admissions.delete'],
        ],

        'staff' => [
            'read' => ['staff', 'empAttendance', 'empLeave', 'empLoans', 'institutionExpenses'],
            'create' => ['staff.create'], 'edit' => ['staff.edit'], 'delete' => ['staff.delete'],
            'defaults' => ['leaveQuota', 'photo'],
        ],
        'staffAttendance' => [
            'read' => ['empAttendance', 'staff'],
            'create' => ['empAttendance.create', 'empAttendance.edit'], 'edit' => ['empAttendance.edit'], 'delete' => ['empAttendance.edit', 'empAttendance.delete'],
        ],
        'staffLeaves' => [
            'read' => ['empLeave', 'empAttendance', 'staff'],
            'create' => ['empLeave.create'], 'edit' => ['empLeave.edit'], 'delete' => ['empLeave.delete'],
        ],
        'staffLoans' => [
            'read' => ['empLoans', 'staff'],
            'create' => ['empLoans.create'], 'edit' => ['empLoans.edit'], 'delete' => ['empLoans.delete'],
            // Adding needs create, voiding needs delete; see CrmAccess::repaymentsAllowed().
            'fields' => ['repayments' => ['empLoans.create', 'empLoans.delete']],
            'defaults' => ['repayments'],
        ],

        'nonDegreePrograms' => [
            'read' => ['trainingPrograms', 'finance', 'projects', 'inventory', 'marketing', 'reports'],
            'create' => ['trainingPrograms.create'], 'edit' => ['trainingPrograms.edit'], 'delete' => ['trainingPrograms.delete'],
        ],
        'nonDegreeParticipants' => [
            'read' => ['trainingPrograms', 'finance', 'reports'],
            'create' => ['trainingPrograms.create'], 'edit' => ['trainingPrograms.edit'], 'delete' => ['trainingPrograms.delete'],
        ],
        'nonDegreeTransactions' => [
            'read' => ['finance', 'trainingPrograms', 'projects', 'reports'],
            'linked' => ['marketing'],
            'create' => ['finance.create', 'trainingPrograms.create', 'projects.create', 'marketing.create'],
            'edit' => ['finance.edit'], 'delete' => ['finance.delete'],
            'fields' => $void('finance.delete', 'marketing.delete'),
            'defaults' => ['voided'],
        ],
        'cpiProjects' => [
            'read' => ['projects', 'finance', 'inventory', 'marketing', 'reports'],
            'create' => ['projects.create'], 'edit' => ['projects.edit'], 'delete' => ['projects.delete'],
        ],
        'inventoryItems' => [
            'read' => ['inventory', 'marketing', 'projects'],
            'create' => ['inventory.create'], 'edit' => ['inventory.edit'], 'delete' => ['inventory.delete'],
            'fields' => ['unitCost' => ['inventory.edit', 'inventory.create']],
        ],
        'inventoryMoves' => [
            'read' => ['inventory', 'marketing', 'projects'],
            'create' => ['inventory.create', 'marketing.create'], 'edit' => ['inventory.edit'], 'delete' => ['inventory.delete'],
            'fields' => $void('inventory.delete', 'marketing.delete'),
        ],
        'marketingContacts' => [
            'read' => ['marketing'],
            'create' => ['marketing.create'], 'edit' => ['marketing.edit'], 'delete' => ['marketing.delete'],
            'fields' => array_fill_keys(['stage', 'nextFollowUp', 'updatedAt'], ['marketing.edit', 'marketing.create']),
        ],
        'marketingCampaigns' => [
            'read' => ['marketing', 'projects'],
            'create' => ['marketing.create'], 'edit' => ['marketing.edit'], 'delete' => ['marketing.delete'],
        ],
        'marketingActivities' => [
            'read' => ['marketing', 'projects'],
            'create' => ['marketing.create'], 'edit' => ['marketing.edit'], 'delete' => ['marketing.delete'],
            'fields' => $void('marketing.delete'),
        ],
        'marketingTouches' => [
            'read' => ['marketing'],
            'create' => ['marketing.create'], 'edit' => ['marketing.edit'], 'delete' => ['marketing.delete'],
        ],

        'institutionExpenses' => [
            'read' => ['institutionExpenses', 'finance', 'reports'],
            'linked' => ['marketing', 'inventory'],
            'create' => ['institutionExpenses.create', 'inventory.create', 'marketing.create'],
            'edit' => ['institutionExpenses.edit'], 'delete' => ['institutionExpenses.delete'],
            'fields' => $void('institutionExpenses.delete', 'marketing.delete'),
            'defaults' => ['voided'],
        ],
        'institutionExpensePayments' => [
            'read' => ['institutionExpenses', 'finance', 'reports'],
            'linked' => ['marketing', 'inventory'],
            'create' => ['institutionExpenses.create', 'inventory.create', 'marketing.create'],
            'edit' => ['institutionExpenses.edit'], 'delete' => ['institutionExpenses.delete'],
            'fields' => $void('institutionExpenses.delete', 'marketing.delete'),
            'defaults' => ['voided'],
        ],
    ],

    // Single-value settings. Anything not listed needs settings.edit.
    'settings' => [
        'fees' => ['settings.edit'],
        'feePolicy' => ['settings.edit'],
        'attendanceCalendar' => ['attendance.edit', 'settings.edit'],
        'idCardSettings' => ['idCards.edit', 'settings.edit'],
    ],

    /*
    | Student details that are left out for staff who do not need them.
    | `full` shows the whole record; otherwise each group needs View on one module.
    */
    'student_details' => [
        'full' => ['students.edit', 'students.create', 'admissions.view', 'idCards.view'],
        'phone' => ['fees', 'reminders', 'studentLedger', 'studentAccounts', 'alumni', 'custody', 'reports'],
        'email' => ['studentAccounts', 'alumni'],
        'money' => ['fees', 'discounts', 'studentLedger', 'reminders', 'reports'],
    ],
];
