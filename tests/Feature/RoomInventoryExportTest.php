<?php

namespace Tests\Feature;

use App\Enums\AuditAction;
use App\Filament\Inventory\Pages\ItemRecapitulation;
use App\Models\Asset;
use App\Models\AssetPurchase;
use App\Models\Campus;
use App\Models\Classification;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\Permission;
use App\Models\UnifiedItem;
use App\Models\User;
use App\Services\RoomInventorySummary;
use App\Services\RoomInventoryXlsx;
use App\Support\InventoryConditions;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;
use ZipArchive;

class RoomInventoryExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirmed_composite_identity_combines_sources_without_mixing_rooms_categories_or_units(): void
    {
        $asset = $this->individual(['name' => 'Keyboard', 'brand' => 'A', 'unit' => 'Unit', 'kondisi' => 'good']);
        foreach (['minor_damage', 'major_damage', 'unchecked', null, '', 'unexpected'] as $condition) {
            $this->individual(['name' => 'Keyboard', 'brand' => 'A', 'unit' => 'Unit',
                'category_id' => $asset->category_id, 'kondisi' => $condition], $asset);
        }
        $this->balance($asset, ['name' => 'Keyboard', 'brand' => 'A', 'unit' => 'Unit', 'quantity' => 8, 'kondisi' => 'unchecked']);
        $this->individual(['name' => 'Keyboard', 'brand' => 'B', 'unit' => 'Unit', 'category_id' => $asset->category_id], $asset);
        $this->individual(['name' => 'Keyboard', 'brand' => 'A', 'unit' => 'Box', 'category_id' => $asset->category_id], $asset);
        $this->individual(['name' => 'Keyboard', 'brand' => 'A', 'unit' => 'Unit'], $asset);
        $this->individual(['name' => 'Keyboard', 'brand' => 'A', 'unit' => 'Unit']);
        $rows = collect($this->rows($asset));
        $this->assertCount(4, $rows);
        $this->assertSame(18, $rows->sum('total'));
        $combined = $rows->first(fn ($row) => $row['brand'] === 'A' && $row['unit'] === 'Unit' && $row['total'] === 15);
        $this->assertNotNull($combined);
        $this->assertEquals(['good'=>1, 'minor_damage'=>1, 'major_damage'=>1, 'unchecked'=>9, ''=>2, 'unexpected'=>1], $combined['conditions']);
        $this->assertEquals(18, UnifiedItem::query()->toBase()->where('campus_id', $asset->campus_id)->where('location_id', $asset->location_id)->sum('quantity'));
    }

    private function login(array $permissions = ['reports.rekapitulasi.view', 'reports.export']): User
    {
        $user = User::factory()->create();
        foreach ($permissions as $permission) {
            $user->permissions()->attach(Permission::firstOrCreate(['name' => $permission])->id, ['type' => 'allow']);
        }
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return $user;
    }

    private function individual(array $attributes = [], ?Asset $placement = null): Asset
    {
        if (isset($attributes['category_id']) && ! isset($attributes['classification_id'])) {
            $attributes['classification_id'] = $placement && $attributes['category_id'] === $placement->category_id
                ? $placement->classification_id
                : \App\Models\Category::findOrFail($attributes['category_id'])->classifications()->value('classifications.id');
        }

        return Asset::factory()->create($attributes + ($placement ? [
            'campus_id' => $placement->campus_id, 'location_id' => $placement->location_id,
        ] : []) + ['name' => 'CCTV', 'brand' => 'Hikvision', 'kondisi' => 'good', 'unit' => 'Unit']);
    }

    private function sameGroup(Asset $placement, array $attributes = []): Asset
    {
        return $this->individual($attributes + [
            'category_id' => $placement->category_id,
            'classification_id' => $placement->classification_id,
        ], $placement);
    }

    private function balance(Asset $placement, array $attributes = []): InventoryBalance
    {
        return InventoryBalance::create($attributes + [
            'category_id' => $placement->category_id, 'campus_id' => $placement->campus_id,
            'location_id' => $placement->location_id, 'name' => 'CCTV', 'brand' => 'Hikvision',
            'unit' => 'Unit', 'quantity' => 7, 'kondisi' => 'minor_damage',
        ]);
    }

    private function page(?int $campus, ?int $room): ItemRecapitulation
    {
        $page = new ItemRecapitulation;
        $page->campus = $campus;
        $page->room = $room;

        return $page;
    }

    private function rows(Asset $placement): array
    {
        return app(RoomInventorySummary::class)->rows($placement->campus_id, $placement->location_id)->all();
    }

    private function workbook(Asset $placement, callable $assertions): void
    {
        $path = tempnam(sys_get_temp_dir(), 'room-export-');
        try {
            $count = app(RoomInventoryXlsx::class)->write($path, $placement->campus, $placement->location, now());
            $book = IOFactory::load($path);
            try {
                $assertions($book, $path, $count);
            } finally {
                $book->disconnectWorksheets();
            }
        } finally {
            @unlink($path);
        }
    }

    public function test_counts_individuals_once_and_balances_by_quantity_with_name_brand_condition_groups(): void
    {
        $asset = $this->individual(['classification_id' => Classification::factory()->create(['slug' => 'aset'])->id]);
        AssetPurchase::factory()->create(['asset_id' => $asset->id, 'quantity' => 50]);
        $inventaris = Classification::factory()->create(['slug' => 'inventaris']);
        $asset->category->classifications()->syncWithoutDetaching([$inventaris->id]);
        $this->individual(['name' => ' CCTV ', 'brand' => ' Hikvision ', 'category_id' => $asset->category_id, 'classification_id' => $inventaris->id], $asset);
        $this->sameGroup($asset, ['brand' => 'Infinity', 'kondisi' => 'major_damage']);
        $this->balance($asset);
        $rows = collect($this->rows($asset))->keyBy('brand');
        $this->assertCount(2, $rows);
        $this->assertSame(['good' => 2, 'minor_damage' => 7], $rows['Hikvision']['conditions']);
        $this->assertSame(9, $rows['Hikvision']['total']);
        $this->assertSame(1, $rows['Infinity']['total']);
        $this->assertEquals(10, UnifiedItem::query()->toBase()->where('campus_id', $asset->campus_id)->where('location_id', $asset->location_id)->sum('quantity'));
    }

    public function test_uses_current_room_and_exact_existing_eligibility_without_extra_status_rules(): void
    {
        $asset = $this->individual();
        $this->balance($asset);
        foreach (['baru_dilaporkan', 'menunggu_pengecekan'] as $status) {
            $this->sameGroup($asset, ['status' => $status]);
        }
        $this->sameGroup($asset, ['deleted_at' => now()]);
        $this->sameGroup($asset, ['status' => 'reclassified', 'deleted_at' => now()]);
        $this->sameGroup($asset, ['status' => 'lost']); // Existing recap includes it.
        $moved = $this->sameGroup($asset);
        $destination = Location::factory()->create(['campus_id' => $asset->campus_id]);
        $moved->update(['location_id' => $destination->id]);
        $this->assertDatabaseHas('asset_location_histories', ['asset_id' => $moved->id, 'old_location_id' => $asset->location_id]);
        $this->individual(); // Different building and room.
        $this->assertSame(9, $this->rows($asset)[0]['total']);
        $this->assertEquals(9, UnifiedItem::query()->toBase()->where('campus_id', $asset->campus_id)->where('location_id', $asset->location_id)->sum('quantity'));
    }

    public function test_blank_brands_and_conditions_unknown_conditions_and_zero_or_negative_balances_are_not_reinterpreted(): void
    {
        $asset = $this->individual(['brand' => null, 'kondisi' => null]);
        $this->sameGroup($asset, ['brand' => '', 'kondisi' => '  ']);
        $this->sameGroup($asset, ['brand' => ' ', 'kondisi' => "\t\r\n"]);
        $this->sameGroup($asset, ['brand' => ' ', 'kondisi' => 'custom']);
        $this->balance($asset, ['brand' => null, 'quantity' => -2, 'kondisi' => 'Good']);
        $this->balance($asset, ['name' => 'Empty balance', 'quantity' => 0]);
        $rows = collect($this->rows($asset))->keyBy('name');
        $this->assertSame('', $rows['CCTV']['brand']);
        $this->assertEquals(['' => 3, 'Good' => -2, 'custom' => 1], $rows['CCTV']['conditions']);
        $this->assertSame(2, $rows['CCTV']['total']);
        $this->assertSame(0, $rows['Empty balance']['total']);
        $columns = app(InventoryConditions::class)->columns(app(RoomInventorySummary::class)->observedConditions($asset->campus_id, $asset->location_id));
        $this->assertSame(['good', 'minor_damage', 'major_damage', 'unchecked', 'Good', 'custom', ''], array_keys($columns));
    }

    public function test_distinct_notes_are_separate_from_quantities_and_different_units_categories_stay_separate(): void
    {
        $asset = $this->individual(['notes' => 'First note']);
        $this->sameGroup($asset, ['notes' => 'First note']);
        $this->sameGroup($asset, ['notes' => 'Second note', 'unit' => 'Box']);
        $this->individual(['notes' => 'Different category note'], $asset);
        $this->balance($asset, ['notes' => 'Balance note']);
        $rows = collect($this->rows($asset));
        $this->assertCount(3, $rows);
        $this->assertSame(11, $rows->sum('total'));
        $unitRow = $rows->first(fn ($row) => $row['unit'] === 'Unit' && $row['total'] === 9);
        $this->assertNotNull($unitRow);
        $this->assertSame(1, substr_count($unitRow['notes'], 'First note'));
        $this->assertStringContainsString('Balance note', $unitRow['notes']);
        $this->assertStringNotContainsString('Satuan:', $unitRow['notes']);
        $this->assertStringNotContainsString('Catatan Sumber', $unitRow['notes']);
        $this->assertCount(4, app(RoomInventorySummary::class)->notes($asset->campus_id, $asset->location_id)->all());
    }

    public function test_zero_and_case_distinct_notes_are_preserved_but_whitespace_notes_are_ignored(): void
    {
        $asset = $this->individual(['notes' => '0']);
        $this->sameGroup($asset, ['notes' => 'Note']);
        $this->sameGroup($asset, ['notes' => 'note']);
        $this->sameGroup($asset, ['notes' => "\t\n "]);
        $this->sameGroup($asset, ['notes' => '(tahun perolehan tidak diketahui, harga perolehan tidak diketahui)']);
        $row = $this->rows($asset)[0];
        $this->assertStringContainsString('0', $row['notes']);
        $this->assertStringContainsString('Note', $row['notes']);
        $this->assertStringNotContainsString('tahun perolehan tidak diketahui', $row['notes']);
        $notes = app(RoomInventorySummary::class)->notes($asset->campus_id, $asset->location_id)->pluck('notes')->all();
        $this->assertEqualsCanonicalizing(['0', 'Note', 'note'], $notes);
    }

    public function test_provider_keeps_existing_labels_and_legacy_bulk_choices(): void
    {
        $provider = app(InventoryConditions::class);
        $this->assertSame(['good' => 'Baik', 'minor_damage' => 'Rusak Ringan', 'major_damage' => 'Rusak Berat', 'unchecked' => 'Belum Dicek'], $provider->options());
        $this->assertSame(['good' => 'Baik', 'minor_damage' => 'Rusak Ringan', 'major_damage' => 'Rusak Berat'], $provider->assessedOptions());
    }

    public function test_real_xlsx_has_five_condition_columns_formulas_styles_logo_and_literal_strings(): void
    {
        $asset = $this->individual(['name' => '=1+1', 'brand' => '+Brand', 'notes' => '=HYPERLINK("https://example.invalid")']);
        $this->balance($asset, ['name' => '=1+1', 'brand' => '+Brand']);
        $this->sameGroup($asset, ['name' => '=1+1', 'brand' => '+Brand', 'kondisi' => 'custom', 'notes' => '@SUM(A1)']);
        $this->sameGroup($asset, ['name' => '=1+1', 'brand' => '+Brand', 'kondisi' => 'future']);
        $this->workbook($asset, function ($book, $path, $count) {
            $sheet = $book->getSheet(0);
            $this->assertSame(1, $count);
            $this->assertSame(['No', 'Nama Barang', 'Merek / Tipe', 'KONDISI', null, null, null, null, 'Jumlah', 'Satuan', 'Keterangan'], $sheet->rangeToArray('B13:L13')[0]);
            $this->assertSame(['Baik', 'Rusak Ringan', 'Rusak Berat', 'Belum Dicek', 'Tidak Teridentifikasi'], $sheet->rangeToArray('E14:I14')[0]);
            $this->assertSame([1, 7, 0, 0, 2], array_map('intval', $sheet->rangeToArray('E15:I15')[0]));
            $this->assertSame('=SUM(E15:I15)', $sheet->getCell('J15')->getValue());
            $this->assertEquals(10, $sheet->getCell('J15')->getCalculatedValue());
            $this->assertSame('s', $sheet->getCell('C15')->getDataType());
            $this->assertSame('=1+1', (string) $sheet->getCell('C15')->getValue());
            $this->assertSame('+Brand', (string) $sheet->getCell('D15')->getValue());
            $this->assertSame('GRAND TOTAL', (string) $sheet->getCell('B16')->getValue());
            $this->assertSame('=SUM(J15:J15)', $sheet->getCell('J16')->getValue());
            $this->assertEquals(10, $sheet->getCell('J16')->getCalculatedValue());
            $this->assertContains('B1:L1', $sheet->getMergeCells());
            $this->assertContains('E13:I13', $sheet->getMergeCells());
            $this->assertTrue($sheet->getStyle('L15')->getAlignment()->getWrapText());
            $this->assertSame('thin', $sheet->getStyle('B15')->getBorders()->getBottom()->getBorderStyle());
            $this->assertGreaterThan(25, $sheet->getColumnDimension('L')->getWidth());
            $this->assertCount(1, $sheet->getDrawingCollection());
            $this->assertSame(2, $book->getSheetCount());
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            try {
                $this->assertNotFalse($zip->locateName('[Content_Types].xml'));
                $this->assertNotFalse($zip->locateName('xl/workbook.xml'));
                foreach (['xl/worksheets/sheet1.xml', 'xl/worksheets/sheet2.xml'] as $entry) {
                    $xml = $zip->getFromName($entry);
                    $this->assertNotFalse(simplexml_load_string($xml));
                }
            } finally {
                $zip->close();
            }
        });
    }

    public function test_all_notes_survive_excel_cell_limits_in_the_source_notes_sheet(): void
    {
        $long = str_repeat('📝', 16000);
        $asset = $this->individual(['notes' => $long]);
        $this->sameGroup($asset, ['notes' => 'Other note']);
        $this->workbook($asset, function ($book) use ($long) {
            $sheet = $book->getSheetByName('Catatan Sumber');
            $notes = $sheet->rangeToArray('D2:D'.$sheet->getHighestDataRow());
            $this->assertCount(3, $notes);
            $reconstructed = implode('', array_map(fn ($row) => $row[0], array_filter($notes, fn ($row) => $row[0] !== 'Other note')));
            $this->assertSame($long, $reconstructed);
            $this->assertStringContainsString('📝', (string) $book->getSheet(0)->getCell('L15')->getValue());
        });
    }

    public function test_empty_room_workbook_has_metadata_headers_and_zero_total_without_item_rows(): void
    {
        $asset = $this->individual(['deleted_at' => now()]);
        $this->workbook($asset, function ($book, $path, $count) {
            $sheet = $book->getSheet(0);
            $this->assertSame(0, $count);
            $this->assertSame('Nama Barang', (string) $sheet->getCell('C13')->getValue());
            $this->assertSame('GRAND TOTAL', (string) $sheet->getCell('B15')->getValue());
            $this->assertSame('=SUM(0)', $sheet->getCell('J15')->getValue());
            $this->assertEquals(0, $sheet->getCell('J15')->getCalculatedValue());
            $this->assertCount(1, $sheet->getDrawingCollection());
        });
    }

    public function test_grand_totals_add_every_brand_and_condition(): void
    {
        $asset = $this->individual();
        $this->balance($asset);
        $this->sameGroup($asset, ['brand' => 'Other', 'kondisi' => 'major_damage']);
        $this->sameGroup($asset, ['brand' => 'Other', 'kondisi' => 'major_damage']);
        $this->workbook($asset, function ($book, $path, $count) {
            $sheet = $book->getSheet(0);
            $this->assertSame(2, $count);
            $this->assertSame([1, 7, 2, 0, 0, 10], array_map(fn ($c) => (int) $sheet->getCell($c.'17')->getCalculatedValue(), range('E', 'J')));
            $this->assertContains('C15:C16', $sheet->getMergeCells());
            $this->assertSame('', (string) $sheet->getCell('C16')->getValue());
        });
    }

    public function test_item_names_merge_across_brands_and_stop_before_the_next_item(): void
    {
        $asset = $this->individual();
        $this->sameGroup($asset, ['name' => 'cctv', 'brand' => 'Other']);
        $this->sameGroup($asset, ['name' => 'Router', 'brand' => 'A']);
        $this->sameGroup($asset, ['name' => 'Router', 'brand' => 'B']);
        $this->sameGroup($asset, ['name' => 'Switch', 'brand' => 'A']);
        $this->workbook($asset, function ($book, $path, $count) {
            $sheet = $book->getSheet(0);
            $this->assertSame(5, $count);
            $this->assertContains('C15:C16', $sheet->getMergeCells());
            $this->assertContains('C17:C18', $sheet->getMergeCells());
            $this->assertSame('CCTV', (string) $sheet->getCell('C15')->getValue());
            $this->assertSame('', (string) $sheet->getCell('C16')->getValue());
            $this->assertSame('Router', (string) $sheet->getCell('C17')->getValue());
            $this->assertSame('', (string) $sheet->getCell('C18')->getValue());
            $this->assertSame('Switch', (string) $sheet->getCell('C19')->getValue());
            $this->assertSame('GRAND TOTAL', (string) $sheet->getCell('B20')->getValue());
        });
    }

    public function test_handler_validates_building_room_ownership(): void
    {
        $this->login();
        $campus = Campus::factory()->create();
        $room = Location::factory()->create();
        $this->expectException(ModelNotFoundException::class);
        $this->page($campus->id, $room->id)->exportRoomInventory();
    }

    public function test_handler_requires_both_building_and_room(): void
    {
        $this->login();
        foreach ([[null, 1], [null, null], [Campus::factory()->create()->id, null]] as [$campus, $room]) {
            try {
                $this->page($campus, $room)->exportRoomInventory();
                $this->fail('Missing selection was accepted.');
            } catch (HttpException $e) {
                $this->assertSame(404, $e->getStatusCode());
            }
        }
    }

    public function test_handler_requires_each_permission_even_on_direct_invocation(): void
    {
        foreach ([[], ['reports.export'], ['reports.rekapitulasi.view']] as $permissions) {
            $this->login($permissions);
            try {
                $this->page(null, null)->exportRoomInventory();
                $this->fail('Unauthorized export was accepted.');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
    }

    public function test_direct_livewire_invocation_cannot_bypass_export_permission(): void
    {
        $this->login(['reports.rekapitulasi.view']);
        Livewire::test(ItemRecapitulation::class)->call('exportRoomInventory')->assertForbidden();
    }

    public function test_authorized_action_downloads_xlsx_in_both_panels_and_ignores_view_filters(): void
    {
        $this->login(['reports.rekapitulasi.view', 'reports.export', 'panel.admin', 'panel.inventory']);
        $asset = $this->individual();
        $this->balance($asset);
        foreach (['admin', 'inventory'] as $panel) {
            Filament::setCurrentPanel(Filament::getPanel($panel));
            $this->get(ItemRecapitulation::getUrl(['campus' => $asset->campus_id, 'room' => $asset->location_id], panel: $panel))->assertOk();
            $component = Livewire::withQueryParams(['campus' => $asset->campus_id, 'room' => $asset->location_id, 'search' => 'NO MATCH', 'type' => 'inventory'])
                ->test(ItemRecapitulation::class)
                ->assertActionVisible('exportRoomInventory')->callAction('exportRoomInventory')
                ->assertFileDownloaded(contentType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            $this->assertStringEndsWith('.xlsx', $component->effects['download']['name']);
            $path = tempnam(sys_get_temp_dir(), 'room-panel-export-');
            try {
                file_put_contents($path, base64_decode($component->effects['download']['content']));
                $book = IOFactory::load($path);
                $this->assertEquals(8, $book->getSheet(0)->getCell('J15')->getCalculatedValue());
                $book->disconnectWorksheets();
            } finally {
                @unlink($path);
            }
        }
        $this->assertDatabaseHas('audit_logs', ['action' => AuditAction::EXPORT_EXCEL->value]);
    }

    public function test_group_batches_cross_boundaries_without_losing_or_duplicating_rows(): void
    {
        $asset = $this->individual(['name' => 'Item 000']);
        for ($i = 1; $i <= 101; $i++) {
            $this->balance($asset, ['name' => sprintf('Item %03d', $i), 'quantity' => 2]);
        }
        $rows = $this->rows($asset);
        $this->assertCount(102, $rows);
        $this->assertSame(203, array_sum(array_column($rows, 'total')));
        $this->assertSame('Item 101', $rows[101]['name']);
    }

    public function test_reconciles_database_recapitulation_page_summary_and_excel_totals(): void
    {
        $this->login();
        $aset = Classification::factory()->create(['slug' => 'aset']);
        $inventaris = Classification::factory()->create(['slug' => 'inventaris']);

        $anchor = $this->individual(['name' => 'Kursi', 'brand' => 'Chitose', 'unit' => 'Unit', 'kondisi' => 'good', 'classification_id' => $aset->id]);
        $anchor->category->classifications()->syncWithoutDetaching([$inventaris->id]);

        $this->individual(['name' => 'Kursi', 'brand' => 'Chitose', 'unit' => 'Unit', 'kondisi' => 'minor_damage', 'category_id' => $anchor->category_id, 'classification_id' => $inventaris->id], $anchor);
        $this->sameGroup($anchor, ['name' => 'Kursi', 'brand' => 'Chitose', 'unit' => 'Unit', 'kondisi' => 'major_damage']);
        $this->sameGroup($anchor, ['name' => 'Kursi', 'brand' => 'Chitose', 'unit' => 'Unit', 'kondisi' => 'unchecked']);
        $this->sameGroup($anchor, ['name' => 'Kursi', 'brand' => 'Chitose', 'unit' => 'Unit', 'kondisi' => null]);
        $this->balance($anchor, ['name' => 'Kursi', 'brand' => 'Chitose', 'unit' => 'Unit', 'quantity' => 5, 'kondisi' => 'good']);
        $this->balance($anchor, ['name' => 'Kertas', 'brand' => 'A4', 'unit' => 'Rim', 'quantity' => 4, 'kondisi' => 'custom']);

        // Noise in another room that must remain isolated.
        $this->individual(['name' => 'Kursi', 'brand' => 'Chitose', 'unit' => 'Unit', 'kondisi' => 'good']);

        $dbAssetCount = Asset::query()->where('campus_id', $anchor->campus_id)->where('location_id', $anchor->location_id)->count();
        $dbSupplyQty = (int) InventoryBalance::query()->where('campus_id', $anchor->campus_id)->where('location_id', $anchor->location_id)->sum('quantity');
        $unifiedTotal = (int) UnifiedItem::query()->toBase()->where('campus_id', $anchor->campus_id)->where('location_id', $anchor->location_id)->sum('quantity');

        $page = new class extends ItemRecapitulation
        {
            public function data(): array
            {
                return $this->getViewData();
            }
        };
        $page->campus = $anchor->campus_id;
        $page->room = $anchor->location_id;
        $pageData = $page->data();
        $pageTotal = (int) $pageData['individualCount'] + (int) $pageData['stockQuantity'];

        $summaryRows = collect($this->rows($anchor));
        $summaryTotal = (int) $summaryRows->sum('total');

        $this->assertSame(5, $dbAssetCount);
        $this->assertSame(9, $dbSupplyQty);
        $this->assertSame(14, $unifiedTotal);
        $this->assertSame($unifiedTotal, $pageTotal);
        $this->assertSame($unifiedTotal, $summaryTotal);

        $this->workbook($anchor, function ($book, $path, $count) use ($unifiedTotal) {
            $sheet = $book->getSheet(0);
            $this->assertSame(2, $count);
            $totalRow = 15 + $count;
            $this->assertSame('GRAND TOTAL', (string) $sheet->getCell('B'.$totalRow)->getValue());
            $this->assertSame([6, 1, 1, 1, 5, $unifiedTotal], array_map(fn ($c) => (int) $sheet->getCell($c.$totalRow)->getCalculatedValue(), range('E', 'J')));
        });
    }
}
