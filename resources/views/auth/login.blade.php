<!DOCTYPE html>
<html lang="bn">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <meta name="theme-color" content="#0b8583">
  <meta name="robots" content="noindex,nofollow">
  <title>Login | CPI Management &amp; Technology</title>
  <link rel="stylesheet" href="{{ asset('css/fonts.css') }}?v={{ filemtime(public_path('css/fonts.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/auth.css') }}?v={{ filemtime(public_path('css/auth.css')) }}">
  <script nonce="{{ app('csp.nonce') }}">
    try { if (localStorage.getItem('cpi_lang') === 'en') document.documentElement.classList.add('en'); } catch (_) {}
  </script>
</head>
<body>
  <main class="box">
    <div class="panel">
      <div class="logo"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><path d="m2 10 10-5 10 5-10 5-10-5Z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/><path d="M22 10v7"/></svg></div>
      <h2><span data-lang-bn>সিপিআই ম্যানেজমেন্ট অ্যান্ড টেকনোলজি</span><span data-lang-en>CPI Management &amp; Technology</span></h2>
      <p><span data-lang-bn>অ্যাডমিন পোর্টাল</span><span data-lang-en>Admin Portal</span></p>
    </div>
    <div class="right">
    <div class="head">
      <div>
        <h1><span data-lang-bn>লগইন করুন</span><span data-lang-en>Sign in</span></h1>
        <p class="sub"><span data-lang-bn>আপনার ইমেইল ও পাসওয়ার্ড দিন</span><span data-lang-en>Enter your email and password</span></p>
      </div>
      <button type="button" class="lang" id="langBtn"><span data-lang-bn>English</span><span data-lang-en>বাংলা</span></button>
    </div>

    @include('partials.expired')
    @error('email')
      @php($wait = str_starts_with($message, 'throttle:') ? (int) substr($message, 9) : null)
      <div class="error" role="alert">
        @if ($wait !== null)
          <span data-lang-bn>অনেকবার ভুল চেষ্টা হয়েছে। {{ $wait }} সেকেন্ড পরে আবার চেষ্টা করুন।</span>
          <span data-lang-en>Too many attempts. Try again in {{ $wait }} seconds.</span>
        @elseif ($message === 'failed')
          <span data-lang-bn>ইমেইল বা পাসওয়ার্ড সঠিক নয়, অথবা অ্যাকাউন্ট সক্রিয় নয়।</span>
          <span data-lang-en>Wrong email or password, or the account is not active.</span>
        @else
          <span data-lang-bn>সঠিক ইমেইল দিন।</span>
          <span data-lang-en>Enter a valid email.</span>
        @endif
      </div>
    @enderror
    @error('password')
      <div class="error" role="alert"><span data-lang-bn>পাসওয়ার্ড দিন।</span><span data-lang-en>Enter your password.</span></div>
    @enderror
    @error('captcha')
      <div class="error" role="alert"><span data-lang-bn>ছবির কোডটি মেলেনি। নতুন কোডটি লিখুন।</span><span data-lang-en>The code did not match. Enter the new code.</span></div>
    @enderror

    <form method="POST" action="{{ route('login.attempt') }}">
      @csrf
      <label for="email"><span data-lang-bn>ইমেইল</span><span data-lang-en>Email</span></label>
      <div class="field"><input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" maxlength="191"></div>
      <label for="password"><span data-lang-bn>পাসওয়ার্ড</span><span data-lang-en>Password</span></label>
      <div class="field pw"><input id="password" name="password" type="password" required autocomplete="current-password" maxlength="200">
        <button type="button" class="eye" id="pwShow" aria-pressed="false" aria-label="পাসওয়ার্ড দেখুন / Show password"><svg class="on" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="3"/></svg><svg class="off" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4l16 16M9.9 5.7A9.6 9.6 0 0 1 12 5.500c6 0 9.500 6.500 9.500 6.500a17 17 0 0 1-3 3.700M6.300 7.500A16.500 16.500 0 0 0 2.500 12S6 18.500 12 18.500a9.300 9.300 0 0 0 4-.9"/><path d="M10 10a3 3 0 0 0 4 4"/></svg></button></div>
      @unless (config('captcha.disable'))
        <label for="captcha"><span data-lang-bn>ছবির কোডটি লিখুন</span><span data-lang-en>Enter the code in the picture</span></label>
        <div class="captcha">
          <div class="code"><img id="captchaImg" src="{{ route('captcha') }}?{{ Str::random(8) }}" width="190" height="48" alt="Captcha">
          <button type="button" id="captchaNew" title="নতুন কোড / New code" aria-label="নতুন কোড / New code"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 11a8 8 0 1 0-2.3 6.3"/><path d="M20 4v7h-7"/></svg></button></div>
          <input id="captcha" name="captcha" type="text" required autocomplete="off" autocapitalize="none" autocorrect="off" spellcheck="false" maxlength="20">
        </div>
      @endunless
      <label class="remember"><input type="checkbox" name="remember" value="1"> <span data-lang-bn>এই ডিভাইসে মনে রাখুন</span><span data-lang-en>Remember me on this device</span></label>
      <button class="submit" type="submit"><span data-lang-bn>লগইন</span><span data-lang-en>Sign in</span></button>
    </form>

    <div class="foot">
      @if (\App\Http\Controllers\SetupController::available())
        <span><a href="{{ route('setup') }}"><span data-lang-bn>প্রথমবার? সুপার অ্যাডমিন তৈরি করুন</span><span data-lang-en>First time? Create the Super Admin</span></a></span>
      @else
        <span><span data-lang-bn>পাসওয়ার্ড ভুলে গেলে সুপার অ্যাডমিনের সঙ্গে যোগাযোগ করুন</span><span data-lang-en>Forgot your password? Ask a Super Admin</span></span>
      @endif
    </div>
    </div>
  </main>
  <script nonce="{{ app('csp.nonce') }}">
    // A sign-in page restored from Back/Forward history, or left open longer than the session lasts,
    // carries an old security token and would fail with "419": load a fresh copy instead.
    (function () {
      var opened = Date.now(), maxAge = {{ max(1, (int) config('session.lifetime') - 10) }} * 60000;
      window.addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); });
      document.addEventListener('visibilitychange', function () { if (!document.hidden && Date.now() - opened > maxAge) location.reload(); });
    })();
    document.getElementById('langBtn').addEventListener('click', function () {
      var en = document.documentElement.classList.toggle('en');
      document.documentElement.lang = en ? 'en' : 'bn';
      try { localStorage.setItem('cpi_lang', en ? 'en' : 'bn'); } catch (_) {}
    });
    (function () {
      var pw = document.getElementById('password'), eye = document.getElementById('pwShow');
      eye.addEventListener('click', function () {
        var show = pw.type === 'password';
        pw.type = show ? 'text' : 'password';
        eye.setAttribute('aria-pressed', show);
        pw.focus();
      });
      var submit = document.querySelector('.submit');
      document.querySelector('form').addEventListener('submit', function () { pw.type = 'password'; submit.disabled = true; });
      window.addEventListener('pageshow', function () { submit.disabled = false; });
    })();
    (function () {
      var img = document.getElementById('captchaImg');
      if (!img) return;
      var input = document.getElementById('captcha'), base = img.src.split('?')[0];
      function fresh() { img.src = base + '?' + Date.now(); input.value = ''; }
      document.getElementById('captchaNew').addEventListener('click', function () { fresh(); input.focus(); });
      // Codes last five minutes; also renew when the page comes back from the Back button.
      setInterval(function () { if (!input.value) fresh(); }, 240000);
      window.addEventListener('pageshow', function (e) { if (e.persisted) fresh(); });
    })();
    if (document.documentElement.classList.contains('en')) document.documentElement.lang = 'en';
  </script>
</body>
</html>
