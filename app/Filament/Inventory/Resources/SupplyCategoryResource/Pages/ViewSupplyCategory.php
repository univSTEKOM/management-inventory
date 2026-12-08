<?php

namespace App\Filament\Inventory\Resources\SupplyCategoryResource\Pages;

use App\Filament\Inventory\Resources\AssetResource;
use App\Filament\Inventory\Resources\SupplyCategoryResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Auth;

class ViewSupplyCategory extends ViewRecord
{
    protected static string $resource = SupplyCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('editFull')
                ->label('Edit Barang')
                ->icon('heroicon-o-pencil-square')
                ->url(fn () => SupplyCategoryResource::getUrl('edit', ['record' => $this->record]))
                ->visible(fn () => Auth::user()->can('update', $this->record)),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return AssetResource::fillPurchaseFormData($this->record, $data);
    }
}
