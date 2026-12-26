<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ReactAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_root_and_login_are_react_inertia_pages(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('data-page=', false);
    }

    public function test_admin_can_sign_in_and_reach_dashboard(): void
    {
        $user = new User(['name' => 'Admin Gudang', 'email' => 'admin@example.test']);
        $user->password = Hash::make('testing-secret');
        $user->save();

        $this->post('/login', [
            'email' => 'admin@example.test',
            'password' => 'testing-secret',
        ])->assertRedirect('/admin');

        $this->assertAuthenticatedAs($user);
        $this->get('/admin')->assertOk();
    }

    public function test_inactive_user_cannot_sign_in(): void
    {
        User::create([
            'name' => 'Akun Nonaktif',
            'email' => 'inactive@example.test',
            'password' => 'testing-secret',
            'aktif' => false,
        ]);

        $this->post('/login', [
            'email' => 'inactive@example.test',
            'password' => 'testing-secret',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_unauthenticated_visitors_cannot_open_dashboard(): void
    {
        $this->get('/admin')->assertRedirect('/login');
    }
}
