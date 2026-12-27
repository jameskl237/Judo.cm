<?php

namespace Tests\Feature\Identity;

use App\Enums\Role;
use App\Models\User;
use App\Notifications\SecurityCodeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ApiAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function login(array $data = [])
    {
        return $this->postJson('/api/v1/auth/login', ['login' => 'a@example.com', 'password' => 'password', 'device_name' => 'Test', ...$data]);
    }

    private function sentCode(User $user): string
    {
        return Notification::sent($user, SecurityCodeNotification::class)->last()->code;
    }

    private function wrong(string $code): string
    {
        return $code === '000000' ? '111111' : '000000';
    }

    public function test_login_by_email_or_phone_returns_a_token(): void
    {
        User::factory()->role(Role::Athlete)->create(['email' => 'a@example.com', 'phone' => '+237699112233']);

        $token = $this->login()->assertOk()->json('token');
        $this->login(['login' => '6 99 11 22 33'])->assertOk();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk()
            ->assertJsonPath('data.roles.0.role', 'athlete')->assertJsonMissingPath('data.password');
    }

    public function test_wrong_password_unknown_account_and_throttling(): void
    {
        User::factory()->create(['email' => 'a@example.com']);

        $known = $this->login(['password' => 'non'])->assertUnprocessable()->json('message');
        $unknown = $this->login(['login' => 'x@example.com'])->assertUnprocessable()->json('message');
        $this->assertSame($known, $unknown);

        for ($i = 0; $i < 4; $i++) {
            $this->login(['password' => 'non'])->assertUnprocessable();
        }
        $this->login()->assertStatus(429);
    }

    public function test_federal_account_needs_a_code_then_the_device_is_trusted(): void
    {
        $user = User::factory()->role(Role::FederationAgent)->create(['email' => 'a@example.com']);

        $challenge = $this->login()->assertStatus(202)->assertJsonMissingPath('token')->json('challenge_id');
        $body = ['challenge_id' => $challenge, 'code' => $this->sentCode($user), 'device_name' => 'Test'];
        $this->postJson('/api/v1/auth/login/verify', [...$body, 'code' => $this->wrong($body['code'])])->assertUnprocessable();
        $device = $this->postJson('/api/v1/auth/login/verify', $body)->assertOk()->json('device_token');
        $this->postJson('/api/v1/auth/login/verify', $body)->assertUnprocessable();

        $this->login(['device_token' => $device])->assertOk();
        $this->login(['device_token' => 'faux'])->assertStatus(202);
    }

    public function test_code_is_blocked_after_five_attempts_and_expires(): void
    {
        $user = User::factory()->role(Role::President)->create(['email' => 'a@example.com']);
        $verify = fn (string $id, string $code) => $this->postJson('/api/v1/auth/login/verify', ['challenge_id' => $id, 'code' => $code, 'device_name' => 'T']);

        $id = $this->login()->json('challenge_id');
        $code = $this->sentCode($user);
        for ($i = 0; $i < 5; $i++) {
            $verify($id, $this->wrong($code))->assertUnprocessable();
        }
        $verify($id, $code)->assertUnprocessable();

        $id = $this->login()->json('challenge_id');
        $code = $this->sentCode($user);
        $this->travel(16)->minutes();
        $verify($id, $code)->assertUnprocessable();
    }

    public function test_password_reset_does_not_reveal_accounts_and_revokes_tokens(): void
    {
        $user = User::factory()->create(['email' => 'a@example.com']);
        $old = $this->login()->json('token');

        $this->postJson('/api/v1/auth/password/forgot', ['login' => 'x@example.com'])->assertStatus(202)->assertJsonStructure(['challenge_id']);
        $id = $this->postJson('/api/v1/auth/password/forgot', ['login' => 'a@example.com'])->assertStatus(202)->json('challenge_id');
        $body = ['challenge_id' => $id, 'code' => $this->sentCode($user), 'password' => 'court', 'device_name' => 'T'];

        $this->postJson('/api/v1/auth/password/reset', $body)->assertUnprocessable()->assertJsonValidationErrors('password');
        // Un code de réinitialisation ne sert pas à se connecter.
        $this->postJson('/api/v1/auth/login/verify', $body)->assertUnprocessable();
        $this->postJson('/api/v1/auth/password/reset', [...$body, 'password' => 'nouveaupass1'])->assertOk();

        $this->assertTrue(Hash::check('nouveaupass1', $user->refresh()->password));
        $this->withToken($old)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_registration_only_gives_the_buyer_role_and_requires_email_verification(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'last_name' => 'Test', 'first_name' => 'Ada', 'email' => 'A@Example.com', 'password' => 'motdepasse1',
            'consent' => true, 'roles' => ['administrator'], 'status' => 'disabled',
        ])->assertStatus(202);
        $user = User::sole();

        $this->assertSame([Role::Buyer], $user->roles());
        $this->assertTrue($user->isActive());
        $this->login(['password' => 'motdepasse1'])->assertStatus(202);
        $this->postJson('/api/v1/auth/login/verify', ['challenge_id' => $response->json('challenge_id'), 'code' => Notification::sent($user, SecurityCodeNotification::class)->first()->code, 'device_name' => 'T'])->assertOk();
        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_refresh_replaces_the_token(): void
    {
        User::factory()->create(['email' => 'a@example.com']);
        $old = $this->login()->json('token');
        $new = $this->withToken($old)->postJson('/api/v1/auth/refresh')->assertOk()->json('token');

        $this->app['auth']->forgetGuards();
        $this->withToken($old)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($new)->getJson('/api/v1/auth/me')->assertOk();
    }
}
