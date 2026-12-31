<!DOCTYPE html>
<html lang="bn">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <meta name="theme-color" content="#101c34">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="description" content="CPI Management & Technology — Student administration, attendance, semester promotion, fees, admissions and advanced Employee HR management">
  <title>CPI Management & Technology | Campus Administration Portal</title>
  <link rel="stylesheet" href="{{ asset('css/fonts.css') }}?v={{ filemtime(public_path('css/fonts.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body>
  <div class="app"><aside class="sidebar" id="sidebar"></aside><div class="mobile-shade" id="shade"></div><main class="main"><header class="topbar" id="topbar"></header><div class="content" id="content"></div></main></div>
  <div id="modalRoot"></div><div id="toastRoot" role="status" aria-live="polite"></div>
  <input id="importFile" type="file" accept="application/json,.json" hidden>
  {{-- Kept inline: the ID-card print window copies this block's text. --}}
  <style id="id-card-styles">
{!! file_get_contents(public_path('css/id-card.css')) !!}
  </style>
  <script type="application/json" id="cpi-state">{!! $stateJson !!}</script>
  <script type="application/json" id="cpi-revisions">{!! $revisionsJson !!}</script>
  <script nonce="{{ app('csp.nonce') }}">
    window.CPI_CONFIG = {
      syncUrl: @json(route('sync')),
      changesUrl: @json(route('changes')),
      pollMs: @json(max(5, (int) config('crm.poll_seconds')) * 1000),
      sampleData: @json((bool) config('crm.sample_data')),
      loginUrl: @json(route('login')),
      logoutUrl: @json(route('logout')),
      passwordUrl: @json(route('password.change')),
      userPasswordUrl: @json(route('users.password', ['cpiUserId' => '__ID__'])),
      collections: @json($collections),
      superOnlyKeys: @json(config('crm.super_only_keys')),
      scope: @json($scope),
      securityUrl: @json(config('crm.two_factor') ? route('security') : null),
      activityUrl: @json(route('activity')),
      user: @json($user),
      passwordSet: @json($passwordSet),
      accounts: @json($accounts),
      studentAccountsUrl: @json(route('student-accounts')),
      studentPasswordUrl: @json(route('student-accounts.password', ['studentKey' => '__ID__'])),
      studentStatusUrl: @json(route('student-accounts.status', ['studentKey' => '__ID__'])),
      studentPanelUrl: @json(route('student.login')),
    };
    window.CPI_FONT_CSS = @json(asset('css/fonts.css'));
  </script>
  <script src="{{ asset('js/cpi-sync.js') }}?v={{ filemtime(public_path('js/cpi-sync.js')) }}"></script>
  <script src="{{ asset('js/cpi-i18n.js') }}?v={{ filemtime(public_path('js/cpi-i18n.js')) }}"></script>
  <script src="{{ asset('js/cpi-users.js') }}?v={{ filemtime(public_path('js/cpi-users.js')) }}"></script>
  <script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}"></script>
  <script nonce="{{ app('csp.nonce') }}">CPII18n.start();</script>
</body>
</html>
