<?php

namespace App\Services\AssetScanner;

use App\Models\Asset;
use App\Services\InventoryNumberGenerator;

class AssetLookup
{
    public function find(string $barcode): ?Asset
    {
        $normalized = InventoryNumberGenerator::normalizeManualInput($barcode);

        return Asset::with(['category', 'campus', 'location', 'pic', 'photos'])
            ->withTrashed()
            ->where(fn ($query) => $query
                ->where('barcode', $barcode)
                ->orWhere('inventory_number', $barcode)
                ->when($normalized, fn ($query) => $query->orWhere('inventory_number', $normalized)))
            ->first();
    }
}
