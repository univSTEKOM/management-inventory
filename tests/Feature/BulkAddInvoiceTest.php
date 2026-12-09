<?php

namespace Tests\Feature;

use App\Filament\Inventory\Resources\AssetResource\Pages\ListAssets;
use App\Filament\Inventory\Resources\UnifiedItemResource\Pages\ListUnifiedItems;
use App\Models\Asset;
use App\Models\Permission;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Role;
use App\Models\UnifiedItem;
use App\Models\User;
use App\Services\AssetInvoiceService;
use App\Services\ItemReclassificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class BulkAddInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private function superadmin(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['name' => 'Superadmin'])->id);

        return $user;
    }

    public function test_bulk_add_invoice_visible_for_authorized_and_hidden_for_unauthorized(): void
    {
        $viewOnly = User::factory()->create();
        $panelPerm = Permission::firstOrCreate(['name' => 'panel.inventory']);
        $viewPerm = Permission::firstOrCreate(['name' => 'assets.view']);
        $viewOnly->permissions()->attach([
            $panelPerm->id => ['type' => 'allow'],
            $viewPerm->id => ['type' => 'allow'],
        ]);
        $this->actingAs($viewOnly);

        Livewire::test(ListAssets::class)
            ->assertTableBulkActionHidden('addInvoiceBulk');

        $authorized = User::factory()->create();
        $bulkInvoicePerm = Permission::firstOrCreate(['name' => 'assets.bulk_add_invoice']);
        $authorized->permissions()->attach([
            $panelPerm->id => ['type' => 'allow'],
            $viewPerm->id => ['type' => 'allow'],
            $bulkInvoicePerm->id => ['type' => 'allow'],
        ]);
        $this->actingAs($authorized);

        Livewire::test(ListAssets::class)
            ->assertTableBulkActionExists('addInvoiceBulk')
            ->assertTableBulkActionVisible('addInvoiceBulk');
    }

    public function test_bulk_add_invoice_applies_document_to_selected_assets_and_leaves_unselected_untouched(): void
    {
        Storage::fake('s3_thumb');
        $docPath1 = UploadedFile::fake()->image('faktur1.png')->store('invoice-documents', 's3_thumb');
        $docPath2 = UploadedFile::fake()->image('faktur2.png')->store('invoice-documents', 's3_thumb');

        $selected = Asset::factory()->count(2)->create(['name' => 'Kursi Kerja']);
        $unselected = Asset::factory()->create(['name' => 'Meja Kerja']);

        $this->actingAs($this->superadmin());

        Livewire::test(ListAssets::class)
            ->callTableBulkAction('addInvoiceBulk', $selected, data: [
                'purchase_date' => '2026-12-01',
                'invoice_document' => [$docPath1, $docPath2],
                'confirmed' => true,
            ])
            ->assertHasNoTableBulkActionErrors()
            ->assertDispatched('deselectAllTableRecords');

        foreach ($selected as $asset) {
            $fresh = $asset->fresh(['purchaseItem.purchase']);
            $this->assertSame('Kursi Kerja', $fresh->name);
            $this->assertSame('2026-12-01', $fresh->purchaseItem->purchase->purchase_date->format('Y-m-d'));
            $this->assertDatabaseHas('asset_documents', [
                'asset_id' => $asset->id,
                'type' => 'invoice',
                'document_path' => $docPath1,
            ]);
            $this->assertDatabaseHas('asset_documents', [
                'asset_id' => $asset->id,
                'type' => 'invoice',
                'document_path' => $docPath2,
            ]);
        }

        $this->assertCount(0, $unselected->fresh('documents')->documents);
    }

    public function test_bulk_add_invoice_rejects_more_than_five_documents(): void
    {
        $assets = Asset::factory()->count(2)->create();
        $service = app(AssetInvoiceService::class);
        $admin = $this->superadmin();

        $this->expectException(\InvalidArgumentException::class);
        $service->applyBulk(
            $assets->pluck('id')->all(),
            [
                'invoice-documents/1.png',
                'invoice-documents/2.png',
                'invoice-documents/3.png',
                'invoice-documents/4.png',
                'invoice-documents/5.png',
                'invoice-documents/6.png',
            ],
            AssetInvoiceService::MODE_SKIP,
            $admin,
        );
    }

    public function test_shared_purchase_splits_when_purchase_date_is_updated_for_subset(): void
    {
        Storage::fake('s3_thumb');
        $docPath = UploadedFile::fake()->image('split.png')->store('invoice-documents', 's3_thumb');

        $purchase = Purchase::create([
            'purchase_date' => '2025-01-15',
            'ownership' => 'company',
            'total_amount' => 2000000,
        ]);

        $purchaseItem = PurchaseItem::create([
            'purchase_id' => $purchase->id,
            'name' => 'Monitor',
            'quantity' => 2,
            'unit' => 'Unit',
            'unit_price' => 1000000,
            'total_price' => 2000000,
            'is_capitalized' => true,
        ]);

        $selected = Asset::factory()->create(['purchase_item_id' => $purchaseItem->id, 'name' => 'Monitor']);
        $unselected = Asset::factory()->create(['purchase_item_id' => $purchaseItem->id, 'name' => 'Monitor']);

        $this->actingAs($this->superadmin());

        Livewire::test(ListAssets::class)
            ->callTableBulkAction('addInvoiceBulk', [$selected], data: [
                'purchase_date' => '2026-12-08',
                'invoice_document' => [$docPath],
                'confirmed' => true,
            ])
            ->assertHasNoTableBulkActionErrors();

        $selectedFresh = $selected->fresh(['purchaseItem.purchase']);
        $unselectedFresh = $unselected->fresh(['purchaseItem.purchase']);

        $this->assertSame('2026-12-08', $selectedFresh->purchaseItem->purchase->purchase_date->format('Y-m-d'));
        $this->assertSame('2025-01-15', $unselectedFresh->purchaseItem->purchase->purchase_date->format('Y-m-d'));
        $this->assertSame(1, $selectedFresh->purchaseItem->quantity);
        $this->assertSame(1, $unselectedFresh->purchaseItem->quantity);
    }

    public function test_bulk_add_invoice_form_validation(): void
    {
        $assets = Asset::factory()->count(2)->create();
        $this->actingAs($this->superadmin());

        Livewire::test(ListAssets::class)
            ->callTableBulkAction('addInvoiceBulk', $assets, data: [
                'invoice_document' => [],
                'confirmed' => false,
            ])
            ->assertHasTableBulkActionErrors([
                'invoice_document' => 'required',
                'confirmed' => 'accepted',
            ]);
    }

    public function test_existing_invoice_is_skipped_by_default_and_replaced_when_chosen(): void
    {
        Storage::fake('s3_thumb');
        $oldPath = UploadedFile::fake()->image('old.png')->store('invoice-documents', 's3_thumb');
        $newPath = UploadedFile::fake()->image('new.png')->store('invoice-documents', 's3_thumb');
        $replacedPath = UploadedFile::fake()->image('replaced.png')->store('invoice-documents', 's3_thumb');

        $assetWithInvoice = Asset::factory()->create();
        $assetWithInvoice->documents()->create(['type' => 'invoice', 'document_path' => $oldPath]);
        $assetWithoutInvoice = Asset::factory()->create();

        $this->actingAs($this->superadmin());

        // Default skip mode preserves existing document
        Livewire::test(ListAssets::class)
            ->callTableBulkAction('addInvoiceBulk', [$assetWithInvoice, $assetWithoutInvoice], data: [
                'invoice_document' => [$newPath],
                'existing_mode' => AssetInvoiceService::MODE_SKIP,
                'confirmed' => true,
            ])
            ->assertHasNoTableBulkActionErrors();

        $this->assertDatabaseHas('asset_documents', [
            'asset_id' => $assetWithInvoice->id,
            'type' => 'invoice',
            'document_path' => $oldPath,
        ]);
        $this->assertDatabaseHas('asset_documents', [
            'asset_id' => $assetWithoutInvoice->id,
            'type' => 'invoice',
            'document_path' => $newPath,
        ]);

        // Explicit replace mode overwrites existing document
        Livewire::test(ListAssets::class)
            ->callTableBulkAction('addInvoiceBulk', [$assetWithInvoice], data: [
                'invoice_document' => [$replacedPath],
                'existing_mode' => AssetInvoiceService::MODE_REPLACE,
                'confirmed' => true,
            ])
            ->assertHasNoTableBulkActionErrors();

        $this->assertDatabaseHas('asset_documents', [
            'asset_id' => $assetWithInvoice->id,
            'type' => 'invoice',
            'document_path' => $replacedPath,
        ]);
        $this->assertDatabaseMissing('asset_documents', [
            'asset_id' => $assetWithInvoice->id,
            'document_path' => $oldPath,
        ]);
    }

    public function test_bulk_add_invoice_works_on_unified_items_page(): void
    {
        Storage::fake('s3_thumb');
        $docPath = UploadedFile::fake()->image('unified.png')->store('invoice-documents', 's3_thumb');

        $assets = Asset::factory()->count(2)->create();
        $unifiedRecords = UnifiedItem::where('row_type', 'asset')
            ->whereIn('raw_id', $assets->pluck('id'))
            ->get();

        $this->actingAs($this->superadmin());

        Livewire::test(ListUnifiedItems::class)
            ->callTableBulkAction('addInvoiceBulk', $unifiedRecords, data: [
                'invoice_document' => [$docPath],
                'confirmed' => true,
            ])
            ->assertHasNoTableBulkActionErrors();

        foreach ($assets as $asset) {
            $this->assertDatabaseHas('asset_documents', [
                'asset_id' => $asset->id,
                'type' => 'invoice',
                'document_path' => $docPath,
            ]);
        }
    }

    public function test_service_enforces_authorization_and_rolls_back_on_failure(): void
    {
        $service = app(AssetInvoiceService::class);
        $unauthorized = User::factory()->create();
        $validAsset = Asset::factory()->create();

        $this->expectException(AuthorizationException::class);
        $service->applyBulk(
            [$validAsset->id],
            'invoice-documents/err.pdf',
            AssetInvoiceService::MODE_SKIP,
            $unauthorized,
        );
    }

    public function test_transaction_rolls_back_when_any_selected_asset_is_invalid(): void
    {
        $service = app(AssetInvoiceService::class);
        $admin = $this->superadmin();
        $validAsset = Asset::factory()->create();
        $removedAsset = Asset::factory()->create(['status' => ItemReclassificationService::REMOVED_STATUS]);

        try {
            $service->applyBulk(
                [$validAsset->id, $removedAsset->id],
                'invoice-documents/rollback.pdf',
                AssetInvoiceService::MODE_SKIP,
                $admin,
            );
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException) {
            // Expected rollback
        }

        $this->assertDatabaseMissing('asset_documents', [
            'asset_id' => $validAsset->id,
            'document_path' => 'invoice-documents/rollback.pdf',
        ]);
    }
}
