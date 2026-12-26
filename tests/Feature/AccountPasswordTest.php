<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AccountPasswordTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'operator'): User
    {
        return User::factory()->create(['role' => $role, 'aktif' => true, 'password' => 'sandi-lama'])->refresh();
    }

    /**
     * Start a request as a browser that is signed in with the given session.
     *
     * @param  array<string, mixed>  $session
     */
    private function browser(array $session): static
    {
        Auth::forgetGuards();
        $this->flushSession();

        return $this->withSession($session);
    }

    public function test_changing_the_password_signs_out_the_other_devices_only(): void
    {
        $user = $this->user();
        $this->post('/login', ['email' => $user->email, 'password' => 'sandi-lama'])->assertRedirect('/admin');
        $this->get('/admin')->assertOk();
        $session = session()->all();

        $this->browser($session)->put('/admin/profile/password', [
            'current_password' => 'sandi-lama', 'password' => 'sandi-baru', 'password_confirmation' => 'sandi-baru',
        ])->assertSessionHasNoErrors();
        $current = session()->all();

        $this->browser($current)->get('/admin')->assertOk();
        $this->browser($session)->get('/admin')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_a_forgotten_password_reaches_only_the_super_admin(): void
    {
        $user = $this->user();
        $message = fn (string $email) => $this->post('/lupa-password', ['email' => $email])->assertSessionHasNoErrors()->getSession()->get('status');
        $this->assertSame($message($user->email), $message('tidak-ada@example.test'));
        $this->assertNotNull($user->refresh()->password_reset_requested_at);
        $this->assertTrue(Hash::check('sandi-lama', $user->password));

        $this->actingAs($this->user('admin'))->get('/admin')->assertInertia(fn (AssertableInertia $page) => $page->missing('attention.password_requests'));
        $this->actingAs(User::factory()->superAdmin()->create())->get('/admin/users?status=lupa-sandi')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('attention.password_requests', 1)
                ->has('users.data', 1)->where('users.data.0.id', $user->id));
    }

    public function test_requests_are_limited_and_disappear_when_the_password_is_remembered(): void
    {
        $user = $this->user();
        foreach (range(1, 5) as $attempt) {
            $this->post('/lupa-password', ['email' => $user->email])->assertRedirect();
        }
        $this->post('/lupa-password', ['email' => $user->email])->assertTooManyRequests();

        $this->post('/login', ['email' => $user->email, 'password' => 'sandi-lama'])->assertRedirect('/admin');
        $this->assertNull($user->refresh()->password_reset_requested_at);
    }

    public function test_a_temporary_password_must_be_replaced_before_anything_else(): void
    {
        $user = $this->user();
        $this->post('/lupa-password', ['email' => $user->email]);
        $admin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($admin)->postJson("/admin/users/{$user->id}/temporary-password")->assertOk();
        $temporary = $response->json('password');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertNull($user->refresh()->password_reset_requested_at);
        $log = DB::table('inventory_audit_logs')->where('aksi', 'user.password_reset')->sole();
        $this->assertSame([$admin->id, $user->id], [(int) $log->user_id, (int) $log->subject_id]);
        $this->assertStringNotContainsString($temporary, $log->perubahan);

        $this->browser([])->post('/login', ['email' => $user->email, 'password' => 'sandi-lama'])->assertSessionHasErrors('email');
        $this->browser([])->post('/login', ['email' => $user->email, 'password' => $temporary])->assertRedirect('/admin');
        $this->get('/admin')->assertRedirect('/ganti-password');
        $this->getJson('/admin/barang')->assertForbidden();
        $this->post('/admin/penukaran')->assertRedirect('/ganti-password');
        $this->get('/ganti-password')->assertInertia(fn (AssertableInertia $page) => $page->component('Auth/ChangePassword'));

        $this->put('/ganti-password', ['password' => $temporary, 'password_confirmation' => $temporary])->assertSessionHasErrors('password');
        $this->put('/ganti-password', ['password' => 'sandi-baru', 'password_confirmation' => 'sandi-baru'])->assertRedirect('/admin');
        $this->get('/admin')->assertOk();
        $this->get('/ganti-password')->assertRedirect('/admin');
        $this->put('/ganti-password', ['password' => 'sandi-lain', 'password_confirmation' => 'sandi-lain'])->assertForbidden();
    }

    public function test_only_the_super_admin_resets_active_accounts_of_others(): void
    {
        $user = $this->user();
        $this->actingAs($this->user('admin'))->postJson("/admin/users/{$user->id}/temporary-password")->assertForbidden();

        $admin = User::factory()->superAdmin()->create();
        $this->actingAs($admin)->postJson("/admin/users/{$admin->id}/temporary-password")->assertJsonValidationErrorFor('user');
        $user->update(['aktif' => false]);
        $this->postJson("/admin/users/{$user->id}/temporary-password")->assertJsonValidationErrorFor('user');
        $this->assertTrue(Hash::check('sandi-lama', $user->refresh()->password));
    }

    public function test_the_super_admin_keeps_the_session_after_editing_the_own_password(): void
    {
        $admin = User::factory()->superAdmin()->create(['password' => 'sandi-lama']);
        $this->post('/login', ['email' => $admin->email, 'password' => 'sandi-lama'])->assertRedirect('/admin');
        $this->get('/admin/users')->assertOk();

        $this->put("/admin/users/{$admin->id}", ['password' => 'sandi-baru'])->assertSuccessful();
        $session = session()->all();

        $this->browser($session)->get('/admin/users')->assertOk();
    }

    public function test_the_server_command_issues_a_temporary_password(): void
    {
        $user = $this->user('admin');

        $this->artisan('user:reset-password', ['email' => $user->email])->expectsOutputToContain('Kata sandi sementara')->assertSuccessful();
        $this->artisan('user:reset-password', ['email' => 'tidak-ada@example.test'])->assertFailed();

        $this->assertTrue($user->refresh()->must_change_password);
        $this->assertFalse(Hash::check('sandi-lama', $user->password));
    }
}
