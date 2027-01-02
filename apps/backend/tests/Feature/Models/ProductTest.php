<?php

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * Build a valid payload for creating a product through Eloquent.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function productPayload(array $overrides = []): array
{
    return array_merge([
        'category_id' => Category::factory()->create()->id,
        'sku' => 'SKU-'.strtoupper(Str::random(10)),
        'name' => 'Meja Kerja Ergonomis',
        'slug' => 'meja-kerja-ergonomis-'.Str::lower(Str::random(6)),
        'description' => 'Meja kerja kayu solid dengan laci penyimpanan.',
        'price' => 125000.50,
        'stock' => 12,
        'main_image' => 'products/main.jpg',
        'is_active' => true,
    ], $overrides);
}

/**
 * Fake the configured default filesystem disk so no real file is written.
 */
function fakeProductImageDisk(): string
{
    $disk = (string) config('filesystems.default');

    Storage::fake($disk);

    return $disk;
}

/*
|--------------------------------------------------------------------------
| A. Create Product
|--------------------------------------------------------------------------
*/

it('creates a product with every attribute and stores it in the database', function () {
    $category = Category::factory()->create();

    $attributes = [
        'category_id' => $category->id,
        'sku' => 'SKU-FULL-001',
        'name' => 'Kursi Gaming',
        'slug' => 'kursi-gaming-full',
        'description' => 'Kursi gaming empuk dengan sandaran tangan.',
        'price' => 125000.50,
        'stock' => 7,
        'main_image' => 'products/kursi-gaming.jpg',
        'is_active' => true,
    ];

    $product = Product::create($attributes);

    expect($product)->toBeInstanceOf(Product::class)
        ->and($product->exists)->toBeTrue();

    $this->assertDatabaseHas('products', $attributes);
    expect(Product::find($product->id))->not->toBeNull();
});

it('creates a valid product through the factory with a category', function () {
    $product = Product::factory()->create();

    expect($product->exists)->toBeTrue()
        ->and($product->category_id)->not->toBeNull();

    $this->assertDatabaseHas('products', [
        'id' => $product->id,
        'category_id' => $product->category_id,
        'sku' => $product->sku,
        'slug' => $product->slug,
    ]);

    expect($product->category)->toBeInstanceOf(Category::class);
});

it('stores the decimal price and integer stock with the correct value', function () {
    $product = Product::create(productPayload([
        'price' => 19999.90,
        'stock' => 3,
    ]));

    $row = DB::table('products')->where('id', $product->id)->first();

    expect($row)->not->toBeNull()
        ->and((float) $row->price)->toEqualWithDelta(19999.90, 0.001)
        ->and((int) $row->stock)->toBe(3);

    expect((float) $product->fresh()->price)->toEqualWithDelta(19999.90, 0.001);
});

/*
|--------------------------------------------------------------------------
| B. Retrieve Product
|--------------------------------------------------------------------------
*/

it('retrieves a product using find()', function () {
    $product = Product::factory()->create(['name' => 'Produk Ditemukan']);

    $found = Product::find($product->id);

    expect($found)->toBeInstanceOf(Product::class)
        ->and($found->id)->toBe($product->id)
        ->and($found->name)->toBe('Produk Ditemukan');
});

it('retrieves a product using findOrFail()', function () {
    $product = Product::factory()->create();

    $found = Product::findOrFail($product->id);

    expect($found->id)->toBe($product->id);
});

it('returns null when find() cannot locate the product', function () {
    expect(Product::find(999999))->toBeNull();
});

it('throws ModelNotFoundException from findOrFail() for a missing product', function () {
    expect(fn () => Product::findOrFail(999999))
        ->toThrow(ModelNotFoundException::class);
});

it('retrieves all products using all() and get()', function () {
    Product::factory()->count(3)->create();

    expect(Product::all())->toHaveCount(3)
        ->and(Product::query()->get())->toHaveCount(3);
});

/*
|--------------------------------------------------------------------------
| C. Update Product
|--------------------------------------------------------------------------
*/

it('updates product attributes using update()', function () {
    $product = Product::factory()->create();

    $product->update([
        'name' => 'Nama Produk Baru',
        'price' => 50000.00,
        'stock' => 99,
        'description' => 'Deskripsi yang diperbarui.',
        'is_active' => false,
    ]);

    $fresh = $product->fresh();

    // Product has no boolean cast, so SQLite returns the raw integer value.
    expect($fresh->name)->toBe('Nama Produk Baru')
        ->and($fresh->stock)->toBe(99)
        ->and((int) $fresh->is_active)->toBe(0)
        ->and((float) $fresh->price)->toEqualWithDelta(50000.00, 0.001);

    $this->assertDatabaseHas('products', [
        'id' => $product->id,
        'name' => 'Nama Produk Baru',
        'stock' => 99,
        'is_active' => 0,
    ]);
});

it('replaces the old value after an update', function () {
    $product = Product::factory()->create(['name' => 'Nama Lama']);

    $product->update(['name' => 'Nama Pengganti']);

    $this->assertDatabaseMissing('products', [
        'id' => $product->id,
        'name' => 'Nama Lama',
    ]);

    $this->assertDatabaseHas('products', [
        'id' => $product->id,
        'name' => 'Nama Pengganti',
    ]);
});

it('can move a product to a different category', function () {
    $firstCategory = Category::factory()->create();
    $secondCategory = Category::factory()->create();
    $product = Product::factory()->create(['category_id' => $firstCategory->id]);

    $product->update(['category_id' => $secondCategory->id]);

    expect($product->fresh()->category_id)->toBe($secondCategory->id)
        ->and($product->fresh()->category->is($secondCategory))->toBeTrue()
        ->and($product->fresh()->category->is($firstCategory))->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| D. Delete Product
|--------------------------------------------------------------------------
*/

it('soft deletes a product using delete()', function () {
    $product = Product::factory()->create();

    $product->delete();

    $this->assertSoftDeleted('products', ['id' => $product->id]);

    expect(Product::find($product->id))->toBeNull()
        ->and(Product::count())->toBe(0)
        ->and(Product::withTrashed()->find($product->id))->not->toBeNull();
});

it('permanently deletes a soft deleted product using forceDelete()', function () {
    $product = Product::factory()->create();
    $product->delete();

    $product->forceDelete();

    $this->assertDatabaseMissing('products', ['id' => $product->id]);
    expect(Product::withTrashed()->find($product->id))->toBeNull();
});

it('keeps the category when a product is deleted', function () {
    $category = Category::factory()->create();
    $product = Product::factory()->create(['category_id' => $category->id]);

    $product->delete();

    expect(Category::find($category->id))->not->toBeNull()
        ->and($category->products()->withTrashed()->count())->toBe(1);
});

/*
|--------------------------------------------------------------------------
| E. Product Category Relationship
|--------------------------------------------------------------------------
*/

it('can access the related category through the category relationship', function () {
    $category = Category::factory()->create(['name' => 'Elektronik X']);
    $product = Product::factory()->create(['category_id' => $category->id]);

    $related = $product->category;

    expect($related)->toBeInstanceOf(Category::class)
        ->and($related->id)->toBe($category->id)
        ->and($related->name)->toBe('Elektronik X');
});

it('loads the category data from the database when eager loading', function () {
    $category = Category::factory()->create(['name' => 'Kategori Eager']);
    $product = Product::factory()->create(['category_id' => $category->id]);

    $loaded = Product::with('category')->find($product->id);

    expect($loaded->relationLoaded('category'))->toBeTrue()
        ->and($loaded->category->name)->toBe('Kategori Eager');

    // Proves the data comes from the related categories row, not only the id.
    $this->assertDatabaseHas('categories', [
        'id' => $product->category_id,
        'name' => 'Kategori Eager',
    ]);
});

it('can access its products from the category products relationship', function () {
    $category = Category::factory()->create();
    Product::factory()->count(2)->create(['category_id' => $category->id]);
    Product::factory()->create(); // belongs to another category

    expect($category->products)->toHaveCount(2);
});

it('requires a category because category_id is not nullable', function () {
    expect(fn () => Product::create(productPayload(['category_id' => null])))
        ->toThrow(QueryException::class);
});

/*
|--------------------------------------------------------------------------
| F. Product Main Image Storage
|--------------------------------------------------------------------------
*/

it('stores a valid dummy image on the configured disk under products directory', function () {
    $disk = fakeProductImageDisk();

    $file = UploadedFile::fake()->image('main.jpg', 800, 600);
    $path = $file->store('products', $disk);

    expect($path)->toBeString()->toStartWith('products/');

    Storage::disk($disk)->exists($path);

    expect(Storage::mimeType($path))->toContain('image/')
        ->and(Storage::disk($disk)->size($path))->toBeGreaterThan(0);
});

it('saves the storage path into the main_image column consistently', function () {
    $disk = fakeProductImageDisk();
    $path = UploadedFile::fake()->image('main.jpg')->store('products', $disk);

    $product = Product::factory()->create(['main_image' => $path]);

    $this->assertDatabaseHas('products', [
        'id' => $product->id,
        'main_image' => $path,
    ]);

    expect($product->fresh()->main_image)->toBe($path)
        ->and(Storage::disk($disk)->exists($path))->toBeTrue();
});

it('can replace the main image and update the stored path', function () {
    $disk = fakeProductImageDisk();
    $firstPath = UploadedFile::fake()->image('first.jpg')->store('products', $disk);
    $secondPath = UploadedFile::fake()->image('second.jpg')->store('products', $disk);

    $product = Product::factory()->create(['main_image' => $firstPath]);

    $product->update(['main_image' => $secondPath]);

    $this->assertDatabaseHas('products', [
        'id' => $product->id,
        'main_image' => $secondPath,
    ]);

    expect(Storage::disk($disk)->exists($secondPath))->toBeTrue();
});

/*
|--------------------------------------------------------------------------
| G. Retrieve Product Main Image
|--------------------------------------------------------------------------
*/

it('retrieves the image path and reads the file contents from storage', function () {
    $disk = fakeProductImageDisk();
    $path = UploadedFile::fake()->image('retrieve.jpg')->store('products', $disk);
    $product = Product::factory()->create(['main_image' => $path]);

    $storedPath = $product->fresh()->main_image;

    expect($storedPath)->toBe($path)
        ->and(Storage::disk($disk)->exists($storedPath))->toBeTrue()
        ->and(Storage::disk($disk)->get($storedPath))->not->toBeEmpty();
});

it('returns the raw relative path because no image accessor is defined', function () {
    $disk = fakeProductImageDisk();
    $path = UploadedFile::fake()->image('raw.jpg')->store('products', $disk);
    $product = Product::factory()->create(['main_image' => $path]);

    expect($product->fresh()->main_image)
        ->toBe($path)
        ->not->toStartWith('http');
});

it('allows a product without an image to store null', function () {
    $product = Product::factory()->create(['main_image' => null]);

    expect($product->main_image)->toBeNull();

    $this->assertDatabaseHas('products', [
        'id' => $product->id,
        'main_image' => null,
    ]);
});

/*
|--------------------------------------------------------------------------
| Database Constraints
|--------------------------------------------------------------------------
*/

it('enforces a unique sku', function () {
    Product::factory()->create(['sku' => 'DUP-SKU', 'slug' => 'slug-unique-a']);

    expect(fn () => Product::factory()->create([
        'sku' => 'DUP-SKU',
        'slug' => 'slug-unique-b',
    ]))->toThrow(QueryException::class);
});

it('enforces a unique slug', function () {
    Product::factory()->create(['sku' => 'SKU-UNIQ-1', 'slug' => 'dup-slug']);

    expect(fn () => Product::factory()->create([
        'sku' => 'SKU-UNIQ-2',
        'slug' => 'dup-slug',
    ]))->toThrow(QueryException::class);
});

it('restricts force deleting a category that still has products', function () {
    $category = Category::factory()->create();
    Product::factory()->create(['category_id' => $category->id]);

    expect(fn () => $category->forceDelete())->toThrow(QueryException::class);

    expect(Category::withTrashed()->find($category->id))->not->toBeNull();
});
