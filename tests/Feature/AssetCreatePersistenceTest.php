<?php

namespace Tests\Feature;

use App\Filament\Inventory\Resources\AssetResource\Pages\CreateAsset;
use App\Models\Asset;
use App\Models\Campus;
use App\Models\Category;
use App\Models\Classification;
use App\Models\Location;
use App\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\FakesPhotoStorage;
use Tests\TestCase;

class AssetCreatePersistenceTest extends TestCase
{
    use FakesPhotoStorage, RefreshDatabase;

    private Classification $classification;

    private Category $category;

    private Campus $campus;

    private Location $room;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakePhotoDisks();
        Filament::setCurrentPanel(Filament::getPanel('inventory'));

        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['name' => 'superadmin'])->id);
        $this->actingAs($user);

        $this->classification = Classification::factory()->create(['slug' => 'inventaris']);
        $this->category = Category::factory()->create();
        $this->category->classifications()->attach($this->classification);
        $this->campus = Campus::factory()->create();
        $this->room = Location::factory()->create(['campus_id' => $this->campus->id]);
    }

    private function submit(int $quantity, bool $invoice, int $photos)
    {
        $component = Livewire::test(CreateAsset::class)
            ->fillForm([
                'classification_id' => $this->classification->id,
                'category_id' => $this->category->id,
                'name' => 'Kursi Test',
                'purchase_data.quantity' => $quantity,
                'purchase_data.unit_price' => 100000,
                'purchase_data.unit' => 'Unit',
                'purchase_data.purchase_date' => '2026-01-01',
                'purchase_data.ownership' => 'company',
                'campus_id' => $this->campus->id,
                'location_id' => $this->room->id,
                'kondisi' => 'good',
            ]);

        if ($invoice) {
            $component->set('data.purchase_data.invoice_document', [UploadedFile::fake()->createWithContent('inv.png', $this->pngBytes())]);
        }
        if ($photos > 0) {
            $component->set('data.asset_photos', array_map(
                fn ($i) => UploadedFile::fake()->createWithContent("foto{$i}.png", $this->pngBytes()),
                range(1, $photos),
            ));
        }

        $component->call('create')->assertHasNoFormErrors();
    }

    private function assertPersisted(int $quantity, bool $invoice, int $photos): void
    {
        $assets = Asset::where('name', 'Kursi Test')->get();
        $this->assertCount($quantity, $assets);

        foreach ($assets as $asset) {
            $docs = $asset->documents()->where('type', 'invoice')->get();
            $this->assertCount($invoice ? 1 : 0, $docs, "invoice asset {$asset->id}");
            foreach ($docs as $d) {
                $this->assertIsString($d->document_path);
                $this->assertTrue(Storage::disk('s3')->exists($d->document_path), 'invoice file missing');
            }

            $ph = $asset->photos()->get();
            $this->assertCount($photos, $ph, "photos asset {$asset->id}");
            foreach ($ph as $p) {
                $this->assertIsString($p->file_path);
                $this->assertTrue(Storage::disk('s3')->exists($p->file_path), 'photo file missing');
                $this->assertNotNull($p->url);
            }
        }
    }

    public function test_single_with_invoice_and_image(): void
    {
        $this->submit(1, true, 1);
        $this->assertPersisted(1, true, 1);
    }

    public function test_single_with_invoice_without_image(): void
    {
        $this->submit(1, true, 0);
        $this->assertPersisted(1, true, 0);
    }

    public function test_bulk_40_with_invoice_and_images(): void
    {
        $this->submit(40, true, 2);
        $this->assertPersisted(40, true, 2);
    }

    public function test_bulk_without_images(): void
    {
        $this->submit(5, true, 0);
        $this->assertPersisted(5, true, 0);
    }
}
