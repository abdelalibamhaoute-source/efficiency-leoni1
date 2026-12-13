<?php

namespace Tests\Feature\Statistics;

use App\Models\EfficiencyHistory;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StatisticsScopeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function createHistory(Team $team, User $creator, float $efficiency): void
    {
        EfficiencyHistory::create([
            'team_id' => $team->id,
            'quantity_total' => 10,
            'operator_count' => 2,
            'work_time' => 10,
            'total_gamme_time' => 10,
            'objective' => 80,
            'efficiency_value' => $efficiency,
            'status' => $efficiency >= 80 ? 'above_target' : 'below_target',
            'calculation_date' => now(),
            'created_by' => $creator->id,
        ]);
    }

    public function test_shift_leader_without_team_cannot_read_global_statistics(): void
    {
        $leader = User::factory()->create(['role' => 'shift_leader', 'team_id' => null]);
        $leader->syncRoles(['shift_leader']);
        Sanctum::actingAs($leader);

        $this->getJson('/api/statistics/global')->assertForbidden();
    }

    public function test_shift_leader_global_statistics_only_include_own_team(): void
    {
        $teamA = Team::create(['name' => 'ligne A']);
        $teamB = Team::create(['name' => 'ligne B']);
        $leader = User::factory()->create(['role' => 'shift_leader', 'team_id' => $teamA->id]);
        $leader->syncRoles(['shift_leader']);

        $this->createHistory($teamA, $leader, 90);
        $this->createHistory($teamB, $leader, 40);
        Sanctum::actingAs($leader);

        $this->getJson('/api/statistics/global')
            ->assertOk()
            ->assertJsonPath('summary.total_calculations', 1);
    }

    public function test_invalid_date_filter_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $admin->syncRoles(['admin']);
        Sanctum::actingAs($admin);

        $this->getJson('/api/statistics/global?date_from=pas-une-date')->assertUnprocessable();
    }
}
