<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_credentials_return_a_bearer_token(): void
    {
        User::factory()->create([
            'email' => 'agent@leoni.test',
            'password' => 'mot-de-passe-test',
            'role' => 'shift_leader',
            'is_active' => true,
        ]);

        $this->postJson('/api/login', [
            'email' => 'agent@leoni.test',
            'password' => 'mot-de-passe-test',
        ])
            ->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonStructure(['token', 'user' => ['id', 'email', 'role', 'permissions']]);
    }

    public function test_wrong_password_is_rejected(): void
    {
        User::factory()->create(['email' => 'agent@leoni.test', 'password' => 'mot-de-passe-test']);

        $this->postJson('/api/login', ['email' => 'agent@leoni.test', 'password' => 'mauvais-mot'])
            ->assertStatus(401)
            ->assertJsonPath('message', 'Identifiants invalides.');
    }

    public function test_disabled_account_with_wrong_password_does_not_reveal_its_status(): void
    {
        User::factory()->create([
            'email' => 'inactif@leoni.test',
            'password' => 'mot-de-passe-test',
            'is_active' => false,
        ]);

        $this->postJson('/api/login', ['email' => 'inactif@leoni.test', 'password' => 'mauvais-mot'])
            ->assertStatus(401)
            ->assertJsonPath('message', 'Identifiants invalides.');
    }

    public function test_disabled_account_with_correct_password_is_refused(): void
    {
        User::factory()->create([
            'email' => 'inactif@leoni.test',
            'password' => 'mot-de-passe-test',
            'is_active' => false,
        ]);

        $this->postJson('/api/login', ['email' => 'inactif@leoni.test', 'password' => 'mot-de-passe-test'])
            ->assertStatus(403);
    }
}
