<?php

namespace App\Filament\Inventory\Resources\AntrianBarangMasukResource\Pages;

use App\Filament\Inventory\Resources\AntrianBarangMasukResource;
use App\Filament\Support\Concerns\FillsPurchaseData;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewAntrianBarangMasuk extends ViewRecord
{
    use FillsPurchaseData;

    protected static string $resource = AntrianBarangMasukResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('back')
                ->label('Kembali')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(fn () => static::getResource()::getUrl('index')),

            Actions\EditAction::make()
                ->label('Lengkapi Data')
                ->icon('heroicon-o-pencil-square'),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return $this->fillPurchaseData($data);
    }
}
