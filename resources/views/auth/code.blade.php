@extends('student.layout')
@section('title', 'Verification')
@section('portal')@isset($student)<span data-lang-bn>স্টুডেন্ট প্যানেল</span><span data-lang-en>Student Panel</span>@else<span data-lang-bn>অ্যাডমিন পোর্টাল</span><span data-lang-en>Admin Portal</span>@endisset @endsection
@section('heading')<span data-lang-bn>যাচাই কোড দিন</span><span data-lang-en>Enter your code</span>@endsection
@section('sub')<span data-lang-bn>মোবাইলের অথেনটিকেটর অ্যাপে দেখানো ৬ সংখ্যার কোড</span><span data-lang-en>The 6-digit code from your authenticator app</span>@endsection
@section('body')
  @error('code')
    <div class="error" role="alert"><span data-lang-bn>কোডটি মেলেনি। অ্যাপের বর্তমান কোডটি দিন।</span><span data-lang-en>The code did not match. Use the current code in the app.</span></div>
  @enderror
  <form method="POST" action="{{ isset($student) ? route('student.code.check') : route('login.code.check') }}" class="main-form">
    @csrf
    <label for="code"><span data-lang-bn>কোড</span><span data-lang-en>Code</span></label>
    <div class="field"><input id="code" name="code" type="text" required autofocus autocomplete="one-time-code" maxlength="20"></div>
    <button class="submit" type="submit"><span data-lang-bn>যাচাই করুন</span><span data-lang-en>Verify</span></button>
  </form>
  <p class="foot"><span data-lang-bn>মোবাইল কাছে না থাকলে একটি রিকভারি কোড লিখুন।</span><span data-lang-en>No phone with you? Type one of your recovery codes.</span></p>
  <p class="back"><a href="{{ isset($student) ? route('student.login') : route('login') }}"><span data-lang-bn>লগইন পেজে ফিরে যান</span><span data-lang-en>Back to sign in</span></a></p>
@endsection
