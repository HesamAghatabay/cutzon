<?php

namespace App\Filament\Resources\ShiftTemplates;

use App\Filament\Resources\ShiftTemplates\Pages\CreateShiftTemplate;
use App\Filament\Resources\ShiftTemplates\Pages\EditShiftTemplate;
use App\Filament\Resources\ShiftTemplates\Pages\ListShiftTemplates;
use App\Filament\Resources\ShiftTemplates\Pages\ViewShiftTemplate;
use App\Filament\Resources\ShiftTemplates\Schemas\ShiftTemplateForm;
use App\Filament\Resources\ShiftTemplates\Schemas\ShiftTemplateInfolist;
use App\Filament\Resources\ShiftTemplates\Tables\ShiftTemplatesTable;
use App\Models\ShiftTemplate;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class ShiftTemplateResource extends Resource
{
    protected static ?string $model = ShiftTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'name';
    protected static ?string $navigationLabel = 'قالب های شیفت';
    protected static ?string $modelLabel = 'قالب های شیفت';
    protected static ?string $pluralModelLabel = 'قالب شیفت';

    public static function form(Schema $schema): Schema
    {
        return ShiftTemplateForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ShiftTemplateInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ShiftTemplatesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListShiftTemplates::route('/'),
            'create' => CreateShiftTemplate::route('/create'),
            'view' => ViewShiftTemplate::route('/{record}'),
            'edit' => EditShiftTemplate::route('/{record}/edit'),
        ];
    }
}
