<?php

namespace Tests\Feature\Efficiency;

use App\Models\EfficiencyHistory;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HistoryDateFormatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    /**
     * Un calcul saisi à 13:31 doit sortir de l'API à 13:31, sans fuseau :
     * sinon le navigateur le décale avec ses propres données de fuseau.
     */
    private function createHistoryAsAdmin(): EfficiencyHistory
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $admin->syncRoles(['admin']);
        Sanctum::actingAs($admin);

        $team = Team::create(['name' => 'caroussel 1']);

        return EfficiencyHistory::create([
            'team_id' => $team->id,
            'quantity_total' => 140,
            'operator_count' => 50,
            'work_time' => 8,
            'total_gamme_time' => 330.40,
            'objective' => 75,
            'efficiency_value' => 82.60,
            'status' => 'above_target',
            'calculation_date' => '2026-12-13 13:31:00',
            'created_by' => $admin->id,
        ]);
    }

    public function test_history_list_returns_the_calculation_date_as_entered(): void
    {
        $this->createHistoryAsAdmin();

        $this->getJson('/api/efficiency-histories')
            ->assertOk()
            ->assertJsonPath('data.0.calculation_date', '2026-12-13T13:31:00');
    }

    public function test_history_detail_returns_the_calculation_date_as_entered(): void
    {
        $history = $this->createHistoryAsAdmin();

        $this->getJson('/api/efficiency-histories/'.$history->id)
            ->assertOk()
            ->assertJsonPath('history.calculation_date', '2026-12-13T13:31:00');
    }
}
