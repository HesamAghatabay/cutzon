<?php

namespace App\Filament\Pages\Auth;

use App\Support\PhoneNumber;
use Filament\Auth\Pages\Login;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Panel login with phone number and password. It reuses Filament's own login flow
 * (rate limit, timing protection, panel access check) and only swaps the identifier.
 */
class PasswordLogin extends Login
{
    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        // No "remember me": the users table has no remember_token column.
        return $schema
            ->components([
                $this->getEmailFormComponent(),
                $this->getPasswordFormComponent(),
            ]);
    }

    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('phone')
            ->label('شماره موبایل')
            ->required()
            ->autocomplete('tel')
            ->extraInputAttributes(['inputmode' => 'tel', 'dir' => 'ltr'])
            ->dehydrateStateUsing(fn($state) => PhoneNumber::normalize((string) $state) ?? $state)
            ->rule(fn() => function (string $attribute, $value, \Closure $fail): void {
                if (PhoneNumber::normalize((string) $value) === null) {
                    $fail('شماره موبایل معتبر نیست.');
                }
            })
            ->autofocus();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        $phone = (string) ($data['phone'] ?? '');

        return [
            'phone' => PhoneNumber::normalize($phone) ?? $phone,
            'password' => $data['password'],
        ];
    }

    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages([
            'data.phone' => 'شماره موبایل یا رمز عبور اشتباه است.',
        ]);
    }
}
