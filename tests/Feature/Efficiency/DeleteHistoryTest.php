<?php

namespace Tests\Feature\Efficiency;

use App\Models\EfficiencyHistory;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DeleteHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function createHistory(Team $team, User $creator, string $date): void
    {
        EfficiencyHistory::create([
            'team_id' => $team->id,
            'quantity_total' => 10,
            'operator_count' => 2,
            'work_time' => 10,
            'total_gamme_time' => 10,
            'objective' => 80,
            'efficiency_value' => 50,
            'status' => 'below_target',
            'calculation_date' => $date,
            'created_by' => $creator->id,
        ]);
    }

    private function actingAsAdmin(): User
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $admin->syncRoles(['admin']);
        Sanctum::actingAs($admin);

        return $admin;
    }

    public function test_deleting_history_without_a_period_is_refused(): void
    {
        $admin = $this->actingAsAdmin();
        $team = Team::create(['name' => 'ligne A']);
        $this->createHistory($team, $admin, '2026-12-01 08:00:00');

        $this->deleteJson('/api/efficiency-histories', ['team_ids' => [$team->id]])
            ->assertUnprocessable();

        $this->assertSame(1, EfficiencyHistory::count());
    }

    public function test_deleting_history_only_removes_the_selected_team_within_the_period(): void
    {
        $admin = $this->actingAsAdmin();
        $teamA = Team::create(['name' => 'ligne A']);
        $teamB = Team::create(['name' => 'ligne B']);
        $this->createHistory($teamA, $admin, '2026-12-01 08:00:00');
        $this->createHistory($teamA, $admin, '2026-11-01 08:00:00');
        $this->createHistory($teamB, $admin, '2026-12-01 08:00:00');

        $this->deleteJson('/api/efficiency-histories', [
            'team_ids' => [$teamA->id],
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-31',
        ])->assertOk();

        $this->assertSame(2, EfficiencyHistory::count());
        $this->assertSame(1, EfficiencyHistory::where('team_id', $teamA->id)->count());
    }
}
