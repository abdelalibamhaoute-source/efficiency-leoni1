<?php

namespace Tests\Feature\Statistics;

use App\Models\EfficiencyHistory;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TargetRateAndAlertsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function createHistory(Team $team, User $creator, float $efficiency, float $objective, string $date): void
    {
        EfficiencyHistory::create([
            'team_id' => $team->id,
            'quantity_total' => 10,
            'operator_count' => 2,
            'work_time' => 10,
            'total_gamme_time' => 10,
            'objective' => $objective,
            'efficiency_value' => $efficiency,
            'status' => $efficiency >= $objective ? 'above_target' : 'below_target',
            'calculation_date' => $date,
            'created_by' => $creator->id,
        ]);
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => 'admin', 'team_id' => null]);
        $admin->syncRoles(['admin']);

        return $admin;
    }

    private function daysAgo(int $days): string
    {
        return now()->subDays($days)->format('Y-m-d H:i:s');
    }

    public function test_team_below_target_every_day_of_the_window_is_listed(): void
    {
        $admin = $this->admin();
        $teamA = Team::create(['name' => 'ligne A']);
        $teamB = Team::create(['name' => 'ligne B']);

        foreach ([2, 1, 0] as $ago) {
            $this->createHistory($teamA, $admin, 60, 80, $this->daysAgo($ago));
        }

        $this->createHistory($teamB, $admin, 90, 80, $this->daysAgo(2));
        $this->createHistory($teamB, $admin, 60, 80, $this->daysAgo(1));
        $this->createHistory($teamB, $admin, 60, 80, $this->daysAgo(0));

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/statistics/alerts?days=3')->assertOk();

        $teams = collect($response->json('teams'));
        $this->assertCount(1, $teams);
        $this->assertSame('ligne A', $teams->first()['team_name']);
        $this->assertEquals(60, $teams->first()['average_efficiency']);
    }

    public function test_team_with_a_day_without_calculation_is_not_listed(): void
    {
        $admin = $this->admin();
        $team = Team::create(['name' => 'ligne C']);

        $this->createHistory($team, $admin, 60, 80, $this->daysAgo(1));
        $this->createHistory($team, $admin, 60, 80, $this->daysAgo(0));

        Sanctum::actingAs($admin);

        $this->getJson('/api/statistics/alerts?days=3')
            ->assertOk()
            ->assertJsonCount(0, 'teams');
    }

    public function test_shift_leader_cannot_read_alerts(): void
    {
        $team = Team::create(['name' => 'ligne D']);
        $leader = User::factory()->create(['role' => 'shift_leader', 'team_id' => $team->id]);
        $leader->syncRoles(['shift_leader']);

        Sanctum::actingAs($leader);

        $this->getJson('/api/statistics/alerts')->assertForbidden();
    }

    public function test_above_target_rate_is_returned_for_global_statistics(): void
    {
        $admin = $this->admin();
        $team = Team::create(['name' => 'ligne E']);

        $this->createHistory($team, $admin, 90, 80, $this->daysAgo(0));
        $this->createHistory($team, $admin, 85, 80, $this->daysAgo(1));
        $this->createHistory($team, $admin, 60, 80, $this->daysAgo(2));
        $this->createHistory($team, $admin, 70, 80, $this->daysAgo(3));

        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/statistics/global')->assertOk();

        $this->assertEquals(50, $response->json('summary.above_target_rate'));
        $this->assertEquals(4, $response->json('summary.total_calculations'));
    }
}
