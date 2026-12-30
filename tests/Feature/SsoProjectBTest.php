<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\SsoIdentityMapping;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SsoProjectBTest extends TestCase
{
    use RefreshDatabase;

    private const ISSUER = 'https://project-a.example.com';

    private const SECRET = 'this-is-a-test-sso-secret-with-more-than-32-bytes';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'sso.issuer' => self::ISSUER,
            'sso.verification_url' => self::ISSUER,
            'sso.shared_secret' => self::SECRET,
            'sso.allowed_roles' => ['admin', 'superadmin'],
        ]);
    }

    public function test_valid_opaque_token_creates_session_and_redirects_without_token(): void
    {
        $user = User::factory()->create([
            'email' => 'superadmin@example.test',
            'role' => 'super_admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $token = str_repeat('t', 64);
        $this->fakeProjectAVerification([
            'identity_type' => 'admin',
            'id' => 17,
            'name' => $user->name,
            'email' => $user->email,
            'role' => 'admin',
        ]);

        $response = $this->withHeader('Origin', self::ISSUER)
            ->get(route('sso.project-b.callback', ['token' => $token]));

        $response->assertRedirect();
        $this->assertStringNotContainsString($token, (string) $response->headers->get('Location'));
        $this->assertStringContainsString('tab_id=', (string) $response->headers->get('Location'));
        $this->assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertAuthenticatedAs($user);

        $this->assertDatabaseHas('sso_identity_mappings', [
            'issuer' => self::ISSUER,
            'subject' => 'admin:17',
            'user_id' => $user->id,
            'email' => $user->email,
        ]);

        Http::assertSent(function (Request $request) use ($token): bool {
            return $request->url() === self::ISSUER.'/api/sso/verify'
                && $request->method() === 'POST'
                && $request['token'] === $token
                && $request->hasHeader('X-SSO-Secret', self::SECRET);
        });
    }

    public function test_session_survives_the_redirect_to_dashboard(): void
    {
        $user = User::factory()->create([
            'email' => 'redirect@example.test',
            'role' => 'super_admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $token = str_repeat('r', 64);
        $this->fakeProjectAVerification([
            'identity_type' => 'admin',
            'id' => 19,
            'name' => $user->name,
            'email' => $user->email,
            'role' => 'superadmin',
        ]);

        $response = $this->followingRedirects()
            ->withHeader('Origin', self::ISSUER)
            ->get(route('sso.project-b.callback', ['token' => $token]));

        $response->assertOk();
        $this->assertAuthenticatedAs($user);
        $this->assertStringNotContainsString($token, $response->getContent());
    }

    public function test_project_a_rejection_is_not_authenticated(): void
    {
        $token = str_repeat('x', 64);
        $this->fakeProjectAVerification([], 401);

        $this->getJson(route('sso.project-b.callback', ['token' => $token]))
            ->assertUnauthorized()
            ->assertJson(['message' => 'Token SSO tidak valid atau sudah digunakan.']);

        $this->assertGuest();
    }

    public function test_invalid_project_a_response_is_rejected(): void
    {
        $token = str_repeat('x', 64);
        $this->fakeProjectAVerification(['id' => 17, 'email' => 'invalid@example.test']);

        $this->getJson(route('sso.project-b.callback', ['token' => $token]))
            ->assertStatus(502)
            ->assertJson(['message' => 'Respons verifikasi SSO tidak valid.']);

        $this->assertGuest();
    }

    public function test_local_role_must_match_project_a_verified_role(): void
    {
        User::factory()->create([
            'email' => 'admin@example.test',
            'role' => 'staff',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $token = str_repeat('x', 64);
        $this->fakeProjectAVerification([
            'identity_type' => 'admin',
            'id' => 18,
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'role' => 'admin',
        ]);

        $this->getJson(route('sso.project-b.callback', ['token' => $token]))
            ->assertForbidden();

        $this->assertGuest();
        $this->assertDatabaseMissing('sso_identity_mappings', [
            'issuer' => self::ISSUER,
            'subject' => 'admin:18',
        ]);
    }

    public function test_explicit_identity_mapping_can_authenticate_the_existing_super_admin(): void
    {
        $user = User::factory()->create([
            'email' => 'local-account@example.test',
            'role' => 'super_admin',
            'is_active' => true,
            'email_verified_at' => null,
        ]);
        SsoIdentityMapping::query()->create([
            'issuer' => self::ISSUER,
            'subject' => 'admin:2',
            'user_id' => $user->id,
            'email' => 'project-a-admin@example.test',
        ]);
        $token = str_repeat('m', 64);
        $this->fakeProjectAVerification([
            'identity_type' => 'admin',
            'id' => 2,
            'name' => 'Admin Pusat',
            'email' => 'project-a-admin@example.test',
            'role' => 'admin',
        ]);

        $response = $this->followingRedirects()
            ->withHeader('Origin', self::ISSUER)
            ->get(route('sso.project-b.callback', ['token' => $token]));

        $response->assertOk();
        $this->assertAuthenticatedAs($user);
        $this->assertStringNotContainsString($token, $response->getContent());
    }

    public function test_identity_type_is_required_and_namespaces_the_external_subject(): void
    {
        $this->fakeProjectAVerification([
            'id' => 17,
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'role' => 'admin',
        ]);

        $this->getJson(route('sso.project-b.callback', ['token' => str_repeat('i', 64)]))
            ->assertStatus(502)
            ->assertJson(['message' => 'Respons verifikasi SSO tidak valid.']);

        $this->assertGuest();
    }

    public function test_trainer_identity_maps_to_existing_staff_and_preserves_branch(): void
    {
        $branch = Branch::query()->create(['name' => 'Bogor', 'code' => 'BG', 'is_active' => true]);
        $user = User::factory()->create([
            'email' => 'trainer@example.test',
            'role' => 'staff',
            'branch_id' => $branch->id,
            'is_active' => true,
            'email_verified_at' => null,
        ]);
        $this->fakeProjectAVerification([
            'identity_type' => 'trainer',
            'id' => 42,
            'name' => 'Trainer Example',
            'email' => 'trainer@example.test',
            'role' => 'trainer',
            'cabang_id' => 8,
            'branch_name' => 'Cabang Bogor',
        ]);

        $response = $this->followingRedirects()
            ->withHeader('Origin', self::ISSUER)
            ->get(route('sso.project-b.callback', ['token' => str_repeat('t', 64)]));

        $response->assertOk();
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('sso_identity_mappings', [
            'issuer' => self::ISSUER,
            'subject' => 'trainer:42',
            'user_id' => $user->id,
            'email' => 'trainer@example.test',
        ]);
        $this->assertSame('staff', $user->fresh()->role);
        $this->assertSame($branch->id, $user->fresh()->branch_id);
    }

    public function test_trainer_provisioning_creates_one_staff_account_with_the_source_branch(): void
    {
        $branch = Branch::query()->create(['name' => 'Bogor', 'code' => 'BG', 'is_active' => true]);
        $this->fakeProjectAVerification([
            'identity_type' => 'trainer',
            'id' => 43,
            'name' => 'New Trainer',
            'email' => 'new-trainer@example.test',
            'role' => 'trainer',
            'cabang_id' => 8,
            'branch_name' => 'Cabang Bogor',
        ]);

        $response = $this->followingRedirects()
            ->withHeader('Origin', self::ISSUER)
            ->get(route('sso.project-b.callback', ['token' => str_repeat('p', 64)]));

        $response->assertOk();
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', [
            'email' => 'new-trainer@example.test',
            'role' => 'staff',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('sso_identity_mappings', [
            'issuer' => self::ISSUER,
            'subject' => 'trainer:43',
            'email' => 'new-trainer@example.test',
        ]);
        $this->assertSame(1, User::query()->where('email', 'new-trainer@example.test')->count());
    }

    public function test_unassigned_project_a_trainer_uses_the_existing_central_sukabumi_branch(): void
    {
        $branch = Branch::query()->create(['name' => 'Sukabumi', 'code' => 'SKB', 'is_active' => true]);
        $this->fakeProjectAVerification([
            'identity_type' => 'trainer',
            'id' => 44,
            'name' => 'Unassigned Trainer',
            'email' => 'unassigned@example.test',
            'role' => 'trainer',
            'cabang_id' => null,
            'branch_name' => 'Sukabumi',
        ]);

        $response = $this->followingRedirects()
            ->withHeader('Origin', self::ISSUER)
            ->get(route('sso.project-b.callback', ['token' => str_repeat('u', 64)]));

        $response->assertOk();
        $user = User::query()->where('email', 'unassigned@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('staff', $user->role);
        $this->assertSame($branch->id, $user->branch_id);
        $this->assertDatabaseHas('sso_identity_mappings', [
            'issuer' => self::ISSUER,
            'subject' => 'trainer:44',
            'user_id' => $user->id,
            'email' => 'unassigned@example.test',
        ]);
    }

    public function test_branch_admin_role_has_no_sso_fallback(): void
    {
        config(['sso.allowed_roles' => ['admin', 'superadmin', 'branch_admin']]);
        $this->fakeProjectAVerification([
            'identity_type' => 'admin',
            'id' => 20,
            'name' => 'Branch Admin',
            'email' => 'branch-admin@example.test',
            'role' => 'branch_admin',
        ]);

        $this->getJson(route('sso.project-b.callback', ['token' => str_repeat('b', 64)]))
            ->assertForbidden()
            ->assertJson(['message' => 'Role SSO belum memiliki pemetaan akses di Project B.']);

        $this->assertGuest();
        $this->assertDatabaseMissing('sso_identity_mappings', [
            'issuer' => self::ISSUER,
            'subject' => 'admin:20',
        ]);
    }

    public function test_missing_token_does_not_call_project_a(): void
    {
        Http::fake();

        $this->getJson(route('sso.project-b.callback'))
            ->assertUnauthorized();

        Http::assertNothingSent();
        $this->assertGuest();
    }

    /**
     * @param  array<string, mixed>  $user
     */
    private function fakeProjectAVerification(array $user, int $status = 200): void
    {
        Http::fake([
            self::ISSUER.'/api/sso/verify' => Http::response(
                $status === 200 ? ['user' => $user] : ['message' => 'Unauthorized'],
                $status,
            ),
        ]);
    }
}
