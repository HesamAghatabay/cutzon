<?php

namespace App\Filament\Resources\Wallets\Tables;

use App\Models\Payment;
use App\Models\User;
use App\Models\Wallet;
use App\Services\WalletService;
use App\Support\Jalali;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class WalletsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->columns([
                TextColumn::make('user.name')
                    ->label('نام')
                    ->placeholder('-')
                    ->searchable(),
                TextColumn::make('user.phone')
                    ->label('شماره موبایل')
                    ->searchable(),
                TextColumn::make('balance')
                    ->label('موجودی کل')
                    ->state(fn (Wallet $record): string => self::money($record->balance())),
                TextColumn::make('held')
                    ->label('بلوکه‌شده')
                    ->state(fn (Wallet $record): string => self::money($record->heldAmount())),
                TextColumn::make('available')
                    ->label('قابل استفاده')
                    ->state(fn (Wallet $record): string => self::money(app(WalletService::class)->available($record))),
            ])
            ->recordActions([
                Action::make('topUp')
                    ->label('شارژ دستی')
                    ->icon(Heroicon::OutlinedPlusCircle)
                    ->color('success')
                    ->visible(fn (Wallet $record): bool => $record->user?->status === User::STATUS_ACTIVE)
                    ->schema([
                        TextInput::make('amount')
                            ->label('مبلغ (تومان)')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->required(),
                    ])
                    ->requiresConfirmation()
                    ->action(function (Wallet $record, array $data): void {
                        $payment = Payment::create([
                            'user_id' => $record->user_id,
                            'gateway' => 'manual',
                            'amount' => (int) $data['amount'],
                            'status' => Payment::STATUS_PAID,
                            'gateway_ref' => 'manual:'.auth()->id().':'.Str::ulid(),
                            'paid_at' => now(),
                        ]);

                        app(WalletService::class)->topUp($payment);

                        Notification::make()
                            ->title('کیف پول شارژ شد.')
                            ->success()
                            ->send();
                    }),
            ]);
    }

    private static function money(int $amount): string
    {
        return Jalali::digits(number_format($amount)).' تومان';
    }
}
