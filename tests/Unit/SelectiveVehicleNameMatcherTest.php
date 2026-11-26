<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\SelectiveVehicleNameMatcher;
use PHPUnit\Framework\TestCase;

final class SelectiveVehicleNameMatcherTest extends TestCase
{
    public function test_explicit_spelling_aliases_preserve_full_identity(): void
    {
        foreach ([['2024 Ford F-150 Raptor R', ' 2024 FORD F150 Raptor R '],
            ['2021 Chevy Silverado 1500 4x4 Crew Cab', '2021 Chevrolet Silverado 1500 4WD CrewCab'],
            ['2021 Mercedes-Benz G63', '2021 Mercedes-AMG G63'],
            ['2026 Ford F–250 SuperCrew all-wheel-drive', '2026 Ford F250 Super Crew AWD'],
            ['2020 Toyota Tacoma TRD Offroad', '2020 Toyota Tacoma TRD Off-Road']] as [$left, $right]) {
            $this->assertSame(SelectiveVehicleNameMatcher::key($left), SelectiveVehicleNameMatcher::key($right));
        }
    }

    public function test_distinct_years_trims_models_and_drive_types_stay_distinct(): void
    {
        foreach ([['2024 Ford F150 Raptor', '2024 Ford F150 Raptor R'],
            ['2023 Ford F150 Raptor R', '2024 Ford F150 Raptor R'],
            ['2024 Ford F150 XLT', '2024 Ford F150 Platinum'],
            ['2025 Ram 1500 RHO', '2025 Ram 1500 TRX'],
            ['2023 Tesla Model Y Long Range AWD', '2023 Tesla Model Y Performance'],
            ['2024 Truck 4WD', '2024 Truck AWD']] as [$left, $right]) {
            $this->assertNotSame(SelectiveVehicleNameMatcher::key($left), SelectiveVehicleNameMatcher::key($right));
        }
    }
}
