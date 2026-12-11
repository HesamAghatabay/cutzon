<?php

namespace App\Filament\Resources\ShiftTemplates\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class ShiftTemplateForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('نام قالب (مثلاً صبح)')
                    ->required()
                    ->maxLength(100),
                TimePicker::make('start_time')
                    ->label('شروع')
                    ->seconds(false)
                    ->required(),
                TimePicker::make('end_time')
                    ->label('پایان')
                    ->seconds(false)
                    ->required()
                    ->after('start_time'),
                Toggle::make('is_active')
                    ->label('فعال')
                    ->default(true),
            ]);
    }
}
