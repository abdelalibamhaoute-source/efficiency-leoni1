<?php

namespace Tests\Feature\Exports;

use App\Models\EfficiencyHistory;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use ZipArchive;

class EfficiencyExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function createHistory(Team $team, User $creator, float $efficiency, float $objective): void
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
            'calculation_date' => now()->format('Y-m-d H:i:s'),
            'created_by' => $creator->id,
        ]);
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['role' => 'admin', 'team_id' => null]);
        $admin->syncRoles(['admin']);

        return $admin;
    }

    /** Lit une partie du classeur renvoyé par l'API. */
    private function part(string $binary, string $entry): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx-test');
        file_put_contents($path, $binary);

        $zip = new ZipArchive();
        $zip->open($path);
        $content = (string) $zip->getFromName($entry);
        $zip->close();
        unlink($path);

        return $content;
    }

    public function test_admin_export_contains_history_and_ranking_sheets(): void
    {
        $admin = $this->admin();
        $teamA = Team::create(['name' => 'ligne A']);
        $teamB = Team::create(['name' => 'ligne B']);
        $this->createHistory($teamA, $admin, 90, 80);
        $this->createHistory($teamB, $admin, 60, 80);

        Sanctum::actingAs($admin);

        $response = $this->get('/api/exports/efficiency.xlsx')->assertOk();

        $this->assertStringContainsString('spreadsheetml.sheet', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('Historique', $this->part($response->getContent(), 'xl/workbook.xml'));
        $this->assertStringContainsString('Classement', $this->part($response->getContent(), 'xl/workbook.xml'));

        $history = $this->part($response->getContent(), 'xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('ligne A', $history);
        $this->assertStringContainsString('ligne B', $history);
        $this->assertSame(3, substr_count($history, '<row '));
    }

    public function test_shift_leader_export_contains_only_own_team_and_no_ranking(): void
    {
        $admin = $this->admin();
        $teamA = Team::create(['name' => 'ligne A']);
        $teamB = Team::create(['name' => 'ligne B']);
        $leader = User::factory()->create(['role' => 'shift_leader', 'team_id' => $teamA->id]);
        $leader->syncRoles(['shift_leader']);
        $this->createHistory($teamA, $admin, 90, 80);
        $this->createHistory($teamB, $admin, 60, 80);

        Sanctum::actingAs($leader);

        $response = $this->get('/api/exports/efficiency.xlsx')->assertOk();

        $history = $this->part($response->getContent(), 'xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('ligne A', $history);
        $this->assertStringNotContainsString('ligne B', $history);
        $this->assertStringNotContainsString('Classement', $this->part($response->getContent(), 'xl/workbook.xml'));
    }

    public function test_shift_leader_without_team_cannot_export(): void
    {
        $leader = User::factory()->create(['role' => 'shift_leader', 'team_id' => null]);
        $leader->syncRoles(['shift_leader']);

        Sanctum::actingAs($leader);

        $this->get('/api/exports/efficiency.xlsx')->assertForbidden();
    }

    public function test_export_rejects_an_end_date_before_the_start_date(): void
    {
        Sanctum::actingAs($this->admin());

        $this->getJson('/api/exports/efficiency.xlsx?date_from=2026-12-10&date_to=2026-12-01')
            ->assertUnprocessable();
    }
}
