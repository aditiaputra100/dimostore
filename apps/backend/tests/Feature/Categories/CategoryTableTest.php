<?php

use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\Categories\Pages\ViewCategory;
use App\Models\Category;
use Database\Factories\AdminFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(AdminFactory::new()->create());
});

/*
|--------------------------------------------------------------------------
| List table
|--------------------------------------------------------------------------
*/

it('displays all parent and child categories in the table', function () {
    $parent = Category::factory()->create(['name' => 'Induk', 'slug' => 'induk']);
    $children = Category::factory()
        ->count(2)
        ->childOf($parent)
        ->create();

    Livewire::test(ListCategories::class)
        ->assertOk()
        ->assertCanSeeTableRecords(collect([$parent, ...$children]))
        ->assertCountTableRecords(3);
});

it('exposes the configured columns and no parent column', function () {
    Livewire::test(ListCategories::class)
        ->assertTableColumnExists('name')
        ->assertTableColumnExists('slug')
        ->assertTableColumnExists('is_active')
        // The parent relationship is intentionally not shown as a column.
        ->assertTableColumnDoesNotExist('parent_id');
});

it('uses the required page heading and description', function () {
    $component = Livewire::test(ListCategories::class);
    $page = $component->instance();

    expect($page->getHeading())->toBe('Kategori')
        ->and($page->getSubheading())->toBe('Atur struktur kategori yang tampil di toko.');

    $component
        ->assertSee('Kategori')
        ->assertSee('Atur struktur kategori yang tampil di toko.');
});

it('enables a real loading skeleton wired to livewire table loading targets', function () {
    Category::factory()->count(3)->create();

    $component = Livewire::test(ListCategories::class);

    // The table must opt in to Filament's native loading skeleton.
    expect($component->instance()->getTable()->hasLoadingSkeleton())->toBeTrue();

    $html = $component->html();

    // The skeleton class is emitted through a real wire:loading directive and
    // targets actual table requests, instead of being a static fake animation.
    expect($html)
        ->toContain('fi-ta-content-loading')
        ->toContain('wire:target')
        ->toContain('tableSearch')
        ->toContain('tableFilters')
        ->toContain('gotoPage');
});

it('can search categories by name', function () {
    $match = Category::factory()->create([
        'name' => 'Kategori Yang Dicari',
        'slug' => 'kategori-dicari',
    ]);
    $other = Category::factory()->create([
        'name' => 'Kategori Lainnya',
        'slug' => 'kategori-lainnya',
    ]);

    Livewire::test(ListCategories::class)
        ->searchTable('Yang Dicari')
        ->assertCanSeeTableRecords(collect([$match]))
        ->assertCanNotSeeTableRecords(collect([$other]));
});

it('can search categories by slug', function () {
    $match = Category::factory()->create(['name' => 'Nama A', 'slug' => 'slug-spesifik-123']);
    $other = Category::factory()->create(['name' => 'Nama B', 'slug' => 'slug-lain-456']);

    Livewire::test(ListCategories::class)
        ->searchTable('slug-spesifik-123')
        ->assertCanSeeTableRecords(collect([$match]))
        ->assertCanNotSeeTableRecords(collect([$other]));
});

it('shows no records when the search has no matches', function () {
    Category::factory()->count(2)->create();

    Livewire::test(ListCategories::class)
        ->searchTable('tidak-akan-ada-xyz')
        ->assertCountTableRecords(0);
});

it('can filter only active categories', function () {
    $active = Category::factory()->create(['is_active' => true]);
    $inactive = Category::factory()->inactive()->create();

    Livewire::test(ListCategories::class)
        ->filterTable('is_active', true)
        ->assertCanSeeTableRecords(collect([$active]))
        ->assertCanNotSeeTableRecords(collect([$inactive]));
});

it('can filter only inactive categories', function () {
    $active = Category::factory()->create(['is_active' => true]);
    $inactive = Category::factory()->inactive()->create();

    Livewire::test(ListCategories::class)
        ->filterTable('is_active', false)
        ->assertCanSeeTableRecords(collect([$inactive]))
        ->assertCanNotSeeTableRecords(collect([$active]));
});

it('can reset the status filter', function () {
    Category::factory()->create(['is_active' => true]);
    Category::factory()->inactive()->create();

    Livewire::test(ListCategories::class)
        ->filterTable('is_active', false)
        ->assertCountTableRecords(1)
        ->resetTableFilters()
        ->assertCountTableRecords(2);
});

it('paginates records without losing or duplicating data across pages', function () {
    $all = Category::factory()->count(12)->create();

    $component = Livewire::test(ListCategories::class);

    // Total count spans every page and the default page size is 10.
    $component->assertCountTableRecords(12);
    $table = $component->instance()->getTable();
    expect($table->isPaginated())->toBeTrue()
        ->and($table->getDefaultPaginationPageOption())->toBe(10);

    // Determine the exact records rendered on page 1 from the paginator.
    $pageOneKeys = $table->getRecords()->modelKeys();
    expect($pageOneKeys)->toHaveCount(10);
    $pageOneRecords = Category::whereIn('id', $pageOneKeys)->get();

    $component->assertCanSeeTableRecords($pageOneRecords);

    // With 12 records and 10 per page, the remaining two must live on page 2,
    // regardless of the query's ordering.
    $remainingRecords = Category::whereNotIn('id', $pageOneKeys)->get();
    expect($remainingRecords)->toHaveCount(2);

    $component
        ->call('setPage', 2)
        ->assertOk()
        ->assertCountTableRecords(12)
        ->assertCanSeeTableRecords($remainingRecords)
        ->assertCanNotSeeTableRecords($pageOneRecords);

    // The union of both pages covers every record exactly once.
    $pageTwoKeys = $remainingRecords->modelKeys();
    $renderedKeys = collect($pageOneKeys)->merge($pageTwoKeys)->sort()->values()->all();
    $allKeys = collect($all->modelKeys())->sort()->values()->all();

    expect(array_intersect($pageOneKeys, $pageTwoKeys))->toBeEmpty()
        ->and($renderedKeys)->toEqual($allKeys);
});

/*
|--------------------------------------------------------------------------
| Bulk actions & soft delete visibility
|--------------------------------------------------------------------------
*/

it('can bulk delete selected categories through the table action', function () {
    $selected = Category::factory()->count(2)->create();
    $kept = Category::factory()->create();

    Livewire::test(ListCategories::class)
        ->callTableBulkAction('delete', $selected);

    foreach ($selected as $category) {
        $this->assertSoftDeleted('categories', ['id' => $category->id]);
    }

    expect(Category::count())->toBe(1)
        ->and(Category::first()->is($kept))->toBeTrue();
});

it('can bulk soft delete a parent from the table while its children stay linked', function () {
    $parent = Category::factory()->create(['slug' => 'induk-bulk']);
    $children = Category::factory()->count(2)->childOf($parent)->create();

    Livewire::test(ListCategories::class)
        ->callTableBulkAction('delete', collect([$parent]));

    $this->assertSoftDeleted('categories', ['id' => $parent->id]);

    foreach ($children as $child) {
        $this->assertDatabaseHas('categories', [
            'id' => $child->id,
            'parent_id' => $parent->id,
            'deleted_at' => null,
        ]);
    }

    // Children are still listed because they were not deleted.
    Livewire::test(ListCategories::class)
        ->assertCanSeeTableRecords($children);
});

it('hides soft deleted categories from the default list', function () {
    $active = Category::factory()->create();
    $trashed = Category::factory()->create();
    $trashed->delete();

    Livewire::test(ListCategories::class)
        ->assertCanSeeTableRecords(collect([$active]))
        ->assertCanNotSeeTableRecords(collect([$trashed]))
        ->assertCountTableRecords(1);
});

it('can show only trashed categories with the trashed filter', function () {
    $active = Category::factory()->create();
    $trashed = Category::factory()->create();
    $trashed->delete();

    // TrashedFilter: false => onlyTrashed, true => withTrashed, blank => withoutTrashed.
    Livewire::test(ListCategories::class)
        ->filterTable('trashed', false)
        ->assertCanSeeTableRecords(collect([$trashed]))
        ->assertCanNotSeeTableRecords(collect([$active]));
});

/*
|--------------------------------------------------------------------------
| Read detail (infolist) & relationship presentation
|--------------------------------------------------------------------------
*/

it('displays category details and the parent name on the view page', function () {
    $parent = Category::factory()->create([
        'name' => 'ParentCategory',
        'slug' => 'parent-category',
    ]);
    $child = Category::factory()->childOf($parent)->create([
        'name' => 'ChildCategory',
        'slug' => 'child-category',
    ]);

    Livewire::test(ViewCategory::class, ['record' => $child->id])
        ->assertOk()
        ->assertSee('ChildCategory')
        ->assertSee('child-category')
        // Renders the category.name (parent) relationship entry.
        ->assertSee('ParentCategory');
});
