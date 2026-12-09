<?php

namespace App\Filament\Resources\Salons\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class SalonForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('public_id')
                    ->required(),
                TextInput::make('name')
                    ->required(),
                TextInput::make('slug')
                    ->required(),
                Select::make('city_id')
                    ->relationship('city', 'name')
                    ->required(),
                TextInput::make('timezone')
                    ->required()
                    ->default('Asia/Tehran'),
                TextInput::make('status')
                    ->required()
                    ->default('pending'),
            ]);
    }
}
