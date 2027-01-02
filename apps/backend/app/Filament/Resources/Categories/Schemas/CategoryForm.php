<?php

namespace App\Filament\Resources\Categories\Schemas;

use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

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
                                    ->required(),
                                TextInput::make('slug')
                                    ->placeholder('perlengkapan-kerja')
                                    ->helperText('Otomatis dari nama, tetapi dapat diedit.')
                                    ->unique()
                                    ->maxLength(180)
                                    ->required(),
                                Select::make('parent_id')
                                    ->label('Kategori induk')
                                    ->helperText('Opsional. Biarkan kosong untuk kategori utama.')
                                    ->relationship(name: 'category', titleAttribute: 'name'),
                                Radio::make('is_active')
                                    ->label('Status')
                                    ->options([
                                        true => 'Aktif',
                                        false => 'Nonaktif'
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
