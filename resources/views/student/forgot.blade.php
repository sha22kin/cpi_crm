@extends('student.layout')
@section('title', 'Forgot Password')
@section('heading')<span data-lang-bn>পাসওয়ার্ড রিসেট</span><span data-lang-en>Reset password</span>@endsection
@section('sub')<span data-lang-bn>আপনার ইমেইলে নতুন পাসওয়ার্ড দেওয়ার লিংক যাবে</span><span data-lang-en>We will e-mail you a link to set a new password</span>@endsection
@section('body')
  @if (session('sent'))
    <div class="note" role="status"><span data-lang-bn>এই ইমেইলে অ্যাকাউন্ট থাকলে কয়েক মিনিটের মধ্যে লিংক পৌঁছাবে। স্প্যাম ফোল্ডারও দেখুন। না পেলে অফিসে যোগাযোগ করুন।</span><span data-lang-en>If an account uses this e-mail, a link arrives in a few minutes. Check the spam folder too. No e-mail? Ask the office.</span></div>
  @endif
  @error('email')
    <div class="error" role="alert"><span data-lang-bn>সঠিক ইমেইল দিন।</span><span data-lang-en>Enter a valid e-mail.</span></div>
  @enderror
  <form method="POST" action="{{ route('student.password.email') }}" class="main-form">
    @csrf
    <label for="email"><span data-lang-bn>ইমেইল</span><span data-lang-en>E-mail</span></label>
    <div class="field"><input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username" maxlength="191"></div>
    @include('student.partials.captcha')
    <button class="submit" type="submit"><span data-lang-bn>লিংক পাঠান</span><span data-lang-en>Send link</span></button>
  </form>
  <p class="back"><a href="{{ route('student.login') }}"><span data-lang-bn>← লগইনে ফিরে যান</span><span data-lang-en>← Back to sign in</span></a></p>
@endsection
