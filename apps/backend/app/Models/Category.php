<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use InvalidArgumentException;

#[Fillable('name', 'slug', 'description', 'is_active', 'parent_id')]
class Category extends Model
{
    use HasFactory;
    use SoftDeletes;

    /**
     * The parent category.
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    /**
     * The direct child categories.
     */
    public function subCategories(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'category_id');
    }

    protected static function booted(): void
    {
        static::saving(function (Category $category): void {
            // Guarantee a URL-friendly slug for programmatic creation when the
            // application/form has not supplied one. Existing slugs (including
            // manually edited ones) are never overwritten here.
            if (blank($category->slug) && filled($category->name)) {
                $category->slug = static::generateUniqueSlug($category->name, $category->getKey());
            }

            // The database foreign key allows self links and cycles, so enforce
            // the hierarchy invariant at the model layer as a final safeguard.
            if (static::createsCircularReference($category->getKey(), $category->parent_id)) {
                throw new InvalidArgumentException(
                    'Kategori tidak dapat menjadi induk bagi dirinya sendiri atau membentuk hubungan siklus.'
                );
            }
        });
    }

    /**
     * Generate a URL-friendly slug that is unique across every category,
     * including soft-deleted records (the slug column has a global unique
     * index, so trashed slugs still occupy their value).
     */
    public static function generateUniqueSlug(string $name, int|string|null $ignoreId = null): string
    {
        $baseSlug = Str::slug($name);

        if ($baseSlug === '') {
            $baseSlug = 'kategori';
        }

        $slug = $baseSlug;
        $suffix = 1;

        while (
            static::withTrashed()
                ->where('slug', $slug)
                ->when(
                    $ignoreId !== null,
                    fn ($query) => $query->whereKeyNot($ignoreId),
                )
                ->exists()
        ) {
            $slug = "{$baseSlug}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }

    /**
     * Determine whether assigning $parentId as the parent of $categoryId would
     * create a self-reference or a circular relationship.
     */
    public static function createsCircularReference(
        int|string|null $categoryId,
        int|string|null $parentId,
    ): bool {
        if ($categoryId === null || $parentId === null) {
            return false;
        }

        $categoryId = (int) $categoryId;
        $parentId = (int) $parentId;

        if ($parentId === $categoryId) {
            return true;
        }

        return in_array($parentId, static::collectDescendantIds($categoryId), true);
    }

    /**
     * Get the IDs of every descendant (children, grandchildren, ...) of the
     * category. The whole adjacency list is read in a single query and the
     * tree is resolved in memory to avoid N+1 traversal.
     *
     * @return array<int, int>
     */
    public function descendantIds(): array
    {
        return static::collectDescendantIds($this->getKey());
    }

    /**
     * Resolve all descendant IDs for the given root category ID.
     *
     * @return array<int, int>
     */
    protected static function collectDescendantIds(int|string|null $rootId): array
    {
        if ($rootId === null) {
            return [];
        }

        $childrenByParent = static::query()
            ->select(['id', 'parent_id'])
            ->get()
            ->groupBy(fn (Category $category) => $category->parent_id ?? 0)
            ->map(fn ($categories) => $categories->pluck('id')->all())
            ->all();

        $descendantIds = [];
        $stack = $childrenByParent[(int) $rootId] ?? [];

        while ($stack !== []) {
            $id = (int) array_pop($stack);

            if (isset($descendantIds[$id])) {
                continue;
            }

            $descendantIds[$id] = $id;

            foreach ($childrenByParent[$id] ?? [] as $childId) {
                $stack[] = $childId;
            }
        }

        return array_values($descendantIds);
    }
}
