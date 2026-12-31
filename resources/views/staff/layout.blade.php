<!DOCTYPE html>
<html lang="bn">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <meta name="theme-color" content="#101c34">
  <meta name="robots" content="noindex,nofollow">
  <title>@yield('title') | CPI Management &amp; Technology</title>
  <link rel="stylesheet" href="{{ asset('css/fonts.css') }}?v={{ filemtime(public_path('css/fonts.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/staff-pages.css') }}?v={{ filemtime(public_path('css/staff-pages.css')) }}">
  <script nonce="{{ app('csp.nonce') }}">
    try { if (localStorage.getItem('cpi_lang') === 'en') { document.documentElement.classList.add('en'); document.documentElement.lang = 'en'; } } catch (_) {}
  </script>
</head>
<body>
  <header class="bar">
    <a class="back" href="{{ route('portal') }}">← {{ \App\Support\Bi::text('পোর্টালে ফিরুন', 'Back to portal') }}</a>
    <nav>
      @if (config('crm.two_factor'))
        <a href="{{ route('security') }}" @class(['on' => request()->routeIs('security')])>{{ \App\Support\Bi::text('২-ধাপ লগইন', 'Two-step sign-in') }}</a>
      @endif
      @if (auth('web')->user()?->isSuper())
        <a href="{{ route('activity') }}" @class(['on' => request()->routeIs('activity')])>{{ \App\Support\Bi::text('কার্যক্রমের লগ', 'Activity log') }}</a>
      @endif
    </nav>
    <button type="button" id="langBtn">{{ \App\Support\Bi::text('English', 'বাংলা') }}</button>
  </header>
  <main>@yield('body')</main>
  <script nonce="{{ app('csp.nonce') }}">
    document.getElementById('langBtn').addEventListener('click', function () {
      var en = document.documentElement.classList.toggle('en');
      document.documentElement.lang = en ? 'en' : 'bn';
      try { localStorage.setItem('cpi_lang', en ? 'en' : 'bn'); } catch (_) {}
      labels();
    });
    // <option> cannot hold two spans, so its text comes from data attributes.
    function labels() {
      var en = document.documentElement.classList.contains('en');
      document.querySelectorAll('[data-bn]').forEach(function (o) { o.textContent = en ? o.dataset.en : o.dataset.bn; });
    }
    labels();
  </script>
</body>
</html>
