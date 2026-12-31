<!DOCTYPE html>
<html lang="bn">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <meta name="theme-color" content="#101c34">
  <meta name="robots" content="noindex,nofollow">
  <title>Setup | CPI Management &amp; Technology</title>
  <link rel="stylesheet" href="{{ asset('css/fonts.css') }}?v={{ filemtime(public_path('css/fonts.css')) }}">
  <style>
    :root{--navy:#101c34;--teal:#16a6a3;--ink:#1b2b45;--muted:#77849a;--border:#e3eaf2;--red:#e45c68}
    *{box-sizing:border-box}
    body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;font-family:'Hind Siliguri',sans-serif;color:var(--ink);
      background:radial-gradient(circle at 15% 10%,#1d3a5f 0,transparent 45%),linear-gradient(165deg,#142340 0%,#0c172d 92%)}
    .card{width:min(420px,100%);background:#fff;border-radius:20px;padding:34px 32px 28px;box-shadow:0 24px 60px rgba(4,12,28,.45)}
    .brand{display:flex;align-items:center;gap:13px;margin-bottom:26px}
    .brand-icon{width:48px;height:48px;border-radius:15px;background:linear-gradient(140deg,#19baaa,#437dea);color:#fff;display:grid;place-items:center;box-shadow:0 9px 19px #0e8f9650;flex-shrink:0}
    .brand strong{display:block;font-size:18px;font-weight:700;line-height:1.25}
    .brand small{display:block;color:var(--muted);font-size:12px;margin-top:2px}
    h1{font-size:20px;margin:0 0 4px;font-weight:700}
    p.sub{margin:0 0 22px;color:var(--muted);font-size:13px}
    label{display:block;font-size:13px;font-weight:600;color:#405e71;margin:0 0 6px}
    input[type=email],input[type=password],input[type=text]{width:100%;border:1px solid var(--border);border-radius:11px;padding:11px 13px;font:inherit;font-size:14px;color:var(--ink);outline:0;margin-bottom:16px;background:#fff}
    input:focus{border-color:var(--teal);box-shadow:0 0 0 3px #16a6a31f}
    .remember{display:flex;align-items:center;gap:8px;font-size:13px;color:#52647c;margin:-4px 0 20px;font-weight:500}
    .remember input{accent-color:var(--teal)}
    button{font:inherit;cursor:pointer}
    .submit{width:100%;border:0;border-radius:11px;padding:12px;font-size:15px;font-weight:700;color:#fff;background:linear-gradient(100deg,#0b9a98,#20bdb3);box-shadow:0 6px 14px #16a6a333}
    .error{background:#fdecee;color:#b23744;border:1px solid #f6c9ce;border-radius:11px;padding:10px 13px;font-size:13px;margin-bottom:18px}
    .foot{display:flex;justify-content:space-between;align-items:center;margin-top:20px;font-size:12px;color:var(--muted)}
    .lang{border:1px solid var(--border);border-radius:9px;background:#fff;color:#52647c;padding:6px 11px;font-weight:700;font-size:12px}
    [data-lang-en]{display:none}
    html.en [data-lang-en]{display:revert}
    html.en [data-lang-bn]{display:none}
  </style>
  <script nonce="{{ app('csp.nonce') }}">
    try { if (localStorage.getItem('cpi_lang') === 'en') document.documentElement.classList.add('en'); } catch (_) {}
  </script>
</head>
<body>
  <main class="card">
    <div class="brand">
      <div class="brand-icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="m2 10 10-5 10 5-10 5-10-5Z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/><path d="M22 10v7"/></svg></div>
      <div>
        <strong><span data-lang-bn>সিপিআই ম্যানেজমেন্ট অ্যান্ড টেকনোলজি</span><span data-lang-en>CPI Management &amp; Technology</span></strong>
        <small><span data-lang-bn>প্রথমবার সেটআপ</span><span data-lang-en>First-time setup</span></small>
      </div>
    </div>

    <h1><span data-lang-bn>প্রথম সুপার অ্যাডমিন তৈরি</span><span data-lang-en>Create the first Super Admin</span></h1>
    <p class="sub"><span data-lang-bn>এই পেজ একবারই কাজ করে। অ্যাকাউন্ট তৈরি হলে নিজে থেকে বন্ধ হয়ে যাবে।</span><span data-lang-en>This page works once. It closes itself after the account is created.</span></p>

    @if ($errors->any())
      <div class="error" role="alert">
        @if ($errors->has('token'))
          <span data-lang-bn>সেটআপ কোড সঠিক নয় (.env ফাইলের CRM_SETUP_TOKEN)।</span><span data-lang-en>Wrong setup code (CRM_SETUP_TOKEN in .env).</span>
        @elseif ($errors->has('password'))
          <span data-lang-bn>পাসওয়ার্ড কমপক্ষে ৮টি (অক্ষর ও সংখ্যা মিলিয়ে) হতে হবে এবং দুবার একই হতে হবে।</span><span data-lang-en>Password must be at least 8 characters with letters and digits, not an obvious word, and match.</span>
        @else
          <span data-lang-bn>সব ঘর সঠিকভাবে পূরণ করুন।</span><span data-lang-en>Please fill in every field correctly.</span>
        @endif
      </div>
    @endif

    <form method="POST" action="{{ route('setup.store') }}">
      @csrf
      <label for="token"><span data-lang-bn>সেটআপ কোড</span><span data-lang-en>Setup code</span></label>
      <input id="token" name="token" type="password" required autocomplete="off" maxlength="200">
      <label for="name"><span data-lang-bn>আপনার নাম</span><span data-lang-en>Your name</span></label>
      <input id="name" name="name" type="text" value="{{ old('name') }}" required maxlength="90">
      <label for="email"><span data-lang-bn>ইমেইল (লগইনের জন্য)</span><span data-lang-en>Email (for sign-in)</span></label>
      <input id="email" name="email" type="email" value="{{ old('email') }}" required maxlength="191" autocomplete="username">
      <label for="password"><span data-lang-bn>পাসওয়ার্ড (কমপক্ষে ৮টি, অক্ষর ও সংখ্যা মিলিয়ে)</span><span data-lang-en>Password (min. 8, letters and digits)</span></label>
      <input id="password" name="password" type="password" required minlength="8" maxlength="200" autocomplete="new-password">
      <label for="password_confirmation"><span data-lang-bn>পাসওয়ার্ড আবার</span><span data-lang-en>Repeat password</span></label>
      <input id="password_confirmation" name="password_confirmation" type="password" required minlength="8" maxlength="200" autocomplete="new-password">
      <button class="submit" type="submit"><span data-lang-bn>অ্যাকাউন্ট তৈরি করুন</span><span data-lang-en>Create account</span></button>
    </form>

    <div class="foot">
      <span></span>
      <button type="button" class="lang" id="langBtn"><span data-lang-bn>EN</span><span data-lang-en>বাংলা</span></button>
    </div>
  </main>
  <script nonce="{{ app('csp.nonce') }}">
    document.getElementById('langBtn').addEventListener('click', function () {
      var en = document.documentElement.classList.toggle('en');
      document.documentElement.lang = en ? 'en' : 'bn';
      try { localStorage.setItem('cpi_lang', en ? 'en' : 'bn'); } catch (_) {}
    });
    if (document.documentElement.classList.contains('en')) document.documentElement.lang = 'en';
  </script>
</body>
</html>
