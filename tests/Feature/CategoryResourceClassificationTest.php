<?php

namespace Tests\Feature;

use App\Filament\Resources\CategoryResource\Pages\CreateCategory;
use App\Filament\Resources\CategoryResource\Pages\EditCategory;
use App\Filament\Resources\CategoryResource\Pages\ListCategories;
use App\Models\Category;
use App\Models\Classification;
use App\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CategoryResourceClassificationTest extends TestCase
{
    use RefreshDatabase;

    private Classification $aset;

    private Classification $inventaris;

    private Classification $bhp;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['name' => 'superadmin'])->id);
        $this->actingAs($user);

        $this->aset = Classification::factory()->create(['name' => 'Aset', 'slug' => 'aset']);
        $this->inventaris = Classification::factory()->create(['name' => 'Inventaris', 'slug' => 'inventaris']);
        $this->bhp = Classification::factory()->create(['name' => 'Barang Habis Pakai', 'slug' => 'barang-habis-pakai']);
    }

    public function test_list_categories_displays_classifications_relation(): void
    {
        $category = Category::factory()->create(['name' => 'KERTAS HVS', 'code' => 'KRT']);
        $category->classifications()->attach([$this->bhp->id]);

        Livewire::test(ListCategories::class)
            ->assertCanSeeTableRecords([$category])
            ->assertSee('Barang Habis Pakai');
    }

    public function test_create_category_syncs_multiple_classifications(): void
    {
        Livewire::test(CreateCategory::class)
            ->fillForm([
                'name' => 'ALAT TULIS',
                'code' => 'ATK-TEST',
                'classifications' => [$this->inventaris->id, $this->bhp->id],
                'useful_life' => 0,
                'active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = Category::where('code', 'ATK-TEST')->firstOrFail();

        $this->assertEqualsCanonicalizing(
            [$this->inventaris->id, $this->bhp->id],
            $created->classifications()->pluck('classifications.id')->all()
        );
    }

    public function test_edit_category_can_link_additional_classification(): void
    {
        $category = Category::factory()->create(['name' => 'ELEKTRONIK', 'code' => 'ELK']);
        $category->classifications()->attach([$this->inventaris->id]);

        Livewire::test(EditCategory::class, ['record' => $category->getRouteKey()])
            ->fillForm([
                'classifications' => [$this->inventaris->id, $this->bhp->id],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEqualsCanonicalizing(
            [$this->inventaris->id, $this->bhp->id],
            $category->fresh()->classifications()->pluck('classifications.id')->all()
        );
    }
}
