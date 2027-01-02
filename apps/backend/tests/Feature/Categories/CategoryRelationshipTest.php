<?php

use App\Models\Category;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Self-referencing relationship: parent (category) <-> children (subCategories)
|--------------------------------------------------------------------------
*/

it('stores null parent_id for a top-level category', function () {
    $category = Category::factory()->create();

    expect($category->parent_id)->toBeNull()
        ->and($category->category)->toBeNull();

    $this->assertDatabaseHas('categories', [
        'id' => $category->id,
        'parent_id' => null,
    ]);
});

it('creates a child category linked to exactly one parent', function () {
    $parent = Category::factory()->create([
        'name' => 'Electronics',
        'slug' => 'electronics',
    ]);

    $child = Category::factory()->childOf($parent)->create([
        'name' => 'Gadgets',
        'slug' => 'gadgets',
    ]);

    expect($child->parent_id)->toBe($parent->id)
        ->and($child->category)->toBeInstanceOf(Category::class)
        ->and($child->category->is($parent))->toBeTrue();

    $this->assertDatabaseHas('categories', [
        'id' => $child->id,
        'parent_id' => $parent->id,
    ]);
});

it('returns all children through the subCategories relationship', function () {
    $parent = Category::factory()->create();
    $children = Category::factory()
        ->count(3)
        ->childOf($parent)
        ->create();

    $parent->refresh();

    expect($parent->subCategories)->toHaveCount(3);

    $parent->subCategories->each(
        fn (Category $child) => expect($child->parent_id)->toBe($parent->id)
    );

    expect($parent->subCategories->pluck('id')->all())
        ->toEqualCanonicalizing($children->pluck('id')->all());
});

it('loads the parent through the category relationship', function () {
    $parent = Category::factory()->create(['name' => 'Books', 'slug' => 'books']);
    $child = Category::factory()->childOf($parent)->create();

    $loadedParent = $child->category;

    expect($loadedParent)->not->toBeNull()
        ->and($loadedParent->id)->toBe($parent->id)
        ->and($loadedParent->name)->toBe('Books');
});

it('supports a nested parent-child-grandchild hierarchy', function () {
    $root = Category::factory()->create(['slug' => 'root']);
    $middle = Category::factory()->childOf($root)->create(['slug' => 'middle']);
    $leaf = Category::factory()->childOf($middle)->create(['slug' => 'leaf']);

    expect($leaf->category->is($middle))->toBeTrue()
        ->and($middle->category->is($root))->toBeTrue()
        ->and($root->subCategories)->toHaveCount(1)
        ->and($root->subCategories->first()->is($middle))->toBeTrue()
        ->and($middle->subCategories)->toHaveCount(1)
        ->and($middle->subCategories->first()->is($leaf))->toBeTrue();

    // The root only has a direct relationship to its immediate child.
    expect($root->subCategories->contains($leaf))->toBeFalse();
});

it('returns an empty collection for a category without children', function () {
    $category = Category::factory()->create();

    expect($category->subCategories)->toBeEmpty()
        ->and($category->subCategories()->count())->toBe(0);
});

it('can associate children through the relationship method', function () {
    $parent = Category::factory()->create();

    $child = $parent->subCategories()->create([
        'name' => 'Created Via Relation',
        'slug' => 'created-via-relation',
        'is_active' => true,
    ]);

    expect($child)->toBeInstanceOf(Category::class)
        ->and($child->parent_id)->toBe($parent->id);

    $this->assertDatabaseHas('categories', [
        'id' => $child->id,
        'parent_id' => $parent->id,
    ]);
});

it('can reassign a child to a different parent', function () {
    $firstParent = Category::factory()->create(['slug' => 'first-parent']);
    $secondParent = Category::factory()->create(['slug' => 'second-parent']);
    $child = Category::factory()->childOf($firstParent)->create(['slug' => 'movable-child']);

    $child->category()->associate($secondParent);
    $child->save();

    expect($child->fresh()->parent_id)->toBe($secondParent->id)
        ->and($firstParent->subCategories()->count())->toBe(0)
        ->and($secondParent->subCategories()->count())->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Delete behaviour & referential integrity
|--------------------------------------------------------------------------
*/

it('keeps parent_id on children when a parent is soft deleted', function () {
    $parent = Category::factory()->create(['slug' => 'soft-parent']);
    $child = Category::factory()->childOf($parent)->create(['slug' => 'soft-child']);

    $parent->delete();
    $child->refresh();

    expect($parent->trashed())->toBeTrue()
        ->and($child->parent_id)->toBe($parent->id);

    // The default relationship applies the SoftDeletingScope, so the
    // trashed parent is hidden until withTrashed() is used.
    expect($child->category)->toBeNull()
        ->and($child->category()->withTrashed()->first())->not->toBeNull()
        ->and($child->category()->withTrashed()->first()->id)->toBe($parent->id);

    // The hasMany side is driven by parent_id only, so children remain countable
    // on the in-memory (trashed) parent instance.
    expect($parent->subCategories()->count())->toBe(1);

    $this->assertSoftDeleted('categories', ['id' => $parent->id]);
    $this->assertDatabaseHas('categories', [
        'id' => $child->id,
        'parent_id' => $parent->id,
        'deleted_at' => null,
    ]);
});

it('does not remove the parent when one of its children is soft deleted', function () {
    $parent = Category::factory()->create();
    $child = Category::factory()->childOf($parent)->create();

    $child->delete();

    expect($parent->fresh())->not->toBeNull()
        ->and($parent->subCategories()->count())->toBe(0)
        ->and($parent->subCategories()->withTrashed()->count())->toBe(1);

    $this->assertSoftDeleted('categories', ['id' => $child->id]);
});

it('blocks force deleting a parent that still has children because of the foreign key', function () {
    // Migration: parent_id is nullable and constrained("categories") with the
    // default RESTRICT/NO ACTION behaviour. There is no cascade.
    $parent = Category::factory()->create(['slug' => 'restrict-parent']);
    $child = Category::factory()->childOf($parent)->create(['slug' => 'restrict-child']);

    expect(fn () => $parent->forceDelete())->toThrow(QueryException::class);

    // Both rows must remain physically present after the failed delete.
    expect(Category::withTrashed()->find($parent->id))->not->toBeNull()
        ->and(Category::withTrashed()->find($child->id))->not->toBeNull();

    $this->assertDatabaseHas('categories', [
        'id' => $parent->id,
        'parent_id' => null,
        'deleted_at' => null,
    ]);
    $this->assertDatabaseHas('categories', [
        'id' => $child->id,
        'parent_id' => $parent->id,
    ]);
});

it('can force delete a parent once its children have been force deleted', function () {
    $parent = Category::factory()->create(['slug' => 'removable-parent']);
    $child = Category::factory()->childOf($parent)->create(['slug' => 'removable-child']);

    $child->forceDelete();
    $parent->forceDelete();

    expect(Category::withTrashed()->find($parent->id))->toBeNull()
        ->and(Category::withTrashed()->find($child->id))->toBeNull();
});

/*
|--------------------------------------------------------------------------
| Self-reference & circular relationship protection
|
| The database foreign key alone permits self links and cycles, so the
| application layer must guard the hierarchy. These tests cover the model
| integrity guard; the Filament form validation is covered in CategoryCrudTest.
|--------------------------------------------------------------------------
*/

it('rejects assigning a category as its own parent at the model level', function () {
    $category = Category::factory()->create(['slug' => 'self-parent']);

    expect(fn () => $category->update(['parent_id' => $category->id]))
        ->toThrow(InvalidArgumentException::class);

    expect($category->fresh()->parent_id)->toBeNull();
});

it('rejects creating a circular parent relationship at the model level', function () {
    $parent = Category::factory()->create(['slug' => 'cycle-a']);
    $child = Category::factory()->childOf($parent)->create(['slug' => 'cycle-b']);

    // Attempt to make the ancestor a child of its own descendant.
    expect(fn () => $parent->update(['parent_id' => $child->id]))
        ->toThrow(InvalidArgumentException::class);

    expect($parent->fresh()->parent_id)->toBeNull()
        ->and($child->fresh()->parent_id)->toBe($parent->id);
});

it('provides the descendant id list for a category', function () {
    $root = Category::factory()->create(['slug' => 'desc-root']);
    $child = Category::factory()->childOf($root)->create(['slug' => 'desc-child']);
    $grandchild = Category::factory()->childOf($child)->create(['slug' => 'desc-grand']);
    $unrelated = Category::factory()->create(['slug' => 'desc-other']);

    $descendantIds = $root->descendantIds();

    expect($descendantIds)->toContain($child->id, $grandchild->id)
        ->not->toContain($root->id, $unrelated->id);
});

it('still allows moving a category under an unrelated parent', function () {
    $parent = Category::factory()->create(['slug' => 'valid-parent']);
    $other = Category::factory()->create(['slug' => 'valid-other']);
    $category = Category::factory()->childOf($parent)->create(['slug' => 'valid-move']);

    $category->update(['parent_id' => $other->id]);

    expect($category->fresh()->parent_id)->toBe($other->id);
});
