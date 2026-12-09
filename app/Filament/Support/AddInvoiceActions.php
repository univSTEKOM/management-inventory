<?php

namespace App\Filament\Support;

use App\Services\AssetInvoiceService;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Bulk action "Tambah Faktur" -- mengunggah Dokumen Invoice / Nota untuk beberapa
 * barang aset/inventaris sekaligus (disimpan ke `asset_documents` type = 'invoice').
 */
class AddInvoiceActions
{
    public static function bulkAction(): BulkAction
    {
        return BulkAction::make('addInvoiceBulk')
            ->label('Tambah Faktur')
            ->hiddenLabel()
            ->tooltip('Tambah Faktur')
            ->icon('heroicon-o-document-text')
            ->color('info')
            ->visible(fn () => AssetInvoiceService::userCanManage(Auth::user()))
            ->authorize(fn () => AssetInvoiceService::userCanManage(Auth::user()))
            ->modalHeading('Tambah Faktur')
            ->modalDescription('Dokumen Invoice / Nota akan diterapkan ke seluruh barang aset/inventaris yang dipilih.')
            ->modalWidth('2xl')
            ->schema(function (Collection $records): array {
                $assetIds = AssetInvoiceService::assetIdsFromRecords($records);
                $nonAssetCount = AssetInvoiceService::countNonAssetRecords($records);

                if (empty($assetIds)) {
                    return [
                        Placeholder::make('no_items')
                            ->hiddenLabel()
                            ->content('Tidak ada barang aset/inventaris terpilih yang dapat diberi faktur. Stok BHP tidak mendukung tambah faktur massal.'),
                    ];
                }

                $items = app(AssetInvoiceService::class)->describe($assetIds);
                $withInvoice = $items->where('has_invoice', true)->count();

                return [
                    Placeholder::make('summary')
                        ->hiddenLabel()
                        ->content(static::summaryHtml($items, $withInvoice, $nonAssetCount)),

                    DatePicker::make('purchase_date')
                        ->label('Tanggal Pembelian (Tahun Perolehan)')
                        ->displayFormat('d/m/Y')
                        ->format('Y-m-d')
                        ->nullable()
                        ->native(false),

                    FileUpload::make('invoice_document')
                        ->disk('s3_thumb')
                        ->visibility('public')
                        ->label('Dokumen Invoice / Nota (Maks ' . AssetInvoiceService::MAX_INVOICE_DOCUMENTS . ')')
                        ->multiple()
                        ->maxFiles(AssetInvoiceService::MAX_INVOICE_DOCUMENTS)
                        ->reorderable()
                        ->image()
                        ->imageEditor()
                        ->imageResizeMode('contain')
                        ->imageResizeTargetWidth('2000')
                        ->imageResizeTargetHeight('2000')
                        ->imagePreviewHeight('200')
                        ->maxSize(10240)
                        ->directory('invoice-documents')
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                        ->extraInputAttributes(['accept' => 'image/*'])
                        ->helperText('Maks ' . AssetInvoiceService::MAX_INVOICE_DOCUMENTS . ' gambar. Format: JPG, PNG, WebP. Maks 10MB per file.')
                        ->required(),

                    Radio::make('existing_mode')
                        ->label("Penanganan {$withInvoice} barang yang sudah memiliki dokumen faktur")
                        ->options([
                            AssetInvoiceService::MODE_SKIP => 'Lewati (dokumen faktur lama tidak diubah)',
                            AssetInvoiceService::MODE_REPLACE => 'Ganti dokumen faktur lama dengan dokumen ini',
                        ])
                        ->default(AssetInvoiceService::MODE_SKIP)
                        ->required()
                        ->visible($withInvoice > 0),

                    Checkbox::make('confirmed')
                        ->label("Saya sudah memeriksa daftar {$items->count()} barang dan dokumen faktur di atas.")
                        ->accepted()
                        ->validationMessages(['accepted' => 'Centang konfirmasi sebelum menyimpan.']),
                ];
            })
            ->action(function (Collection $records, array $data): void {
                $assetIds = AssetInvoiceService::assetIdsFromRecords($records);
                $nonAssetCount = AssetInvoiceService::countNonAssetRecords($records);

                if (empty($assetIds)) {
                    Notification::make()
                        ->title('Tidak ada barang aset/inventaris yang diproses')
                        ->warning()
                        ->send();

                    return;
                }

                try {
                    $result = app(AssetInvoiceService::class)->applyBulk(
                        $assetIds,
                        $data['invoice_document'] ?? null,
                        $data['existing_mode'] ?? AssetInvoiceService::MODE_SKIP,
                        Auth::user(),
                        $data['purchase_date'] ?? null,
                    );
                } catch (Throwable $e) {
                    Notification::make()
                        ->title('Gagal menambahkan faktur')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();

                    return;
                }

                $updated = $result['updated'];
                $skipped = $result['skipped'];

                $parts = [];
                if ($updated > 0) {
                    $parts[] = "{$updated} barang berhasil diperbarui fakturnya";
                }
                if ($skipped > 0) {
                    $parts[] = "{$skipped} barang dilewati karena sudah memiliki dokumen faktur";
                }
                if ($nonAssetCount > 0) {
                    $parts[] = "{$nonAssetCount} stok BHP dilewati";
                }

                $message = implode(', ', $parts) ?: 'Tidak ada perubahan.';

                if ($updated > 0) {
                    Notification::make()
                        ->title($message)
                        ->success()
                        ->send();
                } else {
                    Notification::make()
                        ->title($message)
                        ->warning()
                        ->send();
                }
            })
            ->modalSubmitActionLabel('Simpan Faktur')
            ->modalCancelActionLabel('Batal')
            ->deselectRecordsAfterCompletion();
    }

    private static function summaryHtml(Collection $items, int $withInvoice, int $nonAssetCount): HtmlString
    {
        $maxListed = 15;
        $listed = $items->take($maxListed)->map(function (array $item): string {
            $label = e($item['label']);
            if ($item['has_invoice']) {
                return "<li>{$label} <span class=\"text-xs font-medium text-amber-600 dark:text-amber-400\">— sudah ada dokumen faktur</span></li>";
            }

            return "<li>{$label}</li>";
        })->implode('');

        $more = $items->count() > $maxListed
            ? '<li class="text-xs text-gray-500">...dan ' . ($items->count() - $maxListed) . ' barang lainnya</li>'
            : '';

        $warning = $withInvoice > 0
            ? "<p class=\"mt-2 text-xs text-amber-700 dark:text-amber-300\">{$withInvoice} barang sudah memiliki dokumen faktur. Pilih mode penanganan di bawah.</p>"
            : '';

        $supplyNote = $nonAssetCount > 0
            ? "<p class=\"mt-1 text-xs text-gray-600 dark:text-gray-400\">{$nonAssetCount} baris stok BHP terpilih akan dilewati.</p>"
            : '';

        return new HtmlString(
            '<div class="rounded-lg border border-gray-200 bg-gray-50 p-3 text-sm dark:border-gray-700 dark:bg-gray-900/50">'
            . '<p class="font-medium text-gray-800 dark:text-gray-200">' . $items->count() . ' barang aset/inventaris terpilih:</p>'
            . '<ul class="mt-1 list-disc list-inside space-y-0.5 text-xs text-gray-700 dark:text-gray-300 max-h-40 overflow-y-auto">' . $listed . $more . '</ul>'
            . $warning
            . $supplyNote
            . '</div>'
        );
    }
}
