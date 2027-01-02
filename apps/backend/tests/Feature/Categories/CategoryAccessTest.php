<?php

use App\Filament\Resources\Categories\CategoryResource;
use App\Models\Category;
use App\Models\User;
use Database\Factories\AdminFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Panel authentication & authorisation
|
| The admin panel uses the "web" guard whose provider/model is App\Models\Admin
| (which implements FilamentUser). The storefront App\Models\User is a
| different authenticatable and must not access the admin panel.
|--------------------------------------------------------------------------
*/

it('redirects guests to the login page from the category list', function () {
    $this->get(CategoryResource::getUrl('index'))
        ->assertRedirectContains('/admin/login');
});

it('redirects guests to the login page from the create category page', function () {
    $this->get(CategoryResource::getUrl('create'))
        ->assertRedirectContains('/admin/login');
});

it('redirects guests to the login page from the edit category page', function () {
    $category = Category::factory()->create();

    $this->get(CategoryResource::getUrl('edit', ['record' => $category]))
        ->assertRedirectContains('/admin/login');
});

it('forbids an authenticated storefront user from accessing the admin category area', function () {
    // App\Models\User does not implement FilamentUser and the testing
    // environment is not "local", so Filament aborts with 403.
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(CategoryResource::getUrl('index'))
        ->assertForbidden();
});

it('allows an authenticated admin to access every category page', function () {
    $admin = AdminFactory::new()->create();
    $category = Category::factory()->create();

    $this->actingAs($admin);

    $this->get(CategoryResource::getUrl('index'))->assertOk();
    $this->get(CategoryResource::getUrl('create'))->assertOk();
    $this->get(CategoryResource::getUrl('view', ['record' => $category]))->assertOk();
    $this->get(CategoryResource::getUrl('edit', ['record' => $category]))->assertOk();
});

it('renders the required heading and description on the category page over http', function () {
    $admin = AdminFactory::new()->create();

    $response = $this->actingAs($admin)
        ->get(CategoryResource::getUrl('index'));

    $response->assertOk();
    $response->assertSeeText('Kategori');
    $response->assertSeeText('Atur struktur kategori yang tampil di toko.');
});
