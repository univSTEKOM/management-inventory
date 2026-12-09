<?php

namespace Tests\Feature;

use App\Filament\Inventory\Resources\InventoryBalanceResource\Pages\ListInventoryBalances;
use App\Models\Category;
use App\Models\Classification;
use App\Models\InventoryBalance;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BhpEditPriceTest extends TestCase
{
    use RefreshDatabase;

    private function superadmin(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['name' => 'Superadmin'])->id);

        return $user;
    }

    public function test_edit_bhp_updates_unit_price_and_total_price(): void
    {
        $classification = Classification::firstOrCreate(
            ['slug' => 'barang-habis-pakai'],
            ['name' => 'Barang Habis Pakai'],
        );
        $category = Category::factory()->create(['type' => 'supply']);
        $category->classifications()->syncWithoutDetaching([$classification->id]);

        $balance = InventoryBalance::create([
            'category_id' => $category->id,
            'name' => 'Kertas A4',
            'quantity' => 5,
            'unit' => 'Rim',
        ]);

        $purchase = Purchase::create([
            'ownership' => 'company',
            'total_amount' => 200000,
        ]);

        $purchaseItem = $balance->purchaseItems()->create([
            'purchase_id' => $purchase->id,
            'category_id' => $category->id,
            'classification_id' => $classification->id,
            'name' => 'Kertas A4',
            'quantity' => 5,
            'unit' => 'Rim',
            'unit_price' => 40000,
            'total_price' => 200000,
            'is_capitalized' => false,
        ]);

        $this->actingAs($this->superadmin());

        Livewire::test(ListInventoryBalances::class)
            ->callTableAction('edit_info', $balance, data: [
                'name' => 'Kertas A4',
                'category_id' => $category->id,
                'unit_price' => 55000,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertEquals(55000.0, (float) $purchaseItem->fresh()->unit_price);
        $this->assertEquals(275000.0, (float) $purchaseItem->fresh()->total_price);
        $this->assertEquals(275000.0, (float) $purchase->fresh()->total_amount);
    }

    public function test_edit_bhp_creates_purchase_item_when_none_exists(): void
    {
        $classification = Classification::firstOrCreate(
            ['slug' => 'barang-habis-pakai'],
            ['name' => 'Barang Habis Pakai'],
        );
        $category = Category::factory()->create(['type' => 'supply']);
        $category->classifications()->syncWithoutDetaching([$classification->id]);

        $balance = InventoryBalance::create([
            'category_id' => $category->id,
            'name' => 'Spidol',
            'quantity' => 10,
            'unit' => 'Pcs',
        ]);

        $this->actingAs($this->superadmin());

        Livewire::test(ListInventoryBalances::class)
            ->callTableAction('edit_info', $balance, data: [
                'name' => 'Spidol',
                'category_id' => $category->id,
                'unit_price' => 8000,
            ])
            ->assertHasNoTableActionErrors();

        $item = $balance->purchaseItems()->latest('id')->first();
        $this->assertNotNull($item);
        $this->assertEquals(8000.0, (float) $item->unit_price);
        $this->assertEquals(80000.0, (float) $item->total_price);
        $this->assertEquals(80000.0, (float) $item->purchase->total_amount);
    }
}
