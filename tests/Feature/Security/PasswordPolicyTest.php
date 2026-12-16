<?php

namespace Tests\Feature\Security;

use App\Models\EfficiencyHistory;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PasswordPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => 'admin', 'team_id' => null]);
        $admin->syncRoles(['admin']);

        return $admin;
    }

    private function shiftLeader(?Team $team = null): User
    {
        $leader = User::factory()->create([
            'role' => 'shift_leader',
            'team_id' => $team?->id,
            'password' => 'Actuel12345',
        ]);
        $leader->syncRoles(['shift_leader']);

        return $leader;
    }

    private function temporary(User $user, \DateTimeInterface $expiresAt): User
    {
        $user->update(['must_change_password' => true, 'password_expires_at' => $expiresAt]);

        return $user->fresh();
    }

    public function test_admin_temporary_password_must_be_changed_within_three_hours(): void
    {
        $target = User::factory()->create(['role' => 'shift_leader', 'team_id' => null]);
        Sanctum::actingAs($this->admin());

        $this->patchJson("/api/users/{$target->id}/password", [
            'password' => 'Temporaire123',
            'password_confirmation' => 'Temporaire123',
        ])->assertOk();

        $target->refresh();
        $this->assertTrue($target->must_change_password);

        $minutes = now()->diffInMinutes($target->password_expires_at, false);
        $this->assertGreaterThanOrEqual(178, $minutes);
        $this->assertLessThanOrEqual(181, $minutes);
    }

    public function test_temporary_password_blocks_every_route_except_profile_until_changed(): void
    {
        $team = Team::create(['name' => 'ligne A']);
        $leader = $this->temporary($this->shiftLeader($team), now()->addHours(3));
        Sanctum::actingAs($leader);

        $this->getJson('/api/efficiency-histories')
            ->assertForbidden()
            ->assertJsonPath('code', 'password_change_required');

        $this->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.must_change_password', true);
    }

    public function test_changing_the_password_clears_the_temporary_state(): void
    {
        $team = Team::create(['name' => 'ligne A']);
        $leader = $this->temporary($this->shiftLeader($team), now()->addHours(3));
        Sanctum::actingAs($leader);

        $this->patchJson('/api/profile/password', [
            'current_password' => 'Actuel12345',
            'password' => 'NouveauPass123',
            'password_confirmation' => 'NouveauPass123',
        ])->assertOk();

        $leader->refresh();
        $this->assertFalse($leader->must_change_password);
        $this->assertNull($leader->password_expires_at);

        $this->getJson('/api/efficiency-histories')->assertOk();
    }

    public function test_expired_temporary_password_deactivates_the_account(): void
    {
        $team = Team::create(['name' => 'ligne A']);
        $leader = $this->temporary($this->shiftLeader($team), now()->subMinute());
        Sanctum::actingAs($leader);

        $this->getJson('/api/me')
            ->assertStatus(423)
            ->assertJsonPath('code', 'password_expired');

        $this->assertDatabaseHas('users', ['id' => $leader->id, 'is_active' => false]);
    }

    public function test_login_is_refused_once_the_temporary_password_has_expired(): void
    {
        $team = Team::create(['name' => 'ligne A']);
        $leader = $this->temporary($this->shiftLeader($team), now()->subMinute());

        $this->postJson('/api/login', ['email' => $leader->email, 'password' => 'Actuel12345'])
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $leader->id, 'is_active' => false]);
    }

    public function test_reactivation_opens_a_new_three_hour_window(): void
    {
        $team = Team::create(['name' => 'ligne A']);
        $leader = $this->temporary($this->shiftLeader($team), now()->subMinute());
        $leader->update(['is_active' => false]);
        Sanctum::actingAs($this->admin());

        $this->patchJson("/api/users/{$leader->id}/status", ['is_active' => true])->assertOk();

        $leader->refresh();
        $this->assertTrue($leader->is_active);
        $this->assertGreaterThan(170, now()->diffInMinutes($leader->password_expires_at, false));
    }

    public function test_shift_leader_cannot_delete_accounts_or_read_the_audit_log(): void
    {
        $team = Team::create(['name' => 'ligne A']);
        $leader = $this->shiftLeader($team);
        $other = User::factory()->create(['role' => 'shift_leader', 'team_id' => null]);
        Sanctum::actingAs($leader);

        $this->deleteJson("/api/users/{$other->id}")->assertForbidden();
        $this->getJson('/api/audit-logs')->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $other->id]);
    }

    public function test_admin_deletes_only_accounts_without_history(): void
    {
        $admin = $this->admin();
        $team = Team::create(['name' => 'ligne A']);
        $withHistory = $this->shiftLeader($team);
        $withoutHistory = User::factory()->create(['role' => 'shift_leader', 'team_id' => null]);

        EfficiencyHistory::create([
            'team_id' => $team->id,
            'quantity_total' => 10,
            'operator_count' => 2,
            'work_time' => 10,
            'total_gamme_time' => 10,
            'objective' => 80,
            'efficiency_value' => 90,
            'status' => 'above_target',
            'calculation_date' => now()->format('Y-m-d H:i:s'),
            'created_by' => $withHistory->id,
        ]);

        Sanctum::actingAs($admin);

        $this->deleteJson("/api/users/{$admin->id}")->assertUnprocessable();
        $this->deleteJson("/api/users/{$withHistory->id}")->assertUnprocessable();
        $this->deleteJson("/api/users/{$withoutHistory->id}")->assertOk();

        $this->assertDatabaseMissing('users', ['id' => $withoutHistory->id]);
        $this->assertDatabaseHas('users', ['id' => $withHistory->id]);
    }

    public function test_sensitive_actions_are_recorded_in_the_audit_log(): void
    {
        $admin = $this->admin();
        $target = User::factory()->create(['role' => 'shift_leader', 'team_id' => null]);
        Sanctum::actingAs($admin);

        $this->patchJson("/api/users/{$target->id}/password", [
            'password' => 'Temporaire123',
            'password_confirmation' => 'Temporaire123',
        ])->assertOk();

        $this->patchJson("/api/users/{$target->id}/status", ['is_active' => false])->assertOk();

        $this->assertDatabaseHas('audit_logs', ['action' => 'user.password_reset', 'subject_id' => $target->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.status', 'subject_id' => $target->id]);

        $this->getJson('/api/audit-logs')
            ->assertOk()
            ->assertJsonPath('data.0.user.id', $admin->id);
    }
}
