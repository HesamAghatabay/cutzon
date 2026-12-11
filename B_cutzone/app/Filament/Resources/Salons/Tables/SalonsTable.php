<?php

namespace App\Filament\Resources\Salons\Tables;

use App\Filament\Resources\Salons\Schemas\SalonForm;
use App\Models\Salon;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class SalonsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('نام سالن')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('city.name')
                    ->label('شهر')
                    ->sortable(),
                TextColumn::make('slug')
                    ->label('نشانی')
                    ->searchable(),
                TextColumn::make('status')
                    ->label('وضعیت')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => SalonForm::statuses()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        Salon::STATUS_ACTIVE => 'success',
                        Salon::STATUS_PENDING => 'warning',
                        Salon::STATUS_SUSPENDED => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('public_id')
                    ->label('شناسه عمومی')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label('ایجاد')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->label('وضعیت')
                    ->options(SalonForm::statuses()),
                SelectFilter::make('city_id')
                    ->label('شهر')
                    ->relationship('city', 'name'),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
