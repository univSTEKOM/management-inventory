<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\UnifiedItem;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

class RoomInventorySummary
{
    private const NAME = "COALESCE(NULLIF(TRIM(item_name), ''), 'Tanpa Nama')";

    private const BRAND = "COALESCE(NULLIF(TRIM(brand), ''), '')";

    private const CONDITION = "CASE WHEN kondisi IS NULL OR kondisi REGEXP '^[[:space:]]*$' THEN '' ELSE TRIM(kondisi) END";

    private const UNIT = "COALESCE(NULLIF(TRIM(unit_name), ''), '')";

    /** No history or purchase join can multiply quantities. No model/cache hydration. */
    private function source(int $campusId, int $roomId): Builder
    {
        $assets = UnifiedItem::eligibleAssetsQuery()
            ->where('assets.campus_id', $campusId)->where('assets.location_id', $roomId)
            ->selectRaw('assets.name as item_name, assets.brand, assets.kondisi, assets.notes, assets.unit as unit_name, assets.category_id, 1 as quantity');

        $supplies = DB::table('inventory_balances')
            ->where('campus_id', $campusId)->where('location_id', $roomId)
            ->selectRaw('name as item_name, brand, kondisi, notes,
                COALESCE(unit, (SELECT unit FROM purchase_items
                    WHERE purchase_items.inventory_balance_id = inventory_balances.id
                    AND purchase_items.unit IS NOT NULL AND purchase_items.deleted_at IS NULL
                    ORDER BY purchase_items.id DESC LIMIT 1)) as unit_name,
                category_id, quantity');

        return DB::query()->fromSub($assets->unionAll($supplies), 'room_inventory');
    }

    public function observedConditions(int $campusId, int $roomId): iterable
    {
        return $this->source($campusId, $roomId)
            ->selectRaw(self::CONDITION.' as condition_key, HEX('.self::CONDITION.') as condition_identity')->distinct()
            ->orderBy('condition_key')->orderBy('condition_identity')->lazy(500)->pluck('condition_key');
    }

    /**
     * Aggregate groups before pagination. Each batch uses two additional queries,
     * rather than one query per asset or per group. SQL comparisons also preserve
     * the database's existing name/brand collation semantics.
     */
    public function rows(int $campusId, int $roomId): LazyCollection
    {
        $groups = $this->source($campusId, $roomId)
            ->selectRaw(self::NAME.' as item_name, '.self::BRAND.' as brand, '.self::UNIT.' as unit_key, category_id')
            ->selectRaw('DENSE_RANK() OVER (ORDER BY '.self::NAME.', category_id, '.self::UNIT.') as name_group')
            ->selectRaw("COUNT(DISTINCT category_id) as category_count,
                COUNT(DISTINCT COALESCE(NULLIF(TRIM(unit_name), ''), 'Tidak Diisi')) as unit_count,
                MIN(COALESCE(NULLIF(TRIM(unit_name), ''), 'Tidak Diisi')) as unit_name")
            ->groupByRaw(self::NAME.', category_id, '.self::UNIT.', '.self::BRAND)
            ->orderBy('item_name')->orderBy('category_id')->orderBy('unit_key')->orderBy('brand');

        return LazyCollection::make(function () use ($groups, $campusId, $roomId) {
            foreach ($groups->lazy(100)->chunk(100) as $batch) {
                $rows = [];
                $cases = [];
                $bindings = [];
                foreach ($batch->values() as $index => $group) {
                    $cases[] = 'WHEN '.self::NAME.' = ? AND category_id <=> ? AND '.self::UNIT.' = ? AND '.self::BRAND.' = ? THEN '.$index;
                    array_push($bindings, $group->item_name, $group->category_id, $group->unit_key, $group->brand);
                    $rows[$index] = [
                        'name' => $group->item_name, 'brand' => $group->brand,
                        'name_group' => (int) $group->name_group,
                        'conditions' => [], 'total' => 0, 'notes' => '', 'notes_truncated' => false,
                        'unit' => $group->unit_name,
                        'unit_count' => (int) $group->unit_count,
                        'category_count' => (int) $group->category_count,
                    ];
                }
                $tagged = DB::query()->fromSub(
                    $this->source($campusId, $roomId)
                        ->select('*')->selectRaw('CASE '.implode(' ', $cases).' END as export_group', $bindings),
                    'tagged_inventory',
                )->whereNotNull('export_group');

                $quantities = (clone $tagged)
                    ->selectRaw('export_group, '.self::CONDITION.' as condition_key, SUM(quantity) as quantity')
                    ->groupByRaw('export_group, '.self::CONDITION.', HEX('.self::CONDITION.')')
                    ->orderBy('export_group')->orderBy('condition_key')->orderByRaw('HEX('.self::CONDITION.')');
                foreach ($quantities->lazy(500) as $quantity) {
                    $rows[$quantity->export_group]['conditions'][$quantity->condition_key] = (int) $quantity->quantity;
                    $rows[$quantity->export_group]['total'] += (int) $quantity->quantity;
                }

                // A fixed-length identity also distinguishes long notes on CI collations.
                $notes = (clone $tagged)->selectRaw('export_group, notes, SHA2(notes, 256) as note_identity')
                    ->whereNotNull('notes')->whereRaw("notes REGEXP '[^[:space:]]'")
                    ->distinct()->orderBy('export_group')->orderBy('note_identity');
                $seenNotes = [];
                foreach ($notes->lazy(500) as $note) {
                    $cleaned = trim((string) $note->notes) === '0' ? '0' : Asset::cleanNotes($note->notes);
                    if ($cleaned === null || isset($seenNotes[$note->export_group][$cleaned])) {
                        continue;
                    }
                    $seenNotes[$note->export_group][$cleaned] = true;
                    $text = &$rows[$note->export_group]['notes'];
                    $combined = $text.($text === '' ? '' : "\n").$cleaned;
                    if (mb_strlen($combined) > 12000) {
                        $rows[$note->export_group]['notes_truncated'] = true;
                    }
                    if (mb_strlen($text) < 12000) {
                        $text = mb_substr($combined, 0, 12000);
                    }
                    unset($text);
                }

                foreach ($rows as $row) {
                    yield $row;
                }
            }
        });
    }

    /** Full distinct notes are streamed separately, never joined into quantities. */
    public function notes(int $campusId, int $roomId): LazyCollection
    {
        return $this->source($campusId, $roomId)
            ->selectRaw(self::NAME.' as item_name, '.self::BRAND.' as brand, notes, SHA2(notes, 256) as note_identity')
            ->whereNotNull('notes')->whereRaw("notes REGEXP '[^[:space:]]'")->distinct()
            ->orderBy('item_name')->orderBy('brand')->orderBy('note_identity')->lazy(500)
            ->map(function ($row) {
                $row->notes = trim((string) $row->notes) === '0' ? '0' : Asset::cleanNotes($row->notes);

                return $row;
            })
            ->filter(fn ($row) => $row->notes !== null)
            ->values();
    }
}
