@php
  use App\Support\Bi;
  use App\Services\StudentRecords;
  $s = $student; $p = is_array($s['profile'] ?? null) ? $s['profile'] : [];
  $photo = $s['uploads']['studentPhoto'] ?? null;
  $photo = is_string($photo) && str_starts_with($photo, StudentRecords::FILE_URL_PREFIX) ? $photo : null;
  $latest = $results ? end($results) : null;
  $genders = ['Male' => 'পুরুষ', 'Female' => 'মহিলা', 'Other' => 'অন্যান্য'];
  $statusBn = ['Active' => 'সক্রিয়', 'Pending' => 'ভর্তি অপেক্ষমাণ', 'Completed' => 'কোর্স সম্পন্ন', 'Disabled' => 'ডিজেবল', 'Dropped' => 'বাদ পড়েছে', 'Inactive' => 'নিষ্ক্রিয়'];
  $status = (string) ($s['status'] ?? '');
  $initials = mb_strtoupper(mb_substr(trim((string) ($s['name'] ?? '')), 0, 1)) ?: 'S';
  $facts = [
      ['পিতার নাম', "Father's name", $p['fatherName'] ?? '', 'user'],
      ['মাতার নাম', "Mother's name", $p['motherName'] ?? '', 'user'],
      ['অভিভাবক', 'Guardian', trim(($p['guardianName'] ?? ($s['guardian'] ?? '')).(($p['guardianRelation'] ?? '') !== '' ? ' ('.$p['guardianRelation'].')' : '')), 'users'],
      ['অভিভাবকের ফোন', "Guardian's phone", $p['guardianPhone'] ?? '', 'phone'],
      ['মোবাইল', 'Mobile', $s['phone'] ?? '', 'phone'],
      ['ইমেইল', 'E-mail', $p['email'] ?? '', 'mail'],
      ['লিঙ্গ', 'Gender', $p['gender'] ?? '', 'user'],
      ['রক্তের গ্রুপ', 'Blood group', $p['bloodGroup'] ?? '', 'drop'],
      ['ধর্ম', 'Religion', $p['religion'] ?? '', 'star'],
      ['পূর্ববর্তী প্রতিষ্ঠান', 'Previous school', $p['previousSchool'] ?? '', 'school'],
      ['ঠিকানা', 'Address', $p['guardianAddress'] ?? '', 'pin'],
  ];
  $paidPct = $fees['total'] > 0 ? min(100, (int) round($fees['paid'] * 100 / $fees['total'])) : 0;
  $attTotal = $attendance['present'] + $attendance['late'] + $attendance['absent'];
  $pP = $attTotal ? $attendance['present'] * 100 / $attTotal : 0;
  $pL = $attTotal ? $attendance['late'] * 100 / $attTotal : 0;
  $marks = ['P' => ['উপস্থিত', 'Present'], 'L' => ['দেরি', 'Late'], 'A' => ['অনুপস্থিত', 'Absent']];
  $openBills = array_values(array_filter($fees['bills'], fn ($b) => $b['due'] > 0));
  $focus = ($errors->password->any() || session('passwordChanged')) ? 'password' : (($errors->photo->any() || session('photoChanged')) ? 'profile' : '');
  $icons = [
      'home' => '<path d="M3 11 12 4l9 7"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>',
      'fees' => '<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18"/><path d="M7 15h4"/>',
      'results' => '<path d="M8 4h8v4a4 4 0 0 1-8 0V4Z"/><path d="M16 5h3v2a3 3 0 0 1-3 3M8 5H5v2a3 3 0 0 0 3 3"/><path d="M12 12v4M8 20h8M10 16h4v4h-4z"/>',
      'attendance' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/><path d="m9 15 2 2 4-4"/>',
      'profile' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/>',
      'lock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
      'logout' => '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3"/><path d="M10 17l-5-5 5-5M5 12h11"/>',
      'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 3 2.5 15 0 18M12 3c-2.5 3-2.5 15 0 18"/>',
      'wallet' => '<path d="M4 7h14a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a1 1 0 0 1-1-1V7Z"/><path d="M4 7l11-3v3"/><circle cx="16" cy="13.5" r="1.2"/>',
      'check' => '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
      'alert' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v6M12 16.5v.5"/>',
      'chart' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
      'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/>',
      'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2 20c1-3.5 3.8-5.5 7-5.5s6 2 7 5.5"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14.5c2 .8 3.4 2.7 4 5.5"/>',
      'phone' => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2Z"/>',
      'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
      'drop' => '<path d="M12 3s6 7 6 11a6 6 0 0 1-12 0c0-4 6-11 6-11Z"/>',
      'star' => '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9Z"/>',
      'school' => '<path d="m2 10 10-5 10 5-10 5-10-5Z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/>',
      'pin' => '<path d="M12 21s7-6.5 7-12a7 7 0 0 0-14 0c0 5.5 7 12 7 12Z"/><circle cx="12" cy="9" r="2.5"/>',
      'cake' => '<path d="M4 21V12h16v9M2 21h20M4 16c2 1.5 4 1.5 6 0s4-1.5 6 0 4 1.5 4 0"/><path d="M12 12V8M12 5v.5"/>',
      'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
      'camera' => '<path d="M4 8h3l2-3h6l2 3h3a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1Z"/><circle cx="12" cy="13.5" r="3.5"/>',
      'eye' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
  ];
  $ico = fn (string $k) => new \Illuminate\Support\HtmlString('<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$icons[$k].'</svg>');
  $nav = [
      'home' => ['ড্যাশবোর্ড', 'Dashboard', 'home'],
      'fees' => ['ফি ও পেমেন্ট', 'Fees & payments', 'fees'],
      'results' => ['রেজাল্ট', 'Results', 'results'],
      'attendance' => ['হাজিরা', 'Attendance', 'attendance'],
      'profile' => ['প্রোফাইল', 'Profile', 'profile'],
  ];
@endphp
<!DOCTYPE html>
<html lang="bn">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0,viewport-fit=cover">
  <meta name="theme-color" content="#0b8583">
  <meta name="robots" content="noindex,nofollow">
  <title>{{ $s['name'] ?? 'Student' }} | Student Panel</title>
  <link rel="stylesheet" href="{{ asset('css/fonts.css') }}?v={{ filemtime(public_path('css/fonts.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/student-panel.css') }}?v={{ filemtime(public_path('css/student-panel.css')) }}">
  <script nonce="{{ app('csp.nonce') }}">
    document.documentElement.classList.add('js');
    try { if (localStorage.getItem('cpi_lang') === 'en') document.documentElement.classList.add('en'); } catch (_) {}
  </script>
</head>
<body data-pane="home" data-focus="{{ $focus }}">
  <aside class="side">
    <div class="brand">
      <span class="brand-icon">{!! $ico('school') !!}</span>
      <span><strong>{{ Bi::text('সিপিআই এমঅ্যান্ডটি', 'CPI M&T') }}</strong><small>{{ Bi::text('স্টুডেন্ট প্যানেল', 'Student Panel') }}</small></span>
    </div>
    <nav class="nav" aria-label="Sections">
      @foreach ($nav as $key => [$bn, $en, $icon])
        <a href="#{{ $key }}" data-go="{{ $key }}">{!! $ico($icon) !!}<span>{{ Bi::text($bn, $en) }}</span></a>
      @endforeach
    </nav>
    <div class="side-foot">
      <div class="me">
        <span class="me-av">@if ($photo)<img src="{{ $photo }}" alt="">@else{{ $initials }}@endif</span>
        <span><b>{{ $s['name'] ?? '' }}</b><small>{{ $s['stId'] ?? $s['id'] }}</small></span>
      </div>
      <div class="side-actions">
        <button type="button" class="side-btn langBtn">{!! $ico('globe') !!}<span>{{ Bi::text('English', 'বাংলা') }}</span></button>
        <form method="POST" action="{{ route('student.logout') }}">@csrf<button type="submit" class="side-btn">{!! $ico('logout') !!}<span>{{ Bi::text('লগআউট', 'Sign out') }}</span></button></form>
      </div>
    </div>
  </aside>

  <header class="mtop">
    <div class="brand">
      <span class="brand-icon">{!! $ico('school') !!}</span>
      <span><strong>{{ Bi::text('সিপিআই এমঅ্যান্ডটি', 'CPI M&T') }}</strong><small>{{ Bi::text('স্টুডেন্ট প্যানেল', 'Student Panel') }}</small></span>
    </div>
    <div class="mtop-actions">
      <button type="button" class="icon-btn langBtn" aria-label="Language"><span class="lang-txt">{{ Bi::text('EN', 'বাং') }}</span></button>
      <form method="POST" action="{{ route('student.logout') }}">@csrf<button type="submit" class="icon-btn" aria-label="Sign out">{!! $ico('logout') !!}</button></form>
    </div>
  </header>

  <main class="main">
    @include('partials.expired')
    {{-- Dashboard --}}
    <section class="pane" id="home">
      <div class="hero">
        <div class="hero-photo">@if ($photo)<img src="{{ $photo }}" alt="">@else<span>{{ $initials }}</span>@endif</div>
        <div class="hero-who">
          <small class="hello">{{ Bi::text('স্বাগতম', 'Welcome') }} 👋</small>
          <h1>{{ $s['name'] ?? '' }}</h1>
          <p>{{ Bi::tech($s['technology'] ?? '') }} · {{ Bi::semester($s['semester'] ?? 1) }} · {{ Bi::text('সেশন', 'Session') }} {{ Bi::num($s['session'] ?? '') }}</p>
          <div class="chips">
            <span>{{ Bi::text('এসটি আইডি', 'ST ID') }}: <b>{{ $s['stId'] ?? $s['id'] }}</b></span>
            @if (($s['roll'] ?? '') !== '')<span>{{ Bi::text('রোল', 'Roll') }}: <b>{{ $s['roll'] }}</b></span>@endif
            @if (($s['reg'] ?? '') !== '')<span>{{ Bi::text('রেজি.', 'Reg.') }}: <b>{{ $s['reg'] }}</b></span>@endif
            @if ($status !== '')<span class="st {{ $status === 'Active' ? 'ok' : 'warn' }}">{{ Bi::text($statusBn[$status] ?? $status, $status) }}</span>@endif
          </div>
        </div>
      </div>

      <div class="tiles">
        <a href="#fees" data-go="fees" class="tile {{ $fees['due'] > 0 ? 't-red' : 't-green' }}">
          <span class="t-ico">{!! $ico($fees['due'] > 0 ? 'alert' : 'check') !!}</span>
          <small>{{ Bi::text('মোট বকেয়া', 'Total due') }}</small><strong>{{ Bi::money($fees['due']) }}</strong>
        </a>
        <a href="#fees" data-go="fees" class="tile t-teal">
          <span class="t-ico">{!! $ico('wallet') !!}</span>
          <small>{{ Bi::text('মোট পরিশোধ', 'Total paid') }}</small><strong>{{ Bi::money($fees['paid']) }}</strong>
        </a>
        <a href="#attendance" data-go="attendance" class="tile t-blue">
          <span class="t-ico">{!! $ico('attendance') !!}</span>
          <small>{{ Bi::text('উপস্থিতি', 'Attendance') }}</small><strong>@if ($attendance['pct'] === null)—@else{{ Bi::num($attendance['pct']) }}%@endif</strong>
        </a>
        <a href="#results" data-go="results" class="tile t-amber">
          <span class="t-ico">{!! $ico('chart') !!}</span>
          <small>{{ Bi::text('সর্বশেষ জিপিএ', 'Latest GPA') }}</small><strong>@if ($latest && $latest['gpa'] !== null){{ Bi::num($latest['gpa'], 2) }}@else—@endif</strong>
        </a>
      </div>

      <div class="grid2">
        <div class="card">
          <div class="card-h"><h2>{{ Bi::text('ফি-র অবস্থা', 'Fee status') }}</h2><a href="#fees" data-go="fees" class="more">{{ Bi::text('সব দেখুন', 'View all') }} →</a></div>
          @if ($fees['total'] > 0)
            <div class="progress-lbl"><span>{{ Bi::text('পরিশোধ হয়েছে', 'Paid') }} <b>{{ Bi::num($paidPct) }}%</b></span><span>{{ Bi::money($fees['paid']) }} / {{ Bi::money($fees['total']) }}</span></div>
            <div class="progress"><i style="width: {{ $paidPct }}%"></i></div>
            @if ($openBills)
              <ul class="mini">
                @foreach (array_slice($openBills, 0, 3) as $b)
                  <li><span><b>{{ Bi::fee($b['type']) }}</b><small>{{ Bi::period($b['period']) }} · {{ Bi::text('শেষ তারিখ', 'Due') }} {{ Bi::date($b['dueDate']) }}</small></span><em class="due">{{ Bi::money($b['due']) }}</em></li>
                @endforeach
              </ul>
            @else
              <p class="good-note">{!! $ico('check') !!} {{ Bi::text('কোনো বকেয়া নেই। ধন্যবাদ!', 'Nothing due. Thank you!') }}</p>
            @endif
          @else
            <div class="empty">{!! $ico('fees') !!}<p>{{ Bi::text('এখনো কোনো বিল নেই।', 'No bills yet.') }}</p></div>
          @endif
        </div>

        <div class="card">
          <div class="card-h"><h2>{{ Bi::text('হাজিরা', 'Attendance') }}</h2><a href="#attendance" data-go="attendance" class="more">{{ Bi::text('বিস্তারিত', 'Details') }} →</a></div>
          <div class="donut-row">
            <div class="donut" style="--p: {{ round($pP, 2) }}; --l: {{ round($pL, 2) }}"><div class="donut-in"><b>@if ($attendance['pct'] === null)—@else{{ Bi::num($attendance['pct']) }}%@endif</b><small>{{ Bi::text('উপস্থিতি', 'Attendance') }}</small></div></div>
            <ul class="legend">
              <li><i class="c-p"></i>{{ Bi::text('উপস্থিত', 'Present') }}<b>{{ Bi::num($attendance['present']) }}</b></li>
              <li><i class="c-l"></i>{{ Bi::text('দেরি', 'Late') }}<b>{{ Bi::num($attendance['late']) }}</b></li>
              <li><i class="c-a"></i>{{ Bi::text('অনুপস্থিত', 'Absent') }}<b>{{ Bi::num($attendance['absent']) }}</b></li>
            </ul>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="card-h"><h2>{{ Bi::text('সাম্প্রতিক পেমেন্ট', 'Recent payments') }}</h2><a href="#fees" data-go="fees" class="more">{{ Bi::text('সব দেখুন', 'View all') }} →</a></div>
        @if ($fees['payments'])
          <ul class="pay-list">
            @foreach (array_slice($fees['payments'], 0, 4) as $pay)
              <li><span class="pay-ico">{!! $ico('check') !!}</span><span class="pay-main"><b>{{ Bi::fee($pay['type']) }}</b><small>{{ Bi::date($pay['date']) }} · {{ $pay['method'] }}</small></span><em>{{ Bi::money($pay['amount']) }}</em></li>
            @endforeach
          </ul>
        @else
          <div class="empty">{!! $ico('wallet') !!}<p>{{ Bi::text('এখনো কোনো পেমেন্ট নেই।', 'No payments yet.') }}</p></div>
        @endif
      </div>
    </section>

    {{-- Fees & payments --}}
    <section class="pane" id="fees">
      <h1 class="pane-title">{!! $ico('fees') !!}{{ Bi::text('ফি ও পেমেন্ট', 'Fees & payments') }}</h1>
      <div class="sum3">
        <div><small>{{ Bi::text('মোট ফি', 'Total fees') }}</small><b>{{ Bi::money($fees['total']) }}</b></div>
        <div class="g"><small>{{ Bi::text('পরিশোধ', 'Paid') }}</small><b>{{ Bi::money($fees['paid']) }}</b></div>
        <div class="{{ $fees['due'] > 0 ? 'r' : 'g' }}"><small>{{ Bi::text('বকেয়া', 'Due') }}</small><b>{{ Bi::money($fees['due']) }}</b></div>
      </div>
      <div class="card">
        <h2>{{ Bi::text('ফি ও বকেয়া', 'Fees & dues') }}</h2>
        @if ($fees['bills'])
          <ul class="bills">
            @foreach ($fees['bills'] as $b)
              @php $bp = $b['total'] > 0 ? min(100, (int) round($b['paid'] * 100 / $b['total'])) : 0; @endphp
              <li class="bill">
                <div class="bill-top">
                  <span><b>{{ Bi::fee($b['type']) }}</b><small>{{ Bi::text('বিল নং', 'Bill no.') }} {{ $b['no'] }} · {{ Bi::period($b['period']) }}</small></span>
                  @if ($b['due'] > 0)<span class="st bad">{{ Bi::text('বকেয়া', 'Due') }} {{ Bi::money($b['due']) }}</span>@else<span class="st ok">{{ Bi::text('পরিশোধিত', 'Paid') }}</span>@endif
                </div>
                <div class="progress sm"><i style="width: {{ $bp }}%"></i></div>
                <div class="bill-foot">
                  <span>{{ Bi::text('শেষ তারিখ', 'Due date') }}: {{ Bi::date($b['dueDate']) }}</span>
                  <span>{{ Bi::text('পরিশোধ', 'Paid') }} {{ Bi::money($b['paid']) }} / {{ Bi::money($b['total']) }}</span>
                </div>
              </li>
            @endforeach
          </ul>
        @else
          <div class="empty">{!! $ico('fees') !!}<p>{{ Bi::text('এখনো কোনো বিল নেই।', 'No bills yet.') }}</p></div>
        @endif
      </div>
      <div class="card" id="payments">
        <h2>{{ Bi::text('পেমেন্টের ইতিহাস', 'Payment history') }}</h2>
        @if ($fees['payments'])
          <ul class="pay-list">
            @foreach ($fees['payments'] as $pay)
              <li><span class="pay-ico">{!! $ico('check') !!}</span><span class="pay-main"><b>{{ Bi::fee($pay['type']) }}</b><small>{{ Bi::date($pay['date']) }} · {{ $pay['method'] }} · {{ Bi::text('বিল', 'Bill') }} {{ $pay['invoice'] }}</small></span><em>{{ Bi::money($pay['amount']) }}</em></li>
            @endforeach
          </ul>
        @else
          <div class="empty">{!! $ico('wallet') !!}<p>{{ Bi::text('এখনো কোনো পেমেন্ট নেই।', 'No payments yet.') }}</p></div>
        @endif
      </div>
    </section>

    {{-- Results --}}
    <section class="pane" id="results">
      <h1 class="pane-title">{!! $ico('results') !!}{{ Bi::text('সেমিস্টার রেজাল্ট', 'Semester results') }}</h1>
      @if ($results)
        <div class="res-grid">
          @foreach ($results as $sem => $r)
            @php $pass = $r['passed'] && $r['failed'] === 0; @endphp
            <div class="res {{ $pass ? 'ok' : 'bad' }}">
              <small>{{ Bi::semester($sem) }}</small>
              <b>@if ($r['gpa'] !== null){{ Bi::num($r['gpa'], 2) }}@else—@endif</b>
              <span class="lbl">{{ Bi::text('জিপিএ', 'GPA') }}</span>
              <div class="res-foot">
                @if ($pass)<span class="st ok">{{ Bi::text('পাস', 'Passed') }}</span>@else<span class="st bad">{{ Bi::text('রেফার্ড / ফেল', 'Referred / failed') }}</span>@endif
                @if ($r['failed'] > 0)<small>{{ Bi::text('ফেল বিষয়', 'Failed') }}: {{ Bi::num($r['failed']) }}</small>@endif
              </div>
            </div>
          @endforeach
        </div>
      @else
        <div class="card"><div class="empty">{!! $ico('results') !!}<p>{{ Bi::text('এখনো কোনো রেজাল্ট যোগ হয়নি।', 'No results added yet.') }}</p></div></div>
      @endif
    </section>

    {{-- Attendance --}}
    <section class="pane" id="attendance">
      <h1 class="pane-title">{!! $ico('attendance') !!}{{ Bi::text('হাজিরা', 'Attendance') }}</h1>
      <div class="card">
        <div class="donut-row big">
          <div class="donut" style="--p: {{ round($pP, 2) }}; --l: {{ round($pL, 2) }}"><div class="donut-in"><b>@if ($attendance['pct'] === null)—@else{{ Bi::num($attendance['pct']) }}%@endif</b><small>{{ Bi::text('উপস্থিতি', 'Attendance') }}</small></div></div>
          <div class="att">
            <div class="c-p"><b>{{ Bi::num($attendance['present']) }}</b><small>{{ Bi::text('উপস্থিত', 'Present') }}</small></div>
            <div class="c-l"><b>{{ Bi::num($attendance['late']) }}</b><small>{{ Bi::text('দেরি', 'Late') }}</small></div>
            <div class="c-a"><b>{{ Bi::num($attendance['absent']) }}</b><small>{{ Bi::text('অনুপস্থিত', 'Absent') }}</small></div>
          </div>
        </div>
      </div>
      <div class="card">
        <h2>{{ Bi::text('সাম্প্রতিক ক্লাস', 'Recent class days') }}</h2>
        @if ($attendance['recent'])
          <ul class="days">
            @foreach ($attendance['recent'] as $date => $mark)
              <li class="m{{ $mark }}"><span>{!! $ico('calendar') !!}{{ Bi::date($date) }}</span><b>{{ Bi::text($marks[$mark][0], $marks[$mark][1]) }}</b></li>
            @endforeach
          </ul>
        @else
          <div class="empty">{!! $ico('attendance') !!}<p>{{ Bi::text('এখনো কোনো হাজিরা নেই।', 'No attendance recorded yet.') }}</p></div>
        @endif
      </div>
    </section>

    {{-- Profile & password --}}
    <section class="pane" id="profile">
      <div class="pcard">
        <div class="pcard-cover"></div>
        <div class="pcard-body">
          <form method="POST" action="{{ route('student.photo') }}" enctype="multipart/form-data" class="photo-form" id="photoForm">
            @csrf
            <label for="photoInput" class="photo-edit" title="{{ $photo ? 'ছবি বদলান / Change photo' : 'ছবি দিন / Add photo' }}">
              <span class="hero-photo lg" id="photoBox">@if ($photo)<img src="{{ $photo }}" alt="">@else<span>{{ $initials }}</span>@endif</span>
              <span class="cam">{!! $ico('camera') !!}</span>
            </label>
            <input id="photoInput" class="sr-only" name="photo" type="file" accept="image/jpeg,image/png,image/webp" required>
            <label for="photoInput" class="photo-link">{{ $photo ? Bi::text('ছবি বদলান', 'Change photo') : Bi::text('ছবি দিন', 'Add photo') }}</label>
            <noscript><button type="submit" class="primary sm">{{ Bi::text('আপলোড', 'Upload') }}</button></noscript>
            <span class="photo-busy" hidden>{{ Bi::text('আপলোড হচ্ছে…', 'Uploading…') }}</span>
          </form>
          @if (session('photoChanged'))<div class="note slim" role="status">{{ Bi::text('ছবি আপডেট হয়েছে।', 'Photo updated.') }}</div>@endif
          @if ($errors->photo->any())<div class="error slim" role="alert">{{ $errors->photo->first() === 'busy' ? Bi::text('এখন সেভ করা গেল না, একটু পরে আবার চেষ্টা করুন।', 'Could not save right now, please try again.') : Bi::text('JPG, PNG বা WEBP ছবি দিন, সর্বোচ্চ ৫ MB।', 'Choose a JPG, PNG or WEBP photo, up to 5 MB.') }}</div>@endif
          <p class="photo-hint" id="photoTooBig" hidden>{{ Bi::text('ছবিটি ৫ MB-এর বেশি। ছোট ছবি দিন।', 'That photo is over 5 MB. Choose a smaller one.') }}</p>
          <h1>{{ $s['name'] ?? '' }}</h1>
          <p>{{ Bi::tech($s['technology'] ?? '') }} · {{ Bi::semester($s['semester'] ?? 1) }}</p>
        </div>
      </div>
      <div class="card">
        <h2>{{ Bi::text('ব্যক্তিগত তথ্য', 'Personal details') }}</h2>
        <dl class="facts">
          <div><span class="f-ico">{!! $ico('cake') !!}</span><dt>{{ Bi::text('জন্মতারিখ', 'Date of birth') }}</dt><dd>{{ Bi::date($p['dob'] ?? null) }}</dd></div>
          <div><span class="f-ico">{!! $ico('calendar') !!}</span><dt>{{ Bi::text('ভর্তির তারিখ', 'Admitted on') }}</dt><dd>{{ Bi::date($s['admittedAt'] ?? null) }}</dd></div>
          @foreach ($facts as [$bn, $en, $value, $icon])
            @if (trim((string) $value) !== '')<div><span class="f-ico">{!! $ico($icon) !!}</span><dt>{{ Bi::text($bn, $en) }}</dt><dd>{{ isset($genders[$value]) ? Bi::text($genders[$value], $value) : $value }}</dd></div>@endif
          @endforeach
        </dl>
        <p class="hint">{{ Bi::text('কোনো তথ্য ভুল থাকলে অফিসে জানান।', 'If anything is wrong, tell the office.') }}</p>
      </div>

      <div class="card" id="password">
        <h2>{!! $ico('lock') !!}{{ Bi::text('পাসওয়ার্ড পরিবর্তন', 'Change password') }}</h2>
        @if (session('passwordChanged'))<div class="note" role="status">{{ Bi::text('পাসওয়ার্ড পরিবর্তন হয়েছে। অন্য ডিভাইস থেকে লগআউট হয়ে গেছে।', 'Password changed. Other devices were signed out.') }}</div>@endif
        @if ($errors->password->any())<div class="error" role="alert">{{ $errors->password->has('current_password') ? Bi::text('বর্তমান পাসওয়ার্ড সঠিক নয়।', 'The current password is wrong.') : Bi::text('দুই ঘরে একই নতুন পাসওয়ার্ড দিন, কমপক্ষে ৮টি, অক্ষর ও সংখ্যা মিলিয়ে; সহজ শব্দ চলবে না।', 'Type the same new password twice, at least 8 characters with letters and digits; no obvious words.') }}</div>@endif
        <form method="POST" action="{{ route('student.password.change') }}" class="pw-form">
          @csrf
          <div class="fld"><label for="current_password">{{ Bi::text('বর্তমান পাসওয়ার্ড', 'Current password') }}</label>
            <div class="pw"><input id="current_password" name="current_password" type="password" required autocomplete="current-password" maxlength="200"><button type="button" class="eye" data-for="current_password" aria-label="Show password">{!! $ico('eye') !!}</button></div></div>
          <div class="fld"><label for="new_password">{{ Bi::text('নতুন পাসওয়ার্ড', 'New password') }}</label>
            <div class="pw"><input id="new_password" name="password" type="password" required autocomplete="new-password" minlength="8" maxlength="200"><button type="button" class="eye" data-for="new_password" aria-label="Show password">{!! $ico('eye') !!}</button></div></div>
          <div class="fld"><label for="password_confirmation">{{ Bi::text('আবার লিখুন', 'Type it again') }}</label>
            <div class="pw"><input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" minlength="8" maxlength="200"><button type="button" class="eye" data-for="password_confirmation" aria-label="Show password">{!! $ico('eye') !!}</button></div></div>
          <button type="submit" class="primary">{{ Bi::text('পাসওয়ার্ড বদলান', 'Change password') }}</button>
        </form>
        @if (config('crm.two_factor'))
        <p class="hint"><a href="{{ route('student.security') }}">{{ Bi::text('২-ধাপ লগইন', 'Two-step sign-in') }}: {{ $account->two_factor_confirmed_at ? Bi::text('চালু আছে', 'On') : Bi::text('চালু করুন', 'Turn on') }}</a></p>
        @endif
      </div>
    </section>

    <p class="foot">{{ Bi::text('শেষ লগইন', 'Last sign-in') }}: {{ Bi::date($account->last_login_at?->toDateString()) }} · CPI Management &amp; Technology</p>
  </main>

  <nav class="bnav" aria-label="Sections">
    @foreach ($nav as $key => [$bn, $en, $icon])
      <a href="#{{ $key }}" data-go="{{ $key }}">{!! $ico($icon) !!}<span>{{ Bi::text($bn, $en) }}</span></a>
    @endforeach
  </nav>

  <script nonce="{{ app('csp.nonce') }}">
    // A sign-in page restored from Back/Forward history, or left open longer than the session lasts,
    // carries an old security token and would fail with "419": load a fresh copy instead.
    (function () {
      var opened = Date.now(), maxAge = {{ max(1, (int) config('session.lifetime') - 10) }} * 60000;
      window.addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); });
      document.addEventListener('visibilitychange', function () { if (!document.hidden && Date.now() - opened > maxAge) location.reload(); });
    })();
    document.querySelectorAll('.langBtn').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var en = document.documentElement.classList.toggle('en');
        document.documentElement.lang = en ? 'en' : 'bn';
        try { localStorage.setItem('cpi_lang', en ? 'en' : 'bn'); } catch (_) {}
      });
    });
    if (document.documentElement.classList.contains('en')) document.documentElement.lang = 'en';

    (function () {
      var panes = ['home', 'fees', 'results', 'attendance', 'profile'];
      var extra = { payments: 'fees', password: 'profile' };
      function show(name, scroll) {
        var target = extra[name] || name;
        if (panes.indexOf(target) < 0) target = 'home';
        document.body.dataset.pane = target;
        document.querySelectorAll('[data-go]').forEach(function (a) {
          a.classList.toggle('on', a.dataset.go === target);
          if (a.dataset.go === target) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
        });
        if (scroll !== false) {
          var el = extra[name] ? document.getElementById(name) : null;
          if (el) el.scrollIntoView({ block: 'start' }); else window.scrollTo(0, 0);
        }
      }
      document.querySelectorAll('[data-go]').forEach(function (a) {
        a.addEventListener('click', function (e) {
          e.preventDefault();
          history.replaceState(null, '', '#' + a.dataset.go);
          show(a.dataset.go);
        });
      });
      var start = document.body.dataset.focus || location.hash.slice(1) || 'home';
      show(start, !!extra[start]);
    })();

    document.querySelectorAll('.eye').forEach(function (eye) {
      var pw = document.getElementById(eye.dataset.for);
      eye.addEventListener('click', function () {
        var showIt = pw.type === 'password';
        pw.type = showIt ? 'text' : 'password';
        eye.setAttribute('aria-pressed', showIt);
        pw.focus();
      });
    });
    (function () {
      var input = document.getElementById('photoInput'), form = document.getElementById('photoForm');
      input.addEventListener('change', function () {
        var f = input.files && input.files[0];
        var big = document.getElementById('photoTooBig');
        big.hidden = true;
        if (!f) return;
        if (f.size > 5 * 1024 * 1024) { big.hidden = false; input.value = ''; return; }
        var box = document.getElementById('photoBox'), img = document.createElement('img');
        img.src = URL.createObjectURL(f); img.alt = '';
        box.innerHTML = ''; box.appendChild(img);
        form.classList.add('busy'); form.querySelector('.photo-busy').hidden = false;
        form.submit();
      });
    })();
    document.querySelector('.pw-form').addEventListener('submit', function (e) {
      this.querySelectorAll('input[type=text]').forEach(function (i) { i.type = 'password'; });
      this.querySelector('.primary').disabled = true;
    });
    window.addEventListener('pageshow', function () { document.querySelector('.pw-form .primary').disabled = false; });
  </script>
</body>
</html>
