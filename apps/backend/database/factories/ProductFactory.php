<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'sku' => 'SKU-'.fake()->unique()->numerify('########'),
            'name' => ucfirst(fake()->unique()->words(3, true)),
            'slug' => fake()->unique()->slug(3),
            'description' => fake()->optional()->paragraph(),
            'price' => fake()->randomFloat(2, 10000, 5000000),
            'stock' => fake()->numberBetween(0, 100),
            'main_image' => null,
            'is_active' => true,
        ];
    }

    /**
     * Indicate that the product is inactive.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    /**
     * Attach the given main image path to the product.
     */
    public function withMainImage(?string $path = null): static
    {
        return $this->state(fn (array $attributes) => [
            'main_image' => $path ?? 'products/'.fake()->uuid().'.jpg',
        ]);
    }
}
