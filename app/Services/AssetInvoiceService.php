<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\InventoryBalance;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\UnifiedItem;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Mengelola unggah / pembaruan dokumen faktur (`asset_documents` dengan `type = 'invoice'`)
 * dan tanggal pembelian (`purchases.purchase_date`) secara konsisten antara form
 * individual (AssetResource) dan bulk action.
 */
class AssetInvoiceService
{
    /** Batas maksimal dokumen faktur per unggahan bulk. */
    public const MAX_INVOICE_DOCUMENTS = 5;

    /** Barang yang sudah memiliki dokumen faktur tidak diubah (default). */
    public const MODE_SKIP = 'skip';

    /** Ganti dokumen faktur lama pada barang yang sudah memiliki dokumen faktur. */
    public const MODE_REPLACE = 'replace';

    public const MODES = [self::MODE_SKIP, self::MODE_REPLACE];

    public static function userCanManage(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->hasRole('superadmin')
            || $user->hasRole('Superadmin')
            || $user->hasPermissionTo('assets.update')
            || $user->hasPermissionTo('financial.update')
            || $user->hasPermissionTo('assets.bulk_add_invoice');
    }

    /**
     * Petakan record tabel (Asset atau UnifiedItem bertipe asset) ke ID Asset.
     *
     * @return array<int, int>
     */
    public static function assetIdsFromRecords(iterable $records): array
    {
        $ids = [];

        foreach ($records as $record) {
            match (true) {
                $record instanceof Asset => $ids[] = (int) $record->getKey(),
                $record instanceof UnifiedItem && $record->row_type === 'asset' => $ids[] = (int) $record->raw_id,
                default => null,
            };
        }

        return array_values(array_unique($ids));
    }

    /**
     * Hitung record non-asset (mis. stok BHP / InventoryBalance) yang ikut terpilih.
     */
    public static function countNonAssetRecords(iterable $records): int
    {
        $count = 0;

        foreach ($records as $record) {
            if ($record instanceof InventoryBalance || ($record instanceof UnifiedItem && $record->row_type !== 'asset')) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Cek apakah barang sudah memiliki dokumen faktur (`asset_documents` type = 'invoice').
     */
    public static function assetHasInvoice(Asset $asset): bool
    {
        if ($asset->relationLoaded('documents')) {
            return $asset->documents->where('type', 'invoice')->isNotEmpty();
        }

        return $asset->documents()->where('type', 'invoice')->exists();
    }

    /**
     * Sinkronkan dokumen faktur (`asset_documents` type = 'invoice') untuk satu Asset.
     * Dipakai bersama oleh form individual (Edit/Create) dan bulk action.
     */
    public static function syncInvoiceDocument(Asset $asset, ?string $documentPath, bool $deleteIfEmpty = false): void
    {
        $path = $documentPath !== null ? trim($documentPath) : null;
        $path = $path !== '' ? $path : null;

        $existingDoc = $asset->documents()->where('type', 'invoice')->first();

        if ($path !== null) {
            if ($existingDoc) {
                $existingDoc->update(['document_path' => $path]);
            } else {
                $asset->documents()->create([
                    'type' => 'invoice',
                    'document_path' => $path,
                ]);
            }
        } elseif ($deleteIfEmpty && $existingDoc) {
            $existingDoc->delete();
        }
    }

    /**
     * Ringkasan status dokumen faktur tiap barang terpilih untuk modal konfirmasi.
     *
     * @param  array<int, int>  $assetIds
     * @return Collection<int, array{id: int, label: string, has_invoice: bool}>
     */
    public function describe(array $assetIds): Collection
    {
        if (empty($assetIds)) {
            return collect();
        }

        return Asset::query()
            ->whereKey($assetIds)
            ->with(['documents' => fn ($q) => $q->where('type', 'invoice')])
            ->orderBy('name')
            ->get()
            ->map(function (Asset $asset) {
                $parts = array_filter([
                    $asset->name,
                    $asset->brand,
                    $asset->inventory_number ?: $asset->barcode,
                ]);

                return [
                    'id' => (int) $asset->id,
                    'label' => implode(' — ', $parts),
                    'has_invoice' => static::assetHasInvoice($asset),
                ];
            })
            ->values();
    }

    /**
     * Sinkronkan daftar dokumen faktur (`asset_documents` type = 'invoice') untuk satu Asset.
     *
     * @param  array<int, string>  $documentPaths
     */
    public static function syncInvoiceDocuments(Asset $asset, array $documentPaths): void
    {
        $asset->documents()->where('type', 'invoice')->delete();

        foreach ($documentPaths as $path) {
            $asset->documents()->create([
                'type' => 'invoice',
                'document_path' => $path,
            ]);
        }
    }

    /**
     * Terapkan dokumen faktur (`asset_documents` type = 'invoice') dan opsional
     * tanggal pembelian (`purchases.purchase_date`) ke seluruh Asset terpilih dalam satu transaksi.
     *
     * @param  array<int, int>  $assetIds
     * @param  string|array<int, string>|null  $invoiceDocument
     * @return array{updated: int, skipped: int}
     *
     * @throws AuthorizationException
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function applyBulk(
        array $assetIds,
        string|array|null $invoiceDocument,
        string $existingMode = self::MODE_SKIP,
        ?User $actor = null,
        ?string $purchaseDate = null,
    ): array {
        $actor ??= Auth::user();

        if (! static::userCanManage($actor)) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk menambah atau mengubah faktur barang.');
        }

        $assetIds = array_values(array_unique(array_map('intval', $assetIds)));
        if (empty($assetIds)) {
            throw new InvalidArgumentException('Tidak ada barang aset/inventaris yang dipilih.');
        }

        if (! in_array($existingMode, self::MODES, true)) {
            throw new InvalidArgumentException('Mode penanganan faktur yang sudah ada tidak valid.');
        }

        $rawDocuments = is_array($invoiceDocument) ? $invoiceDocument : [$invoiceDocument];
        $documentPaths = array_values(array_unique(array_filter(array_map(
            fn ($path) => is_string($path) ? trim($path) : '',
            $rawDocuments
        ), fn (string $path) => $path !== '')));

        if (empty($documentPaths)) {
            throw new InvalidArgumentException('Dokumen invoice / nota wajib diunggah.');
        }

        if (count($documentPaths) > self::MAX_INVOICE_DOCUMENTS) {
            throw new InvalidArgumentException('Maksimal ' . self::MAX_INVOICE_DOCUMENTS . ' dokumen invoice / nota yang dapat diunggah.');
        }

        $normalizedDate = null;
        if (filled($purchaseDate)) {
            try {
                $normalizedDate = Carbon::parse((string) $purchaseDate)->format('Y-m-d');
            } catch (\Throwable) {
                throw new InvalidArgumentException('Format tanggal pembelian tidak valid.');
            }
        }

        return DB::transaction(function () use ($assetIds, $documentPaths, $normalizedDate, $existingMode, $actor): array {
            $assets = Asset::query()
                ->whereKey($assetIds)
                ->with([
                    'classification',
                    'purchaseItem.purchase',
                    'purchase',
                    'documents' => fn ($q) => $q->where('type', 'invoice'),
                ])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($assets->count() !== count($assetIds)) {
                throw new RuntimeException('Sebagian barang yang dipilih tidak ditemukan atau sudah dihapus.');
            }

            foreach ($assets as $asset) {
                if ($asset->status === ItemReclassificationService::REMOVED_STATUS) {
                    throw new RuntimeException("Barang \"{$asset->name}\" sudah direklasifikasi/dihapus dan tidak dapat diberi faktur.");
                }
            }

            $toUpdate = collect();
            $skipped = 0;

            foreach ($assets as $asset) {
                if (static::assetHasInvoice($asset) && $existingMode === self::MODE_SKIP) {
                    $skipped++;
                    continue;
                }

                $toUpdate->push($asset);
            }

            if ($toUpdate->isEmpty()) {
                return ['updated' => 0, 'skipped' => $skipped];
            }

            if ($normalizedDate !== null) {
                $this->applyPurchaseDate($toUpdate, $normalizedDate);
            }

            foreach ($toUpdate as $asset) {
                $oldPaths = $asset->documents->where('type', 'invoice')->pluck('document_path')->values()->all();

                static::syncInvoiceDocuments($asset, $documentPaths);

                $newLog = ['invoice_documents' => $documentPaths];
                if ($normalizedDate !== null) {
                    $newLog['purchase_date'] = $normalizedDate;
                }

                AuditLogger::log(
                    'updated',
                    $asset,
                    ['invoice_documents' => $oldPaths],
                    $newLog,
                    'Tambah faktur massal',
                    userId: $actor?->id,
                );
            }

            return [
                'updated' => $toUpdate->count(),
                'skipped' => $skipped,
            ];
        });
    }

    private function applyPurchaseDate(Collection $toUpdate, string $purchaseDate): void
    {
        $updatingIds = $toUpdate->pluck('id')->all();
        $withPurchaseItem = $toUpdate->filter(fn (Asset $a) => $a->purchase_item_id !== null && $a->purchaseItem?->purchase !== null);
        $withoutPurchaseItem = $toUpdate->filter(fn (Asset $a) => $a->purchase_item_id === null || $a->purchaseItem?->purchase === null);

        $handledPurchaseIds = [];

        foreach ($withPurchaseItem->groupBy(fn (Asset $a) => $a->purchaseItem->purchase_id) as $purchaseId => $groupAssets) {
            $purchase = $groupAssets->first()->purchaseItem->purchase;

            $unselectedCount = Asset::query()
                ->whereHas('purchaseItem', fn ($q) => $q->where('purchase_id', $purchaseId))
                ->whereNotIn('id', $updatingIds)
                ->count();

            if ($unselectedCount === 0 && ! isset($handledPurchaseIds[$purchaseId])) {
                $purchase->update(['purchase_date' => $purchaseDate]);
                $handledPurchaseIds[$purchaseId] = true;
            } else {
                foreach ($groupAssets->groupBy('purchase_item_id') as $itemAssets) {
                    /** @var PurchaseItem $oldItem */
                    $oldItem = $itemAssets->first()->purchaseItem;
                    $moveQty = $itemAssets->count();
                    $unitPrice = $oldItem->unit_price !== null ? (float) $oldItem->unit_price : null;
                    $movedTotal = $unitPrice !== null ? $unitPrice * $moveQty : null;

                    $newPurchase = Purchase::create([
                        'invoice_number' => $purchase->invoice_number,
                        'tax_invoice_number' => $purchase->tax_invoice_number,
                        'purchase_date' => $purchaseDate,
                        'ownership' => $purchase->ownership,
                        'total_amount' => $movedTotal,
                    ]);

                    $newItem = PurchaseItem::create([
                        'purchase_id' => $newPurchase->id,
                        'category_id' => $oldItem->category_id,
                        'classification_id' => $oldItem->classification_id,
                        'name' => $oldItem->name,
                        'quantity' => $moveQty,
                        'unit' => $oldItem->unit,
                        'unit_price' => $oldItem->unit_price,
                        'total_price' => $movedTotal,
                        'is_capitalized' => $oldItem->is_capitalized,
                    ]);

                    $remainingQty = max(1, (int) $oldItem->quantity - $moveQty);
                    $remainingTotal = $unitPrice !== null ? $unitPrice * $remainingQty : null;
                    $oldItem->update([
                        'quantity' => $remainingQty,
                        'total_price' => $remainingTotal,
                    ]);

                    foreach ($itemAssets as $asset) {
                        $asset->update(['purchase_item_id' => $newItem->id]);
                    }
                }

                $purchase->update([
                    'total_amount' => $purchase->purchaseItems()->originalAcquisitions()->sum('total_price'),
                ]);
            }
        }

        foreach ($withoutPurchaseItem as $asset) {
            $legacyPurchase = $asset->purchase;
            $unitPrice = $legacyPurchase?->unit_price !== null ? (float) $legacyPurchase->unit_price : 0.0;
            $totalPrice = $legacyPurchase?->total_price !== null ? (float) $legacyPurchase->total_price : $unitPrice;

            $purchase = Purchase::create([
                'purchase_date' => $purchaseDate,
                'ownership' => $asset->ownership ?? 'company',
                'total_amount' => $totalPrice,
            ]);

            $purchaseItem = PurchaseItem::create([
                'purchase_id' => $purchase->id,
                'category_id' => $asset->category_id,
                'classification_id' => $asset->classification_id,
                'name' => $asset->name,
                'quantity' => 1,
                'unit' => $asset->unit,
                'unit_price' => $unitPrice,
                'total_price' => $totalPrice,
                'is_capitalized' => PurchaseItem::isCapitalizable($unitPrice, $asset->classification),
            ]);

            $asset->update(['purchase_item_id' => $purchaseItem->id]);

            if ($legacyPurchase) {
                $legacyPurchase->update(['purchase_date' => $purchaseDate]);
            }
        }
    }
}
