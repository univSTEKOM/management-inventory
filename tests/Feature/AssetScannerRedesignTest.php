<?php

namespace Tests\Feature;

use App\Filament\Inventory\Forms\AssetScannerForm;
use App\Filament\Inventory\Pages\AssetScanner;
use App\Models\Asset;
use App\Models\Permission;
use App\Models\User;
use App\Services\AssetScanner\AssetDetailsUpdater;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AssetScannerRedesignTest extends TestCase
{
    use RefreshDatabase;

    private function loginScanner(array $extra = []): User
    {
        $user = User::factory()->create();
        foreach (['asset_scanner.use', ...$extra] as $permission) {
            $user->permissions()->attach(Permission::firstOrCreate(['name' => $permission])->id, ['type' => 'allow']);
        }
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('inventory'));
        Storage::fake('s3_thumb');

        return $user;
    }

    public function test_initial_page_and_routes_in_both_panels(): void
    {
        $this->loginScanner(['panel.admin', 'panel.inventory']);
        foreach (['admin', 'inventory'] as $panel) {
            $response = $this->get('/'.$panel.'/asset-scanner')->assertOk()
                ->assertSee('Pindai kode batang untuk menemukan aset.')
                ->assertSee('Pilih kamera atau USB')->assertSee('Aktifkan Kamera')
                ->assertSee('Belum ada hasil scan')->assertSee('Nama aset')->assertSee('Kondisi');
            $this->assertSame(1, substr_count($response->getContent(), '<h1>Scanner Aset</h1>'));

            if ($panel === 'inventory' && ($directory = getenv('SCANNER_CAPTURE_DIR'))) {
                file_put_contents($directory.'/initial.html', $response->getContent());
            }
        }
    }

    public function test_exact_barcodes_preserve_zeroes_and_special_characters_and_normalized_inventory_lookup(): void
    {
        $this->loginScanner(['assets.view']);
        $asset = Asset::factory()->create(['barcode' => '0000123/A-#', 'inventory_number' => 'INV0001945', 'kondisi' => 'good']);
        $page = Livewire::test(AssetScanner::class)
            ->call('handleScanResult', '0000123/A-#')->assertSet('scanState', 'found')
            ->assertSet('scannedAsset.id', $asset->id)->assertSee($asset->name)
            ->assertSee('0000123/A-#')->assertSee('Baik')->assertSee($asset->campus->name)
            ->assertSee($asset->location->name)->assertSee('Lihat Detail Penuh Aset')
            ->assertSee('Edit Detail &amp; Foto Fisik', false)
            ->assertDontSeeHtml('<details');
        $page->call('handleScanResult', '1945')->assertSet('scannedAsset.id', $asset->id);
        // Legacy stored barcode: the creation observer replaces "0" with a generated barcode.
        $zero = Asset::withoutEvents(fn () => Asset::factory()->create(['barcode' => '0']));
        $page->call('handleScanResult', '0')->assertSet('scannedAsset.id', $zero->id);
    }

    public function test_missing_deleted_and_invalid_codes_never_retain_previous_asset(): void
    {
        $this->loginScanner();
        $asset = Asset::factory()->create(['barcode' => 'VALID-SCAN']);
        $page = Livewire::test(AssetScanner::class)->call('handleScanResult', 'VALID-SCAN');
        $page->call('handleScanResult', 'MISSING-SCAN')->assertSet('scanState', 'not_found')
            ->assertSet('scannedAsset', null)->assertSee('Aset tidak ditemukan')->assertDontSee($asset->name);
        $asset->delete();
        $page->call('handleScanResult', 'VALID-SCAN')->assertSet('scanState', 'deleted')
            ->assertSet('scannedAsset', null)->assertSee('Aset telah dihapus');
        $page->call('handleScanResult', str_repeat('a', 256))->assertSet('scanState', 'invalid');
        $page->call('handleScanResult', '   ')->assertSet('scanState', 'invalid');
    }

    public function test_server_error_is_safe_and_not_reported_as_not_found(): void
    {
        $this->loginScanner();
        Livewire::test(FailingScannerPage::class)->call('handleScanResult', 'TEST-ERROR')
            ->assertSet('scanState', 'error')->assertSet('scannedAsset', null)
            ->assertSee('Gagal memuat data aset')->assertDontSee('database-password')
            ->assertDontSee('Aset tidak ditemukan');
    }

    public function test_scanner_permission_is_enforced_on_mount_lookup_and_save(): void
    {
        $user = $this->loginScanner();
        $page = Livewire::test(AssetScanner::class);
        $asset = Asset::factory()->create(['barcode' => 'SAVE-PERMISSION', 'kondisi' => 'good']);
        $savePage = Livewire::test(AssetScanner::class)->call('handleScanResult', $asset->barcode);
        $user->permissions()->detach();
        $page->call('handleScanResult', 'FORBIDDEN')->assertForbidden();
        $savePage->call('saveDetails')->assertForbidden();
        Livewire::test(AssetScanner::class)->assertForbidden();
        $this->assertFalse(AssetScanner::canAccess());
    }

    public function test_scanner_permission_preserves_existing_edit_flow_without_requiring_general_asset_update(): void
    {
        $this->loginScanner();
        $asset = Asset::factory()->create(['barcode' => 'SCANNER-EDIT', 'kondisi' => 'good']);
        Livewire::test(AssetScanner::class)->call('handleScanResult', 'SCANNER-EDIT')
            ->assertSet('scanState', 'found')->assertSet('data.name', $asset->name)
            ->assertSee('Edit Detail &amp; Foto Fisik', false)->assertDontSeeHtml('<details')
            ->set('data.name', 'Diperbarui dari scanner')->call('saveDetails')
            ->assertHasNoFormErrors()->assertSet('scanState', 'empty');
        $this->assertSame('Diperbarui dari scanner', $asset->fresh()->name);
    }

    public function test_existing_edit_flow_remains_available_to_authorized_users(): void
    {
        $this->loginScanner(['assets.view', 'assets.update']);
        $asset = Asset::factory()->create(['barcode' => 'EDIT-SCAN', 'kondisi' => 'good']);
        $page = Livewire::test(AssetScanner::class)->call('handleScanResult', 'EDIT-SCAN')
            ->assertSet('data.name', $asset->name)->assertSee('Edit Detail &amp; Foto Fisik', false);
        $page->set('data.name', 'Nama aset diperbarui')->call('saveDetails')
            ->assertHasNoFormErrors()->assertSet('scannedAsset', null)->assertSet('scanState', 'empty');
        $this->assertSame('Nama aset diperbarui', $asset->fresh()->name);
    }

    public function test_photo_removal_has_confirmation_and_only_persists_when_saved(): void
    {
        $this->loginScanner();
        $asset = Asset::factory()->create(['barcode' => 'PHOTO-CONFIRM', 'kondisi' => 'good']);
        $path = 'asset-photos/confirmation.png';
        Storage::disk('s3_thumb')->put($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        $photo = $asset->photos()->create(['file_path' => $path, 'sort_order' => 0]);
        $page = Livewire::test(AssetScanner::class)->call('handleScanResult', $asset->barcode)
            ->assertSeeHtml('configurePhotoRemoval')->assertSeeHtml('confirm-scanner-photo-removal')
            ->assertDontSeeHtml('window.confirm')->assertSee('Hapus foto ini?')->assertSee('Hapus Foto');

        if ($directory = getenv('SCANNER_CAPTURE_DIR')) {
            file_put_contents($directory.'/photo-form.html', $page->html());
        }

        // Canceling removal leaves form state untouched, including when saving other details.
        $page->set('data.name', 'Nama dengan foto tetap')->call('saveDetails')->assertHasNoFormErrors();
        $this->assertDatabaseHas('asset_photos', ['id' => $photo->id, 'file_path' => $path]);
        Storage::disk('s3_thumb')->assertExists($path);

        // Confirming removal stages a change in the form; the database is unchanged until save.
        $page->call('handleScanResult', $asset->barcode)->set('data.asset_photos', []);
        $this->assertDatabaseHas('asset_photos', ['id' => $photo->id]);
        $page->call('saveDetails')->assertHasNoFormErrors();
        $this->assertDatabaseMissing('asset_photos', ['id' => $photo->id]);
    }

    public function test_failed_photo_update_rolls_back_asset_details_and_existing_photos(): void
    {
        $this->loginScanner();
        $asset = Asset::factory()->create(['name' => 'Nama sebelum transaksi', 'kondisi' => 'good']);
        $path = 'asset-photos/rollback.png';
        Storage::disk('s3_thumb')->put($path, 'existing-photo');
        $photo = $asset->photos()->create(['file_path' => $path]);

        try {
            app(AssetDetailsUpdater::class)->update($asset, [
                ...AssetScannerForm::dataFor($asset),
                'name' => 'Perubahan yang harus dibatalkan',
                'asset_photos' => [str_repeat('x', 256)],
            ]);
            $this->fail('The database must reject a photo path longer than its column.');
        } catch (QueryException) {
            $this->assertSame('Nama sebelum transaksi', $asset->fresh()->name);
            $this->assertDatabaseHas('asset_photos', ['id' => $photo->id, 'file_path' => $path]);
            Storage::disk('s3_thumb')->assertExists($path);
        }
    }
}

class FailingScannerPage extends AssetScanner
{
    protected function findAsset(string $barcode): string
    {
        throw new \RuntimeException('database-password');
    }
}
