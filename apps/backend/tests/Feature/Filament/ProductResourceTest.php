<?php

use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Category;
use App\Models\Product;
use Database\Factories\AdminFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(AdminFactory::new()->create());

    // The Filament FileUpload disk resolves to the configured filesystem
    // disk ("local" in this project). Fake it so no real file is written.
    Storage::fake(config('filament.default_filesystem_disk', 'local'));
});

/**
 * Build a valid Product form payload. The main image is required by the
 * FileUpload field, so a valid fake image is provided by default.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function productFormData(array $overrides = []): array
{
    return array_merge([
        'name' => 'Tumbler Rimba 500 ml',
        'slug' => 'tumbler-rimba-500-ml',
        'sku' => 'DS-MN-002',
        'category_id' => Category::factory()->create()->id,
        'description' => 'Tumbler stainless dinding ganda.',
        'price' => 129000,
        'stock' => 10,
        'is_active' => 1,
        'main_image' => UploadedFile::fake()->image('produk.jpg', 600, 600),
    ], $overrides);
}

/*
|--------------------------------------------------------------------------
| Access
|--------------------------------------------------------------------------
*/

it('redirects guests to the login page from the product list', function () {
    auth()->logout();

    $this->get('/admin/products')->assertRedirectContains('/admin/login');
});

it('renders the product list, create and edit pages for an admin', function () {
    $product = Product::factory()->create();

    Livewire::test(ListProducts::class)->assertOk();
    Livewire::test(CreateProduct::class)->assertOk();
    Livewire::test(EditProduct::class, ['record' => $product->id])->assertOk();
});

/*
|--------------------------------------------------------------------------
| Create Product — happy path & required fields
|--------------------------------------------------------------------------
*/

it('creates a product with all valid data and stores the uploaded image', function () {
    $category = Category::factory()->create();

    $component = Livewire::test(CreateProduct::class)
        ->fillForm(productFormData([
            'category_id' => $category->id,
            'sku' => 'DS-MN-002',
        ]))
        ->call('create');

    $component->assertHasNoFormErrors()->assertNotified()->assertRedirect();

    $product = Product::where('sku', 'DS-MN-002')->first();

    expect($product)->not->toBeNull()
        ->and($product->category_id)->toBe($category->id)
        ->and($product->is_active)->toBe(1);

    $this->assertDatabaseHas('products', [
        'id' => $product->id,
        'name' => 'Tumbler Rimba 500 ml',
        'slug' => 'tumbler-rimba-500-ml',
        'sku' => 'DS-MN-002',
        'category_id' => $category->id,
        'price' => 129000.00,
        'stock' => 10,
        'is_active' => 1,
    ]);

    expect($product->main_image)->toStartWith('products/')
        ->and(Storage::disk('local')->exists($product->main_image))->toBeTrue();
});

/*
|--------------------------------------------------------------------------
| Product Name validation
|--------------------------------------------------------------------------
*/

it('requires the product name', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData(['name' => '']))
        ->call('create')
        ->assertHasFormErrors(['name']);

    expect(Product::count())->toBe(0);
});

it('rejects a name longer than 200 characters', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData([
            'name' => str_repeat('N', 201),
            'slug' => 'nama-terlalu-panjang',
        ]))
        ->call('create')
        ->assertHasFormErrors(['name']);
});

it('accepts a name with exactly 200 characters', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData([
            'name' => str_repeat('N', 200),
            'slug' => 'nama-pas-200',
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Product::where('slug', 'nama-pas-200')->exists())->toBeTrue();
});

/*
|--------------------------------------------------------------------------
| Slug generation & validation
|--------------------------------------------------------------------------
*/

it('automatically generates the slug from the name reactively', function () {
    Livewire::test(CreateProduct::class)
        ->set('data.name', 'Tumbler Rimba 500 ml')
        ->assertFormSet(['slug' => 'tumbler-rimba-500-ml']);
});

it('keeps a manually modified slug when creating', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData([
            'name' => 'Nama Produk',
            'slug' => 'slug-manual-khusus',
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('products', ['slug' => 'slug-manual-khusus']);
});

it('requires the slug', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData(['slug' => '']))
        ->call('create')
        ->assertHasFormErrors(['slug']);
});

it('rejects a slug longer than 220 characters', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData(['slug' => str_repeat('s', 221)]))
        ->call('create')
        ->assertHasFormErrors(['slug']);
});

it('accepts a slug with exactly 220 characters', function () {
    $slug = str_repeat('s', 220);

    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData(['slug' => $slug]))
        ->call('create')
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('products', ['slug' => $slug]);
});

/*
|--------------------------------------------------------------------------
| Category validation
|--------------------------------------------------------------------------
*/

it('creates a product linked to the chosen category', function () {
    $category = Category::factory()->create(['name' => 'Minuman']);

    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData(['category_id' => $category->id]))
        ->call('create')
        ->assertHasNoFormErrors();

    $product = Product::where('slug', 'tumbler-rimba-500-ml')->first();

    expect($product->category_id)->toBe($category->id)
        ->and($product->category->name)->toBe('Minuman');
});

it('requires a category', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData(['category_id' => null]))
        ->call('create')
        ->assertHasFormErrors(['category_id']);
});

/*
|--------------------------------------------------------------------------
| Status
|--------------------------------------------------------------------------
*/

it('defaults the status to active on the create form', function () {
    $value = Livewire::test(CreateProduct::class)->get('data.is_active');

    expect((bool) $value)->toBeTrue();
});

it('creates an inactive product', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData([
            'is_active' => 0,
            'sku' => 'INACTIVE-01',
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('products', ['sku' => 'INACTIVE-01', 'is_active' => 0]);
});

/*
|--------------------------------------------------------------------------
| SKU validation & uppercase transformation
|--------------------------------------------------------------------------
*/

it('stores an already uppercase SKU', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData(['sku' => 'UPPER-SKU']))
        ->call('create')
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('products', ['sku' => 'UPPER-SKU']);
});

it('transforms lowercase and mixed-case SKU to uppercase in the database', function (string $input, string $expected) {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData(['sku' => $input]))
        ->call('create')
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('products', ['sku' => $expected]);
})->with([
    'lowercase' => ['ds-mn-002', 'DS-MN-002'],
    'mixed case' => ['AbC-9x', 'ABC-9X'],
]);

it('requires the SKU', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData(['sku' => '']))
        ->call('create')
        ->assertHasFormErrors(['sku']);
});

it('rejects an SKU longer than 100 characters', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData(['sku' => str_repeat('K', 101)]))
        ->call('create')
        ->assertHasFormErrors(['sku']);
});

it('accepts an SKU with exactly 100 characters', function () {
    $sku = str_repeat('K', 100);

    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData(['sku' => $sku]))
        ->call('create')
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('products', ['sku' => $sku]);
});

/*
|--------------------------------------------------------------------------
| Price validation (Rupiah / numeric, non-negative)
|--------------------------------------------------------------------------
*/

it('stores a valid rupiah price as a numeric decimal value', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData([
            'price' => 129000,
            'sku' => 'PRICE-OK',
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    $product = Product::where('sku', 'PRICE-OK')->first();

    expect((float) $product->price)->toEqualWithDelta(129000.00, 0.001);
});

it('rejects a negative price', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData(['price' => -100]))
        ->call('create')
        ->assertHasFormErrors(['price']);

    expect(Product::count())->toBe(0);
});

it('accepts a zero price', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData([
            'price' => 0,
            'sku' => 'PRICE-ZERO',
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('products', ['sku' => 'PRICE-ZERO', 'price' => 0]);
});

/*
|--------------------------------------------------------------------------
| Stock validation (non-negative)
|--------------------------------------------------------------------------
*/

it('stores positive stock', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData([
            'stock' => 25,
            'sku' => 'STOCK-POS',
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('products', ['sku' => 'STOCK-POS', 'stock' => 25]);
});

it('accepts zero stock', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData([
            'stock' => 0,
            'sku' => 'STOCK-ZERO',
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('products', ['sku' => 'STOCK-ZERO', 'stock' => 0]);
});

it('rejects negative stock', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData(['stock' => -5]))
        ->call('create')
        ->assertHasFormErrors(['stock']);
});

/*
|--------------------------------------------------------------------------
| Main image — valid files (JPEG, PNG, WEBP)
|--------------------------------------------------------------------------
*/

it('uploads a JPEG image', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData([
            'sku' => 'IMG-JPG',
            'main_image' => UploadedFile::fake()->image('foto.jpg', 300, 300),
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    $product = Product::where('sku', 'IMG-JPG')->first();

    expect($product->main_image)->toEndWith('.jpg')
        ->and(Storage::disk('local')->exists($product->main_image))->toBeTrue();
});

it('uploads a PNG image', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData([
            'sku' => 'IMG-PNG',
            'main_image' => UploadedFile::fake()->image('foto.png', 300, 300),
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    $product = Product::where('sku', 'IMG-PNG')->first();

    expect($product->main_image)->toEndWith('.png')
        ->and(Storage::disk('local')->exists($product->main_image))->toBeTrue();
});

it('uploads a WEBP image', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData([
            'sku' => 'IMG-WEBP',
            'main_image' => UploadedFile::fake()->image('foto.webp', 300, 300),
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    $product = Product::where('sku', 'IMG-WEBP')->first();

    expect($product->main_image)->toEndWith('.webp')
        ->and(Storage::disk('local')->exists($product->main_image))->toBeTrue();
});

/*
|--------------------------------------------------------------------------
| Main image — invalid files (MIME based validation)
|--------------------------------------------------------------------------
*/

it('rejects a PDF file as the main image', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData([
            'main_image' => UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf'),
        ]))
        ->call('create')
        ->assertHasFormErrors(['main_image']);

    expect(Product::count())->toBe(0);
});

it('rejects a TXT file as the main image', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData([
            'main_image' => UploadedFile::fake()->create('catatan.txt', 50, 'text/plain'),
        ]))
        ->call('create')
        ->assertHasFormErrors(['main_image']);
});

it('rejects an unsupported GIF image type', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData([
            'main_image' => UploadedFile::fake()->create('animasi.gif', 100, 'image/gif'),
        ]))
        ->call('create')
        ->assertHasFormErrors(['main_image']);
});

/*
|--------------------------------------------------------------------------
| Main image — size boundary (max 5120 KB)
|--------------------------------------------------------------------------
*/

it('accepts an image at exactly the 5 MB limit', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData([
            'sku' => 'SIZE-OK',
            'main_image' => UploadedFile::fake()->create('tepat.jpg', 5120, 'image/jpeg'),
        ]))
        ->call('create')
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('products', ['sku' => 'SIZE-OK']);
});

it('rejects an image larger than the 5 MB limit', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(productFormData([
            'sku' => 'SIZE-BAD',
            'main_image' => UploadedFile::fake()->create('besar.jpg', 6144, 'image/jpeg'),
        ]))
        ->call('create')
        ->assertHasFormErrors(['main_image']);

    expect(Product::where('sku', 'SIZE-BAD')->exists())->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| Update Product
|--------------------------------------------------------------------------
*/

it('updates the core product data through the edit form', function () {
    $product = Product::factory()->withMainImage('products/existing.jpg')->create([
        'name' => 'Nama Lama',
        'sku' => 'EDIT-OLD',
    ]);

    Livewire::test(EditProduct::class, ['record' => $product->id])
        ->fillForm(productFormData([
            'name' => 'Nama Baru',
            'slug' => $product->slug,
            'sku' => 'EDIT-NEW',
            'price' => 200000,
            'stock' => 40,
            'is_active' => 0,
        ]))
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    $product->refresh();

    expect($product->name)->toBe('Nama Baru')
        ->and($product->sku)->toBe('EDIT-NEW')
        ->and((float) $product->price)->toEqualWithDelta(200000.00, 0.001)
        ->and($product->stock)->toBe(40)
        ->and((int) $product->is_active)->toBe(0);
});

it('uppercase-transforms the SKU when updating', function () {
    $product = Product::factory()->withMainImage()->create(['sku' => 'OLD-SKU']);

    Livewire::test(EditProduct::class, ['record' => $product->id])
        ->fillForm(productFormData([
            'slug' => $product->slug,
            'sku' => 'updated-lower',
        ]))
        ->call('save')
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('products', ['id' => $product->id, 'sku' => 'UPDATED-LOWER']);
});

it('updates the product category', function () {
    $oldCategory = Category::factory()->create();
    $newCategory = Category::factory()->create();
    $product = Product::factory()->withMainImage()->create(['category_id' => $oldCategory->id]);

    Livewire::test(EditProduct::class, ['record' => $product->id])
        ->fillForm(productFormData([
            'slug' => $product->slug,
            'category_id' => $newCategory->id,
        ]))
        ->call('save')
        ->assertHasNoFormErrors();

    expect($product->fresh()->category_id)->toBe($newCategory->id);
});

it('updates the product status', function () {
    $product = Product::factory()->withMainImage()->create(['is_active' => true]);

    Livewire::test(EditProduct::class, ['record' => $product->id])
        ->fillForm(productFormData([
            'slug' => $product->slug,
            'is_active' => 0,
        ]))
        ->call('save')
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('products', ['id' => $product->id, 'is_active' => 0]);
});

it('replaces the main image when updating', function () {
    $product = Product::factory()->create(['main_image' => 'products/lama.jpg']);

    $component = Livewire::test(EditProduct::class, ['record' => $product->id]);

    $component
        ->fillForm(productFormData([
            'slug' => $product->slug,
            'main_image' => UploadedFile::fake()->image('baru.jpg'),
        ]))
        ->call('save')
        ->assertHasNoFormErrors();

    $newPath = $product->fresh()->main_image;

    expect($newPath)->not->toBe('products/lama.jpg')
        ->and($newPath)->toStartWith('products/')
        ->and(Storage::disk('local')->exists($newPath))->toBeTrue();
});

/*
|--------------------------------------------------------------------------
| Product Table — columns, records & formatting
|--------------------------------------------------------------------------
*/

it('displays all required table columns', function () {
    Livewire::test(ListProducts::class)
        ->assertTableColumnExists('main_image')
        ->assertTableColumnExists('name')
        ->assertTableColumnExists('sku')
        ->assertTableColumnExists('category.name')
        ->assertTableColumnExists('price')
        ->assertTableColumnExists('stock')
        ->assertTableColumnExists('is_active');
});

it('displays product records in the table', function () {
    $products = Product::factory()->count(3)->create();

    Livewire::test(ListProducts::class)
        ->assertOk()
        ->assertCanSeeTableRecords($products)
        ->assertCountTableRecords(3);
});

it('shows the category name and eager loads the category relation', function () {
    $category = Category::factory()->create(['name' => 'Kategori Elektronik Unik']);
    $products = Product::factory()->count(3)->create(['category_id' => $category->id]);

    $component = Livewire::test(ListProducts::class);

    $component->assertSee('Kategori Elektronik Unik')
        ->assertCanSeeTableRecords($products);

    foreach ($component->instance()->getTableRecords() as $record) {
        expect($record->relationLoaded('category'))->toBeTrue();
    }
});

it('formats price as rupiah and shows sku and status labels', function () {
    Product::factory()->create([
        'name' => 'Produk Aktif Rupiah',
        'sku' => 'RP-001',
        'price' => 150000,
        'is_active' => true,
    ]);
    Product::factory()->create([
        'name' => 'Produk Nonaktif',
        'sku' => 'RP-002',
        'price' => 250000,
        'is_active' => false,
    ]);

    Livewire::test(ListProducts::class)
        ->assertSee('150.000')
        ->assertSee('RP-001')
        ->assertSee('Aktif')
        ->assertSee('Nonaktif');
});

it('maps the main image column state to the stored path', function () {
    $product = Product::factory()->create(['main_image' => 'products/foto-tersimpan.jpg']);

    Livewire::test(ListProducts::class)
        ->assertTableColumnStateSet('main_image', 'products/foto-tersimpan.jpg', $product);
});

/*
|--------------------------------------------------------------------------
| Search by name and SKU
|--------------------------------------------------------------------------
*/

it('searches products by a partial name', function () {
    $match = Product::factory()->create(['name' => 'Kopi Tubruk Spesial']);
    $other = Product::factory()->create(['name' => 'Teh Melati']);

    Livewire::test(ListProducts::class)
        ->searchTable('Tubruk')
        ->assertCanSeeTableRecords(collect([$match]))
        ->assertCanNotSeeTableRecords(collect([$other]));
});

it('searches products by a partial SKU', function () {
    $match = Product::factory()->create(['name' => 'Produk Satu', 'sku' => 'KOPI-001']);
    $other = Product::factory()->create(['name' => 'Produk Dua', 'sku' => 'TEH-002']);

    Livewire::test(ListProducts::class)
        ->searchTable('KOPI-0')
        ->assertCanSeeTableRecords(collect([$match]))
        ->assertCanNotSeeTableRecords(collect([$other]));
});

it('returns no records for a search without matches', function () {
    Product::factory()->count(2)->create();

    Livewire::test(ListProducts::class)
        ->searchTable('ZZZ-TIDAK-ADA-XYZ')
        ->assertCountTableRecords(0);
});

it('searches across both name and sku columns', function () {
    $byName = Product::factory()->create(['name' => 'Nama Unik Alfa', 'sku' => 'SKU-ALFA']);
    $bySku = Product::factory()->create(['name' => 'Produk Biasa', 'sku' => 'KODE-BETA-77']);

    Livewire::test(ListProducts::class)
        ->searchTable('Alfa')
        ->assertCanSeeTableRecords(collect([$byName]))
        ->assertCanNotSeeTableRecords(collect([$bySku]));

    Livewire::test(ListProducts::class)
        ->searchTable('BETA-77')
        ->assertCanSeeTableRecords(collect([$bySku]))
        ->assertCanNotSeeTableRecords(collect([$byName]));
});

/*
|--------------------------------------------------------------------------
| Filters — category & status (+ combination with search)
|--------------------------------------------------------------------------
*/

it('filters products by category', function () {
    $categoryA = Category::factory()->create();
    $categoryB = Category::factory()->create();
    $productA = Product::factory()->create(['category_id' => $categoryA->id]);
    $productB = Product::factory()->create(['category_id' => $categoryB->id]);

    Livewire::test(ListProducts::class)
        ->filterTable('category', $categoryA->id)
        ->assertCanSeeTableRecords(collect([$productA]))
        ->assertCanNotSeeTableRecords(collect([$productB]));
});

it('filters active products', function () {
    $active = Product::factory()->create(['is_active' => true]);
    $inactive = Product::factory()->inactive()->create();

    Livewire::test(ListProducts::class)
        ->filterTable('is_active', true)
        ->assertCanSeeTableRecords(collect([$active]))
        ->assertCanNotSeeTableRecords(collect([$inactive]));
});

it('filters inactive products', function () {
    $active = Product::factory()->create(['is_active' => true]);
    $inactive = Product::factory()->inactive()->create();

    Livewire::test(ListProducts::class)
        ->filterTable('is_active', false)
        ->assertCanSeeTableRecords(collect([$inactive]))
        ->assertCanNotSeeTableRecords(collect([$active]));
});

it('combines the category filter with search', function () {
    $category = Category::factory()->create();
    $match = Product::factory()->create([
        'category_id' => $category->id,
        'name' => 'Kopi Kombinasi',
        'sku' => 'KOMBO-1',
    ]);
    $sameCategoryOtherName = Product::factory()->create([
        'category_id' => $category->id,
        'name' => 'Teh Kombinasi',
        'sku' => 'KOMBO-2',
    ]);

    Livewire::test(ListProducts::class)
        ->filterTable('category', $category->id)
        ->searchTable('Kopi')
        ->assertCanSeeTableRecords(collect([$match]))
        ->assertCanNotSeeTableRecords(collect([$sameCategoryOtherName]));
});

/*
|--------------------------------------------------------------------------
| Loading skeleton
|--------------------------------------------------------------------------
*/

it('enables a livewire-driven loading skeleton on the product table', function () {
    Product::factory()->create();

    $component = Livewire::test(ListProducts::class);

    expect($component->instance()->getTable()->hasLoadingSkeleton())->toBeTrue();

    $html = $component->html();

    expect($html)
        ->toContain('fi-ta-content-loading')
        ->toContain('wire:target')
        ->toContain('tableSearch');
});

/*
|--------------------------------------------------------------------------
| Delete through the table row action
|--------------------------------------------------------------------------
*/

it('soft deletes a product through the table delete action', function () {
    $product = Product::factory()->create();

    Livewire::test(ListProducts::class)
        ->callTableAction('delete', $product);

    $this->assertSoftDeleted('products', ['id' => $product->id]);
});
