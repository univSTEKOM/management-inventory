<?php

namespace App\Filament\Support\Pages;

use App\Filament\Inventory\Widgets\BarangPerGedungChart;
use App\Filament\Support\Widgets\InventoryOverview;
use App\Filament\Widgets\WelcomeOverview;
use Filament\Pages\Dashboard;
use Illuminate\Contracts\Support\Htmlable;

class InventoryDashboard extends Dashboard
{
    protected static ?string $slug = 'dashboard';

    protected static ?string $navigationLabel = 'Dasbor';

    public function getTitle(): string|Htmlable
    {
        return 'Dasbor';
    }

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getWidgets(): array
    {
        // Keep operational statistics, quick links, status chart and recent movements.
        // Only the old welcome and building chart are replaced by the new overview.
        $widgets = array_filter(parent::getWidgets(), fn ($widget) => ! in_array($widget, [
            InventoryOverview::class,
            WelcomeOverview::class,
            \App\Filament\Inventory\Widgets\WelcomeOverview::class,
            BarangPerGedungChart::class,
        ], true));

        return [InventoryOverview::class, ...$widgets];
    }
}
