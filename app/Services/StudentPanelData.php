<?php

namespace App\Services;

use App\Support\Sealed;
use Illuminate\Support\Facades\DB;

/**
 * Everything one student may see about themself, read through indexed
 * columns only (record_key, owner_ref, link_ref), so it stays quick with
 * thousands of students. Figures follow the portal's own rules in app.js
 * (billTotal / due / studentAttendanceStats).
 */
class StudentPanelData
{
    public function forStudent(string $key): ?array
    {
        $row = DB::table('students')->where('record_key', $key)->value('data');
        $student = $row ? json_decode(Sealed::open($row), true) : null;
        if (! is_array($student)) {
            return null;
        }

        return [
            'student' => $student,
            'fees' => $this->fees($key),
            'attendance' => $this->attendance($key),
            'results' => $this->results($student),
        ];
    }

    private function fees(string $key): array
    {
        $invoices = DB::table('invoices')->where('owner_ref', $key)->pluck('data')
            ->map(fn ($j) => json_decode($j, true))->filter(fn ($i) => is_array($i) && ($i['studentId'] ?? null) === $key)->values();
        $ids = $invoices->pluck('id')->map(fn ($v) => (string) $v)->all();

        $payments = collect();
        foreach (array_chunk($ids, 500) as $chunk) {
            $payments = $payments->merge(DB::table('payments')->whereIn('link_ref', $chunk)->pluck('data')
                ->map(fn ($j) => json_decode($j, true))->filter(fn ($p) => is_array($p)));
        }
        $paidBy = [];
        foreach ($payments as $p) {
            $paidBy[(string) ($p['invoiceId'] ?? '')] = ($paidBy[(string) ($p['invoiceId'] ?? '')] ?? 0) + (float) ($p['amount'] ?? 0);
        }

        $bills = $invoices->map(function ($inv) use ($paidBy) {
            $base = (float) ($inv['baseAmount'] ?? $inv['amount'] ?? 0);
            $total = max(0, $base - (float) ($inv['discountAmount'] ?? 0) + (float) ($inv['fineAmount'] ?? 0));
            $paid = $paidBy[(string) $inv['id']] ?? 0;

            return [
                'no' => (string) ($inv['invoiceNo'] ?? $inv['id']),
                'type' => (string) ($inv['type'] ?? ''),
                'period' => (string) ($inv['period'] ?? ''),
                'dueDate' => (string) ($inv['dueDate'] ?? ''),
                'total' => $total,
                'paid' => $paid,
                'due' => max(0, $total - $paid),
            ];
        })->sortByDesc(fn ($b) => $b['dueDate'].'|'.$b['no'])->values()->all();

        $byInvoice = $invoices->keyBy(fn ($i) => (string) $i['id']);
        $paymentRows = $payments->map(fn ($p) => [
            'date' => (string) ($p['date'] ?? ''),
            'amount' => (float) ($p['amount'] ?? 0),
            'method' => (string) ($p['method'] ?? ''),
            'invoice' => (string) ($byInvoice[(string) ($p['invoiceId'] ?? '')]['invoiceNo'] ?? ''),
            'type' => (string) ($byInvoice[(string) ($p['invoiceId'] ?? '')]['type'] ?? ''),
        ])->sortByDesc('date')->values()->all();

        return [
            'bills' => $bills,
            'payments' => $paymentRows,
            'total' => array_sum(array_column($bills, 'total')),
            'paid' => array_sum(array_column($bills, 'paid')),
            'due' => array_sum(array_column($bills, 'due')),
        ];
    }

    private function attendance(string $key): array
    {
        $raw = DB::table(config('crm.settings_table'))->where('setting_key', 'attendanceCalendar')->value('value');
        $calendar = $raw ? (json_decode($raw, true) ?: []) : [];
        $weeklyOff = array_map('intval', (array) ($calendar['weeklyOff'] ?? [5, 6]));
        $overrides = (array) ($calendar['overrides'] ?? []);
        $today = now()->toDateString();

        $prefix = addcslashes($key, '%_\\').'|';
        $marks = DB::table('student_attendance')->where('record_key', 'like', $prefix.'%')->pluck('data', 'record_key');

        $counts = ['P' => 0, 'A' => 0, 'L' => 0];
        $days = [];
        foreach ($marks as $rk => $json) {
            $date = substr($rk, strlen($key) + 1);
            $mark = json_decode($json, true);
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > $today || ! isset($counts[$mark])) {
                continue;
            }
            $override = $overrides[$date]['mode'] ?? null;
            $open = in_array($override, ['off', 'class', 'special'], true)
                ? $override === 'class'
                : ! in_array((int) date('w', strtotime($date.' 12:00:00')), $weeklyOff, true);
            if (! $open) {
                continue;
            }
            $counts[$mark]++;
            $days[$date] = $mark;
        }
        krsort($days);
        $recorded = array_sum($counts);

        return [
            'present' => $counts['P'],
            'late' => $counts['L'],
            'absent' => $counts['A'],
            'recorded' => $recorded,
            'pct' => $recorded ? (int) round(($counts['P'] + $counts['L']) * 100 / $recorded) : null,
            'recent' => array_slice($days, 0, 30, true),
        ];
    }

    private function results(array $student): array
    {
        $out = [];
        foreach ((array) ($student['results'] ?? []) as $sem => $r) {
            if (is_array($r)) {
                $out[(int) $sem] = [
                    'gpa' => is_numeric($r['gpa'] ?? null) ? (float) $r['gpa'] : null,
                    'failed' => (int) ($r['failed'] ?? 0),
                    'passed' => (bool) ($r['passed'] ?? false),
                    'date' => (string) ($r['date'] ?? ''),
                ];
            }
        }
        ksort($out);

        return $out;
    }
}
