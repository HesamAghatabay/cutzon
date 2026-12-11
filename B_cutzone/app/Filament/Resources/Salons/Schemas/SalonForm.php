<?php

namespace App\Filament\Resources\Salons\Schemas;

use App\Models\Salon;
use DateTimeZone;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class SalonForm
{
    public static function configure(Schema $schema): Schema
    {
        $zones = DateTimeZone::listIdentifiers();

        return $schema
            ->components([
                TextInput::make('public_id')
                    ->label('شناسه عمومی')
                    ->disabled()
                    ->dehydrated(false)
                    ->visibleOn('edit'),
                TextInput::make('name')
                    ->label('نام سالن')
                    ->required()
                    ->maxLength(150),
                TextInput::make('slug')
                    ->label('نشانی (انگلیسی)')
                    ->helperText('در آدرس صفحه‌ی سالن استفاده می‌شود، مثلاً barber-ali')
                    ->required()
                    ->maxLength(150)
                    ->alphaDash()
                    ->unique(ignoreRecord: true),
                Select::make('city_id')
                    ->label('شهر')
                    ->relationship('city', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                Select::make('timezone')
                    ->label('منطقه‌ی زمانی')
                    ->options(array_combine($zones, $zones))
                    ->searchable()
                    ->default('Asia/Tehran')
                    ->required(),
                Select::make('status')
                    ->label('وضعیت')
                    ->options(self::statuses())
                    ->default(Salon::STATUS_PENDING)
                    ->required(),
            ]);
    }

    /**
     * @return array<string, string>
     */
    public static function statuses(): array
    {
        return [
            Salon::STATUS_PENDING => 'در انتظار',
            Salon::STATUS_ACTIVE => 'فعال',
            Salon::STATUS_SUSPENDED => 'تعلیق',
        ];
    }
}
