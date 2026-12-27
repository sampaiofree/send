<?php

namespace App\Filament\Pages;

use App\Actions\Company\UpdateCompanySettings;
use App\Enums\FilePurpose;
use App\Enums\PermissionKey;
use App\Filament\Support\CompanyLogoPreview;
use App\Filament\Support\FormErrors;
use App\Filament\Support\PostalCodeField;
use App\Filament\Support\SettingsNotices;
use App\Models\StoredFile;
use App\Models\TenantSetting;
use App\Services\Company\CompanyReadiness;
use App\Services\Company\LocationCatalog;
use App\Services\Files\PrivateFiles;
use App\Services\RegistrationNames;
use App\Services\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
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

        $profile = $tenant->only(['legal_name', 'trade_name', 'tax_id', 'state_registration', 'email', 'phone', 'website', 'timezone']);
        $profile['address'] = self::displayAddress($tenant->address ?? []);
        $this->form->fill($profile);
        $this->rememberData();
    }

    private static function displayAddress(array $address): array
    {
        if ($address === []) {
            return ['country' => 'Brasil'];
        }

        $country = $address['country'] ?? null;
        $address['country'] = LocationCatalog::countryName($country) ?? $country;
        if (LocationCatalog::isBrazil($country)) {
            $state = $address['state'] ?? null;
            $city = $address['city'] ?? null;
            $address['state'] = LocationCatalog::stateCode($state) ?? $state;
            $address['city'] = LocationCatalog::cityName($state, $city) ?? $city;
        }

        return $address;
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
        return 'Identidade, contatos e endereço da empresa ativa.';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Identidade e contato')->compact()->icon('heroicon-o-building-office-2')->columns(2)->schema([
                View::make('filament.components.company-logo')->columnSpanFull(),
                TextInput::make('legal_name')->label('Razão social')->required()->maxLength(255),
                TextInput::make('trade_name')->label('Nome fantasia')->maxLength(255),
                TextInput::make('tax_id')->label('CNPJ')->placeholder('00.000.000/0000-00')->rule('max:20')
                    ->autocapitalize('characters')->extraInputAttributes(['data-company-mask' => 'tax_id', 'spellcheck' => 'false'])
                    ->hintIcon('heroicon-o-question-mark-circle', tooltip: 'As 12 primeiras posições aceitam letras e números. As duas últimas aceitam apenas números.'),
                TextInput::make('state_registration')->label('Inscrição Estadual')->rule('max:20')
                    ->extraInputAttributes(['data-company-mask' => 'state_registration'])
                    ->hintIcon('heroicon-o-question-mark-circle', tooltip: 'A máscara acompanha o estado informado no endereço. Se não houver inscrição, deixe em branco.'),
                TextInput::make('email')->label('E-mail')->email()->autocomplete('email')->placeholder('contato@empresa.com.br')->maxLength(255),
                TextInput::make('phone')->label('Telefone')->type('tel')->autocomplete('tel')->rule('max:40')
                    ->extraInputAttributes(['data-company-mask' => 'phone']),
                TextInput::make('website')->label('Site da empresa')->inputMode('url')->autocomplete('url')->placeholder('www.empresa.com.br')->maxLength(255),
                Select::make('timezone')->label('Fuso horário')->options(array_combine(timezone_identifiers_list(), timezone_identifiers_list()))->required()->searchable(),
            ]),
            Section::make('Endereço')->compact()->icon('heroicon-o-map-pin')->columnSpanFull()->columns(2)
                ->schema($this->addressFields(...)),
        ]);
    }

    private function addressFields(TenantContext $tenantContext): array
    {
        // Only persisted values can supplement the official options for legacy addresses.
        $saved = self::displayAddress($tenantContext->tenant()->address ?? []);
        $countries = LocationCatalog::countries();
        if (filled($saved['country'] ?? null)) {
            $countries += [$saved['country'] => $saved['country']];
        }
        $address = array_filter((array) ($this->data['address'] ?? []), is_string(...));
        $brazil = LocationCatalog::isBrazil($address['country'] ?? null);

        return [
            Select::make('address.country')->label('País')->options($countries)->optionsLimit(count($countries))
                ->searchable()->live()->afterStateUpdated(function (Set $set, ?string $state, ?string $old) {
                    $country = LocationCatalog::countryName($state) ?? $state;
                    if ($country !== $state) {
                        $set('address.country', $country);
                    }
                    if (LocationCatalog::isBrazil($old) !== LocationCatalog::isBrazil($country)) {
                        $set('address.state', null);
                        $set('address.city', null);
                    }
                }),
            PostalCodeField::make(company: true)->label($brazil ? 'CEP' : 'Código postal')->autocomplete('postal-code')->rule('max:20')
                ->extraInputAttributes(['data-company-mask' => 'postal_code']),
            ...($brazil ? self::brazilianFields($address, $saved) : [
                TextInput::make('address.state')->label('Estado')->autocomplete('address-level1')->maxLength(60),
                TextInput::make('address.city')->label('Cidade')->autocomplete('address-level2')->maxLength(120),
            ]),
            TextInput::make('address.street')->label('Logradouro')->maxLength(255),
            TextInput::make('address.number')->label('Número')->maxLength(40),
            TextInput::make('address.district')->label('Bairro')->maxLength(120),
            TextInput::make('address.complement')->label('Complemento')->maxLength(120),
        ];
    }

    private static function brazilianFields(array $address, array $saved): array
    {
        $states = LocationCatalog::states();
        $state = $address['state'] ?? null;
        $legacyCity = [];
        if (LocationCatalog::isBrazil($saved['country'] ?? null)) {
            if (filled($saved['state'] ?? null)) {
                $states += [$saved['state'] => $saved['state']];
            }
            if ($state === ($saved['state'] ?? null) && filled($saved['city'] ?? null)) {
                $legacyCity = [$saved['city'] => $saved['city']];
            }
        }
        $needsState = ! LocationCatalog::stateCode($state) && blank($address['city'] ?? null);

        return [
            Select::make('address.state')->label('Estado')->options($states)->searchable()->live()
                ->afterStateUpdated(function (Set $set, ?string $state) {
                    $code = LocationCatalog::stateCode($state);
                    if ($code && $code !== $state) {
                        $set('address.state', $code);
                    }
                    $set('address.city', null);
                }),
            // Load the selected UF on open, without Filament's default 50-item display cap.
            Select::make('address.city')->label('Cidade')->searchable()->optionsLimit(0)
                ->key('address.city.'.LocationCatalog::stateCode($state))->id('form.address.city')
                ->placeholder($needsState ? 'Selecione o estado primeiro' : 'Selecione uma cidade')
                ->disabled($needsState)
                ->options(fn () => LocationCatalog::cities($state) + $legacyCity),
        ];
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
        $this->data = RegistrationNames::normalize($this->data);
        $this->rememberData();
        app(CompanyReadiness::class)->forget();
        app(SettingsNotices::class)->forget();
        $this->dispatch('refresh-sidebar');
        Notification::make()->success()->title('Configurações salvas')->send();
    }
}
