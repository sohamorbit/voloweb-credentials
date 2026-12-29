<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function staff(string $role, array $attributes = []): User
    {
        return User::forceCreate($attributes + [
            'name' => 'Test Staff',
            'role_id' => DB::table('roles')->where('name', $role)->soleValue('id'),
            'email' => 'staff@example.test',
            'active' => true,
            'password' => bin2hex(random_bytes(24)),
        ])->fresh();
    }

    public function test_guests_cannot_open_private_workspaces_or_offers(): void
    {
        foreach (['/admin', '/admin/settings', '/admin/credentials', '/admin/modules'] as $page) {
            $this->get($page)->assertRedirect('/login');
        }
        $this->get('/sign/review')->assertGone();
        $this->get('/sign/pdf')->assertNotFound();
    }

    public function test_read_only_auditor_cannot_change_or_export_records(): void
    {
        $auditor = $this->staff('Auditor');
        $this->actingAs($auditor)->withSession(['epoch' => $auditor->epoch]);
        $this->get('/admin/credentials')->assertOk();
        $this->get('/admin/download/1/pdf')->assertForbidden();
        $this->post('/admin/draft')->assertForbidden();
        $this->post('/admin/approve/1')->assertForbidden();
        $this->post('/admin/change/1')->assertForbidden();
        $this->post('/admin/settings')->assertForbidden();
    }

    public function test_hr_can_prepare_but_needs_an_issuer_to_approve(): void
    {
        $hr = $this->staff('HR Manager');
        $this->actingAs($hr)->withSession(['epoch' => $hr->epoch]);
        $this->get('/admin/credentials/new')->assertOk();
        $this->post('/admin/approve/1')->assertForbidden();
        $this->post('/admin/bulk/1')->assertForbidden();
        $this->get('/admin/modules')->assertForbidden();
    }

    public function test_reset_session_is_signed_out_even_for_an_admin(): void
    {
        $admin = $this->staff('Super Admin');
        $this->actingAs($admin)->withSession(['epoch' => $admin->epoch - 1]);
        $this->get('/admin/settings')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_inactive_staff_lose_access_to_an_existing_session(): void
    {
        $user = $this->staff('Super Admin', ['active' => false]);
        $this->actingAs($user)->withSession(['epoch' => $user->epoch]);
        $this->get('/admin')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_two_factor_account_requires_a_fresh_authenticator_code(): void
    {
        $authenticator = new Google2FA();
        $secret = $authenticator->generateSecretKey();
        $password = bin2hex(random_bytes(24));
        $admin = $this->staff('Super Admin', ['password' => $password, 'mfa_secret' => $secret]);
        $login = ['email' => $admin->email, 'password' => $password];
        $this->post('/login', $login)->assertSessionHasErrors();
        $this->assertGuest();
        $login['otp'] = $authenticator->getCurrentOtp($secret);
        $this->post('/login', $login)->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin);
        $this->post('/admin/logout')->assertRedirect('/login');
        $this->post('/login', $login)->assertSessionHasErrors();
        $this->assertGuest();
    }

    public function test_private_pages_restrict_caching_indexing_and_framing(): void
    {
        foreach (['/login', '/sign/review', '/c/unknown'] as $path) {
            $result = $this->get($path);
            $result->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
            $this->assertTrue($result->headers->hasCacheControlDirective('no-store'));
            $this->assertTrue($result->headers->hasCacheControlDirective('private'));
        }
    }

    public function test_unknown_credentials_stay_private_and_out_of_the_sitemap(): void
    {
        $id = bin2hex(random_bytes(32));
        $this->get('/c/'.$id)->assertNotFound();
        $this->get('/c/'.$id.'/download')->assertNotFound();
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/c/')->assertDontSee('/admin')->assertDontSee('/sign');
    }
}
