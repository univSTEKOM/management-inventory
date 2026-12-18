<?php

namespace Tests\Feature;

use App\Filament\Support\Presenters\InventoryOverviewPresenter;
use Filament\Facades\Filament;
use Tests\TestCase;

class DashboardPresentationTest extends TestCase
{
    public function test_chart_presentation_keeps_unknown_categories_and_statistic_order(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('inventory'));
        $data = app(InventoryOverviewPresenter::class)->present([
            'counts' => ['inventaris' => 5, 'aset' => 3, 'barang-habis-pakai' => 1, 'other' => 1],
            'total' => 10,
            'locations' => collect([(object) ['id' => 42, 'name' => 'Cabang Pengujian']]),
            'bars' => collect([['name' => 'Terbesar', 'total' => 8], ['name' => 'Lainnya', 'total' => 2]]),
        ]);

        $this->assertSame(['Semua Barang', 'Total Aset', 'Total Inventaris', 'Total Barang Habis Pakai'], array_column($data['stats'], 'label'));
        $this->assertSame(10, array_sum(array_column($data['segments'], 'value')));
        $this->assertEqualsWithDelta(100, array_sum(array_column($data['segments'], 'percentage')), 0.0001);
        $this->assertSame('Klasifikasi lainnya', $data['segments'][3]['label']);
        $this->assertEquals([100, 25], $data['bars']->pluck('height')->all());
        $this->assertSame([true, false], $data['bars']->pluck('isLargest')->all());
        parse_str(parse_url($data['locations']->first()['url'], PHP_URL_QUERY), $query);
        $this->assertEquals(42, $query['filters']['campus_location']['campus_id']);
    }

    public function test_empty_charts_have_no_invalid_percentages_or_division_by_zero(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('inventory'));
        $data = app(InventoryOverviewPresenter::class)->present([
            'counts' => ['inventaris' => 0, 'aset' => 0, 'barang-habis-pakai' => 0],
            'total' => 0, 'locations' => collect(), 'bars' => collect(),
        ]);

        $this->assertSame(0, $data['maximum']);
        $this->assertSame([0, 0, 0], array_column($data['segments'], 'percentage'));
        $this->assertSame([0, 0, 0], array_column($data['segments'], 'dashLength'));
        $this->assertCount(3, $data['segments']);
    }
}
