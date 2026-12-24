<?php

namespace App\Filament\Pages;

use App\Actions\Company\UpdateCompanySettings;
use App\Enums\FilePurpose;
use App\Enums\PermissionKey;
use App\Filament\Support\CompanyLogoPreview;
use App\Filament\Support\FormErrors;
use App\Filament\Support\OptionalSection;
use App\Models\StoredFile;
use App\Models\TenantSetting;
use App\Services\Files\PrivateFiles;
use App\Services\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;

class CompanySettings extends Page
{
    use HasUnsavedDataChangesAlert;

    protected static ?string $slug = 'settings/company';

    protected static ?string $title = 'Empresa';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    protected string $view = 'filament.pages.company-settings';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Gate::allows(PermissionKey::CompanyManage->value);
    }

    public function mount(TenantContext $context): void
    {
        abort_unless(static::canAccess(), 403);
        $tenant = $context->tenant();
        $settings = TenantSetting::query()->first();

        $this->form->fill($tenant->only(['legal_name', 'trade_name', 'tax_id', 'state_registration', 'email', 'phone', 'website', 'timezone', 'address']) + [
            'accreditation_profile' => $settings?->accreditation_profile ?? [],
            'document_defaults' => ['footer' => $settings?->document_defaults['footer'] ?? null],
        ]);
        $this->rememberData();
    }

    #[Computed]
    public function currentLogo(): ?StoredFile
    {
        abort_unless(static::canAccess(), 403);

        return TenantSetting::with('logo')->first()?->logo;
    }

    public function logoAction(): Action
    {
        return Action::make('logo')->label(fn () => $this->currentLogo ? 'Alterar logotipo' : 'Adicionar logotipo')
            ->authorize(fn () => static::canAccess())->icon('heroicon-o-arrow-up-tray')
            ->slideOver()->modalWidth(Width::ExtraLarge)->unsavedChangesAlert()->closeModalByClickingAway(false)
            ->modalSubmitActionLabel('Salvar logotipo')
            ->modalDescription('O logotipo é salvo separadamente dos demais dados da empresa. Documentos já emitidos mantêm a imagem original.')
            ->schema([
                FileUpload::make('file')->label('Logotipo')->image()->imagePreviewHeight('160')
                    ->helperText('PNG ou JPEG de até 2 MB.')->required()
                    ->acceptedFileTypes(['image/png', 'image/jpeg'])->maxSize(2048)
                    ->disk('private')->visibility('private')->preventFilePathTampering()->storeFiles(false),
            ])
            ->action(function (array $data, PrivateFiles $files): void {
                try {
                    if (! $data['file'] instanceof UploadedFile) {
                        throw ValidationException::withMessages(['file' => 'Selecione uma nova imagem.']);
                    }
                    $logo = $files->upload(Filament::auth()->user(), FilePurpose::CompanyLogo, $data['file']);
                } catch (ValidationException $failure) {
                    throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                }
                unset($this->currentLogo);
                $this->dispatch('company-logo-updated', preview: CompanyLogoPreview::image($logo, compact: true));
                Notification::make()->success()->title('Logotipo salvo')->send();
            });
    }

    public function downloadLogoAction(): Action
    {
        return Action::make('downloadLogo')->label('Baixar logotipo')->icon('heroicon-o-arrow-down-tray')
            ->color('gray')->outlined()->extraAttributes(['download' => true])
            ->visible(fn () => $this->currentLogo?->purpose === FilePurpose::CompanyLogo
                && Gate::allows('download', $this->currentLogo))
            ->url(fn () => $this->currentLogo ? route('private-files.download', [
                'tenant' => Filament::getTenant()->slug, 'identifier' => $this->currentLogo->identifier,
            ]) : null);
    }

    public function getBreadcrumbs(): array
    {
        return [Overview::getUrl() => 'Visão geral', 'Configurações', 'Empresa'];
    }

    public function getSubheading(): ?string
    {
        return 'Identidade, contatos e informações documentais da empresa ativa.';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Identidade e contato')->compact()->icon('heroicon-o-building-office-2')->columns(2)->schema([
                View::make('filament.components.company-logo')->columnSpanFull(),
                TextInput::make('legal_name')->label('Razão social')->required()->maxLength(255),
                TextInput::make('trade_name')->label('Nome fantasia')->maxLength(255),
                TextInput::make('tax_id')->label('CNPJ')->maxLength(20),
                TextInput::make('state_registration')->label('Inscrição Estadual')->maxLength(20),
                TextInput::make('email')->label('E-mail')->email()->maxLength(255),
                TextInput::make('phone')->label('Telefone')->tel()->maxLength(40),
                TextInput::make('website')->label('Site da empresa')->inputMode('url')->autocomplete('url')->placeholder('www.empresa.com.br')->maxLength(255),
                Select::make('timezone')->label('Fuso horário')->options(array_combine(timezone_identifiers_list(), timezone_identifiers_list()))->required()->searchable(),
            ]),
            OptionalSection::make('Endereço', 'heroicon-o-map-pin', ['address'])->columns(2)->schema([
                TextInput::make('address.street')->label('Logradouro')->maxLength(255),
                TextInput::make('address.number')->label('Número')->maxLength(40),
                TextInput::make('address.complement')->label('Complemento')->maxLength(120),
                TextInput::make('address.district')->label('Bairro')->maxLength(120),
                TextInput::make('address.city')->label('Cidade')->maxLength(120),
                TextInput::make('address.state')->label('Estado')->maxLength(60),
                TextInput::make('address.postal_code')->label('CEP')->maxLength(20),
                TextInput::make('address.country')->label('País')->maxLength(80),
            ]),
            OptionalSection::make('Acreditação e responsabilidade técnica', 'heroicon-o-check-badge', ['accreditation_profile'])
                ->description('Informações cadastrais da empresa. A competência dos signatários permanece sujeita às autorizações técnicas.')
                ->columns(2)->schema([
                    TextInput::make('accreditation_profile.organization')->label('Organismo de acreditação')->maxLength(160),
                    TextInput::make('accreditation_profile.identifier')->label('Identificação do laboratório')->maxLength(100),
                    TextInput::make('accreditation_profile.responsible_name')->label('Responsável técnico')->maxLength(160),
                    TextInput::make('accreditation_profile.responsible_registration')->label('Registro profissional')->maxLength(100),
                    Textarea::make('accreditation_profile.reference')->label('Referências')->rows(2)->maxLength(500)->columnSpanFull(),
                    Textarea::make('accreditation_profile.approved_text')->label('Texto aprovado de acreditação')->rows(3)->maxLength(3000)->columnSpanFull(),
                ]),
            OptionalSection::make('Configurações documentais', 'heroicon-o-document-duplicate', ['document_defaults'])
                ->collapsed(fn (Get $get) => blank($get('document_defaults.footer')))
                ->schema([
                    Textarea::make('document_defaults.footer')->label('Rodapé padrão')->rows(3)->maxLength(3000),
                ]),
        ]);
    }

    public function save(UpdateCompanySettings $update): void
    {
        abort_unless(static::canAccess(), 403);
        $data = $this->form->getState();
        try {
            $update->execute(Filament::auth()->user(), $data);
        } catch (ValidationException $failure) {
            throw FormErrors::forSchema($failure, $this->form);
        }
        $this->rememberData();
        Notification::make()->success()->title('Configurações salvas')->send();
    }
}
