<?php

namespace App\Services;

use App\Filament\Inventory\Resources\UnifiedItemResource;
use App\Models\Campus;
use Illuminate\Support\Facades\Auth;

class DashboardInventorySummary
{
    public function get(): array
    {
        abort_unless(Auth::user()?->hasPermissionTo('dashboard.view') && UnifiedItemResource::canAccess(), 403);

        // Reuse the catalogue scope: individual items count as one; bulk BHP uses stock quantity.
        // One grouped query supplies all cards and charts, including unassigned items.
        $rows = UnifiedItemResource::getEloquentQuery()
            ->selectRaw('campus_id, campus_name, classification_slug, SUM(quantity) as total')
            ->groupBy('campus_id', 'campus_name', 'classification_slug')
            ->toBase()->get();

        $counts = ['inventaris' => 0, 'aset' => 0, 'barang-habis-pakai' => 0];
        foreach ($rows as $row) {
            $key = $row->classification_slug ?: 'other';
            $counts[$key] = ($counts[$key] ?? 0) + (int) $row->total;
        }

        $locations = Campus::query()->orderBy('name')->get(['id', 'name']);
        $bars = $rows->groupBy(fn ($row) => $row->campus_id ?? 'unassigned')
            ->map(fn ($group) => [
                'name' => $group->first()->campus_name ?: 'Tanpa lokasi',
                'total' => (int) $group->sum('total'),
            ])->sortByDesc('total')->values();

        return ['counts' => $counts, 'total' => array_sum($counts), 'locations' => $locations, 'bars' => $bars];
    }
}
