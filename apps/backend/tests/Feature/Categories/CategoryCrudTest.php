<?php

use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Models\Category;
use Database\Factories\AdminFactory;
use Filament\Forms\Components\TextInput;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(AdminFactory::new()->create());
});

/*
|--------------------------------------------------------------------------
| Create
|--------------------------------------------------------------------------
*/

it('renders the create form with the configured fields', function () {
    Livewire::test(CreateCategory::class)
        ->assertFormExists()
        ->assertFormFieldExists('name', fn (TextInput $field) => $field->isRequired())
        ->assertFormFieldExists('slug', fn (TextInput $field) => $field->isRequired())
        ->assertFormFieldExists('parent_id')
        ->assertFormFieldExists('is_active')
        // The description column exists in the database/model but is not
        // currently exposed in the Filament form.
        ->assertFormFieldDoesNotExist('description');
});

it('can create a parent category without a parent through the form', function () {
    Livewire::test(CreateCategory::class)
        ->fillForm([
            'name' => 'Elektronik',
            'slug' => 'elektronik',
            'parent_id' => null,
            'is_active' => 1,
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified()
        ->assertRedirect();

    $this->assertDatabaseHas('categories', [
        'name' => 'Elektronik',
        'slug' => 'elektronik',
        'parent_id' => null,
        'is_active' => 1,
    ]);

    expect(Category::count())->toBe(1);
});

it('can create a child category by selecting a parent', function () {
    $parent = Category::factory()->create([
        'name' => 'Elektronik',
        'slug' => 'elektronik',
    ]);

    Livewire::test(CreateCategory::class)
        ->fillForm([
            'name' => 'Gadget',
            'slug' => 'gadget',
            'parent_id' => $parent->id,
            'is_active' => 1,
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified();

    $this->assertDatabaseHas('categories', [
        'name' => 'Gadget',
        'slug' => 'gadget',
        'parent_id' => $parent->id,
    ]);
});

it('can create an inactive category', function () {
    Livewire::test(CreateCategory::class)
        ->fillForm([
            'name' => 'Arsip',
            'slug' => 'arsip',
            'parent_id' => null,
            'is_active' => 0,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('categories', [
        'slug' => 'arsip',
        'is_active' => 0,
    ]);
});

it('requires the name field', function () {
    Livewire::test(CreateCategory::class)
        ->fillForm([
            'name' => '',
            'slug' => 'slug-tanpa-nama',
            'parent_id' => null,
            'is_active' => 1,
        ])
        ->call('create')
        ->assertHasFormErrors(['name']);

    expect(Category::count())->toBe(0);
});

it('requires the slug field', function () {
    Livewire::test(CreateCategory::class)
        ->fillForm([
            'name' => 'Nama Kategori',
            'slug' => '',
            'parent_id' => null,
            'is_active' => 1,
        ])
        ->call('create')
        ->assertHasFormErrors(['slug']);

    expect(Category::count())->toBe(0);
});

it('rejects a duplicate slug on create', function () {
    Category::factory()->create(['slug' => 'slug-kembar']);

    Livewire::test(CreateCategory::class)
        ->fillForm([
            'name' => 'Kategori Baru',
            'slug' => 'slug-kembar',
            'parent_id' => null,
            'is_active' => 1,
        ])
        ->call('create')
        ->assertHasFormErrors(['slug']);

    expect(Category::where('name', 'Kategori Baru')->exists())->toBeFalse();
});

it('validates maximum length for name and slug', function () {
    Livewire::test(CreateCategory::class)
        ->fillForm([
            'name' => str_repeat('a', 151),
            'slug' => 'valid-slug',
            'parent_id' => null,
            'is_active' => 1,
        ])
        ->call('create')
        ->assertHasFormErrors(['name']);

    Livewire::test(CreateCategory::class)
        ->fillForm([
            'name' => 'Nama Valid',
            'slug' => str_repeat('b', 181),
            'parent_id' => null,
            'is_active' => 1,
        ])
        ->call('create')
        ->assertHasFormErrors(['slug']);

    expect(Category::count())->toBe(0);
});

/*
|--------------------------------------------------------------------------
| Automatic slug generation
|--------------------------------------------------------------------------
*/

it('automatically generates a url friendly slug when the name changes', function () {
    Livewire::test(CreateCategory::class)
        ->set('data.name', 'Kategori Baru Saya')
        ->assertFormSet(['slug' => 'kategori-baru-saya']);
});

it('appends a numeric suffix when the generated slug already exists', function () {
    Category::factory()->create(['name' => 'Elektronik', 'slug' => 'elektronik']);

    Livewire::test(CreateCategory::class)
        ->set('data.name', 'Elektronik')
        ->assertFormSet(['slug' => 'elektronik-1']);
});

it('can submit a category using the slug generated from the name', function () {
    Livewire::test(CreateCategory::class)
        ->set('data.name', 'Kategori Otomatis')
        ->call('create')
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('categories', [
        'name' => 'Kategori Otomatis',
        'slug' => 'kategori-otomatis',
    ]);
});

it('regenerates the slug from the new name when renaming in the edit form', function () {
    $category = Category::factory()->create(['name' => 'Nama Lama', 'slug' => 'nama-lama']);

    Livewire::test(EditCategory::class, ['record' => $category->id])
        ->set('data.name', 'Nama Baru Sekali')
        ->assertFormSet(['slug' => 'nama-baru-sekali']);
});

it('persists the regenerated slug when renaming and saving an existing category', function () {
    $category = Category::factory()->create([
        'name' => 'Nama Awal',
        'slug' => 'nama-awal',
    ]);

    Livewire::test(EditCategory::class, ['record' => $category->id])
        ->set('data.name', 'Nama Akhir')
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    $this->assertDatabaseHas('categories', [
        'id' => $category->id,
        'name' => 'Nama Akhir',
        'slug' => 'nama-akhir',
    ]);
});

it('keeps the existing slug when only the status is changed', function () {
    $category = Category::factory()->create([
        'name' => 'Kategori Tetap',
        'slug' => 'kategori-tetap',
        'is_active' => true,
    ]);

    Livewire::test(EditCategory::class, ['record' => $category->id])
        ->fillForm([
            'name' => 'Kategori Tetap',
            'slug' => 'kategori-tetap',
            'parent_id' => null,
            'is_active' => 0,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $category->refresh();

    expect($category->slug)->toBe('kategori-tetap')
        ->and($category->is_active)->toBe(0);
});

/*
|--------------------------------------------------------------------------
| Read (form hydration)
|--------------------------------------------------------------------------
*/

it('fills the edit form with the category data', function () {
    $category = Category::factory()->create([
        'name' => 'Kategori Lama',
        'slug' => 'kategori-lama',
    ]);

    Livewire::test(EditCategory::class, ['record' => $category->id])
        ->assertFormSet([
            'name' => 'Kategori Lama',
            'slug' => 'kategori-lama',
        ]);
});

it('fills the parent select with the current parent on edit', function () {
    $parent = Category::factory()->create(['slug' => 'induk']);
    $child = Category::factory()->childOf($parent)->create(['slug' => 'anak']);

    Livewire::test(EditCategory::class, ['record' => $child->id])
        ->assertFormSet([
            'parent_id' => $parent->id,
        ]);
});

/*
|--------------------------------------------------------------------------
| Update
|--------------------------------------------------------------------------
*/

it('can update the name, slug and active status', function () {
    $category = Category::factory()->create([
        'name' => 'Nama Awal',
        'slug' => 'nama-awal',
        'is_active' => true,
    ]);

    Livewire::test(EditCategory::class, ['record' => $category->id])
        ->fillForm([
            'name' => 'Nama Baru',
            'slug' => 'nama-baru',
            'parent_id' => null,
            'is_active' => 0,
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    $category->refresh();

    expect($category->name)->toBe('Nama Baru')
        ->and($category->slug)->toBe('nama-baru')
        ->and($category->is_active)->toBe(0);

    $this->assertDatabaseHas('categories', [
        'id' => $category->id,
        'name' => 'Nama Baru',
        'slug' => 'nama-baru',
        'is_active' => 0,
    ]);
});

it('keeps the existing slug valid when saving the same value on edit', function () {
    // Filament's unique() rule ignores the current record by default.
    $category = Category::factory()->create([
        'name' => 'Tetap',
        'slug' => 'slug-tetap',
    ]);

    Livewire::test(EditCategory::class, ['record' => $category->id])
        ->fillForm([
            'name' => 'Tetap Direname',
            'slug' => 'slug-tetap',
            'parent_id' => null,
            'is_active' => 1,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('categories', [
        'id' => $category->id,
        'name' => 'Tetap Direname',
        'slug' => 'slug-tetap',
    ]);
});

it('rejects changing the slug to one already used by another category', function () {
    Category::factory()->create(['slug' => 'slug-pertama']);
    $second = Category::factory()->create(['slug' => 'slug-kedua']);

    Livewire::test(EditCategory::class, ['record' => $second->id])
        ->fillForm([
            'name' => $second->name,
            'slug' => 'slug-pertama',
            'parent_id' => null,
            'is_active' => 1,
        ])
        ->call('save')
        ->assertHasFormErrors(['slug']);

    expect($second->fresh()->slug)->toBe('slug-kedua');
});

it('can move a child to a different parent', function () {
    $firstParent = Category::factory()->create(['slug' => 'induk-1']);
    $secondParent = Category::factory()->create(['slug' => 'induk-2']);
    $child = Category::factory()->childOf($firstParent)->create(['slug' => 'anak-pindah']);

    Livewire::test(EditCategory::class, ['record' => $child->id])
        ->fillForm([
            'name' => $child->name,
            'slug' => $child->slug,
            'parent_id' => $secondParent->id,
            'is_active' => 1,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($child->fresh()->parent_id)->toBe($secondParent->id)
        ->and($firstParent->subCategories()->count())->toBe(0)
        ->and($secondParent->subCategories()->count())->toBe(1);
});

it('can convert a child into a top-level category by clearing its parent', function () {
    $parent = Category::factory()->create();
    $child = Category::factory()->childOf($parent)->create();

    Livewire::test(EditCategory::class, ['record' => $child->id])
        ->fillForm([
            'name' => $child->name,
            'slug' => $child->slug,
            'parent_id' => null,
            'is_active' => 1,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($child->fresh()->parent_id)->toBeNull();
});

it('can turn a top-level category into a child by choosing a parent', function () {
    $parent = Category::factory()->create(['slug' => 'induk-baru']);
    $standalone = Category::factory()->create(['slug' => 'akan-jadi-anak']);

    Livewire::test(EditCategory::class, ['record' => $standalone->id])
        ->fillForm([
            'name' => $standalone->name,
            'slug' => $standalone->slug,
            'parent_id' => $parent->id,
            'is_active' => 1,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($standalone->fresh()->parent_id)->toBe($parent->id);
});

it('rejects choosing the category itself as its parent through the form', function () {
    $category = Category::factory()->create(['slug' => 'parent-diri']);

    Livewire::test(EditCategory::class, ['record' => $category->id])
        ->fillForm([
            'name' => $category->name,
            'slug' => $category->slug,
            'parent_id' => $category->id,
            'is_active' => 1,
        ])
        ->call('save')
        ->assertHasFormErrors(['parent_id']);

    expect($category->fresh()->parent_id)->toBeNull();
});

it('rejects choosing a descendant as the parent through the form (circular)', function () {
    $parent = Category::factory()->create(['slug' => 'induk-siklus']);
    $child = Category::factory()->childOf($parent)->create(['slug' => 'anak-siklus']);

    Livewire::test(EditCategory::class, ['record' => $parent->id])
        ->fillForm([
            'name' => $parent->name,
            'slug' => $parent->slug,
            'parent_id' => $child->id,
            'is_active' => 1,
        ])
        ->call('save')
        ->assertHasFormErrors(['parent_id']);

    expect($parent->fresh()->parent_id)->toBeNull();
});

/*
|--------------------------------------------------------------------------
| Delete (record header actions on the Edit page)
|--------------------------------------------------------------------------
*/

it('can soft delete a category from the edit page action', function () {
    $category = Category::factory()->create();

    Livewire::test(EditCategory::class, ['record' => $category->id])
        ->callAction('delete')
        ->assertNotified();

    $this->assertSoftDeleted('categories', ['id' => $category->id]);
    expect(Category::count())->toBe(0);
});

it('can restore a soft deleted category from the edit page action', function () {
    $category = Category::factory()->create();
    $category->delete();

    Livewire::test(EditCategory::class, ['record' => $category->id])
        ->callAction('restore')
        ->assertNotified();

    expect($category->fresh()->trashed())->toBeFalse()
        ->and(Category::count())->toBe(1);
});

it('can permanently delete a soft deleted category from the edit page action', function () {
    $category = Category::factory()->create();
    $category->delete();

    Livewire::test(EditCategory::class, ['record' => $category->id])
        ->callAction('forceDelete')
        ->assertNotified();

    expect(Category::withTrashed()->find($category->id))->toBeNull();
});

it('keeps child integrity when soft deleting a parent through the edit action', function () {
    $parent = Category::factory()->create(['slug' => 'induk-dihapus']);
    $child = Category::factory()->childOf($parent)->create(['slug' => 'anak-tetap']);

    Livewire::test(EditCategory::class, ['record' => $parent->id])
        ->callAction('delete');

    $this->assertSoftDeleted('categories', ['id' => $parent->id]);
    $this->assertDatabaseHas('categories', [
        'id' => $child->id,
        'parent_id' => $parent->id,
        'deleted_at' => null,
    ]);
});
