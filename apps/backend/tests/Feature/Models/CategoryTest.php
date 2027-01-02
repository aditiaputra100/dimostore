<?php

use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('can creates a category record in database', function() {
    $electronics = Category::create([
        'name' => 'Electronics',
        'slug' => 'electronics',
    ]);

    expect($electronics->exists())->toBeTrue();

    $this->assertDatabaseHas('categories', [
        'id' => $electronics->id,
        'name' => 'Electronics',
        'slug' => 'electronics',
        'is_active' => true,
        'description' => null,
        'parent_id' => null,
    ]);
});

it('can updates a category record in database', function() {
    $category = Category::create([
        'name' => 'Electronics',
        'slug' => 'electronics',
    ]);

    expect($category->exists())->toBeTrue();

    Category::where('name', 'Electronics')
        ->update([
            'name' => 'Furniture',
            'slug' => 'furniture',
            'is_active' => false
        ]);

    $furniture = Category::find(1);

    expect($furniture->exists())->toBeTrue();

    $this->assertDatabaseHas('categories', [
        'id' => $furniture->id,
        'name' => 'Furniture',
        'slug' => 'furniture',
        'is_active' => false,
        'description' => null,
        'parent_id' => null,
    ]);
});

it('can deletes a category record in database', function() {
    $category = Category::create([
        'name' => 'Electronics',
        'slug' => 'electronics',
    ]);

    expect($category->exists())->toBeTrue();

    Category::where('id', 1)
        ->delete();

    $electronic = Category::withTrashed()
        ->where('id', 1)
        ->first();
    
    expect($electronic->exists())->toBeFalse();
});

it('can get a sub category record in database', function() {
    $electronics = Category::create([
        'name' => 'Electronics',
        'slug' => 'electronics',
    ]);

    $homeApliance = Category::create([
        'name' => 'Home Appliances',
        'slug' => 'home-appliances',
    ]);

    $gadget = Category::create([
        'name' => 'Gadget',
        'slug' => 'gadget',
    ]);

    $electronics->subCategories()->saveMany([
        $homeApliance,
        $gadget
    ]);

    expect($electronics->exists())->toBeTrue();
    expect($homeApliance->exists())->toBeTrue();
    expect($gadget->exists())->toBeTrue();

    $countSubCategory = $electronics->subCategories()->count();

    expect($countSubCategory)->toBe(2);
});

