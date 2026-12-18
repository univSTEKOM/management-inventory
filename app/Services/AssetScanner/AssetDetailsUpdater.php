<?php

namespace App\Services\AssetScanner;

use App\Models\Asset;
use Illuminate\Support\Facades\DB;

class AssetDetailsUpdater
{
    public function update(Asset $asset, array $state): void
    {
        DB::transaction(function () use ($asset, $state): void {
            $asset->update([
                'name' => $state['name'],
                'brand' => $state['brand'],
                'category_id' => $state['category_id'],
                'status' => $state['status'],
                'kondisi' => $state['kondisi'],
                'pic_id' => $state['pic_id'],
                'keterangan' => $state['keterangan'] ?? null,
            ]);

            $this->syncPhotos($asset, array_values($state['asset_photos'] ?? []));
        });
    }

    private function syncPhotos(Asset $asset, array $paths): void
    {
        $existingPaths = $asset->photos->pluck('file_path')->all();

        foreach (array_diff($existingPaths, $paths) as $path) {
            // Delete through the model so audit and shared-file observers still run.
            $asset->photos()->where('file_path', $path)->first()?->delete();
        }

        foreach (array_diff($paths, $existingPaths) as $path) {
            $asset->photos()->create([
                'file_path' => $path,
                'file_size' => null,
                'mime_type' => null,
            ]);
        }

        foreach ($paths as $index => $path) {
            $asset->photos()->where('file_path', $path)->update(['sort_order' => $index]);
        }
    }
}
