<?php

namespace App\Filament\Pages\Auth;

use App\Exceptions\OtpException;
use App\Exceptions\SmsException;
use App\Models\User;
use App\Services\OtpService;
use App\Support\PhoneNumber;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Actions\Action;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * Panel login with phone number and SMS code (two steps) instead of email and password.
 */
class OtpLogin extends Login
{
    #[Locked]
    public bool $codeSent = false;

    #[Locked]
    public ?string $pendingPhone = null;

    #[Exposed]
    public function authenticate(): ?LoginResponse
    {
        try {
            $this->rateLimit(10);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return null;
        }

        $data = $this->form->getState();

        if ($this->codeSent) {
            return $this->verifyCode((string) ($data['code'] ?? ''));
        }

        $phone = PhoneNumber::normalize((string) ($data['phone'] ?? ''));

        if ($phone === null) {
            $this->throwFieldError('data.phone', 'شماره موبایل معتبر نیست.');
        }

        return $this->sendCode($phone);
    }

    /**
     * A code is only sent to a number that may enter this panel. The answer is the same for every number,
     * so the page does not reveal which numbers are allowed.
     */
    private function sendCode(string $phone): ?LoginResponse
    {
        $user = User::query()->where('phone', $phone)->first();

        if ($user !== null && $user->canAccessPanel(Filament::getCurrentOrDefaultPanel())) {
            try {
                app(OtpService::class)->request($phone);
            } catch (OtpException $e) {
                $this->throwFieldError('data.phone', $e->getMessage());
            } catch (SmsException) {
                $this->throwFieldError('data.phone', 'ارسال پیامک ممکن نشد. کمی بعد دوباره تلاش کنید.');
            }
        }

        $this->pendingPhone = $phone;
        $this->codeSent = true;
        $this->data['phone'] = $phone;
        $this->data['code'] = null;

        Notification::make()
            ->title('اگر این شماره مجاز باشد، کد تأیید برایش ارسال شد.')
            ->success()
            ->send();

        return null;
    }

    private function verifyCode(string $code): ?LoginResponse
    {
        if ($this->pendingPhone === null) {
            $this->backToPhone();

            return null;
        }

        try {
            $user = app(OtpService::class)->verify($this->pendingPhone, $code, register: false);
        } catch (OtpException $e) {
            $this->throwFieldError('data.code', $e->getMessage());
        }

        if (! $user->canAccessPanel(Filament::getCurrentOrDefaultPanel())) {
            $this->throwFieldError('data.code', 'دسترسی به این پنل مجاز نیست.');
        }

        Filament::auth()->login($user);

        session()->regenerate();

        return app(LoginResponse::class);
    }

    protected function backToPhone(): void
    {
        $this->codeSent = false;
        $this->pendingPhone = null;
        $this->data['code'] = null;
    }

    protected function throwFieldError(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('phone')
                    ->label('شماره موبایل')
                    ->tel()
                    ->required()
                    ->autocomplete('tel')
                    ->autofocus()
                    ->readOnly(fn (): bool => $this->codeSent),
                TextInput::make('code')
                    ->label('کد تأیید')
                    ->required()
                    ->autocomplete('one-time-code')
                    ->extraInputAttributes(['inputmode' => 'numeric'])
                    ->visible(fn (): bool => $this->codeSent),
            ]);
    }

    protected function getAuthenticateFormAction(): Action
    {
        return Action::make('authenticate')
            ->label($this->codeSent ? 'ورود' : 'ارسال کد')
            ->submit('authenticate');
    }

    protected function getFormActions(): array
    {
        $actions = [$this->getAuthenticateFormAction()];

        if ($this->codeSent) {
            $actions[] = Action::make('back')
                ->label('تغییر شماره')
                ->color('gray')
                ->action(function (): void {
                    $this->backToPhone();
                });
        }

        return $actions;
    }

    #[Unexposed]
    public function getHeading(): string | Htmlable | null
    {
        return 'ورود به پنل';
    }

    #[Unexposed]
    public function getSubheading(): string | Htmlable | null
    {
        return $this->codeSent
            ? 'کد تأیید را وارد کنید.'
            : 'شماره موبایل خود را وارد کنید.';
    }
}
