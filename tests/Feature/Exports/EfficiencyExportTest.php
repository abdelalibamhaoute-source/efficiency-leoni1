<?php

namespace Tests\Feature\Exports;

use App\Models\EfficiencyHistory;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use DOMDocument;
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

    /** @return array<string, string> contenu de chaque fichier du classeur */
    private function parts(string $binary): array
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx-test');
        file_put_contents($path, $binary);

        $zip = new ZipArchive();
        $zip->open($path);

        $parts = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $parts[(string) $zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
        }

        $zip->close();
        unlink($path);

        return $parts;
    }

    public function test_admin_export_contains_statistics_trend_comparison_and_history_with_charts(): void
    {
        $admin = $this->admin();
        $teamA = Team::create(['name' => 'ligne A']);
        $teamB = Team::create(['name' => 'ligne B']);
        $this->createHistory($teamA, $admin, 90, 80);
        $this->createHistory($teamB, $admin, 60, 80);

        Sanctum::actingAs($admin);

        $response = $this->get('/api/exports/efficiency.xlsx')->assertOk();

        $this->assertStringContainsString('spreadsheetml.sheet', (string) $response->headers->get('Content-Type'));

        $parts = $this->parts($response->getContent());
        foreach (['Statistiques', 'Tendance', 'Comparaison', 'Historique'] as $sheet) {
            $this->assertStringContainsString($sheet, $parts['xl/workbook.xml']);
        }

        $this->assertStringContainsString('Total calculs', $parts['xl/worksheets/sheet1.xml']);

        $history = $parts['xl/worksheets/sheet4.xml'];
        $this->assertStringContainsString('ligne A', $history);
        $this->assertStringContainsString('ligne B', $history);
        $this->assertSame(3, substr_count($history, '<row '));

        $this->assertStringContainsString('<c:lineChart>', $parts['xl/charts/chart1.xml']);
        $this->assertStringContainsString("'Tendance'!", $parts['xl/charts/chart1.xml']);
        $this->assertStringContainsString('<c:barChart>', $parts['xl/charts/chart2.xml']);
        $this->assertStringContainsString('<c:lineChart>', $parts['xl/charts/chart3.xml']);
    }

    public function test_shift_leader_export_contains_only_own_team_and_no_comparison(): void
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

        $parts = $this->parts($response->getContent());
        $this->assertStringContainsString('ligne A', $parts['xl/worksheets/sheet3.xml']);
        $this->assertStringNotContainsString('ligne B', $parts['xl/worksheets/sheet3.xml']);
        $this->assertStringNotContainsString('Comparaison', $parts['xl/workbook.xml']);
        $this->assertArrayNotHasKey('xl/charts/chart2.xml', $parts);
    }

    public function test_every_part_of_the_workbook_is_well_formed_xml(): void
    {
        $admin = $this->admin();
        $team = Team::create(['name' => 'ligne A']);
        $this->createHistory($team, $admin, 90, 80);

        Sanctum::actingAs($admin);

        $content = $this->get('/api/exports/efficiency.xlsx')->assertOk()->getContent();

        $dom = new DOMDocument();

        foreach ($this->parts($content) as $name => $xml) {
            if (str_ends_with($name, '.xml') || str_ends_with($name, '.rels')) {
                $this->assertTrue($dom->loadXML($xml), "XML invalide : {$name}");
            }
        }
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

    public function test_statistics_pdf_is_a_valid_pdf_with_the_team_comparison(): void
    {
        $admin = $this->admin();
        $team = Team::create(['name' => 'ligne A']);
        $this->createHistory($team, $admin, 90, 80);

        Sanctum::actingAs($admin);

        $response = $this->get('/api/exports/efficiency.pdf?type=statistics')->assertOk();

        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('Content-Type'));

        $pdf = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString('%%EOF', $pdf);
        $this->assertStringContainsString('Efficience LEONI : statistiques', $pdf);
        $this->assertStringContainsString('(ligne A) Tj', $pdf);
    }

    public function test_history_pdf_is_filtered_by_search(): void
    {
        $admin = $this->admin();
        $teamA = Team::create(['name' => 'ligne A']);
        $teamB = Team::create(['name' => 'ligne B']);
        $this->createHistory($teamA, $admin, 90, 80);
        $this->createHistory($teamB, $admin, 60, 80);

        Sanctum::actingAs($admin);

        $pdf = $this->get('/api/exports/efficiency.pdf?type=history&search=ligne%20B')->assertOk()->getContent();

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString('(ligne B) Tj', $pdf);
        $this->assertStringNotContainsString('(ligne A) Tj', $pdf);
    }
}
