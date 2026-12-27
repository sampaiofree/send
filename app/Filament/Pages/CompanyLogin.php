<?php

namespace App\Filament\Pages;

use App\Filament\Support\FormErrors;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\InitialPassword;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Actions\Action;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class CompanyLogin extends Login
{
    #[Locked]
    public bool $firstAccess = false;

    #[Exposed]
    public function authenticate(): ?LoginResponse
    {
        try {
            if ($this->firstAccess) {
                return $this->setPersonalPassword();
            }
            $email = $this->data['email'] ?? null;
            $user = is_string($email) ? User::where('email', trim($email))->first() : null;
            if (! $user?->initial_password_hash) {
                return parent::authenticate();
            }

            try {
                $this->rateLimit(5);
            } catch (TooManyRequestsException $exception) {
                $this->getRateLimitedNotification($exception)?->send();

                return null;
            }

            $data = $this->form->getState();
            $challenge = app(Timebox::class)->call(fn () => app(InitialPassword::class)->begin($user, $data['password']),
                (int) config('auth.timebox_duration', 200_000));
            if (! $challenge) {
                app(ActivityRecorder::class)->authentication($user, 'auth.failed', 'web');
                $this->throwFailureValidationException();
            }
            $this->clearRateLimiter();
            session()->regenerate(true);
            session()->put('company_first_access.'.$this->getId(), $challenge);
            $this->firstAccess = true;
            $this->cacheSchema('form', null);
            $this->cacheSchema('content', null);
            $this->data = [];

            return null;
        } finally {
            unset($this->data['password'], $this->data['password_confirmation']);
        }
    }

    private function setPersonalPassword(): ?LoginResponse
    {
        $key = 'company_first_access.'.$this->getId();
        $data = $this->form->getState();
        try {
            $user = app(InitialPassword::class)->complete(session()->get($key, []), $data);
        } catch (ValidationException $failure) {
            throw FormErrors::forSchema($failure, $this->form);
        }
        session()->forget($key);
        $this->firstAccess = false;
        $this->cacheSchema('form', null);
        $this->cacheSchema('content', null);
        $this->data = ['email' => $user->email, 'password' => $data['password']];

        return parent::authenticate();
    }

    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        if (! $this->firstAccess) {
            return parent::form($schema);
        }

        return $schema->components([
            TextInput::make('password')->label('Nova senha')->password()->revealable()->autocomplete('new-password')
                ->required()->minLength(12)->maxLength(72)->helperText('Use pelo menos 12 caracteres.'),
            TextInput::make('password_confirmation')->label('Confirme a nova senha')->password()->revealable()
                ->autocomplete('new-password')->required()->same('password'),
        ]);
    }

    #[Unexposed]
    public function getHeading(): string|Htmlable
    {
        return $this->firstAccess ? 'Crie sua senha pessoal' : parent::getHeading();
    }

    protected function getAuthenticateFormAction(): Action
    {
        return $this->firstAccess ? Action::make('authenticate')->label('Salvar e entrar')->submit('authenticate')
            : parent::getAuthenticateFormAction();
    }

    protected function getFormActions(): array
    {
        return $this->firstAccess ? [$this->getAuthenticateFormAction(),
            Action::make('backToLogin')->label('Voltar ao login')->link()->url(route('filament.app.auth.login'))]
            : parent::getFormActions();
    }
}
