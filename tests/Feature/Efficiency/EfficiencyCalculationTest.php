<?php

namespace Tests\Feature\Efficiency;

use App\Models\ProductReference;
use App\Models\Team;
use App\Models\User;
use App\Services\EfficiencyCalculationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EfficiencyCalculationTest extends TestCase
{
    use RefreshDatabase;

    private function payload(Team $team, array $references, array $overrides = []): array
    {
        return array_merge([
            'team_id' => $team->id,
            'objective' => 90,
            'operator_count' => 10,
            'work_time' => 30,
            'references' => $references,
        ], $overrides);
    }

    public function test_efficiency_is_total_standard_time_over_available_time(): void
    {
        $team = Team::create(['name' => 'ligne test']);
        $user = User::factory()->create();
        $a = ProductReference::create(['code' => 'REF-A', 'gamme_time' => 2.50, 'is_active' => true]);
        $b = ProductReference::create(['code' => 'REF-B', 'gamme_time' => 1.00, 'is_active' => true]);

        // (100 x 2,50 + 50 x 1,00) / (10 x 30) x 100 = 300 / 300 x 100 = 100 %
        $history = app(EfficiencyCalculationService::class)->calculateAndStore(
            $this->payload($team, [
                ['product_reference_id' => $a->id, 'quantity' => 100],
                ['product_reference_id' => $b->id, 'quantity' => 50],
            ]),
            $user
        );

        $this->assertSame('100.00', (string) $history->efficiency_value);
        $this->assertSame('above_target', $history->status);
        $this->assertSame(150, (int) $history->quantity_total);
    }

    public function test_result_below_objective_is_flagged(): void
    {
        $team = Team::create(['name' => 'ligne test']);
        $user = User::factory()->create();
        $a = ProductReference::create(['code' => 'REF-A', 'gamme_time' => 2.50, 'is_active' => true]);

        // 150 / (10 x 60) x 100 = 25 %, objectif 90 %
        $history = app(EfficiencyCalculationService::class)->calculateAndStore(
            $this->payload($team, [['product_reference_id' => $a->id, 'quantity' => 60]], ['work_time' => 60]),
            $user
        );

        $this->assertSame('below_target', $history->status);
    }

    public function test_inactive_reference_is_rejected(): void
    {
        $team = Team::create(['name' => 'ligne test']);
        $user = User::factory()->create();
        $inactive = ProductReference::create(['code' => 'REF-X', 'gamme_time' => 1, 'is_active' => false]);

        $this->expectException(ValidationException::class);

        app(EfficiencyCalculationService::class)->calculateAndStore(
            $this->payload($team, [['product_reference_id' => $inactive->id, 'quantity' => 5]]),
            $user
        );
    }
}
