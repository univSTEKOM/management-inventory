<?php

namespace App\Services;

use App\Models\UnifiedItem;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

class RoomInventorySummary
{
    private const NAME = "COALESCE(NULLIF(TRIM(item_name), ''), 'Tanpa Nama')";

    private const BRAND = "COALESCE(NULLIF(TRIM(brand), ''), '')";

    private const CONDITION = "CASE WHEN kondisi IS NULL OR kondisi REGEXP '^[[:space:]]*$' THEN '' ELSE TRIM(kondisi) END";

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
            ->selectRaw(self::NAME.' as item_name, '.self::BRAND.' as brand')
            ->selectRaw('DENSE_RANK() OVER (ORDER BY '.self::NAME.') as name_group')
            ->selectRaw("COUNT(DISTINCT category_id) as category_count,
                COUNT(DISTINCT COALESCE(NULLIF(TRIM(unit_name), ''), 'Tidak Diisi')) as unit_count,
                MIN(COALESCE(NULLIF(TRIM(unit_name), ''), 'Tidak Diisi')) as unit_name")
            ->groupByRaw(self::NAME.', '.self::BRAND)
            ->orderBy('item_name')->orderBy('brand');

        return LazyCollection::make(function () use ($groups, $campusId, $roomId) {
            foreach ($groups->lazy(100)->chunk(100) as $batch) {
                $rows = [];
                $cases = [];
                $bindings = [];
                foreach ($batch->values() as $index => $group) {
                    $cases[] = 'WHEN '.self::NAME.' = ? AND '.self::BRAND.' = ? THEN '.$index;
                    array_push($bindings, $group->item_name, $group->brand);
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
                foreach ($notes->lazy(500) as $note) {
                    $text = &$rows[$note->export_group]['notes'];
                    $combined = $text.($text === '' ? '' : "\n").$note->notes;
                    if (mb_strlen($combined) > 12000) {
                        $rows[$note->export_group]['notes_truncated'] = true;
                    }
                    if (mb_strlen($text) < 12000) {
                        $text = mb_substr($combined, 0, 12000);
                    }
                    unset($text);
                }

                foreach ($rows as $row) {
                    $warnings = ['Satuan: '.$row['unit']];
                    if ($row['unit_count'] > 1) {
                        $warnings = ['Beragam satuan ('.$row['unit_count'].'); jumlah mencakup satuan berbeda.'];
                    }
                    if ($row['category_count'] > 1) {
                        $warnings[] = 'Beragam kategori ('.$row['category_count'].').';
                    }
                    $warnings[] = ($row['notes_truncated'] ? 'Pratinjau catatan dipotong. ' : '').'Catatan lengkap: sheet Catatan Sumber.';
                    $row['notes'] = implode("\n", array_filter([$row['notes'], ...$warnings], fn ($part) => $part !== ''));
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
            ->orderBy('item_name')->orderBy('brand')->orderBy('note_identity')->lazy(500);
    }
}
