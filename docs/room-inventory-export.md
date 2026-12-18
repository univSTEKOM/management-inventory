# Room inventory XLSX export

The action is on Rekapitulasi Barang when a building and room are selected, in both panels. It exports the complete room, ignoring the page's search, item drill-down and classification controls. The handler requires `reports.rekapitulasi.view` and `reports.export`, and resolves the room through the selected building's locations relationship. Soft-deleted buildings/rooms cannot be selected.

## Quantities and queries

`UnifiedItem::eligibleAssetsQuery()` is shared by the catalogue and export: no soft-deleted assets, and no `baru_dilaporkan` or `menunggu_pengecekan`. Every eligible individual asset contributes exactly one. Every BHP balance contributes its stored quantity, including zero or inconsistent negative balances, matching the recap. No additional status/classification filter is applied. Reclassified source assets are excluded by their soft deletion, not by a newly invented status rule.

`RoomInventorySummary` filters both source branches by current building and room before combining them. Only required scalar fields are selected. The purchase-unit fallback is the same scalar lookup used by UnifiedItem; it cannot multiply quantities. Grouping uses the recap's trimmed item names and null/blank brand normalization and the database's existing name/brand collation. Asset inclusion is shared rather than duplicated.

SQL groups names/brands before pagination. Groups are read in batches of 100. Each batch gets one grouped quantity query and a separate streamed distinct-note query. Group matching stays in SQL so case/accent equivalence matches the database rather than PHP. No history is joined and no Eloquent inventory models or cached totals are loaded. The writer encloses its reads in one database transaction; cross-query consistency follows the connection's configured transaction isolation (normally MySQL REPEATABLE READ). Production isolation and query plans should be verified for very large rooms.

## Condition usage review

Before implementation, searches of `app`, `config`, `resources/views`, factories and seeders identified these definitions and consumers:

| Location | Existing condition behavior |
| --- | --- |
| `AssetResource` form | `good`, `minor_damage`, `major_damage`, `unchecked` |
| `Inventory/Forms/AssetScannerForm::CONDITIONS` | Same four keys/labels; part of existing unrelated scanner work |
| `AssetResource` filter/change action, `BaseCategoryAssetResource`, `UnifiedItemResource` filter | Three assessed conditions |
| `ChangeKondisiActions`, `SupplyCategoryResource/Pages/EditSupplyCategory` | Three assessed conditions |
| `AssetResource`, `BaseCategoryAssetResource`, `UnifiedItemResource` table labels/colors; `documents/excel-report.blade.php` | Three named display values, existing fallback for others |
| `AssetImport/ValueNormalizer::KONDISI_MAP`, `RowValidator`, `Importer`, `AssetImportService` | Three conditions and Indonesian/English import aliases; defaults remain unchanged |
| `Api/BarangMasukController` | Three-condition validation and existing good default |
| `EditAsset`, scanner form/result panel and `AssetScanner/AssetDetailsUpdater` | Intake unchecked state and current asset condition updates |
| `StockOpnameScanner`, its Blade view, `StockOpnameResource`, `ViewStockOpname` | Separate observation condition, three assessed choices/counts; existing initialization from status remains untouched |
| `ItemReclassificationService::KONDISI_RANK` | Three-condition ranking with existing fallback |
| `DirectMutationService`, `ChangeStatusActions`, `AssetObserver`, `UnifiedItem` | Copy/store/history/read existing condition fields |
| Permission resources/seeders and filter URL trait | Permission names and routing/filter state; no independent condition catalog |

`config/inventory_conditions.php` now owns the ordered four-option catalog, retaining all existing keys and labels. `InventoryConditions` exposes the full catalog, the legacy assessed subset, and export columns. The main asset form and shared bulk condition action use it; their default choices are unchanged. Other legacy validation, scanner work, import aliases, ranking and display fallbacks were deliberately left intact to avoid changing unrelated workflows.

Add future configured export/main-form options to this config file. The export always includes every configured column, even with no records. Additional observed values are appended in deterministic key order with an unconfigured label. Null/empty/whitespace-only conditions go to the separate `Tidak Diisi` column, which is always present. Case-distinct unknown conditions remain distinct even under case-insensitive database collations. No missing/unknown value is converted to `good`.

## Workbook and notes

`RoomInventoryXlsx` follows the existing OpenSpout `streamDownload` pattern. It writes an XLSX package with merged metadata rows, styled borders, numeric quantities, wrapped text, widths, frozen headings, an autofilter excluding the grand total, and a numeric grand total. An empty room still has metadata, column headings and a zero total, with no fabricated item row. Text cells are explicitly `StringCell`, never inferred formula cells.

The main sheet has only three report rows (title, building/room, timestamp), table headings on row 4 and data from row 5. Longer scope/BHP explanations are on the `Informasi` sheet. Item-name cells are vertically merged across the item's brand rows, with the name written only once. A SQL name rank follows the existing database collation, including case-equivalent item names, and remains stable across batches. Brand rows and all quantities remain separate.

Notes do not participate in the quantity query. Identical source notes are deduplicated, preserving case-distinct and long notes via a fixed-length SHA-256 identity. A bounded preview appears in the summary along with a reference to **Catatan Sumber**, which streams every distinct full source note. Long notes are split into numbered parts of at most 15,000 Unicode characters to fit Excel's UTF-16 cell limit. A missing brand is displayed as an empty cell. Mixed unit/category counts are visible in each summary row; quantities retain the recap's semantics rather than inventing conversions. The current stored BHP condition applies to the whole balance and this limitation is stated in report metadata.

## Limits and unchanged behavior

- No database migrations, data cleanup, unit conversion or historical condition reconstruction.
- BHP import/merge/reclassification can already lose original per-unit condition distinctions. Export does not attempt to recover them.
- Existing lost/sold/disposed eligibility remains unchanged; this is registered inventory, not a physical-availability report.
- The summary rejects Excel's column/row limits rather than silently discarding inventory. OpenSpout can roll overflowing source-note rows into additional sheets.
- Long exports hold a read transaction and use temporary disk for the XLSX package. Query plans, proxy timeouts and database isolation need operational consideration at production scale. Livewire may buffer the finished download even though database reads and workbook generation are batched/streamed.
- Existing user work is untouched; only the named feature files and two condition consumers were edited.

## Verification

`RoomInventoryExportTest` covers aggregation/parity, purchase quantities, classifications, room movement, deletions/intake/reclassification exclusions, zero/negative balances, unknown/missing conditions, configured order, blank brands, distinct notes, mixed units/categories, batch boundaries, empty rooms, handler permissions/ownership and both panel actions. XLSX tests reopen generated files with PhpSpreadsheet and inspect ZIP/XML, numeric/string types, totals, styles, merged cells, filters, frozen panes, long-note reconstruction and absence of formula nodes.

Initial implementation validation results (before the compact layout update):

- `php -d memory_limit=512M vendor/phpunit/phpunit/phpunit --filter="RoomInventoryExportTest|ItemRecapitulationTest|AssetCreatePersistenceTest|UnifiedItemCreatePersistenceTest|DashboardRedesignTest"`: **38 passed, 1,092 assertions**. This includes all 16 new export tests, HTTP/Livewire coverage of both panels, and reopening actual downloaded workbooks.
- Targeted Pint `--test` on the five new PHP files: passed. PHP syntax checks on all nine created/modified PHP files: passed. `git diff --check`: passed.
- A broader run including `AssetBulkUpdateStatusKondisiTest` reported four errors: two obsolete `audit_logs.loggable_type` queries and two legacy Livewire `mountedActions` assertions. Loading the original HEAD versions of `AssetResource` and `ChangeKondisiActions` from temporary files reproduced the identical four errors (five bulk tests: one passed, four errored). Working-tree sources were never reverted. Temporary baseline files were removed afterward.
- The first broader run at PHP's default 128 MB limit stopped in an existing image-upload test. The completed regression run used a process-local 512 MB limit; no application PHP configuration was changed.
- No migrations or production database operations were introduced. The test suite used its existing guarded `_testing` database.

Compact layout update validation: `php -d memory_limit=512M vendor/phpunit/phpunit/phpunit --filter=RoomInventoryExportTest` passed **17 tests, 100 assertions**. This includes vertical merges across brands, case-equivalent names, boundaries between different items, compact headers, empty rooms, totals and both panel downloads. Targeted Pint and `git diff --check` also passed.
