<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class LoginCaptchaTest extends TestCase
{
    use RefreshDatabase;

    private const LOGIN = ['email' => 'boss@cpi.test', 'password' => 'secret-pass-123'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['captcha.disable' => false]);
        $this->artisan('cpi:admin', ['email' => self::LOGIN['email'], '--name' => 'Boss', '--password' => self::LOGIN['password']])->assertSuccessful();
    }

    /** Load a picture and return the code it shows. */
    private function code(): string
    {
        $this->get('/captcha')->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        return implode('', Cache::get('captcha_'.md5(session('captcha.key'))));
    }

    public function test_correct_code_signs_in(): void
    {
        $this->get('/login')->assertSee('captchaImg', false);
        $this->post('/login', self::LOGIN + ['captcha' => ' '.strtoupper($this->code())])->assertRedirect('/');
        $this->assertAuthenticated();
    }

    public function test_missing_or_wrong_code_is_refused_even_with_the_right_password(): void
    {
        $this->code();
        $this->post('/login', self::LOGIN)->assertRedirect('/login')->assertSessionHasErrors('captcha');
        $this->code();
        $this->post('/login', self::LOGIN + ['captcha' => 'zzzzz'])->assertRedirect('/login')->assertSessionHasErrors('captcha');
        $this->post('/login', self::LOGIN + ['captcha' => ['x']])->assertSessionHasErrors('captcha');
        $this->assertGuest();
    }

    public function test_a_code_works_only_once(): void
    {
        $code = $this->code();
        $this->post('/login', ['password' => 'wrong', 'captcha' => $code] + self::LOGIN)->assertSessionHasErrors(['email' => 'failed']);
        $this->post('/login', self::LOGIN + ['captcha' => $code])->assertSessionHasErrors('captcha');
        $this->assertGuest();
    }

    public function test_easier_styles_and_the_api_cannot_be_requested(): void
    {
        $this->get('/captcha/mini')->assertOk();
        $this->assertCount(5, Cache::get('captcha_'.md5(session('captcha.key'))));
        $this->get('/captcha/api/mini')->assertNotFound();
    }
}
