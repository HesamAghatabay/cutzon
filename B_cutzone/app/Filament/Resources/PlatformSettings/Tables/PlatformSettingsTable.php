<?php

namespace App\Filament\Resources\PlatformSettings\Tables;

use App\Filament\Resources\PlatformSettings\PlatformSettingResource;
use App\Models\PlatformSetting;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Table;

class PlatformSettingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('description')
                    ->label('تنظیم')
                    ->state(fn (PlatformSetting $record): string => PlatformSettingResource::descriptions()[$record->key] ?? $record->key),
                TextColumn::make('key')
                    ->label('کلید')
                    ->color('gray')
                    ->fontFamily('mono'),
                TextInputColumn::make('value')
                    ->label('مقدار')
                    ->type('number')
                    ->rules(['required', 'integer', 'min:0']),
            ])
            ->defaultSort('key')
            ->paginated(false);
    }
}
