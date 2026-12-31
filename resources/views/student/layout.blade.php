<!DOCTYPE html>
<html lang="bn">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <meta name="theme-color" content="#0b8583">
  <meta name="robots" content="noindex,nofollow">
  <title>@yield('title', 'Student Panel') | CPI Management &amp; Technology</title>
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
      <p>@hasSection('portal')@yield('portal')@else<span data-lang-bn>স্টুডেন্ট প্যানেল</span><span data-lang-en>Student Panel</span>@endif</p>
    </div>
    <div class="right">
      <div class="head">
        <div>
          <h1>@yield('heading')</h1>
          <p class="sub">@yield('sub')</p>
        </div>
        <button type="button" class="lang" id="langBtn"><span data-lang-bn>English</span><span data-lang-en>বাংলা</span></button>
      </div>
      @include('partials.expired')
      @yield('body')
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
    if (document.documentElement.classList.contains('en')) document.documentElement.lang = 'en';
    document.querySelectorAll('.eye').forEach(function (eye) {
      var pw = document.getElementById(eye.dataset.for);
      eye.addEventListener('click', function () {
        var show = pw.type === 'password';
        pw.type = show ? 'text' : 'password';
        eye.setAttribute('aria-pressed', show);
        pw.focus();
      });
    });
    (function () {
      var form = document.querySelector('form.main-form');
      if (!form) return;
      var submit = form.querySelector('.submit');
      form.addEventListener('submit', function () {
        form.querySelectorAll('input[type=text].pwfield').forEach(function (i) { i.type = 'password'; });
        submit.disabled = true;
      });
      window.addEventListener('pageshow', function () { submit.disabled = false; });
    })();
    (function () {
      var img = document.getElementById('captchaImg');
      if (!img) return;
      var input = document.getElementById('captcha'), base = img.src.split('?')[0];
      function fresh() { img.src = base + '?' + Date.now(); input.value = ''; }
      document.getElementById('captchaNew').addEventListener('click', function () { fresh(); input.focus(); });
      setInterval(function () { if (!input.value) fresh(); }, 240000);
      window.addEventListener('pageshow', function (e) { if (e.persisted) fresh(); });
    })();
  </script>
</body>
</html>
