<?php

namespace App\Filament\Inventory\Forms;

use App\Filament\Inventory\Pages\AssetScanner;
use App\Models\Asset;
use App\Models\Category;
use App\Models\Employee;
use App\Services\ItemPhotoService;
use Filament\Forms\Components;

class AssetScannerForm
{
    public const CONDITIONS = [
        'good' => 'Baik',
        'minor_damage' => 'Rusak Ringan',
        'major_damage' => 'Rusak Berat',
        'unchecked' => 'Belum Dicek',
    ];

    public static function components(AssetScanner $page): array
    {
        return [
            Components\TextInput::make('name')
                ->label('Nama Barang')
                ->required()
                ->maxLength(255),

            Components\TextInput::make('brand')
                ->label('Merk/Tipe')
                ->maxLength(255),

            Components\Select::make('category_id')
                ->label('Kategori')
                ->options(fn () => Category::whereHas(
                    'classifications',
                    fn ($q) => $q->whereKey($page->scannedAsset?->classification_id)
                )->pluck('name', 'id'))
                ->searchable()
                ->required()
                ->disabled(fn () => $page->scannedAsset?->status === 'baru_dilaporkan'),

            Components\Select::make('status')
                ->label('Status')
                ->options([
                    'stock' => 'Tersedia',
                    'active' => 'Aktif / Digunakan',
                    'borrowed' => 'Dipinjam',
                    'maintenance' => 'Dalam Perbaikan',
                    'lost' => 'Hilang',
                    'sold' => 'Terjual',
                    'disposed' => 'Dihapuskan / Musnah',
                    'baru_dilaporkan' => 'Baru',
                    'menunggu_pengecekan' => 'Menunggu Pengecekan',
                ])
                ->required()
                ->native(false)
                ->disabled(fn () => $page->scannedAsset?->status === 'baru_dilaporkan'),

            Components\Select::make('kondisi')
                ->label('Kondisi')
                ->options(self::CONDITIONS)
                ->required()
                ->native(false)
                ->disabled(fn () => $page->scannedAsset?->status === 'baru_dilaporkan'),

            Components\Select::make('pic_id')
                ->label('Penanggung Jawab (PIC)')
                ->options(fn () => Employee::pluck('name', 'id'))
                ->searchable()
                ->preload()
                ->createOptionForm([
                    Components\TextInput::make('name')->label('Nama Lengkap')->required(),
                    Components\TextInput::make('employee_number')->label('Nomor Induk / NIP')->nullable(),
                    Components\TextInput::make('department')->label('Departemen')->nullable(),
                ])
                ->createOptionUsing(fn (array $data) => Employee::create($data)->getKey()),

            Components\Textarea::make('keterangan')
                ->label('Keterangan')
                ->rows(3)
                ->nullable(),

            Components\FileUpload::make('asset_photos')
                ->extraAlpineAttributes([
                    'x-effect' => 'if (pond) { $nextTick(() => configurePhotoRemoval(pond)) }',
                ])
                ->disk(ItemPhotoService::DISK)
                ->label('Upload Foto (Maks 3)')
                ->multiple()
                ->maxFiles(ItemPhotoService::MAX_ASSET_PHOTOS)
                ->image()
                ->imageEditor()
                ->imageResizeMode('contain')
                ->imageResizeTargetWidth('2000')
                ->imageResizeTargetHeight('2000')
                ->maxSize(5120) // 5MB limit
                ->directory(ItemPhotoService::DIRECTORY)
                ->acceptedFileTypes(ItemPhotoService::ACCEPTED_MIME_TYPES)
                ->helperText('Dukungan format: JPG, PNG, WebP (Maks 5MB per file). Ambil foto dari kamera atau pilih dari galeri.')
                ->panelLayout('grid')
                ->appendFiles()
                // Tanpa atribut 'capture', browser mobile akan menampilkan
                // menu pilihan: "Ambil Foto" (kamera) ATAU "Pilih dari Galeri"
                ->extraInputAttributes(['accept' => 'image/*']),
        ];
    }

    public static function dataFor(Asset $asset): array
    {
        return [
            'name' => $asset->name,
            'brand' => $asset->brand,
            'category_id' => $asset->category_id,
            'status' => $asset->status,
            'kondisi' => $asset->kondisi,
            'pic_id' => $asset->pic_id,
            'keterangan' => $asset->keterangan,
            'asset_photos' => $asset->photos->sortBy('sort_order')->pluck('file_path')->all(),
        ];
    }
}
