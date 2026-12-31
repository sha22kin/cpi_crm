@unless (config('captcha.disable'))
  <label for="captcha"><span data-lang-bn>ছবির কোডটি লিখুন</span><span data-lang-en>Enter the code in the picture</span></label>
  <div class="captcha">
    <div class="code"><img id="captchaImg" src="{{ route('captcha') }}?{{ Str::random(8) }}" width="190" height="48" alt="Captcha">
    <button type="button" id="captchaNew" title="নতুন কোড / New code" aria-label="নতুন কোড / New code"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 11a8 8 0 1 0-2.3 6.3"/><path d="M20 4v7h-7"/></svg></button></div>
    <input id="captcha" name="captcha" type="text" required autocomplete="off" autocapitalize="none" autocorrect="off" spellcheck="false" maxlength="20">
  </div>
@endunless
@error('captcha')
  <div class="error" role="alert"><span data-lang-bn>ছবির কোডটি মেলেনি। নতুন কোডটি লিখুন।</span><span data-lang-en>The code did not match. Enter the new code.</span></div>
@enderror
