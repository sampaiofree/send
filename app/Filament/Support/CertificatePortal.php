<?php

namespace App\Filament\Support;

use App\Actions\Customers\ManageCustomers;
use App\Actions\Portal\CertificateAccess;
use App\Enums\IntegrationChannel;
use App\Enums\PermissionKey;
use App\Filament\Resources\CustomerResource;
use App\Models\Certificate;
use App\Models\Customer;
use App\Models\CustomerPortalUser;
use App\Services\Portal\CertificateWhatsApp;
use App\Services\Portal\PortalAccess;
use App\Services\Proposals\ProposalChannels;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CertificatePortal
{
    private static function state(Certificate $record): array
    {
        return app(CertificateAccess::class)->state(auth()->user(), $record);
    }

    public static function labels(array $state): array
    {
        $active = $state['active'] ?? CustomerPortalUser::query()->whereIn('customer_contact_id', $state['eligible']->keys())->where('status', 'active')->pluck('customer_contact_id');

        return $state['eligible']->map(fn ($c) => implode(' · ', array_filter([$c->name, $c->email, $c->position, $active->contains($c->id) ? 'Ativo' : 'Acesso ainda não ativado'])))->all();
    }

    public static function enabled(): bool
    {
        return filament()->getTenant() && PortalAccess::available(filament()->getTenant()) && auth()->user()->hasPermission(PermissionKey::CertificatesPublish);
    }

    public static function publication(Certificate $record): array
    {
        if ($record->document_kind !== 'certificate' || ! self::enabled()) {
            return [];
        }
        $record = $record->fresh();
        $state = self::state($record);
        $requester = null;
        if (! $state['version'] && $state['available']) {
            $requests = $record->item->execution->workOrder->sourceProposal?->customerRequests()->where('customer_requests.customer_id', $record->customer_id)->limit(2)->get();
            if ($requests?->count() === 1) {
                $requester = $requests->first()->customer_contact_id;
            }
        }
        $authorized = $state['restricted']->only($state['version'] ? $state['granted'] : array_filter([$requester]))->keys()->all();
        $labels = self::labels($state);

        return [
            Text::make('Acesso no portal do cliente')->weight('bold'),
            Hidden::make('snapshot')->default($state['snapshot']),
            Toggle::make('available')->label('Disponibilizar certificado no portal do cliente')->default($state['available'])->live()->afterStateUpdated(function (Set $set, bool $state) {
                if (! $state) {
                    $set('notify', false);
                    $set('recipients', []);
                }
            }),
            ...self::contacts($record, $state, $labels, $authorized),
            Text::make('Nenhum solicitante elegível identificado. Confira o cadastro e os e-mails dos contatos.')->visible(! $state['version'] && ! isset($labels[$requester])),
            Toggle::make('notify')->label('Enviar notificação por e-mail')->default(false)->live()->disabled(fn (Get $get) => ! $get('available'))
                ->afterStateUpdated(fn (Set $set, Get $get, bool $state) => $set('recipients', $state ? array_values(array_unique(array_merge($get('authorized') ?? [], isset($labels[$requester]) && ! in_array($requester, $authorized) ? [$requester] : []))) : [])),
            Select::make('recipients')->label('Destinatários do e-mail')->multiple()->searchable()->live()->required()->visible(fn (Get $get) => $get('notify') && $get('available'))
                ->options(fn (Get $get) => array_intersect_key($labels, array_flip(array_merge($get('authorized') ?? [], $state['full']->keys()->all())))),
            Text::make(function (Get $get) use ($labels, $state) {
                $ids = array_merge($get('authorized') ?? [], $state['full']->keys()->all());
                $names = implode(', ', array_intersect_key($labels, array_flip($ids)));

                return ($get('available') ? 'Disponível no portal. ' : 'Retido para todos. ').($names ? 'Acessos cadastrados — '.$names : 'Entrega pendente de acesso.').' Convites ou avisos solicitados — '.($get('notify') ? count($get('recipients') ?? []) : 0).'.';
            }),
        ];
    }

    private static function contacts(Certificate $record, array $state, array $labels, array $authorized): array
    {
        $select = Select::make('authorized')->multiple()->label('Contatos autorizados')->searchable()->live()
            ->options(array_intersect_key($labels, $state['restricted']->all()))->default($authorized);
        if (auth()->user()->hasPermission(PermissionKey::CustomersManage)) {
            $select->createOptionForm([TextInput::make('name')->label('Nome')->required()->maxLength(255), RegistrationFields::email()->required(), TextInput::make('position')->label('Cargo')->maxLength(120)])
                ->createOptionAction(fn (Action $action) => $action->label('Cadastrar contato')->modalHeading('Cadastrar contato')->slideOver())
                ->createOptionUsing(function (array $data, Get $get, Set $set) use ($record) {
                    return DB::transaction(function () use ($data, $get, $set, $record) {
                        $before = self::state($record->fresh());
                        if ($get('snapshot') !== $before['snapshot']) {
                            throw ValidationException::withMessages(['email' => 'Os acessos mudaram. Reabra a ação.']);
                        }
                        $contact = app(ManageCustomers::class)->saveContact(auth()->user(), Customer::findOrFail($record->customer_id), null, $data);
                        $after = self::state($record->fresh());
                        if (! isset($after['restricted'][$contact->id])) {
                            throw ValidationException::withMessages(['email' => 'Use um endereço individual sem duplicidade.']);
                        }
                        $set('snapshot', $after['snapshot']);

                        return $contact->id;
                    });
                });
        }

        return [$select, Text::make('Acesso total pelo cadastro — '.(implode(', ', array_intersect_key($labels, $state['full']->all())) ?: 'nenhum').'. Altere o escopo em Clientes → Contatos.')];
    }

    public static function actions(): ActionGroup
    {
        $actions = [];
        foreach (['replace' => 'Gerenciar acessos', 'release' => 'Disponibilizar no portal', 'hold' => 'Reter no portal', 'send' => 'Enviar para o cliente'] as $mode => $label) {
            $actions[] = Action::make('portal_'.$mode)->label($label)
                ->visible(fn (Certificate $record) => $record->document_kind === 'certificate' && $record->current_published_revision_id && match ($mode) {
                    'release' => ! $record->portal_available,'hold' => (bool) $record->portal_available,default => true
                })
                ->modalHeading($label)->modalSubmitActionLabel($label)->slideOver(in_array($mode, ['replace', 'send']))
                ->color($mode === 'hold' ? 'danger' : 'primary')
                ->schema(function (Certificate $record) use ($mode) {
                    $state = self::state($record);
                    $labels = self::labels($state);
                    $fields = [Hidden::make('snapshot')->default($state['snapshot'])];
                    if ($mode === 'replace') {
                        return [...$fields, ...self::contacts($record, $state, $labels, $state['restricted']->only($state['granted'])->keys()->all())];
                    }
                    if ($mode === 'send') {
                        if (! $state['available']) {
                            return [...$fields, Text::make('Certificado retido. Disponibilize no portal antes de enviar.')];
                        }
                        $allowed = $state['full']->union($state['restricted']->only($state['granted']));

                        return [...$fields, ...self::deliveryFields($record, $allowed, $labels)];
                    }

                    return [...$fields, Text::make($mode === 'hold' ? 'Todos perderão acesso a este certificado. As autorizações serão preservadas.' : 'Os contatos autorizados poderão acessar o certificado. Nenhum aviso será enviado.')];
                })
                ->modalSubmitAction(fn (Action $action, Certificate $record) => $mode === 'send' && ! $record->portal_available ? false : $action)
                ->action(fn (Certificate $record, array $data, Action $action) => self::apply($action, [$record->id => $data['snapshot']], $mode, $data));
        }

        return ActionGroup::make($actions)->label('Portal')->button();
    }

    private static function deliveryFields(Certificate $record, Collection $allowed, array $labels): array
    {
        $latest = DB::table('portal_certificate_deliveries')->where('tenant_id', $record->tenant_id)
            ->where('certificate_revision_id', $record->current_published_revision_id)->orderByDesc('id')->get()
            ->unique(fn ($row) => $row->channel.':'.$row->customer_contact_id.':'.$row->phone_key);
        ['options' => $options, 'error' => $error, 'hint' => $hint] = self::whatsAppChoices($allowed);
        $history = $latest->map(fn ($row) => self::deliveryDestination($row, $allowed, $options).' — '.match ($row->status) {
            'accepted' => 'Aceito pelo serviço de e-mail','chait_processed' => 'Processado pelo Chait','unknown' => 'Sem confirmação','attention' => 'Requer atenção','failed' => 'Falhou','suppressed' => 'Suprimido',default => 'Em processamento'
        }.' · '.$row->updated_at)->implode(' / ');
        $failed = $latest->where('channel', 'email')->where('status', 'failed')->pluck('customer_contact_id')->intersect($allowed->keys())->values()->all();
        $email = fn (Get $get) => $get('email');
        $whatsapp = fn (Get $get) => ! $error && $get('chait');

        return [
            Hidden::make('operation')->default(fn () => (string) Str::uuid()),
            Text::make($history ?: 'Nenhum envio registrado.'),
            Checkbox::make('email')->label('E-mail')->default(true)->live()->accepted(fn (Get $get) => ! $get('chait'))->validationMessages(['accepted' => 'Selecione pelo menos um canal de envio.']),
            Checkbox::make('chait')->label('WhatsApp · Chait')->default(false)->live()->disabled((bool) $error)
                ->hintAction(Action::make('customerContacts')->label('Abrir cadastro do cliente')
                    ->visible(! $options && CustomerResource::canViewAny())
                    ->url(CustomerResource::getUrl('view', ['record' => $record->customer_id]), shouldOpenInNewTab: true))
                ->helperText($hint),
            Toggle::make('retry')->label('Repetir somente falhas de e-mail')->visible(fn (Get $get) => $failed && $get('email'))->live()
                ->afterStateUpdated(fn (Set $set, bool $state) => $set('authorized', $state ? $failed : [])),
            Select::make('authorized')->label('Destinatários do e-mail')->multiple()->searchable()->required()->visible($email)->options(array_intersect_key($labels, $allowed->all()))
                ->helperText('Confira os endereços atuais. Quem ainda não confirmou o e-mail recebe um convite para acessar o portal.'),
            ...self::whatsAppRecipients($whatsapp, $options),
        ];
    }

    private static function deliveryDestination(object $delivery, Collection $allowed, array $options): string
    {
        if ($delivery->channel === 'chait') {
            return 'WhatsApp · '.($options[$delivery->phone_key] ?? 'Telefone indisponível');
        }

        $contact = $allowed->get($delivery->customer_contact_id);
        if (! $contact) {
            return 'E-mail · Contato indisponível';
        }

        // The delivery keeps the contact version, not a copy of the old address.
        $address = $delivery->contact_version === $contact->portal_version ? $contact->email : 'Cadastro alterado desde o envio';

        return "E-mail · {$contact->name} · {$address}";
    }

    public static function whatsAppChoices(Collection $allowed): array
    {
        $options = array_map(fn ($option) => $option['label'], CertificateWhatsApp::options($allowed));
        $error = null;
        try {
            ProposalChannels::verified(IntegrationChannel::Chait);
        } catch (ValidationException $failure) {
            $error = $failure->getMessage();
        }
        $error ??= $options ? null : ($allowed->isEmpty()
            ? 'Autorize um contato para enviar o aviso pelo WhatsApp.'
            : 'Nenhum telefone disponível. Confira os números com DDI e a situação dos contatos autorizados.');
        $hint = $error ?? 'O WhatsApp envia o link de entrada no portal. Para ativar o acesso ou confirmar um novo endereço, envie o convite por e-mail.';

        return compact('options', 'error', 'hint');
    }

    public static function whatsAppRecipients(Closure $visible, array|Closure $options): array
    {
        return [
            Select::make('chait_to')->label('Telefones com DDI')->multiple()->searchable()->required()->visible($visible)
                ->options($options)->helperText('Escolha um número por contato.')->live()
                ->afterStateUpdated(fn (Set $set) => $set('chait_confirm', false)),
            Checkbox::make('chait_confirm')->label('Confirmo que os contatos autorizaram os avisos por WhatsApp nestes números e que o Chait está ativo.')->visible($visible)->accepted(),
        ];
    }

    private static function apply(Action $action, array $snapshots, string $mode, array $data): void
    {
        try {
            $phones = $mode === 'send' && ($data['chait'] ?? false) ? ($data['chait_to'] ?? []) : null;
            $ids = $mode === 'send' && ! ($data['email'] ?? true) ? [] : ($data['authorized'] ?? []);
            app(CertificateAccess::class)->change(auth()->user(), $snapshots, $mode, $ids, $data['operation'] ?? null, $phones, (bool) ($data['chait_confirm'] ?? false));
        } catch (ValidationException $error) {
            if ($mode === 'send' && array_intersect(array_keys($error->errors()), ['chait_to', 'chait_confirm', 'chait'])) {
                throw FormErrors::forSchema($error, $action->getLivewire()->getMountedActionSchema());
            }
            Notification::make()->danger()->persistent()->title('Confira a seleção')->body(collect($error->errors())->flatten()->first())->send();
            $action->halt();
        }
        Notification::make()->success()->title($mode === 'send' ? 'Envio solicitado' : 'Acesso atualizado em '.count($snapshots).' certificado(s)')->send();
    }

    private static function selectionError(Collection $records): ?string
    {
        if ($records->isEmpty() || $records->contains(fn ($record) => $record->document_kind !== 'certificate' || ! $record->current_published_revision_id)) {
            return 'Selecione pelo menos um certificado com publicação vigente.';
        }

        if ($records->pluck('customer_id')->unique()->count() !== 1) {
            return 'Há clientes diferentes na seleção. Limpe a seleção, filtre por Cliente e selecione os certificados de um único cliente.';
        }

        return null;
    }

    public static function bulk(string $mode): BulkAction
    {
        return BulkAction::make('portal_'.$mode)->label($mode === 'add' ? 'Adicionar acesso' : 'Remover acesso')->color($mode === 'remove' ? 'danger' : 'primary')
            ->modalSubmitAction(fn (Action $action, $records) => self::selectionError($records) ? false : $action)
            ->schema(function ($records) {
                if ($error = self::selectionError($records)) {
                    return [Text::make($error)];
                }
                $state = self::state($records->first());

                return [Hidden::make('snapshots')->default($records->mapWithKeys(fn ($r) => [$r->id => self::state($r)['snapshot']])->all()), Text::make($records->count().' certificado(s) de '.$records->first()->publishedRevision->customer_snapshot['legal_name'].'. A disponibilidade será mantida e não haverá envio.'), Select::make('authorized')->multiple()->required()->searchable()->label('Contatos restritos')->options(array_intersect_key(self::labels($state), $state['restricted']->all()))];
            })
            ->action(function ($records, array $data, Action $action) use ($mode) {
                $snapshots = $data['snapshots'] ?? [];
                if (array_diff($records->pluck('id')->all(), array_keys($snapshots)) || count($snapshots) !== $records->count()) {
                    $snapshots = [];
                }
                self::apply($action, $snapshots, $mode, $data);
            })->deselectRecordsAfterCompletion();
    }
}
