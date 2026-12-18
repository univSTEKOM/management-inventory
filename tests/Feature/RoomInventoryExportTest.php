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
        return Asset::factory()->create($attributes + ($placement ? [
            'campus_id' => $placement->campus_id, 'location_id' => $placement->location_id,
        ] : []) + ['name' => 'CCTV', 'brand' => 'Hikvision', 'kondisi' => 'good', 'unit' => 'Unit']);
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
        $this->individual(['name' => ' CCTV ', 'brand' => ' Hikvision ', 'classification_id' => Classification::factory()->create(['slug' => 'inventaris'])->id], $asset);
        $this->individual(['brand' => 'Infinity', 'kondisi' => 'major_damage'], $asset);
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
            $this->individual(['status' => $status], $asset);
        }
        $this->individual(['deleted_at' => now()], $asset);
        $this->individual(['status' => 'reclassified', 'deleted_at' => now()], $asset);
        $this->individual(['status' => 'lost'], $asset); // Existing recap includes it.
        $moved = $this->individual([], $asset);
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
        $this->individual(['brand' => '', 'kondisi' => '  '], $asset);
        $this->individual(['brand' => ' ', 'kondisi' => "\t\r\n"], $asset);
        $this->individual(['brand' => ' ', 'kondisi' => 'custom'], $asset);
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

    public function test_distinct_notes_are_separate_from_quantities_and_mixed_units_categories_are_visible(): void
    {
        $asset = $this->individual(['notes' => 'First note']);
        $this->individual(['notes' => 'First note'], $asset);
        $this->individual(['notes' => 'Second note', 'unit' => 'Box'], $asset);
        $this->balance($asset, ['notes' => 'Balance note']);
        $row = $this->rows($asset)[0];
        $this->assertSame(10, $row['total']);
        $this->assertSame(1, substr_count($row['notes'], 'First note'));
        $this->assertStringContainsString('Second note', $row['notes']);
        $this->assertStringContainsString('Balance note', $row['notes']);
        $this->assertStringContainsString('Beragam satuan (2)', $row['notes']);
        $this->assertStringContainsString('Beragam kategori (3)', $row['notes']);
        $this->assertCount(3, app(RoomInventorySummary::class)->notes($asset->campus_id, $asset->location_id)->all());
    }

    public function test_zero_and_case_distinct_notes_are_preserved_but_whitespace_notes_are_ignored(): void
    {
        $asset = $this->individual(['notes' => '0']);
        $this->individual(['notes' => 'Note'], $asset);
        $this->individual(['notes' => 'note'], $asset);
        $this->individual(['notes' => "\t\n "], $asset);
        $row = $this->rows($asset)[0];
        $this->assertStringContainsString("0\n", $row['notes']);
        $this->assertStringContainsString('Note', $row['notes']);
        $notes = app(RoomInventorySummary::class)->notes($asset->campus_id, $asset->location_id)->pluck('notes')->all();
        $this->assertEqualsCanonicalizing(['0', 'Note', 'note'], $notes);
    }

    public function test_provider_keeps_existing_labels_and_legacy_bulk_choices(): void
    {
        $provider = app(InventoryConditions::class);
        $this->assertSame(['good' => 'Baik', 'minor_damage' => 'Rusak Ringan', 'major_damage' => 'Rusak Berat', 'unchecked' => 'Belum Dicek'], $provider->options());
        $this->assertSame(['good' => 'Baik', 'minor_damage' => 'Rusak Ringan', 'major_damage' => 'Rusak Berat'], $provider->assessedOptions());
    }

    public function test_real_xlsx_has_dynamic_ordered_columns_numeric_totals_styles_filters_and_literal_strings(): void
    {
        config(['inventory_conditions' => ['minor_damage' => 'Rusak Ringan', 'good' => 'Baik', 'future' => 'Kondisi Baru']]);
        $asset = $this->individual(['name' => '=1+1', 'brand' => '+Brand', 'notes' => '=HYPERLINK("https://example.invalid")']);
        $this->balance($asset, ['name' => '=1+1', 'brand' => '+Brand']);
        $this->individual(['name' => '=1+1', 'brand' => '+Brand', 'kondisi' => 'custom', 'notes' => '@SUM(A1)'], $asset);
        $this->individual(['name' => '=1+1', 'brand' => '+Brand', 'kondisi' => 'future'], $asset);
        $this->workbook($asset, function ($book, $path, $count) {
            $sheet = $book->getSheet(0);
            $this->assertSame(1, $count);
            $this->assertSame(['Nama Barang', 'Merek', 'Rusak Ringan', 'Baik', 'Kondisi Baru', 'custom (tidak terkonfigurasi)', 'Tidak Diisi', 'Total Quantity', 'Keterangan / Catatan'], $sheet->rangeToArray('A4:I4')[0]);
            $this->assertSame([7, 1, 1, 1, 0, 10], array_map('intval', $sheet->rangeToArray('C5:H5')[0]));
            $this->assertSame('n', $sheet->getCell('C5')->getDataType());
            $this->assertSame('inlineStr', $sheet->getCell('A5')->getDataType());
            $this->assertSame('=1+1', (string) $sheet->getCell('A5')->getValue());
            $this->assertSame('GRAND TOTAL', (string) $sheet->getCell('A6')->getValue());
            $this->assertEquals(10, $sheet->getCell('H6')->getValue());
            $this->assertSame('C5', $sheet->getFreezePane());
            $this->assertSame('A4:I5', $sheet->getAutoFilter()->getRange());
            $this->assertContains('A1:I1', $sheet->getMergeCells());
            $this->assertTrue($sheet->getStyle('I5')->getAlignment()->getWrapText());
            $this->assertSame('thin', $sheet->getStyle('A5')->getBorders()->getBottom()->getBorderStyle());
            $this->assertGreaterThan(30, $sheet->getColumnDimension('I')->getWidth());
            $this->assertStringContainsString('BHP:', (string) $book->getSheetByName('Informasi')->getCell('A3')->getValue());
            $this->assertSame(3, $book->getSheetCount());
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            try {
                $this->assertNotFalse($zip->locateName('[Content_Types].xml'));
                $this->assertNotFalse($zip->locateName('xl/workbook.xml'));
                foreach (['xl/worksheets/sheet1.xml', 'xl/worksheets/sheet2.xml'] as $entry) {
                    $xml = $zip->getFromName($entry);
                    $this->assertNotFalse(simplexml_load_string($xml));
                    $this->assertDoesNotMatchRegularExpression('/<f(?:\s|>)/', $xml);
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
        $this->individual(['notes' => 'Other note'], $asset);
        $this->workbook($asset, function ($book) use ($long) {
            $sheet = $book->getSheetByName('Catatan Sumber');
            $notes = $sheet->rangeToArray('D2:D'.$sheet->getHighestDataRow());
            $this->assertCount(3, $notes);
            $reconstructed = implode('', array_map(fn ($row) => $row[0], array_filter($notes, fn ($row) => $row[0] !== 'Other note')));
            $this->assertSame($long, $reconstructed);
            $this->assertStringContainsString('Catatan Sumber', (string) $book->getSheet(0)->getCell('I5')->getValue());
        });
    }

    public function test_empty_room_workbook_has_metadata_headers_and_zero_total_without_item_rows(): void
    {
        $asset = $this->individual(['deleted_at' => now()]);
        $this->workbook($asset, function ($book, $path, $count) {
            $sheet = $book->getSheet(0);
            $this->assertSame(0, $count);
            $this->assertSame('Nama Barang', (string) $sheet->getCell('A4')->getValue());
            $this->assertSame('GRAND TOTAL', (string) $sheet->getCell('A5')->getValue());
            $this->assertEquals(0, $sheet->getCell('H5')->getValue());
            $this->assertSame(5, $sheet->getHighestDataRow());
            $this->assertSame('A4:I4', $sheet->getAutoFilter()->getRange());
        });
    }

    public function test_grand_totals_add_every_brand_and_condition(): void
    {
        $asset = $this->individual();
        $this->balance($asset);
        $this->individual(['brand' => 'Other', 'kondisi' => 'major_damage'], $asset);
        $this->individual(['brand' => 'Other', 'kondisi' => 'major_damage'], $asset);
        $this->workbook($asset, function ($book, $path, $count) {
            $this->assertSame(2, $count);
            $this->assertSame([1, 7, 2, 0, 0, 10], array_map('intval', $book->getSheet(0)->rangeToArray('C7:H7')[0]));
            $this->assertContains('A5:A6', $book->getSheet(0)->getMergeCells());
            $this->assertSame('', (string) $book->getSheet(0)->getCell('A6')->getValue());
        });
    }

    public function test_item_names_merge_across_brands_and_stop_before_the_next_item(): void
    {
        $asset = $this->individual();
        $this->individual(['name' => 'cctv', 'brand' => 'Other'], $asset);
        $this->individual(['name' => 'Router', 'brand' => 'A'], $asset);
        $this->individual(['name' => 'Router', 'brand' => 'B'], $asset);
        $this->individual(['name' => 'Switch', 'brand' => 'A'], $asset);
        $this->workbook($asset, function ($book, $path, $count) {
            $sheet = $book->getSheet(0);
            $this->assertSame(5, $count);
            $this->assertContains('A5:A6', $sheet->getMergeCells());
            $this->assertContains('A7:A8', $sheet->getMergeCells());
            $this->assertSame('CCTV', (string) $sheet->getCell('A5')->getValue());
            $this->assertSame('', (string) $sheet->getCell('A6')->getValue());
            $this->assertSame('Router', (string) $sheet->getCell('A7')->getValue());
            $this->assertSame('', (string) $sheet->getCell('A8')->getValue());
            $this->assertSame('Switch', (string) $sheet->getCell('A9')->getValue());
            $this->assertSame('GRAND TOTAL', (string) $sheet->getCell('A10')->getValue());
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
                $this->assertEquals(8, $book->getSheet(0)->getCell('H5')->getValue());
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
}
