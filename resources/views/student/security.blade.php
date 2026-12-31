@php use App\Support\Bi; @endphp
@extends('student.layout')
@section('title', 'Two-step sign-in')
@section('heading'){{ Bi::text('২-ধাপ লগইন', 'Two-step sign-in') }}@endsection
@section('sub'){{ Bi::text('পাসওয়ার্ডের পরে মোবাইল অ্যাপের একটি কোডও লাগবে', 'A code from your phone is asked after the password') }}@endsection
@section('body')
  @error('current_password')<div class="error" role="alert">{{ Bi::text('পাসওয়ার্ড সঠিক নয়।', 'Wrong password.') }}</div>@enderror
  @error('code')<div class="error" role="alert">{{ Bi::text('কোডটি মেলেনি। অ্যাপের বর্তমান কোডটি দিন।', 'The code did not match. Use the current code in the app.') }}</div>@enderror
  @if (session('off'))<div class="note" role="status">{{ Bi::text('২-ধাপ লগইন বন্ধ করা হয়েছে।', 'Two-step sign-in is off.') }}</div>@endif

  @if (session('recovery'))
    <div class="note" role="status">{{ Bi::text('চালু হয়েছে। মোবাইল হারালে এই কোডগুলো লাগবে, এখনই লিখে রাখুন। আর দেখানো হবে না।', 'It is on. Write these codes down now: you need them if you lose your phone. They are not shown again.') }}</div>
    <ul class="codes">@foreach (session('recovery') as $c)<li>{{ $c }}</li>@endforeach</ul>
  @elseif ($account->two_factor_confirmed_at)
    <div class="note">{{ Bi::text('চালু আছে। বন্ধ করতে পাসওয়ার্ড দিন।', 'It is on. Enter your password to turn it off.') }}</div>
    <form method="POST" action="{{ route('student.security.off') }}" class="main-form">@csrf
      <label for="pw">{{ Bi::text('পাসওয়ার্ড', 'Password') }}</label>
      @include('student.partials.password', ['id' => 'pw', 'name' => 'current_password', 'autocomplete' => 'current-password'])
      <button class="submit" type="submit">{{ Bi::text('বন্ধ করুন', 'Turn off') }}</button>
    </form>
  @elseif ($secret)
    <p class="foot">{{ Bi::text('Google Authenticator অ্যাপ দিয়ে ছবিটি স্ক্যান করে ৬ সংখ্যার কোডটি লিখুন।', 'Scan the picture with Google Authenticator and type the 6-digit code.') }}</p>
    <img class="qr" src="{{ $qr }}" width="180" height="180" alt="QR">
    <p class="foot">{{ Bi::text('স্ক্যান না হলে এই কী লিখুন:', 'Cannot scan? Type this key:') }} <code>{{ trim(chunk_split($secret, 4, ' ')) }}</code></p>
    <form method="POST" action="{{ route('student.security.confirm') }}" class="main-form">@csrf
      <label for="code">{{ Bi::text('কোড', 'Code') }}</label>
      <div class="field"><input id="code" name="code" type="text" inputmode="numeric" required autocomplete="one-time-code" maxlength="10"></div>
      <button class="submit" type="submit">{{ Bi::text('চালু করুন', 'Turn on') }}</button>
    </form>
  @else
    <form method="POST" action="{{ route('student.security.start') }}" class="main-form">@csrf
      <label for="pw">{{ Bi::text('পাসওয়ার্ড', 'Password') }}</label>
      @include('student.partials.password', ['id' => 'pw', 'name' => 'current_password', 'autocomplete' => 'current-password'])
      <button class="submit" type="submit">{{ Bi::text('চালু করা শুরু করুন', 'Set up') }}</button>
    </form>
  @endif
  <p class="back"><a href="{{ route('student.panel') }}">{{ Bi::text('প্যানেলে ফিরে যান', 'Back to the panel') }}</a></p>
@endsection
