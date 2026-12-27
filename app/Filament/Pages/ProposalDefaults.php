<?php

namespace App\Filament\Pages;

use App\Actions\Company\UpdateProposalDefaults;
use App\Enums\PermissionKey;
use App\Filament\Support\FormErrors;
use App\Filament\Support\ProposalCondition;
use App\Filament\Support\SettingsNotices;
use App\Models\TenantSetting;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ProposalDefaults extends Page
{
    use HasUnsavedDataChangesAlert;

    protected static ?string $slug = 'settings/proposal-defaults';

    protected static ?string $title = 'Padrões da proposta';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected string $view = 'filament.pages.proposal-defaults';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Gate::allows(PermissionKey::CompanyManage->value);
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->form->fill(TenantSetting::proposalDefaults());
        $this->rememberData();
    }

    public function getBreadcrumbs(): array
    {
        return [Overview::getUrl() => 'Visão geral', 'Configurações', static::$title];
    }

    public function getSubheading(): string
    {
        return 'Novas propostas recebem estes textos automaticamente. As propostas existentes mantêm os textos salvos.';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Textos padrão')->compact()->icon('heroicon-o-clipboard-document-list')
                ->description('Os padrões são opcionais. Na proposta, os dois textos são obrigatórios para a emissão.')
                ->schema([
                    Textarea::make('technical_scope')->label(ProposalCondition::LABELS['technical_scope'])->rows(6)->maxLength(10000),
                    Textarea::make('general_conditions')->label(ProposalCondition::LABELS['general_conditions'])->rows(6)->maxLength(10000),
                ]),
        ]);
    }

    public function save(UpdateProposalDefaults $update): void
    {
        abort_unless(static::canAccess(), 403);
        $data = $this->form->getState();
        try {
            $update->execute(Filament::auth()->user(), $data);
        } catch (ValidationException $failure) {
            throw FormErrors::forSchema($failure, $this->form);
        }
        $this->rememberData();
        app(SettingsNotices::class)->forget();
        $this->dispatch('refresh-sidebar');
        Notification::make()->success()->title('Padrões da proposta salvos')->send();
    }
}
