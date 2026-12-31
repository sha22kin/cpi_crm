@php
  use App\Support\Bi;
  $data = [
    'account' => ['লগইন ও অ্যাকাউন্ট', 'Sign-in & accounts'], 'students' => ['শিক্ষার্থী', 'Students'], 'attendance' => ['উপস্থিতি', 'Attendance'],
    'custodyItems' => ['জমা ডকুমেন্ট', 'Custody documents'], 'custodyEvents' => ['ডকুমেন্ট জমা ও উত্তোলন', 'Custody movements'],
    'invoices' => ['ফি বিল', 'Invoices'], 'payments' => ['ফি আদায়', 'Payments'], 'receiptLinks' => ['রসিদের লিংক', 'Receipt links'], 'admissions' => ['ভর্তি অনুসন্ধান', 'Admission leads'],
    'staff' => ['এমপ্লয়ি', 'Employees'], 'staffAttendance' => ['এমপ্লয়ি উপস্থিতি', 'Employee attendance'], 'staffLeaves' => ['ছুটি', 'Leave'], 'staffLoans' => ['এমপ্লয়ি লোন', 'Employee loans'],
    'nonDegreePrograms' => ['ট্রেনিং কোর্স', 'Training courses'], 'nonDegreeParticipants' => ['ট্রেনিং অংশগ্রহণকারী', 'Trainees'], 'nonDegreeTransactions' => ['অন্যান্য আয়–ব্যয়', 'Other income & expense'],
    'cpiProjects' => ['প্রজেক্ট', 'Projects'], 'inventoryItems' => ['স্টক আইটেম', 'Stock items'], 'inventoryMoves' => ['স্টক লেনদেন', 'Stock movements'],
    'marketingContacts' => ['মার্কেটিং যোগাযোগ', 'Marketing contacts'], 'marketingCampaigns' => ['ক্যাম্পেইন', 'Campaigns'], 'marketingActivities' => ['মার্কেটিং খরচ', 'Marketing costs'], 'marketingTouches' => ['যোগাযোগের রেকর্ড', 'Contact log'],
    'institutionExpenses' => ['প্রতিষ্ঠানের ব্যয়', 'Institution expenses'], 'institutionExpensePayments' => ['ব্যয় পরিশোধ', 'Expense payments'],
    'roleUsers' => ['ইউজার', 'Users'], 'roleMatrix' => ['রোলের অনুমতি', 'Role permissions'], 'userOverrides' => ['ইউজারের অনুমতি', 'User permissions'], 'customRoles' => ['নতুন রোল', 'Custom roles'],
    'fees' => ['ফি কাঠামো', 'Fee rates'], 'feePolicy' => ['বিলিং নিয়ম', 'Billing rules'], 'attendanceCalendar' => ['উপস্থিতি ক্যালেন্ডার', 'Attendance calendar'], 'idCardSettings' => ['আইডি কার্ড সেটিংস', 'ID card settings'],
  ];
  $actions = [
    'create' => ['যোগ', 'Added'], 'edit' => ['এডিট', 'Edited'], 'delete' => ['মুছেছে', 'Deleted'], 'replace' => ['পুরো ডেটা বদল', 'Replaced all'],
    'login' => ['লগইন', 'Signed in'], 'login_failed' => ['ভুল লগইন', 'Failed sign-in'], 'logout' => ['লগআউট', 'Signed out'],
    'password_changed' => ['নিজের পাসওয়ার্ড বদল', 'Changed own password'], 'password_set' => ['ইউজারের পাসওয়ার্ড সেট', 'Set a user password'], 'student_password_set' => ['শিক্ষার্থীর পাসওয়ার্ড সেট', 'Set a student password'],
    'student_active' => ['শিক্ষার্থীর লগইন চালু', 'Student login enabled'], 'student_suspended' => ['শিক্ষার্থী সাসপেন্ড', 'Student suspended'], 'student_blocked' => ['শিক্ষার্থী ব্লক', 'Student blocked'],
    'new_device' => ['নতুন ডিভাইস থেকে লগইন', 'New device'], 'locked' => ['অনেকবার ভুল পাসওয়ার্ড', 'Too many wrong passwords'], 'file_refused' => ['ঝুঁকিপূর্ণ ফাইল আটকানো', 'Unsafe file refused'],
    'two_factor_on' => ['২-ধাপ লগইন চালু', 'Two-step on'], 'two_factor_off' => ['২-ধাপ লগইন বন্ধ', 'Two-step off'],
  ];
  $fields = [
    'name' => ['নাম', 'Name'], 'status' => ['অবস্থা', 'Status'], 'semester' => ['সেমিস্টার', 'Semester'], 'technology' => ['টেকনোলজি', 'Technology'], 'roll' => ['রোল', 'Roll'], 'reg' => ['রেজিস্ট্রেশন', 'Registration'],
    'session' => ['সেশন', 'Session'], 'phone' => ['মোবাইল', 'Phone'], 'guardian' => ['অভিভাবক', 'Guardian'], 'profile' => ['ব্যক্তিগত তথ্য', 'Personal details'], 'uploads' => ['ছবি ও ফাইল', 'Photos & files'],
    'results' => ['রেজাল্ট', 'Results'], 'promotionHistory' => ['প্রমোশনের ইতিহাস', 'Promotion history'], 'discounts' => ['ছাড়', 'Discounts'], 'customFees' => ['নিজস্ব ফি', 'Custom fees'], 'amount' => ['টাকা', 'Amount'],
    'baseAmount' => ['মূল ফি', 'Base fee'], 'discountAmount' => ['ছাড়ের টাকা', 'Discount amount'], 'fineAmount' => ['জরিমানা', 'Fine'], 'adjustments' => ['সংশোধনের ইতিহাস', 'Adjustments'], 'dueDate' => ['শেষ তারিখ', 'Due date'],
    'type' => ['ধরন', 'Type'], 'date' => ['তারিখ', 'Date'], 'studentId' => ['শিক্ষার্থী', 'Student'], 'invoiceId' => ['বিল', 'Invoice'], 'value' => ['মান', 'Value'], 'voided' => ['বাতিল', 'Voided'], 'role' => ['রোল', 'Role'], 'active' => ['সক্রিয়', 'Active'],
    'semesterFeeStartMonth' => ['সেমিস্টার ফি শুরুর মাস', 'Semester fee start month'], 'confirmedAt' => ['নিশ্চিতের তারিখ', 'Confirmed on'], 'alumni' => ['এলামনাই তথ্য', 'Alumni details'], 'address' => ['ঠিকানা', 'Address'], 'email' => ['ইমেইল', 'E-mail'],
    'decidedAt' => ['সিদ্ধান্তের সময়', 'Decided on'], 'decidedBy' => ['সিদ্ধান্ত নিয়েছেন', 'Decided by'], 'description' => ['বিবরণ', 'Description'], 'title' => ['শিরোনাম', 'Title'], 'note' => ['নোট', 'Note'], 'reason' => ['কারণ', 'Reason'],
    'editHistory' => ['এডিটের ইতিহাস', 'Edit history'], 'overrides' => ['বিশেষ অনুমতি', 'Overrides'], 'repayments' => ['কিস্তি পরিশোধ', 'Repayments'], 'suspendedUntil' => ['সাসপেন্ড যে পর্যন্ত', 'Suspended until'], 'updatedAt' => ['আপডেটের সময়', 'Updated on'], 'voidedAt' => ['বাতিলের সময়', 'Voided on'],
    'designation' => ['পদবি', 'Designation'], 'department' => ['বিভাগ', 'Department'], 'salary' => ['বেতন', 'Salary'], 'photo' => ['ছবি', 'Photo'], 'leaveQuota' => ['ছুটির কোটা', 'Leave quota'], 'method' => ['পদ্ধতি', 'Method'], 'reference' => ['রেফারেন্স', 'Reference'], 'period' => ['মেয়াদ', 'Period'],
    'category' => ['ক্যাটাগরি', 'Category'], 'unitCost' => ['একক দাম', 'Unit cost'], 'qty' => ['পরিমাণ', 'Quantity'], 'fee' => ['ফি', 'Fee'], 'budget' => ['বাজেট', 'Budget'], 'startDate' => ['শুরুর তারিখ', 'Start date'], 'endDate' => ['শেষের তারিখ', 'End date'], 'nextFollowUp' => ['পরবর্তী যোগাযোগ', 'Next follow-up'], 'staffId' => ['এমপ্লয়ি', 'Employee'],
    'disabledInfo' => ['ডিজেবলের তথ্য', 'Disable details'], 'lifecycleHistory' => ['অবস্থার ইতিহাস', 'Status history'], 'admissionConfirmed' => ['ভর্তি নিশ্চিত', 'Admission confirmed'], 'stage' => ['ধাপ', 'Stage'],
  ];
  $values = [
    'true' => ['হ্যাঁ', 'Yes'], 'false' => ['না', 'No'], '(file)' => ['ফাইল', 'File'], 'P' => ['উপস্থিত', 'Present'], 'A' => ['অনুপস্থিত', 'Absent'], 'L' => ['দেরি', 'Late'],
    'Pending' => ['অপেক্ষমাণ', 'Pending'], 'Active' => ['সক্রিয়', 'Active'], 'active' => ['সক্রিয়', 'Active'], 'Disabled' => ['ডিজেবল', 'Disabled'], 'Completed' => ['সম্পন্ন', 'Completed'], 'suspended' => ['সাসপেন্ড', 'Suspended'], 'blocked' => ['ব্লক', 'Blocked'],
    'Approved' => ['অনুমোদিত', 'Approved'], 'Rejected' => ['বাতিল', 'Rejected'], 'Inquiry' => ['অনুসন্ধান', 'Inquiry'], 'Applied' => ['আবেদন করেছে', 'Applied'], 'Admitted' => ['ভর্তি হয়েছে', 'Admitted'], 'Casual' => ['নৈমিত্তিক', 'Casual'],
    'Upcoming' => ['আসন্ন', 'Upcoming'], 'Planned' => ['পরিকল্পিত', 'Planned'], 'Potential' => ['সম্ভাব্য', 'Potential'], 'SSC Marksheet' => ['এসএসসি নম্বরপত্র', 'SSC Marksheet'], 'Diploma Admission' => ['ডিপ্লোমা ভর্তি', 'Diploma Admission'], 'Advanced Certificate' => ['অ্যাডভান্সড সার্টিফিকেট', 'Advanced Certificate'],
  ];
  $value = fn (string $v) => isset($values[$v]) ? Bi::text(...$values[$v]) : (isset(Bi::FEES[$v]) ? Bi::fee($v) : $v);
  $complex = fn (?string $v) => $v !== null && $v !== '' && in_array($v[0], ['[', '{'], true);
  $roles = ['system' => ['সিস্টেম', 'System'], 'student' => ['শিক্ষার্থী', 'Student'], 'super' => ['সুপার অ্যাডমিন', 'Super Admin'], 'admin' => ['অ্যাডমিন', 'Admin'], 'accounts' => ['অ্যাকাউন্টস', 'Accounts'], 'admission' => ['অ্যাডমিশন', 'Admission'], 'teacher' => ['শিক্ষক', 'Teacher']];
  $say = fn (array $map, string $k) => isset($map[$k]) ? Bi::text(...$map[$k]) : $k;
  $bnDigits = fn (string $v) => strtr($v, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
@endphp
@extends('staff.layout')
@section('title', 'Activity log')
@section('body')
  <h1>{{ Bi::text('কার্যক্রমের লগ', 'Activity log') }}</h1>
  <p class="sub">{{ Bi::text('কে, কখন, কী বদলেছেন। সার্ভার নিজে লেখে; পোর্টাল থেকে বদলানো বা মোছা যায় না।', 'Who changed what, and when. Written by the server; it cannot be edited from the portal.') }}</p>
  <form method="GET" class="filters">
    <select name="user" aria-label="User"><option value="" data-bn="সব ইউজার" data-en="All users"></option>@foreach ($users as $u)<option value="{{ $u->cpi_user_id }}" @selected(($f['user'] ?? '') === $u->cpi_user_id)>{{ $u->name }}</option>@endforeach</select>
    <select name="data" aria-label="Section"><option value="" data-bn="সব বিভাগ" data-en="All sections"></option>@foreach ($data as $k => [$bn, $en])<option value="{{ $k }}" data-bn="{{ $bn }}" data-en="{{ $en }}" @selected(($f['data'] ?? '') === $k)></option>@endforeach</select>
    <select name="action" aria-label="Action"><option value="" data-bn="সব কাজ" data-en="All actions"></option>@foreach ($actions as $k => [$bn, $en])<option value="{{ $k }}" data-bn="{{ $bn }}" data-en="{{ $en }}" @selected(($f['action'] ?? '') === $k)></option>@endforeach</select>
    <input type="date" name="from" value="{{ $f['from'] ?? '' }}" aria-label="From"><input type="date" name="to" value="{{ $f['to'] ?? '' }}" aria-label="To">
    <input type="search" name="q" value="{{ $f['q'] ?? '' }}" maxlength="100" aria-label="Search">
    <button>{{ Bi::text('খুঁজুন', 'Search') }}</button>
    <a href="{{ route('activity') }}">{{ Bi::text('মুছুন', 'Clear') }}</a>
  </form>
  <div class="table"><table>
    <thead><tr><th>{{ Bi::text('সময়', 'Time') }}</th><th>{{ Bi::text('কে', 'Who') }}</th><th>{{ Bi::text('কাজ', 'Action') }}</th><th>{{ Bi::text('কোথায়', 'Where') }}</th><th>{{ Bi::text('কী বদলেছে', 'What changed') }}</th></tr></thead>
    <tbody>
    @forelse ($rows as $r)
      @php($time = \Illuminate\Support\Carbon::parse($r->created_at)->format('d/m/Y H:i'))
      <tr>
        <td class="nowrap">{{ Bi::text($bnDigits($time), $time) }}<small>{{ $r->ip }}</small></td>
        <td><b>{{ $r->user_name !== '' ? $r->user_name : '—' }}</b><small>{{ $say($roles, $r->role) }}</small></td>
        <td><span @class(['pill', 'ok' => $r->action === 'create' || $r->action === 'login', 'no' => in_array($r->action, ['delete', 'login_failed', 'replace', 'locked', 'new_device', 'file_refused'], true)])>{{ $say($actions, $r->action) }}</span></td>
        <td>{{ $say($data, $r->data_key) }}<small>{{ $r->label !== '' ? $r->label : $r->record_key }}</small></td>
        <td class="changes">
          @foreach (json_decode((string) $r->changes, true) ?: [] as $field => [$old, $new])
            @if ($complex($old) || $complex($new))
              <details><summary><b>{{ $say($fields, (string) $field) }}</b> {{ Bi::text('বিস্তারিত', 'Details') }}</summary>@if ($old !== null)<del>{{ $old }}</del>@endif @if ($new !== null)<ins>{{ $new }}</ins>@endif</details>
            @else
              <div><b>{{ isset($fields[$field]) ? Bi::text(...$fields[$field]) : Bi::text('অন্য তথ্য', \Illuminate\Support\Str::headline((string) $field)) }}</b> @if ($old !== null)<del>{{ $value($old) }}</del>@endif @if ($new !== null)<ins>{{ $value($new) }}</ins>@endif</div>
            @endif
          @endforeach
        </td>
      </tr>
    @empty
      <tr><td colspan="5" class="none">{{ Bi::text('কোনো রেকর্ড নেই', 'Nothing here') }}</td></tr>
    @endforelse
    </tbody></table></div>
  <div class="pages">
    @if ($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">← {{ Bi::text('নতুন', 'Newer') }}</a>@endif
    @if ($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}">{{ Bi::text('আগের', 'Older') }} →</a>@endif
  </div>
@endsection
