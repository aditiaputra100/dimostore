<?php

namespace App\Filament\Resources\Categories\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\Layout\Grid;

class CategoryInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Informasi kategori')
                    ->description('')
                    ->columns([
                        'sm' => 2
                    ])
                    ->schema([
                        TextEntry::make('name')
                            ->label('Kategori'),
                        TextEntry::make('slug'),
                        TextEntry::make('category.name')
                            ->label('Kategori induk')
                            ->placeholder('-'),
                        TextEntry::make('is_active')
                            ->label('Status')
                            ->badge()
                            ->formatStateUsing(fn(bool $state) => $state ? 'Aktif' : 'Nonaktif'),
                    ])
                    ->columnSpanFull(),
                
            ]);
    }
}
