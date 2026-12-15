<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductionSetupTest extends TestCase
{
    use RefreshDatabase;

    private function form(array $over = []): array
    {
        return $over + ['token' => 'setup-secret', 'name' => 'Principal', 'email' => 'Principal@cpi.test',
            'password' => 'first-pass-1', 'password_confirmation' => 'first-pass-1'];
    }

    public function test_setup_is_hidden_without_a_token(): void
    {
        config(['crm.setup_token' => null]);
        $this->get('/setup')->assertNotFound();
        $this->post('/setup', $this->form())->assertNotFound();
    }

    public function test_setup_creates_the_first_super_admin_once(): void
    {
        config(['crm.setup_token' => 'setup-secret']);
        $this->get('/login')->assertSee(route('setup'), false);
        $this->get('/setup')->assertOk();

        $this->post('/setup', $this->form(['token' => 'wrong']))->assertSessionHasErrors('token');
        $this->assertSame(0, User::count());

        $this->post('/setup', $this->form())->assertRedirect('/');
        $admin = User::firstOrFail();
        $this->assertSame(['principal@cpi.test', 'super', true], [$admin->email, $admin->role, $admin->canSignIn()]);
        $this->assertAuthenticatedAs($admin);
        $this->get('/')->assertOk()->assertSee('"isSuper":true', false);

        // Closed for good once an account exists.
        auth()->logout();
        $this->get('/setup')->assertNotFound();
        $this->post('/setup', $this->form(['email' => 'second@cpi.test']))->assertNotFound();
        $this->get('/login')->assertDontSee(route('setup'), false);
        $this->assertSame(1, User::count());
    }

    public function test_production_pages_do_not_offer_sample_data(): void
    {
        config(['crm.sample_data' => false]);
        $user = User::create(['cpi_user_id' => 'USR-1', 'name' => 'A', 'email' => 'a@cpi.test', 'role' => 'super', 'active' => true, 'password' => 'x-pass-1234']);
        $user->forceFill(['password_set_at' => now()])->save();

        $this->actingAs($user)->get('/')->assertOk()->assertSee('sampleData: false', false);
    }

    public function test_security_headers(): void
    {
        $this->get('/login')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'same-origin');
    }
}
