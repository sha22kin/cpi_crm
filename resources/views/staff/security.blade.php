@php use App\Support\Bi; @endphp
@extends('staff.layout')
@section('title', 'Security')
@section('body')
  <h1>{{ Bi::text('২-ধাপ লগইন', 'Two-step sign-in') }}</h1>
  <p class="sub">{{ Bi::text('চালু করলে পাসওয়ার্ডের পরে মোবাইল অ্যাপের একটি কোডও লাগবে। পাসওয়ার্ড কেউ জেনে গেলেও ঢুকতে পারবে না।', 'When on, sign-in also asks for a code from your phone. A stolen password alone is then not enough.') }}</p>

  @if ($user->isSuper() && config('crm.require_two_factor') && ! $user->two_factor_confirmed_at)
    <div class="msg">{{ Bi::text('সুপার অ্যাডমিনের জন্য ২-ধাপ লগইন বাধ্যতামূলক। চালু করলেই পোর্টাল খুলবে।', 'Super Admins must use two-step sign-in. The portal opens as soon as it is on.') }}</div>
  @endif
  @error('current_password')<div class="msg bad" role="alert">{{ Bi::text('পাসওয়ার্ড সঠিক নয়।', 'Wrong password.') }}</div>@enderror
  @error('code')<div class="msg bad" role="alert">{{ Bi::text('কোডটি মেলেনি। অ্যাপের বর্তমান কোডটি দিন।', 'The code did not match. Use the current code in the app.') }}</div>@enderror
  @if (session('off'))<div class="msg">{{ Bi::text('২-ধাপ লগইন বন্ধ করা হয়েছে।', 'Two-step sign-in is off.') }}</div>@endif

  @if (session('recovery'))
    <section class="card">
      <h2>{{ Bi::text('চালু হয়েছে। এই রিকভারি কোডগুলো এখনই লিখে রাখুন', 'It is on. Write these recovery codes down now') }}</h2>
      <p>{{ Bi::text('মোবাইল হারালে এগুলো দিয়ে ঢুকবেন। প্রতিটি একবার কাজ করে, আর এগুলো আর দেখানো হবে না।', 'Use them if you lose your phone. Each works once, and they are not shown again.') }}</p>
      <ul class="codes">@foreach (session('recovery') as $c)<li>{{ $c }}</li>@endforeach</ul>
    </section>
  @endif

  <section class="card">
    @if ($user->two_factor_confirmed_at)
      <h2><span class="pill ok">{{ Bi::text('চালু আছে', 'On') }}</span></h2>
      <p>{{ Bi::text('বন্ধ করতে আপনার পাসওয়ার্ড দিন।', 'Enter your password to turn it off.') }}</p>
      <form method="POST" action="{{ route('security.off') }}">@csrf
        <label for="pw">{{ Bi::text('বর্তমান পাসওয়ার্ড', 'Current password') }}</label>
        <input id="pw" name="current_password" type="password" required autocomplete="current-password" maxlength="200">
        <button class="danger">{{ Bi::text('বন্ধ করুন', 'Turn off') }}</button>
      </form>
    @elseif ($secret)
      <h2>{{ Bi::text('মোবাইলে যোগ করুন', 'Add it to your phone') }}</h2>
      <ol>
        <li>{{ Bi::text('মোবাইলে গুগল অথেনটিকেটর বা মাইক্রোসফট অথেনটিকেটর অ্যাপ ইনস্টল করুন।', 'Install Google Authenticator or Microsoft Authenticator.') }}</li>
        <li>{{ Bi::text('অ্যাপ থেকে নিচের ছবিটি স্ক্যান করুন।', 'Scan this picture with the app.') }}</li>
        <li>{{ Bi::text('অ্যাপে দেখানো ৬ সংখ্যার কোডটি লিখুন।', 'Type the 6-digit code it shows.') }}</li>
      </ol>
      <img class="qr" src="{{ $qr }}" width="200" height="200" alt="QR">
      <p class="key">{{ Bi::text('স্ক্যান না হলে এই কী লিখুন:', 'Cannot scan? Type this key:') }} <code>{{ trim(chunk_split($secret, 4, ' ')) }}</code></p>
      <form method="POST" action="{{ route('security.confirm') }}">@csrf
        <label for="code">{{ Bi::text('কোড', 'Code') }}</label>
        <input id="code" name="code" type="text" inputmode="numeric" required autocomplete="one-time-code" maxlength="10" autofocus>
        <button>{{ Bi::text('চালু করুন', 'Turn on') }}</button>
      </form>
    @else
      <h2><span class="pill">{{ Bi::text('বন্ধ আছে', 'Off') }}</span></h2>
      <p>{{ Bi::text('শুরু করতে আপনার পাসওয়ার্ড দিন।', 'Enter your password to start.') }}</p>
      <form method="POST" action="{{ route('security.start') }}">@csrf
        <label for="pw">{{ Bi::text('বর্তমান পাসওয়ার্ড', 'Current password') }}</label>
        <input id="pw" name="current_password" type="password" required autocomplete="current-password" maxlength="200">
        <button>{{ Bi::text('চালু করা শুরু করুন', 'Set up') }}</button>
      </form>
    @endif
  </section>

  @if ($others->isNotEmpty())
    <section class="card">
      <h2>{{ Bi::text('যাদের চালু আছে', 'Other users with it on') }}</h2>
      <p>{{ Bi::text('কারও মোবাইল ও রিকভারি কোড দুটোই হারালে এখান থেকে বন্ধ করে দিন।', 'If someone lost both phone and recovery codes, turn it off for them here.') }}</p>
      @foreach ($others as $o)
        <form method="POST" action="{{ route('security.off.user', $o->cpi_user_id) }}" class="row">@csrf
          <span><b>{{ $o->name }}</b><small>{{ $o->email }}</small></span>
          <input name="current_password" type="password" required autocomplete="current-password" maxlength="200" aria-label="Your password">
          <button class="danger">{{ Bi::text('বন্ধ করুন', 'Turn off') }}</button>
        </form>
      @endforeach
      <p class="hint">{{ Bi::text('ঘরে আপনার নিজের পাসওয়ার্ড দিন।', 'Type your own password in the box.') }}</p>
    </section>
  @endif
@endsection
