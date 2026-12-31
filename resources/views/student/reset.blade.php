@extends('student.layout')
@section('title', 'New Password')
@section('heading')<span data-lang-bn>নতুন পাসওয়ার্ড</span><span data-lang-en>New password</span>@endsection
@section('sub')<span data-lang-bn>কমপক্ষে ৮টি (অক্ষর ও সংখ্যা মিলিয়ে) পাসওয়ার্ড দিন</span><span data-lang-en>At least 8 characters, letters and digits</span>@endsection
@section('body')
  @error('email')
    <div class="error" role="alert"><span data-lang-bn>লিংকটি আর কাজ করছে না বা ইমেইল মেলেনি। আবার "পাসওয়ার্ড ভুলে গেছেন?" থেকে নতুন লিংক নিন।</span><span data-lang-en>This link no longer works or the e-mail does not match. Ask for a new link.</span></div>
  @enderror
  @error('password')
    <div class="error" role="alert"><span data-lang-bn>দুই ঘরে একই পাসওয়ার্ড দিন, কমপক্ষে ৮টি, অক্ষর ও সংখ্যা মিলিয়ে; সহজ শব্দ চলবে না।</span><span data-lang-en>Type the same password twice, at least 8 characters with letters and digits; no obvious words.</span></div>
  @enderror
  <form method="POST" action="{{ route('student.password.update') }}" class="main-form">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <label for="email"><span data-lang-bn>ইমেইল</span><span data-lang-en>E-mail</span></label>
    <div class="field"><input id="email" name="email" type="email" value="{{ old('email', $email) }}" required autocomplete="username" maxlength="191"></div>
    <label for="password"><span data-lang-bn>নতুন পাসওয়ার্ড</span><span data-lang-en>New password</span></label>
    @include('student.partials.password', ['id' => 'password', 'name' => 'password', 'autocomplete' => 'new-password', 'minlength' => 8])
    <label for="password_confirmation"><span data-lang-bn>আবার লিখুন</span><span data-lang-en>Type it again</span></label>
    @include('student.partials.password', ['id' => 'password_confirmation', 'name' => 'password_confirmation', 'autocomplete' => 'new-password', 'minlength' => 8])
    <button class="submit" type="submit"><span data-lang-bn>পাসওয়ার্ড সেট করুন</span><span data-lang-en>Set password</span></button>
  </form>
  <p class="back"><a href="{{ route('student.login') }}"><span data-lang-bn>← লগইনে ফিরে যান</span><span data-lang-en>← Back to sign in</span></a></p>
@endsection
