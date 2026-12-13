<?php

namespace Tests\Unit;

use App\Models\EfficiencyHistory;
use Tests\TestCase;

class EfficiencyHistorySerializationTest extends TestCase
{
    /**
     * La date de calcul est une heure saisie par l'utilisateur : elle doit sortir
     * exactement comme elle est stockée, sans fuseau ni conversion.
     */
    public function test_calculation_date_is_serialized_without_timezone_conversion(): void
    {
        $history = new EfficiencyHistory([
            'calculation_date' => '2026-12-13 13:31:00',
        ]);

        $this->assertSame('2026-12-13T13:31:00', $history->toArray()['calculation_date']);
    }
}
