<?php

namespace Tests\Feature;

use App\Filament\Inventory\Resources\UnifiedItemResource\Pages\ListUnifiedItems;
use App\Filament\Inventory\Widgets\AssetStatusChart;
use App\Filament\Inventory\Widgets\LatestAssetMovements;
use App\Filament\Support\Pages\InventoryDashboard;
use App\Filament\Support\Widgets\InventoryOverview;
use App\Filament\Widgets\QuickAccessWidget;
use App\Models\Asset;
use App\Models\Campus;
use App\Models\Classification;
use App\Models\InventoryBalance;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\DashboardInventorySummary;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class DashboardRedesignTest extends TestCase
{
    use RefreshDatabase;

    private function loginWith(array $permissions): User
    {
        $user = User::factory()->create();
        foreach ($permissions as $permission) {
            $user->permissions()->attach(Permission::firstOrCreate(['name' => $permission])->id, ['type' => 'allow']);
        }
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return $user;
    }

    public function test_summary_counts_units_and_stock_once_and_excludes_intake_and_deleted_items(): void
    {
        $this->loginWith(['dashboard.view', 'assets.view']);
        $asset = Asset::factory()->create([
            'classification_id' => Classification::factory()->create(['slug' => 'aset'])->id,
        ]);
        $inventory = Asset::factory()->create([
            'classification_id' => Classification::factory()->create(['slug' => 'inventaris'])->id,
        ]);
        Asset::factory()->create([
            'classification_id' => Classification::factory()->create(['slug' => 'barang-habis-pakai'])->id,
            'campus_id' => $asset->campus_id, 'location_id' => $asset->location_id,
        ]);
        foreach (['baru_dilaporkan', 'menunggu_pengecekan'] as $status) {
            Asset::factory()->create(['status' => $status]);
        }
        Asset::factory()->create(['deleted_at' => now()]);
        $balance = InventoryBalance::create([
            'category_id' => $asset->category_id, 'name' => 'Stok dashboard',
            'campus_id' => $asset->campus_id, 'location_id' => $asset->location_id, 'quantity' => 17,
        ]);
        $empty = Campus::factory()->create();

        $data = app(DashboardInventorySummary::class)->get();
        $this->assertSame(20, $data['total']);
        $this->assertSame(['inventaris' => 1, 'aset' => 1, 'barang-habis-pakai' => 18], $data['counts']);
        $this->assertSame(19, $data['bars']->first()['total']);
        $this->assertSame(20, $data['bars']->sum('total'));
        $this->assertTrue($data['locations']->contains('id', $empty->id));

        $balance->update(['quantity' => 3]);
        $this->assertSame(6, app(DashboardInventorySummary::class)->get()['total']);

        Livewire::withQueryParams(['filters' => ['campus_location' => ['campus_id' => $asset->campus_id]]])
            ->test(ListUnifiedItems::class)
            ->assertCountTableRecords(3);
        Livewire::withQueryParams(['filters' => ['classification_slug' => ['value' => 'inventaris']]])
            ->test(ListUnifiedItems::class)
            ->assertCountTableRecords(1)
            ->assertCanSeeTableRecords(['asset_'.$inventory->id]);
        foreach (['aset' => 1, 'barang-habis-pakai' => 2] as $slug => $expected) {
            Livewire::withQueryParams(['filters' => ['classification_slug' => ['value' => $slug]]])
                ->test(ListUnifiedItems::class)->assertCountTableRecords($expected);
        }
        Livewire::withQueryParams([])->test(ListUnifiedItems::class)->assertCountTableRecords(4);
    }

    public function test_empty_dashboard_and_existing_routes_render_in_both_panels(): void
    {
        $user = $this->loginWith(['dashboard.view', 'assets.view', 'dashboard.widget.total_assets', 'asset_scanner.use']);
        foreach (['admin', 'inventory'] as $panel) {
            Filament::setCurrentPanel(Filament::getPanel($panel));
            $this->assertSame(url('/'.$panel), InventoryDashboard::getUrl());
            $this->assertSame('filament.'.$panel.'.pages.dashboard', InventoryDashboard::getRouteName());
            $widget = Livewire::withoutLazyLoading()->test(InventoryOverview::class)
                ->assertSee($user->name)->assertSee($user->email)->assertSee('Scanner Aset')
                ->assertSee('Semua Barang')->assertSee('Belum ada lokasi yang tersedia.')
                ->assertSee('Belum ada barang untuk ditampilkan.')->assertSee('Belum ada komposisi barang.');
            if (is_file(public_path('images/dashboard-team.png'))) {
                $widget->assertSeeHtml('class="ha-team-photo"');
            } else {
                $widget->assertDontSeeHtml('<img');
            }
        }
        $this->assertStringContainsString('aria-busy="true"', (new InventoryOverview)->placeholder()->render());
    }

    public function test_permission_boundaries_hide_scanner_totals_and_inventory_data(): void
    {
        $this->loginWith(['dashboard.view']);
        Livewire::withoutLazyLoading()->test(InventoryOverview::class)
            ->assertSee('Ringkasan barang memerlukan izin')
            ->assertDontSee('Scanner Aset')->assertDontSee('Akses Cepat Lokasi')->assertDontSee('Komposisi barang');

        $this->loginWith(['dashboard.view', 'assets.view']);
        Livewire::withoutLazyLoading()->test(InventoryOverview::class)
            ->assertSee('Akses Cepat Lokasi')->assertDontSee('Komposisi barang')->assertDontSee('Total Inventaris');

        $this->loginWith([]);
        $this->assertFalse(InventoryOverview::canView());
        $this->expectException(HttpException::class);
        app(DashboardInventorySummary::class)->get();
    }

    public function test_error_is_distinct_from_empty_and_retry_recovers(): void
    {
        $this->loginWith(['dashboard.view', 'assets.view', 'dashboard.widget.total_assets']);
        $this->mock(DashboardInventorySummary::class, function ($mock) {
            $mock->shouldReceive('get')->once()->andThrow(new \RuntimeException('Dashboard test failure'));
            $mock->shouldReceive('get')->once()->andReturn([
                'counts' => ['inventaris' => 0, 'aset' => 0, 'barang-habis-pakai' => 0],
                'total' => 0, 'locations' => collect(), 'bars' => collect(),
            ]);
        });
        Livewire::withoutLazyLoading()->test(InventoryOverview::class)
            ->assertSee('Gagal memuat data dasbor')->assertDontSee('Belum ada komposisi barang.')
            ->call('retry')->assertDontSee('Gagal memuat data dasbor')->assertSee('Belum ada komposisi barang.');
    }

    public function test_complete_dashboard_preserves_operational_widgets_and_renders_without_errors(): void
    {
        $user = $this->loginWith(['panel.admin', 'panel.inventory', 'dashboard.view', 'assets.view', 'dashboard.widget.total_assets', 'asset_scanner.use']);
        $user->roles()->attach(Role::firstOrCreate(['name' => 'Keuangan'])->id);
        $classification = Classification::factory()->create(['slug' => 'aset']);
        foreach ([12, 8, 5, 3, 1, 1] as $index => $quantity) {
            $campus = Campus::factory()->create(['name' => 'Cabang Pengujian '.($index + 1)]);
            $asset = Asset::factory()->create(['classification_id' => $classification->id, 'campus_id' => $campus->id]);
            InventoryBalance::create([
                'category_id' => $asset->category_id, 'name' => 'Stok pengujian',
                'campus_id' => $campus->id, 'location_id' => $asset->location_id, 'quantity' => $quantity,
            ]);
        }

        Livewire::withoutLazyLoading();
        $response = $this->get('/admin')->assertOk()->assertSee('Komposisi barang')->assertSee('Akses Cepat Lokasi')->assertSee('Keuangan');
        $widgets = (new InventoryDashboard)->getWidgets();
        $this->assertSame(InventoryOverview::class, $widgets[0]);
        $this->assertContains(QuickAccessWidget::class, $widgets);
        $this->assertContains(AssetStatusChart::class, $widgets);
        $this->assertContains(LatestAssetMovements::class, $widgets);

        // Optional rendered fixture for checking responsive layout in a browser, with no live data.
        if ($capturePath = getenv('DASHBOARD_CAPTURE_PATH')) {
            file_put_contents($capturePath, $response->getContent());
        }
        $this->get('/admin/asset-scanner')->assertOk();
        $this->get('/inventory')->assertOk()->assertSee('Komposisi barang');
    }
}
