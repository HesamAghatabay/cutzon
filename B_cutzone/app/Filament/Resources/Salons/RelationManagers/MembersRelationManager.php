<?php

namespace App\Filament\Resources\Salons\RelationManagers;

use App\Models\User;
use App\Support\PhoneNumber;
use Closure;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class MembersRelationManager extends RelationManager
{
    protected static string $relationship = 'members';

    protected static ?string $title = 'اعضا (صاحب سالن و آرایشگران)';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('user_id')
                    ->label('کاربر')
                    ->relationship('user', 'phone')
                    ->getOptionLabelFromRecordUsing(fn (User $record): string => trim(($record->name ?: '').' '.$record->phone))
                    ->searchable(['phone', 'name'])
                    ->required()
                    ->createOptionForm([
                        TextInput::make('phone')
                            ->label('شماره موبایل')
                            ->tel()
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn ($state, $set) => $set('phone', PhoneNumber::normalize((string) $state) ?? $state))
                            ->rule(fn () => function (string $attribute, $value, Closure $fail): void {
                                if (PhoneNumber::normalize((string) $value) === null) {
                                    $fail('شماره موبایل معتبر نیست.');
                                }
                            })
                            ->unique(table: 'users', column: 'phone'),
                        TextInput::make('name')
                            ->label('نام')
                            ->maxLength(100),
                        TextInput::make('password')
                            ->label('رمز عبور اولیه')
                            ->password()
                            ->revealable()
                            ->required()
                            ->minLength(8),
                    ])
                    ->createOptionUsing(function (array $data): int {
                        return User::create([
                            'phone' => PhoneNumber::normalize((string) $data['phone']) ?? $data['phone'],
                            'name' => $data['name'] ?? null,
                            'password' => $data['password'],
                            'status' => User::STATUS_ACTIVE,
                        ])->getKey();
                    }),
                Toggle::make('is_owner')
                    ->label('صاحب سالن'),
                Toggle::make('is_barber')
                    ->label('آرایشگر')
                    ->live(),
                Select::make('free_cancel_hours')
                    ->label('مهلت لغو رایگان')
                    ->options([
                        2 => '۲ ساعت قبل',
                        4 => '۴ ساعت قبل',
                        6 => '۶ ساعت قبل',
                        24 => 'یک روز قبل',
                    ])
                    ->visible(fn ($get): bool => (bool) $get('is_barber')),
                Select::make('shiftTemplates')
                    ->label('قالب‌های زمانی مجاز')
                    ->relationship('shiftTemplates', 'name')
                    ->multiple()
                    ->preload()
                    ->visible(fn ($get): bool => (bool) $get('is_barber')),
                Select::make('status')
                    ->label('وضعیت')
                    ->options([
                        'active' => 'فعال',
                        'inactive' => 'غیرفعال',
                    ])
                    ->default('active')
                    ->required(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')
                    ->label('نام')
                    ->placeholder('-')
                    ->searchable(),
                TextColumn::make('user.phone')
                    ->label('شماره موبایل')
                    ->searchable(),
                IconColumn::make('is_owner')
                    ->label('صاحب')
                    ->boolean(),
                IconColumn::make('is_barber')
                    ->label('آرایشگر')
                    ->boolean(),
                TextColumn::make('free_cancel_hours')
                    ->label('لغو رایگان (ساعت)')
                    ->placeholder('-'),
                TextColumn::make('shiftTemplates.name')
                    ->label('قالب‌ها')
                    ->badge(),
                TextColumn::make('status')
                    ->label('وضعیت')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'active' ? 'فعال' : 'غیرفعال')
                    ->color(fn (string $state): string => $state === 'active' ? 'success' : 'gray'),
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
