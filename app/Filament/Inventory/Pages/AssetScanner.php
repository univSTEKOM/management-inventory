<?php

namespace App\Filament\Inventory\Pages;

use App\Filament\Inventory\Forms\AssetScannerForm;
use App\Models\Asset;
use App\Services\AssetScanner\AssetDetailsUpdater;
use App\Services\AssetScanner\AssetLookup;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Throwable;

class AssetScanner extends Page implements HasForms
{
    use InteractsWithForms;

    private const MAX_BARCODE_LENGTH = 255;

    protected string $view = 'filament.pages.asset-scanner';

    protected static ?string $title = 'Scanner Aset';

    #[Locked]
    public ?Asset $scannedAsset = null;

    #[Locked]
    public string $scanState = 'empty';

    public ?string $scanError = null;

    public ?array $data = [];

    public static function getNavigationIcon(): string|Htmlable|null
    {
        return 'heroicon-o-qr-code';
    }

    public static function getNavigationGroup(): string|\UnitEnum|null
    {
        return 'Asset Management';
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public static function canAccess(): bool
    {
        return Auth::user()?->hasPermissionTo('asset_scanner.use') ?? false;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function form(Schema $form): Schema
    {
        return $form->schema(AssetScannerForm::components($this))->statePath('data');
    }

    public function saveDetails(): void
    {
        abort_unless(static::canAccess(), 403);

        if (! $this->scannedAsset) {
            return;
        }

        app(AssetDetailsUpdater::class)->update($this->scannedAsset, $this->form->getState());

        Notification::make()->title('Perubahan Berhasil Disimpan')->success()->send();

        $this->resetScanResult();
        $this->form->fill([]);
    }

    public function handleScanResult(string $barcode): string
    {
        abort_unless(static::canAccess(), 403);

        $barcode = trim($barcode);
        if ($barcode === '') {
            return $this->scanState;
        }

        $this->resetScanResult();

        if (mb_strlen($barcode) > self::MAX_BARCODE_LENGTH) {
            return $this->failScan('invalid', 'Kode batang terlalu panjang. Periksa kode lalu coba lagi.');
        }

        try {
            return $this->findAsset($barcode);
        } catch (Throwable $exception) {
            report($exception);
            $this->resetScanResult();

            return $this->failScan('error', 'Data aset belum dapat dimuat. Coba lagi atau gunakan kode batang lain.');
        }
    }

    protected function findAsset(string $barcode): string
    {
        $asset = app(AssetLookup::class)->find($barcode);

        if (! $asset) {
            return $this->failScan('not_found', "Tidak ditemukan barang dengan barcode {$barcode}.", 'Aset Tidak Ditemukan');
        }

        if ($asset->trashed()) {
            return $this->failScan('deleted', "Aset dengan barcode {$barcode} telah dihapus dari sistem.", 'Aset Dihapus');
        }

        $this->scannedAsset = $asset;
        $this->form->fill(AssetScannerForm::dataFor($asset));

        Notification::make()->title('Aset Ditemukan')->success()->send();

        return $this->scanState = 'found';
    }

    private function resetScanResult(): void
    {
        $this->scannedAsset = null;
        $this->scanError = null;
        $this->scanState = 'empty';
        $this->data = [];
    }

    private function failScan(string $state, string $message, ?string $notificationTitle = null): string
    {
        $this->scanError = $message;
        $this->scanState = $state;

        if ($notificationTitle !== null) {
            Notification::make()->title($notificationTitle)->body($message)->danger()->send();
        }

        return $state;
    }
}
