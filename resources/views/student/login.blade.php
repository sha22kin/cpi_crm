@extends('student.layout')
@section('title', 'Student Login')
@section('heading')<span data-lang-bn>শিক্ষার্থী লগইন</span><span data-lang-en>Student sign in</span>@endsection
@section('sub')<span data-lang-bn>ভর্তির সময় দেওয়া ইমেইল ও পাসওয়ার্ড দিন</span><span data-lang-en>Use the e-mail you gave at admission</span>@endsection
@section('body')
  @if (session('reset'))
    <div class="note" role="status"><span data-lang-bn>নতুন পাসওয়ার্ড সেট হয়েছে। এখন লগইন করুন।</span><span data-lang-en>Your new password is set. Sign in now.</span></div>
  @endif
  @error('email')
    @php($wait = str_starts_with($message, 'throttle:') ? (int) substr($message, 9) : null)
    <div class="error" role="alert">
      @if ($wait !== null)
        <span data-lang-bn>অনেকবার ভুল চেষ্টা হয়েছে। {{ $wait }} সেকেন্ড পরে আবার চেষ্টা করুন।</span><span data-lang-en>Too many attempts. Try again in {{ $wait }} seconds.</span>
      @elseif ($message === 'suspended')
        <span data-lang-bn>আপনার অ্যাকাউন্ট সাময়িকভাবে বন্ধ (সাসপেন্ড) আছে। অফিসে যোগাযোগ করুন।</span><span data-lang-en>Your account is suspended for now. Please contact the office.</span>
      @elseif ($message === 'blocked')
        <span data-lang-bn>আপনার অ্যাকাউন্ট ব্লক করা আছে। অফিসে যোগাযোগ করুন।</span><span data-lang-en>Your account is blocked. Please contact the office.</span>
      @elseif ($message === 'failed')
        <span data-lang-bn>ইমেইল বা পাসওয়ার্ড সঠিক নয়। প্রথমবার হলে "পাসওয়ার্ড ভুলে গেছেন?" থেকে পাসওয়ার্ড সেট করুন।</span><span data-lang-en>Wrong e-mail or password. First time here? Set a password with "Forgot password?".</span>
      @else
        <span data-lang-bn>সঠিক ইমেইল দিন।</span><span data-lang-en>Enter a valid e-mail.</span>
      @endif
    </div>
  @enderror
  @error('password')
    <div class="error" role="alert"><span data-lang-bn>পাসওয়ার্ড দিন।</span><span data-lang-en>Enter your password.</span></div>
  @enderror

  <form method="POST" action="{{ route('student.login.attempt') }}" class="main-form">
    @csrf
    <label for="email"><span data-lang-bn>ইমেইল</span><span data-lang-en>E-mail</span></label>
    <div class="field"><input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" maxlength="191"></div>
    <label for="password"><span data-lang-bn>পাসওয়ার্ড</span><span data-lang-en>Password</span></label>
    @include('student.partials.password', ['id' => 'password', 'name' => 'password', 'autocomplete' => 'current-password'])
    @include('student.partials.captcha')
    <div class="links">
      <label class="remember" style="margin:0"><input type="checkbox" name="remember" value="1"> <span data-lang-bn>মনে রাখুন</span><span data-lang-en>Remember me</span></label>
      <a href="{{ route('student.password.request') }}"><span data-lang-bn>পাসওয়ার্ড ভুলে গেছেন?</span><span data-lang-en>Forgot password?</span></a>
    </div>
    <button class="submit" type="submit"><span data-lang-bn>লগইন</span><span data-lang-en>Sign in</span></button>
  </form>
  <p class="foot"><span data-lang-bn>ইমেইল মনে না থাকলে অফিসে যোগাযোগ করুন</span><span data-lang-en>Don't know your e-mail? Ask the office</span></p>
@endsection
