<?php

namespace App\Filament\Support\Widgets;

use App\Filament\Inventory\Pages\AssetScanner;
use App\Filament\Inventory\Resources\UnifiedItemResource;
use App\Filament\Support\Presenters\InventoryOverviewPresenter;
use App\Services\DashboardInventorySummary;
use Filament\Widgets\Widget;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

class InventoryOverview extends Widget
{
    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.inventory-overview';

    public static function canView(): bool
    {
        return Auth::user()?->hasPermissionTo('dashboard.view') ?? false;
    }

    public function placeholder(): View
    {
        return view('filament.widgets.inventory-overview-skeleton');
    }

    public function retry(): void
    {
        // Livewire re-renders with a fresh query, without persisting inventory data in client state.
    }

    protected function getViewData(): array
    {
        abort_unless(static::canView(), 403);
        $canBrowse = UnifiedItemResource::canAccess();
        $overview = null;
        $error = false;

        if ($canBrowse) {
            try {
                $summary = app(DashboardInventorySummary::class)->get();
                $overview = app(InventoryOverviewPresenter::class)->present($summary);
            } catch (\Throwable $exception) {
                report($exception);
                $error = true;
            }
        }

        return [
            'user' => Auth::user(),
            'overview' => $overview,
            'error' => $error,
            'canBrowse' => $canBrowse,
            'canSeeTotals' => $canBrowse && Auth::user()->hasPermissionTo('dashboard.widget.total_assets'),
            'scannerUrl' => AssetScanner::canAccess() ? AssetScanner::getUrl() : null,
            'teamPhoto' => is_file(public_path('images/dashboard-team.png')) ? asset('images/dashboard-team.png') : null,
        ];
    }
}
