<?php

namespace App\Filament\Support\Presenters;

use App\Filament\Inventory\Resources\UnifiedItemResource;
use Illuminate\Support\Str;

class InventoryOverviewPresenter
{
    private const CATEGORIES = [
        'inventaris' => [
            'label' => 'Inventaris',
            'statLabel' => 'Total Inventaris',
            'color' => '#2B427C',
            'tone' => 'blue',
            'icon' => 'heroicon-o-clipboard-document-list',
        ],
        'aset' => [
            'label' => 'Aset',
            'statLabel' => 'Total Aset',
            'color' => '#F5C34F',
            'tone' => 'navy',
            'icon' => 'heroicon-o-building-office-2',
        ],
        'barang-habis-pakai' => [
            'label' => 'Habis pakai',
            'statLabel' => 'Total Barang Habis Pakai',
            'color' => '#5487DC',
            'tone' => 'green',
            'icon' => 'heroicon-o-archive-box',
        ],
    ];

    public function present(array $summary): array
    {
        $maximum = (int) ($summary['bars']->max('total') ?: 0);

        return [
            'total' => $summary['total'],
            'stats' => $this->statistics($summary['counts'], $summary['total']),
            'segments' => $this->composition($summary['counts'], $summary['total']),
            'locations' => $summary['locations']->map(fn ($location) => [
                'name' => $location->name,
                'url' => UnifiedItemResource::getUrl('index', ['filters' => [
                    'campus_location' => ['campus_id' => $location->id, 'location_id' => null],
                ]]),
            ]),
            'maximum' => $maximum,
            'bars' => $summary['bars']->map(fn (array $bar) => [
                ...$bar,
                'label' => Str::limit($bar['name'], 26),
                'height' => $maximum > 0 ? $bar['total'] / $maximum * 100 : 0,
                'isLargest' => $bar['total'] === $maximum,
            ]),
        ];
    }

    private function statistics(array $counts, int $total): array
    {
        $stats = [[
            'label' => 'Semua Barang', 'value' => $total, 'tone' => 'gold',
            'icon' => 'heroicon-o-cube', 'url' => UnifiedItemResource::getUrl('index'),
        ]];

        foreach (['aset', 'inventaris', 'barang-habis-pakai'] as $slug) {
            $category = self::CATEGORIES[$slug];
            $stats[] = [
                'label' => $category['statLabel'], 'value' => $counts[$slug],
                'tone' => $category['tone'], 'icon' => $category['icon'],
                'url' => UnifiedItemResource::getUrl('index', ['filters' => ['classification_slug' => ['value' => $slug]]]),
            ];
        }

        return $stats;
    }

    private function composition(array $counts, int $total): array
    {
        $segments = [];
        foreach (self::CATEGORIES as $slug => $category) {
            $segments[] = ['label' => $category['label'], 'value' => $counts[$slug], 'color' => $category['color']];
        }

        $other = $total - array_sum(array_column($segments, 'value'));
        if ($other !== 0) {
            $segments[] = ['label' => 'Klasifikasi lainnya', 'value' => $other, 'color' => '#94A3B8'];
        }

        $offset = 0;
        foreach ($segments as $index => $segment) {
            $percentage = $total > 0 ? $segment['value'] / $total * 100 : 0;
            $segments[$index] = [
                ...$segment,
                'percentage' => $percentage,
                'dashLength' => max(0, $percentage - min(0.8, $percentage / 3)),
                'offset' => -$offset,
            ];
            $offset += $percentage;
        }

        return $segments;
    }
}
