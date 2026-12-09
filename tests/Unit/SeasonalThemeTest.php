<?php

namespace Tests\Unit;

use App\Support\SeasonalTheme;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class SeasonalThemeTest extends TestCase
{
    public function test_it_activates_correct_effects_for_each_season(): void
    {
        $this->assertSame('christmas', SeasonalTheme::resolve(CarbonImmutable::parse('2026-12-09 10:00:00', 'Asia/Colombo')));
        $this->assertSame('christmas', SeasonalTheme::resolve(CarbonImmutable::parse('2026-12-25 18:00:00', 'Asia/Colombo')));
        $this->assertSame('newyear', SeasonalTheme::resolve(CarbonImmutable::parse('2026-12-31 23:59:00', 'Asia/Colombo')));
        $this->assertSame('newyear', SeasonalTheme::resolve(CarbonImmutable::parse('2027-01-01 09:00:00', 'Asia/Colombo')));
        $this->assertSame('valentine', SeasonalTheme::resolve(CarbonImmutable::parse('2026-02-14 12:00:00', 'Asia/Colombo')));
        $this->assertSame('avurudu', SeasonalTheme::resolve(CarbonImmutable::parse('2026-04-13 10:00:00', 'Asia/Colombo')));
        $this->assertSame('vesak', SeasonalTheme::resolve(CarbonImmutable::parse('2026-05-20 19:00:00', 'Asia/Colombo')));
        $this->assertSame('blackfriday', SeasonalTheme::resolve(CarbonImmutable::parse('2026-11-27 15:00:00', 'Asia/Colombo')));
    }

    public function test_it_returns_null_outside_seasonal_windows(): void
    {
        $this->assertNull(SeasonalTheme::resolve(CarbonImmutable::parse('2026-03-10 12:00:00', 'Asia/Colombo')));
        $this->assertNull(SeasonalTheme::resolve(CarbonImmutable::parse('2026-07-15 12:00:00', 'Asia/Colombo')));
        $this->assertNull(SeasonalTheme::resolve(CarbonImmutable::parse('2026-09-05 12:00:00', 'Asia/Colombo')));
    }

    public function test_it_supports_query_and_config_overrides(): void
    {
        $regularDay = CarbonImmutable::parse('2026-07-15 12:00:00', 'Asia/Colombo');

        $this->assertSame('christmas', SeasonalTheme::resolve($regularDay, 'christmas'));
        $this->assertSame('avurudu', SeasonalTheme::resolve($regularDay, 'avurudu'));
        $this->assertNull(SeasonalTheme::resolve(CarbonImmutable::parse('2026-12-25 12:00:00', 'Asia/Colombo'), 'none'));

        config(['services.seasonal_effect' => 'vesak']);
        $this->assertSame('vesak', SeasonalTheme::resolve($regularDay));

        config(['services.seasonal_effect' => 'off']);
        $this->assertNull(SeasonalTheme::resolve(CarbonImmutable::parse('2026-12-25 12:00:00', 'Asia/Colombo')));
    }
}
