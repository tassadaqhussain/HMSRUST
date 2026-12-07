<?php

namespace Tests\Feature\Foundation;

use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesHospitals;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use CreatesHospitals, RefreshDatabase;

    public function test_totp_matches_rfc6238_vector(): void
    {
        $secret = Totp::base32Encode('12345678901234567890');
        $this->assertSame('287082', Totp::code($secret, 59));
        $this->assertTrue(Totp::verify($secret, '287082', 1, 59));
        $this->assertFalse(Totp::verify($secret, '000000', 1, 59));
    }

    public function test_login_returns_token_and_permissions_and_me_works(): void
    {
        $t = $this->makeTenant('alpha');
        $this->makeUser($t, 'hospital_admin', 'admin@alpha.test');

        $res = $this->postJson('/api/v1/auth/login', ['tenant_code' => 'alpha', 'email' => 'ADMIN@alpha.test', 'password' => self::PASSWORD])->assertOk();
        $this->assertContains('hospital.branches.manage', $res->json('data.user.permissions'));
        $this->assertArrayNotHasKey('password', $res->json('data.user'));

        $this->asToken($res->json('data.token'))->getJson('/api/v1/auth/me')
            ->assertOk()->assertJsonPath('data.tenant_id', $t->id);
    }

    public function test_credential_failures_are_indistinguishable(): void
    {
        $t = $this->makeTenant('alpha');
        $this->makeUser($t, 'nurse', 'n@alpha.test');
        $this->makeTenant('beta');

        $bodies = [
            $this->postJson('/api/v1/auth/login', ['tenant_code' => 'alpha', 'email' => 'n@alpha.test', 'password' => 'wrong'])->assertStatus(422)->json(),
            $this->postJson('/api/v1/auth/login', ['tenant_code' => 'alpha', 'email' => 'ghost@alpha.test', 'password' => 'wrong'])->assertStatus(422)->json(),
            $this->postJson('/api/v1/auth/login', ['tenant_code' => 'nope', 'email' => 'n@alpha.test', 'password' => self::PASSWORD])->assertStatus(422)->json(),
            // Right credentials, wrong tenant.
            $this->postJson('/api/v1/auth/login', ['tenant_code' => 'beta', 'email' => 'n@alpha.test', 'password' => self::PASSWORD])->assertStatus(422)->json(),
            // Tenant user cannot use the platform (no tenant code) entrance.
            $this->postJson('/api/v1/auth/login', ['email' => 'n@alpha.test', 'password' => self::PASSWORD])->assertStatus(422)->json(),
        ];
        $this->assertCount(1, array_unique(array_map('json_encode', $bodies)));
    }

    public function test_suspended_tenant_cannot_log_in(): void
    {
        $t = $this->makeTenant('alpha', 'suspended');
        $this->makeUser($t, 'nurse', 'n@alpha.test');
        $this->postJson('/api/v1/auth/login', ['tenant_code' => 'alpha', 'email' => 'n@alpha.test', 'password' => self::PASSWORD])->assertStatus(422);
    }

    public function test_account_locks_after_repeated_failures_even_for_correct_password(): void
    {
        $t = $this->makeTenant('alpha');
        $this->makeUser($t, 'nurse', 'n@alpha.test');
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['tenant_code' => 'alpha', 'email' => 'n@alpha.test', 'password' => 'bad'])->assertStatus(422);
        }
        $this->postJson('/api/v1/auth/login', ['tenant_code' => 'alpha', 'email' => 'n@alpha.test', 'password' => self::PASSWORD])->assertStatus(422);

        $this->travel(16)->minutes();
        $this->postJson('/api/v1/auth/login', ['tenant_code' => 'alpha', 'email' => 'n@alpha.test', 'password' => self::PASSWORD])->assertOk();
    }

    public function test_platform_admin_logs_in_without_tenant_code(): void
    {
        $this->makeUser(null, 'platform_admin', 'root@platform.test');
        $token = $this->loginToken('root@platform.test', null);
        $this->asToken($token)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.user_type', 'platform_admin');
    }

    public function test_mfa_enrolment_then_otp_required_at_login(): void
    {
        $t = $this->makeTenant('alpha');
        $this->makeUser($t, 'doctor', 'd@alpha.test');
        $token = $this->loginToken('d@alpha.test', 'alpha');

        $secret = $this->asToken($token)->postJson('/api/v1/auth/mfa/setup')->assertOk()->json('data.secret');
        $this->asToken($token)->postJson('/api/v1/auth/mfa/confirm', ['code' => '000000'])->assertStatus(422);
        $this->asToken($token)->postJson('/api/v1/auth/mfa/confirm', ['code' => Totp::code($secret)])->assertOk();

        $creds = ['tenant_code' => 'alpha', 'email' => 'd@alpha.test', 'password' => self::PASSWORD];
        $this->postJson('/api/v1/auth/login', $creds)->assertStatus(422)->assertJsonValidationErrors('otp');
        $this->postJson('/api/v1/auth/login', $creds + ['otp' => '000000'])->assertStatus(422);
        $this->postJson('/api/v1/auth/login', $creds + ['otp' => Totp::code($secret)])->assertOk();
    }

    public function test_logout_revokes_token_and_unauthenticated_requests_are_rejected(): void
    {
        $t = $this->makeTenant('alpha');
        $this->makeUser($t, 'nurse', 'n@alpha.test');
        $token = $this->loginToken('n@alpha.test', 'alpha');

        $this->asToken($token)->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->asToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/branches')->assertUnauthorized();
    }

    public function test_expired_token_is_rejected(): void
    {
        $t = $this->makeTenant('alpha');
        $this->makeUser($t, 'nurse', 'n@alpha.test');
        $token = $this->loginToken('n@alpha.test', 'alpha');
        $this->travel(config('sanctum.expiration') + 1)->minutes();
        $this->asToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
}
