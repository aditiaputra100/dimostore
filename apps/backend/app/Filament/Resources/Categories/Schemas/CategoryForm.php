<?php

namespace App\Filament\Resources\Categories\Schemas;

use App\Models\Category;
use Closure;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class CategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi kategori')
                    ->description('Kolom dengan tanda * wajib diisi')
                    ->schema([
                        Grid::make()
                            ->columns([
                                'sm' => 2,
                            ])
                            ->schema([
                                TextInput::make('name')
                                    ->label('Nama kategori')
                                    ->placeholder('Perlengkapan kerja')
                                    ->autocapitalize()
                                    ->maxLength(150)
                                    ->required()
                                    ->live(debounce: 500)
                                    ->afterStateUpdated(
                                        function (Set $set, ?string $state, ?Category $record): void {
                                            if (blank($state)) {
                                                return;
                                            }

                                            $set('slug', Category::generateUniqueSlug(
                                                $state,
                                                $record?->getKey(),
                                            ));
                                        },
                                    ),
                                TextInput::make('slug')
                                    ->placeholder('perlengkapan-kerja')
                                    ->helperText('Otomatis dari nama, tetapi dapat diedit.')
                                    // Use the table directly (instead of the Eloquent
                                    // model query) so soft-deleted slugs are also
                                    // considered, while the current record is ignored
                                    // on updates.
                                    ->unique(
                                        table: (new Category)->getTable(),
                                        column: 'slug',
                                        ignoreRecord: true,
                                    )
                                    ->maxLength(180)
                                    ->required(),
                                Select::make('parent_id')
                                    ->label('Kategori induk')
                                    ->helperText('Opsional. Biarkan kosong untuk kategori utama.')
                                    ->relationship(
                                        name: 'category',
                                        titleAttribute: 'name',
                                        modifyQueryUsing: function (Builder $query, ?Category $record): Builder {
                                            if ($record?->getKey()) {
                                                $query->whereKeyNot($record->getKey());

                                                $descendantIds = $record->descendantIds();

                                                if ($descendantIds !== []) {
                                                    $query->whereNotIn('id', $descendantIds);
                                                }
                                            }

                                            return $query;
                                        },
                                    )
                                    ->rules([
                                        fn (?Category $record): Closure => function (
                                            string $attribute,
                                            mixed $value,
                                            Closure $fail,
                                        ) use ($record): void {
                                            if (blank($value)) {
                                                return;
                                            }

                                            if (Category::createsCircularReference(
                                                $record?->getKey(),
                                                $value,
                                            )) {
                                                $fail('Kategori induk tidak boleh merupakan kategori itu sendiri atau subkategorinya.');
                                            }
                                        },
                                    ]),
                                Radio::make('is_active')
                                    ->label('Status')
                                    ->options([
                                        true => 'Aktif',
                                        false => 'Nonaktif',
                                    ])
                                    ->default(true)
                                    ->helperText('Kategori nonaktif tidak ditampilkan di toko.')
                                    ->inline()
                                    ->required(),
                            ]),
                    ])
                    ->columnSpanFull(),
            ]);
    }
}
