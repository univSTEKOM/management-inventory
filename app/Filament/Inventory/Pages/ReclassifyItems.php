<?php

namespace App\Filament\Inventory\Pages;

use App\Models\Asset;
use App\Models\Category;
use App\Models\InventoryBalance;
use App\Models\ItemReclassification;
use App\Models\Location;
use App\Services\ItemReclassificationService;
use App\Services\MutationValidationService;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;

class ReclassifyItems extends Page implements HasForms
{
    use InteractsWithForms;
    use WithPagination;

    public const LABELS = ['aset' => 'Aset', 'inventaris' => 'Inventaris', 'barang-habis-pakai' => 'BHP'];

    protected string $view = 'filament.pages.reclassify-items';

    protected static ?string $slug = 'reclassify-items';

    protected static ?string $title = 'Reklasifikasi Barang';

    public ?string $source = null;

    public ?string $destination = null;

    public string $search = '';

    public array $selected = [];

    public ?int $locationId = null;

    public ?string $reason = null;

    #[Locked]
    public array $preview = [];

    #[Locked]
    public array $leftovers = [];

    #[Locked]
    public string $token;

    #[Locked]
    public ?int $resultId = null;

    public static function canAccess(): bool
    {
        return ItemReclassificationService::userCan(Auth::user());
    }

    public function mount(): void
    {
        $this->token = (string) Str::uuid();
    }

    public function sourceForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('source')
                ->label('Klasifikasi Asal')
                ->placeholder('Pilih klasifikasi asal')
                ->prefixIcon('heroicon-m-arrow-up-tray')
                ->options(self::LABELS)
                ->native(false)
                ->required()
                ->live(),
        ]);
    }

    public function destinationForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('destination')
                ->label('Klasifikasi Tujuan')
                ->placeholder('Pilih klasifikasi tujuan')
                ->prefixIcon('heroicon-m-arrow-down-tray')
                ->options(self::LABELS)
                ->disableOptionWhen(fn (string $value): bool => $value === $this->source)
                ->native(false)
                ->required()
                ->live(),
        ]);
    }

    public function detailsForm(Schema $schema): Schema
    {
        return $schema
            ->columns(['md' => 2])
            ->components([
                Select::make('locationId')
                    ->label('Ruangan Tujuan Baru')
                    ->placeholder('Pertahankan ruangan asal masing-masing')
                    ->prefixIcon('heroicon-m-map-pin')
                    ->options(fn (): array => Location::with('campus')->orderBy('name')->get()
                        ->mapWithKeys(fn (Location $location) => [
                            $location->id => trim(($location->campus?->name ? $location->campus->name.' — ' : '').$location->name),
                        ])->all())
                    ->searchable()
                    ->native(false)
                    ->live()
                    ->helperText('Kosongkan untuk tetap di ruangan asal, atau pilih satu ruangan untuk konsolidasi stok.')
                    ->visible(fn (): bool => $this->involvesSupply()),
                TextInput::make('reason')
                    ->label('Alasan Reklasifikasi')
                    ->placeholder('Contoh: Koreksi pembukuan inventaris ke aset tetap')
                    ->prefixIcon('heroicon-m-document-text')
                    ->maxLength(5000)
                    ->helperText('Opsional. Dicatat di riwayat reklasifikasi.')
                    ->columnSpan(fn (): int|string => $this->involvesSupply() ? 1 : 'full'),
            ]);
    }

    private function involvesSupply(): bool
    {
        return in_array($this->source, ItemReclassificationService::slugs(), true)
            && in_array($this->destination, ItemReclassificationService::slugs(), true)
            && $this->source !== $this->destination
            && in_array(ItemReclassificationService::SLUG_SUPPLY, [$this->source, $this->destination], true);
    }

    public function updated(string $property): void
    {
        if ($property === 'source') {
            $this->selected = [];
        }

        if (in_array($property, ['source', 'destination', 'search'], true)) {
            $this->resetPage();
        }

        if ($property !== 'search') {
            $this->preview = $this->leftovers = [];
        }
    }

    public function selectAllVisible(array $ids): void
    {
        $stringIds = array_map('strval', $ids);
        $this->selected = array_values(array_unique(array_merge($this->selected, $stringIds)));
    }

    public function deselectAll(): void
    {
        $this->selected = [];
        $this->preview = $this->leftovers = [];
    }

    public function toggleGroup(array $ids): void
    {
        $stringIds = array_map('strval', $ids);
        $currentSelected = array_map('strval', $this->selected);
        $intersect = array_intersect($stringIds, $currentSelected);

        if (count($intersect) === count($stringIds)) {
            // Unselect all in this group
            $this->selected = array_values(array_diff($currentSelected, $stringIds));
        } else {
            // Select all in this group
            $this->selected = array_values(array_unique(array_merge($currentSelected, $stringIds)));
        }
    }

    public function showPreview(ItemReclassificationService $service): void
    {
        abort_unless(static::canAccess(), 403);
        $this->resetErrorBag();
        $this->validate([
            'source' => ['required', 'in:'.implode(',', ItemReclassificationService::slugs())],
            'destination' => ['required', 'different:source', 'in:'.implode(',', ItemReclassificationService::slugs())],
            'reason' => ['nullable', 'string', 'max:5000'],
        ]);

        $this->preview = $service->preview($this->source, $this->destination, $this->selection(), $this->options());
        $this->leftovers = $service->leftoverUnits($this->source, $this->selected);
    }

    public function confirm(ItemReclassificationService $service): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->preview === [] || $this->preview['errors'] !== []) {
            return;
        }

        $transaction = $service->execute(Auth::user(), $this->source, $this->destination, $this->selection(),
            $this->options(), $this->token, ItemReclassificationService::fingerprint($this->preview));

        $this->resultId = $transaction->id;
        $this->preview = $this->leftovers = $this->selected = [];
        $this->token = (string) Str::uuid();
    }

    /**
     * Daftar id aset atau id stok BHP. Stok BHP selalu direklasifikasi seluruh saldonya.
     */
    private function selection(): array
    {
        return $this->selected;
    }

    private function options(): array
    {
        return ['destination_location_id' => $this->locationId, 'reason' => $this->reason];
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $supply = $this->source === ItemReclassificationService::SLUG_SUPPLY;
        $rows = null;

        if (in_array($this->source, ItemReclassificationService::slugs(), true)
            && in_array($this->destination, ItemReclassificationService::slugs(), true)
            && $this->destination !== $this->source) {
            $rows = $supply ? $this->supplyGroups() : $this->assetGroups();
        }

        return [
            'labels' => self::LABELS,
            'supply' => $supply,
            'rows' => $rows,
            'hidden' => $rows ? $this->hiddenSummary($supply) : null,
            'history' => ItemReclassification::with(['user', 'sourceClassification', 'destinationClassification'])
                ->latest('id')->paginate(15, pageName: 'historyPage'),
            'result' => $this->resultId ? ItemReclassification::with('lines')->find($this->resultId) : null,
        ];
    }

    /**
     * Barang cocok pencarian yang tidak tampil di daftar, beserta alasannya, supaya tidak
     * hilang tanpa penjelasan: kategori belum terhubung ke klasifikasi tujuan, atau status
     * barang bukan Tersedia/Aktif (misal sedang dipinjam atau dalam perbaikan).
     *
     * @return array{unlinked:int,categories:list<string>,status:array<string,int>}
     */
    private function hiddenSummary(bool $supply): array
    {
        $term = '%'.trim($this->search).'%';
        $destination = $this->destination;

        if ($supply) {
            $base = InventoryBalance::query()->where('quantity', '>', 0)
                ->when(filled($this->search), fn ($query) => $query->where(fn ($query) => $query
                    ->where('name', 'like', $term)->orWhere('master_barcode', 'like', $term)));
        } else {
            $base = Asset::query()
                ->whereHas('classification', fn ($query) => $query->where('slug', $this->source))
                ->when(filled($this->search), fn ($query) => $query->where(fn ($query) => $query
                    ->where('name', 'like', $term)->orWhere('barcode', 'like', $term)->orWhere('inventory_number', 'like', $term)));
        }

        $unlinkedQuery = (clone $base)
            ->when(! $supply, fn ($query) => $query->whereIn('status', MutationValidationService::ELIGIBLE_STATUSES))
            ->whereDoesntHave('category.classifications', fn ($query) => $query->where('slug', $destination));

        $categoryIds = (clone $unlinkedQuery)->pluck('category_id')->unique();

        $status = $supply ? [] : (clone $base)
            ->whereNotIn('status', MutationValidationService::ELIGIBLE_STATUSES)
            ->whereHas('category.classifications', fn ($query) => $query->where('slug', $destination))
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')
            ->mapWithKeys(fn ($total, $code) => [(ItemReclassificationService::STATUS_LABELS[$code] ?? $code) => (int) $total])
            ->all();

        return [
            'unlinked' => (clone $unlinkedQuery)->count(),
            'categories' => $categoryIds->isEmpty() ? [] : Category::whereIn('id', $categoryIds->filter())->orderBy('name')->pluck('name')->all(),
            'has_no_category' => $categoryIds->contains(null),
            'status' => $status,
        ];
    }

    private function eligibleAssets(): Builder
    {
        return Asset::query()
            ->whereIn('status', MutationValidationService::ELIGIBLE_STATUSES)
            ->whereHas('classification', fn ($query) => $query->where('slug', $this->source))
            ->whereHas('category.classifications', fn ($query) => $query->where('slug', $this->destination));
    }

    private function eligibleBalances(): Builder
    {
        return InventoryBalance::query()
            ->where('quantity', '>', 0)
            ->whereHas('category.classifications', fn ($query) => $query->where('slug', $this->destination));
    }

    /**
     * Aset/Inventaris dikelompokkan per (nama, merk, kategori, gedung).
     */
    private function assetGroups(): LengthAwarePaginator
    {
        return $this->groupPerBuilding(
            fn () => $this->eligibleAssets(),
            withUnit: false,
            searchHaving: "MAX(name LIKE ?) = 1 OR MAX(barcode LIKE ?) = 1 OR MAX(COALESCE(inventory_number, '') LIKE ?) = 1",
            searchTerms: 3,
            with: ['location', 'campus', 'category'],
        );
    }

    /**
     * Stok BHP dikelompokkan per (nama, merk, kategori, satuan, gedung); tiap stok per ruangan
     * ikut seluruh saldonya.
     */
    private function supplyGroups(): LengthAwarePaginator
    {
        return $this->groupPerBuilding(
            fn () => $this->eligibleBalances(),
            withUnit: true,
            searchHaving: 'MAX(name LIKE ?) = 1 OR MAX(master_barcode LIKE ?) = 1',
            searchTerms: 2,
            with: ['location', 'campus', 'category'],
        );
    }

    /**
     * Pengelompokan dilakukan di level query, sehingga satu grup selalu memuat seluruh baris
     * sejenis di gedung itu (tidak terpotong paginasi). Setiap grup membawa relasi `units`.
     * Pencarian memilih grup, bukan memotong isinya: grup tampil utuh bila ada baris yang cocok.
     *
     * @param  \Closure(): Builder  $base
     */
    private function groupPerBuilding(\Closure $base, bool $withUnit, string $searchHaving, int $searchTerms, array $with): LengthAwarePaginator
    {
        $nameExpr = 'LOWER(TRIM(name))';
        $brandExpr = "LOWER(TRIM(COALESCE(brand, '')))";
        $unitExpr = "LOWER(TRIM(COALESCE(unit, '')))";
        $term = '%'.trim($this->search).'%';

        $select = "{$nameExpr} as group_name, {$brandExpr} as group_brand, category_id, campus_id, COUNT(*) as row_count";
        $groupBy = "{$nameExpr}, {$brandExpr}, category_id, campus_id";
        if ($withUnit) {
            $select .= ", {$unitExpr} as group_unit, SUM(quantity) as total_quantity";
            $groupBy .= ", {$unitExpr}";
        }

        $groups = $base()
            ->selectRaw($select)
            ->groupByRaw($groupBy)
            ->when(filled($this->search), fn ($query) => $query->havingRaw($searchHaving, array_fill(0, $searchTerms, $term)))
            ->orderBy('group_name')->orderBy('group_brand')->orderBy('category_id')->orderBy('campus_id')
            ->paginate(25);

        if ($groups->isEmpty()) {
            return $groups;
        }

        $keyOf = fn ($row, bool $isGroup) => ItemReclassificationService::groupKey(
            $isGroup ? $row->group_name : $row->name,
            $isGroup ? $row->group_brand : $row->brand,
            $row->category_id,
            $row->campus_id,
            $withUnit ? ($isGroup ? $row->group_unit : $row->unit) : null,
        );

        $rows = $base()
            ->with($with)
            ->where(function (Builder $query) use ($groups, $nameExpr, $brandExpr, $unitExpr, $withUnit) {
                foreach ($groups as $group) {
                    $query->orWhere(fn (Builder $query) => $query
                        ->whereRaw("{$nameExpr} = ?", [$group->group_name])
                        ->whereRaw("{$brandExpr} = ?", [$group->group_brand])
                        ->when($withUnit, fn (Builder $query) => $query->whereRaw("{$unitExpr} = ?", [$group->group_unit]))
                        ->where('category_id', $group->category_id)
                        ->where('campus_id', $group->campus_id));
                }
            })
            ->orderBy('location_id')->orderBy('id')
            ->get()
            ->groupBy(fn ($row) => $keyOf($row, false));

        $groups->getCollection()->each(fn ($group) => $group->setRelation('units', $rows->get($keyOf($group, true), collect())));

        return $groups;
    }

    public function viewResult(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $this->resultId = $id;
    }
}
