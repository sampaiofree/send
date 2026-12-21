<?php

namespace App\Filament\Pages;

use App\Services\Audit\ActivityRecorder;
use Filament\Auth\Pages\EditProfile;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Password;

class AccountProfile extends EditProfile
{
    use HasUnsavedDataChangesAlert;

    private bool $saved = false;

    public function mount(): void
    {
        parent::mount();
        $this->rememberData();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Dados pessoais')->compact()->icon('heroicon-o-user')->schema([
                $this->getNameFormComponent(),
                $this->getEmailFormComponent(),
            ]),
            Section::make('Alterar senha')->compact()->icon('heroicon-o-lock-closed')->schema([
                $this->getPasswordFormComponent(),
                $this->getPasswordConfirmationFormComponent(),
                $this->getCurrentPasswordFormComponent(),
            ]),
        ]);
    }

    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()->disabled()->dehydrated(false);
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()->rule(Password::min(12))->maxLength(72)->rule(function () {
            return function (string $attribute, mixed $value, \Closure $fail) {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('A senha deve ter no máximo 72 bytes.');
                }
            };
        });
    }

    protected function handleRecordUpdate(Model $record, #[\SensitiveParameter] array $data): Model
    {
        unset($data['email']);
        $updated = parent::handleRecordUpdate($record, $data);
        app(ActivityRecorder::class)->authentication($record, 'account.profile_updated', 'web');

        $this->saved = true;

        return $updated;
    }

    public function save(): void
    {
        try {
            parent::save();
        } finally {
            $this->data['password'] = null;
            $this->data['passwordConfirmation'] = null;
            $this->data['currentPassword'] = null;
            if ($this->saved) {
                $this->rememberData();
            }
        }
    }
}
