<?php

namespace App\Filament\Resources\Salons;

use App\Filament\Resources\Salons\Pages\CreateSalon;
use App\Filament\Resources\Salons\Pages\EditSalon;
use App\Filament\Resources\Salons\Pages\ListSalons;
use App\Filament\Resources\Salons\Pages\ViewSalon;
use App\Filament\Resources\Salons\RelationManagers\MembersRelationManager;
use App\Filament\Resources\Salons\Schemas\SalonForm;
use App\Filament\Resources\Salons\Schemas\SalonInfolist;
use App\Filament\Resources\Salons\Tables\SalonsTable;
use App\Models\Salon;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class SalonResource extends Resource
{
    protected static ?string $model = Salon::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'سالن';

    protected static ?string $pluralModelLabel = 'سالن‌ها';

    protected static ?string $navigationLabel = 'سالن‌ها';

    public static function form(Schema $schema): Schema
    {
        return SalonForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return SalonInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SalonsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            MembersRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSalons::route('/'),
            'create' => CreateSalon::route('/create'),
            'view' => ViewSalon::route('/{record}'),
            'edit' => EditSalon::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
