<?php

namespace App\Filament\Pages;

use App\Actions\Company\UpdateCompanySettings;
use App\Enums\FilePurpose;
use App\Enums\PermissionKey;
use App\Filament\Support\FormErrors;
use App\Filament\Support\OptionalSection;
use App\Models\TenantSetting;
use App\Services\Files\PrivateFiles;
use App\Services\Tenancy\TenantContext;
use App\Services\WorkOrders\CommercialPolicy;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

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

        $this->form->fill($tenant->only(['legal_name', 'trade_name', 'tax_id', 'email', 'phone', 'timezone', 'address']) + [
            'accreditation_profile' => $settings?->accreditation_profile ?? [],
            'document_defaults' => $settings?->document_defaults ?? [],
            'allow_message_customization' => $settings?->allow_message_customization ?? false,
            'requires_approved_proposal' => app(CommercialPolicy::class)->requiresApprovedProposal(),
        ]);
        $this->rememberData();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('logo')->label('Alterar logotipo')->slideOver()
                ->schema([
                    FileUpload::make('file')->label('Logotipo (PNG ou JPEG)')->required()
                        ->acceptedFileTypes(['image/png', 'image/jpeg'])->maxSize(2048)
                        ->disk('private')->visibility('private')->preventFilePathTampering()->storeFiles(false),
                ])
                ->action(function (array $data, PrivateFiles $files): void {
                    try {
                        if (! $data['file'] instanceof UploadedFile) {
                            throw ValidationException::withMessages(['file' => 'Selecione uma nova imagem.']);
                        }
                        $files->upload(Filament::auth()->user(), FilePurpose::CompanyLogo, $data['file']);
                    } catch (ValidationException $failure) {
                        throw FormErrors::forSchema($failure, $this->getMountedActionSchema());
                    }
                    Notification::make()->success()->title('Logotipo salvo')->send();
                }),
            Action::make('downloadLogo')->label('Baixar logotipo')->color('gray')
                ->visible(fn () => TenantSetting::query()->first()?->logo !== null)
                ->url(fn () => ($logo = TenantSetting::query()->first()?->logo)
                    ? route('private-files.download', ['tenant' => Filament::getTenant()->slug, 'identifier' => $logo->identifier]) : null),
        ];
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
                TextInput::make('legal_name')->label('Razão social')->required()->maxLength(255),
                TextInput::make('trade_name')->label('Nome fantasia')->maxLength(255),
                TextInput::make('tax_id')->label('CNPJ')->maxLength(20),
                Select::make('timezone')->label('Fuso horário')->options(array_combine(timezone_identifiers_list(), timezone_identifiers_list()))->required()->searchable(),
                TextInput::make('email')->label('E-mail')->email()->maxLength(255),
                TextInput::make('phone')->label('Telefone')->tel()->maxLength(40),
            ]),
            Section::make('Política comercial')->compact()->description('Esta opção define quando a equipe pode criar a ordem de serviço.')->icon('heroicon-o-document-text')->schema([
                Toggle::make('requires_approved_proposal')->label('Exigir proposta aprovada para criar uma OS')
                    ->helperText('Antes do aceite, registre a entrega dos equipamentos na Solicitação do Cliente. O primeiro aceite cria a OS em rascunho.'),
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
            Section::make('Comunicação')->compact()->icon('heroicon-o-envelope')->schema([
                Toggle::make('allow_message_customization')->label('Permitir que os usuários editem as mensagens antes do envio')
                    ->helperText('Ao desativar, os envios personalizados ainda pendentes serão bloqueados.'),
            ]),
            OptionalSection::make('Configurações documentais', 'heroicon-o-document-duplicate', ['document_defaults'])->schema([
                Textarea::make('document_defaults.footer')->label('Rodapé padrão')->rows(3)->maxLength(3000),
                Textarea::make('document_defaults.conditions')->label('Condições padrão')->rows(3)->maxLength(3000),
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
