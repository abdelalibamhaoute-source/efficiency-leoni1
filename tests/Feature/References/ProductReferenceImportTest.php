<?php

namespace Tests\Feature\References;

use App\Models\ProductReference;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductReferenceImportTest extends TestCase
{
    use RefreshDatabase;

    /** Colonnes inversées, « 8,75 » en texte, ligne vide, doublon, valeur négative, référence manquante. */
    private const FIXTURE = __DIR__ . '/../../Fixtures/references-import.xlsx';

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

    private function fixture(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('references.xlsx', file_get_contents(self::FIXTURE));
    }

    public function test_preview_reads_reversed_columns_and_text_decimals_without_saving(): void
    {
        Sanctum::actingAs($this->admin());

        $this->post('/api/product-references/import/preview', ['file' => $this->fixture()], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('method', 'en-tête')
            ->assertJsonPath('mapping.code', 'Référence')
            ->assertJsonPath('mapping.gamme_time', 'Temps de gamme')
            ->assertJsonPath('summary.total', 5)
            ->assertJsonPath('summary.create', 2)
            ->assertJsonPath('summary.error', 3)
            ->assertJsonPath('rows.1.code', 'REF-002')
            ->assertJsonPath('rows.1.gamme_time', 8.75)
            ->assertJsonPath('rows.1.line', 3);

        $this->assertDatabaseCount('product_references', 0);
    }

    public function test_commit_creates_new_references_and_updates_existing_ones(): void
    {
        ProductReference::create(['code' => 'REF-002', 'gamme_time' => 1.00, 'is_active' => true]);
        Sanctum::actingAs($this->admin());

        $this->post('/api/product-references/import', ['file' => $this->fixture()], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('applied.created', 1)
            ->assertJsonPath('applied.updated', 1);

        $this->assertEquals(12.5, (float) ProductReference::where('code', 'REF-001')->value('gamme_time'));
        $this->assertEquals(8.75, (float) ProductReference::where('code', 'REF-002')->value('gamme_time'));
        $this->assertDatabaseMissing('product_references', ['code' => 'REF-003']);
    }

    public function test_unchanged_references_are_reported_and_not_rewritten(): void
    {
        ProductReference::create(['code' => 'REF-001', 'gamme_time' => 12.50, 'is_active' => true]);
        Sanctum::actingAs($this->admin());

        $this->post('/api/product-references/import/preview', ['file' => $this->fixture()], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('summary.unchanged', 1)
            ->assertJsonPath('summary.create', 1)
            ->assertJsonPath('summary.error', 3);
    }

    public function test_csv_without_header_is_read_by_content(): void
    {
        Sanctum::actingAs($this->admin());
        $csv = UploadedFile::fake()->createWithContent('references.csv', "REF-A;3,5\nREF-B;4\n");

        $this->post('/api/product-references/import/preview', ['file' => $csv], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('method', 'contenu')
            ->assertJsonPath('summary.create', 2);
    }

    public function test_shift_leader_cannot_import_references(): void
    {
        $leader = User::factory()->create(['role' => 'shift_leader', 'team_id' => null]);
        $leader->syncRoles(['shift_leader']);
        Sanctum::actingAs($leader);

        $this->post('/api/product-references/import/preview', ['file' => $this->fixture()], ['Accept' => 'application/json'])
            ->assertForbidden();
    }

    public function test_unsupported_file_type_is_rejected(): void
    {
        Sanctum::actingAs($this->admin());
        $pdf = UploadedFile::fake()->createWithContent('references.pdf', 'contenu');

        $this->post('/api/product-references/import/preview', ['file' => $pdf], ['Accept' => 'application/json'])
            ->assertUnprocessable();
    }
}
