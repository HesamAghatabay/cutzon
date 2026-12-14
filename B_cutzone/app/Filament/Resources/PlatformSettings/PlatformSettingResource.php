<?php

namespace App\Filament\Resources\PlatformSettings;

use App\Filament\Resources\PlatformSettings\Pages\ListPlatformSettings;
use App\Filament\Resources\PlatformSettings\Tables\PlatformSettingsTable;
use App\Models\PlatformSetting;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class PlatformSettingResource extends Resource
{
    protected static ?string $model = PlatformSetting::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $modelLabel = 'تنظیم';

    protected static ?string $pluralModelLabel = 'تنظیمات پلتفرم';

    protected static ?string $navigationLabel = 'تنظیمات پلتفرم';

    /**
     * Persian description of each setting key.
     *
     * @return array<string, string>
     */
    public static function descriptions(): array
    {
        return [
            'booking_commission_amount' => 'کمیسیون هر رزرو (تومان)',
            'no_show_penalty_amount' => 'مبلغ جریمه‌ی عدم حضور (تومان)',
            'min_wallet_balance' => 'حداقل موجودی کیف پول برای رزرو (تومان)',
            'default_free_cancel_hours' => 'مهلت پیش‌فرض لغو رایگان (ساعت)',
            'no_show_window_hours' => 'مهلت ثبت عدم حضور پس از پایان نوبت (ساعت)',
            'schedule_edit_deadline_hours' => 'مهلت ویرایش تایم‌ها قبل از شروع نوبت (ساعت)',
        ];
    }

    public static function table(Table $table): Table
    {
        return PlatformSettingsTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPlatformSettings::route('/'),
        ];
    }
}
