<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Models\Product;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\RawJs;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi dasar')
                    ->description('Kolom dengan tanda * wajib diisi')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama produk')
                            ->placeholder('Contoh: Tumbler Rimba 500 ml')
                            ->autocapitalize()
                            ->maxLength(200)
                            ->required()
                            ->columnSpanFull()
                            ->live(debounce: 500)
                            ->afterStateUpdated(
                                function (Set $set, ?string $state, ?Product $record): void {
                                    if (blank($state)) {
                                        return;
                                    }

                                    $set('slug', Product::generateUniqueSlug($state, $record?->getKey()));
                                }
                            ),
                        TextInput::make('slug')
                            ->placeholder('Dibuat dari nama produk')
                            ->required()
                            ->unique(
                                table: (new Product)->getTable(),
                                column: 'slug',
                                ignoreRecord: true,
                            )
                            ->maxLength(220)
                            ->helperText('Otomatis dari nama, tetapi dapat diedit.')
                            ->columnSpanFull(),
                        TextInput::make('sku')
                            ->label('SKU')
                            ->placeholder('Contoh: DS-MN-002')
                            ->autocapitalize('characters')
                            ->extraInputAttributes(['class' => 'uppercase'])
                            ->maxLength(100)
                            ->required()
                            // Enforce uppercase on the server: the CSS class and
                            // autocapitalize attribute only affect the browser.
                            ->dehydrateStateUsing(
                                fn (?string $state): ?string => filled($state) ? mb_strtoupper($state) : $state,
                            )
                            ->columnSpan(1),
                        Select::make('category_id')
                            ->relationship('category', 'name')
                            ->label('Kategori')
                            ->placeholder('Pilih kategori')
                            ->required()
                            ->columnSpan(1),
                        Textarea::make('description')
                            ->label('Deskripsi')
                            ->columnSpanFull(),
                    ]),
                Section::make('Harga dan stok')
                    ->description('Harga menggunakan Rupiah (IDR).')
                    ->schema([
                        TextInput::make('price')
                            ->prefix('Rp')
                            ->numeric()
                            ->minValue(0)
                            ->mask(RawJs::make('$money($input, \',\', \'.\', 0)'))
                            ->stripCharacters('.')
                            ->inputMode('numeric')
                            ->required()
                            ->placeholder('Contoh: 129000'),
                        TextInput::make('stock')
                            ->integer()
                            ->minValue(0)
                            ->default(0)
                            ->required(),
                        Radio::make('is_active')
                            ->label('Status')
                            ->options([
                                true => 'Aktif',
                                false => 'Nonaktif',
                            ])
                            ->default(true)
                            ->helperText('Nonaktif tidak ditampilkan di toko.')
                            ->inline()
                            ->required(),
                    ]),
                Section::make('Gambar produk')
                    ->columns([
                        'sm' => 2,
                    ])
                    ->description('JPG, PNG, atau WebP · Maks. 5 MB per berkas.')
                    ->schema([
                        FileUpload::make('main_image')
                            ->label('Foto utama')
                            ->directory('products')
                            ->acceptedFileTypes([
                                'image/jpeg',
                                'image/png',
                                'image/webp',
                            ])
                            ->maxSize(5120)
                            ->required(),
                    ])
                    ->columnSpanFull(),
            ]);
    }
}
