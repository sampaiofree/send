<?php

namespace App\Services\Portal;

use App\Enums\DeliveryStatus;
use App\Enums\IntegrationChannel;
use App\Models\CustomerContact;
use App\Services\Customers\PhoneNumbers;
use App\Services\Integrations\CommercialChait;
use App\Services\Integrations\PublicDestination;
use App\Services\Proposals\ProposalChannels;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CertificateWhatsApp
{
    public static function options(Collection $contacts): array
    {
        return self::destinations($contacts)['options'];
    }

    public static function destinations(Collection $contacts): array
    {
        // A manual block lives on the contact. Inactive links may belong to
        // previous addresses and must not veto a consented phone notification.
        $eligible = CustomerContact::query()->whereIn('customer_contacts.id', $contacts->keys())
            ->where('customer_contacts.active', true)->whereNull('customer_contacts.portal_revoked_at')
            ->leftJoin('users as account', 'account.email', '=', DB::raw('LOWER(TRIM(customer_contacts.email))'))
            ->leftJoin('customer_portal_users as link', function (JoinClause $join) {
                $join->on('link.tenant_id', '=', 'customer_contacts.tenant_id')
                    ->on('link.customer_id', '=', 'customer_contacts.customer_id')
                    ->on('link.customer_contact_id', '=', 'customer_contacts.id')
                    ->where('link.status', 'active');
            })
            ->whereNull('account.disabled_at')->whereNull('link.disabled_at')
            ->where(fn ($query) => $query->whereNull('link.id')->orWhere(fn ($linked) => $linked
                ->where('account.is_platform_admin', false)->whereColumn('link.user_id', 'account.id')))
            ->orderBy('customer_contacts.id')->get(['customer_contacts.*', 'link.status as portal_status'])->keyBy('id');
        $active = $eligible->where('portal_status', 'active')->keys();
        $blocked = $contacts->keys()->diff($eligible->keys())->values();
        $options = [];
        foreach ($eligible as $contact) {
            foreach ($contact->phones ?? PhoneNumbers::fromLegacy($contact->phone) ?? [] as $phone) {
                $number = PhoneNumbers::fromLegacy('+'.$phone['number'])[0]['number'] ?? null;
                if ($number) {
                    $key = hash_hmac('sha256', "$contact->tenant_id:$contact->id:$number", config('app.key'));
                    $options[$key] = ['id' => $contact->id, 'address' => $number, 'label' => $contact->name.' · +'.$number];
                }
            }
        }

        return compact('active', 'blocked', 'options');
    }

    /** @return array<int, list<string>> Phone keys grouped by selected portal contact. */
    public static function resolveArchive(array $options, array $selection, array $choices, bool $confirmed): array
    {
        if (! $selection['phones']) {
            throw ValidationException::withMessages(['notify_whatsapp' => 'Selecione um contato autorizado com telefone válido.']);
        }
        if (! $confirmed) {
            throw ValidationException::withMessages(['chait_confirm' => 'Confirme o consentimento para os números escolhidos e o modo Ativo do Chait.']);
        }
        if (array_diff_key($choices, $selection['ambiguous'])) {
            throw ValidationException::withMessages(['authorized' => 'Confira os contatos selecionados e os telefones disponíveis.']);
        }

        $targets = [];
        $numbers = [];
        foreach ($selection['phones'] as $id => $available) {
            $keys = array_key_exists($id, $choices) ? $choices[$id] : [array_key_first($available)];
            if (! is_array($keys) || ! array_is_list($keys) || ! $keys) {
                throw ValidationException::withMessages(["chait_choices.{$id}" => 'Selecione pelo menos um telefone.']);
            }
            foreach ($keys as $key) {
                if (! is_string($key) || ! isset($available[$key])) {
                    throw ValidationException::withMessages(["chait_choices.{$id}" => 'Escolha apenas telefones deste contato.']);
                }
                $number = $options[$key]['address'];
                if (isset($numbers[$number])) {
                    throw ValidationException::withMessages(['authorized' => 'Há um telefone repetido. Confira os contatos e os números escolhidos.']);
                }
                $numbers[$number] = true;
                $targets[$id][] = $key;
            }
        }

        return $targets;
    }

    public static function resolve(Collection $contacts, array $keys, bool $confirmed): array
    {
        if (! $confirmed) {
            throw ValidationException::withMessages(['chait_confirm' => 'Confirme o consentimento para os números escolhidos e o modo Ativo do Chait.']);
        }
        $options = self::options($contacts);
        $selected = [];
        $numbers = [];
        foreach ($keys as $key) {
            $target = is_string($key) ? ($options[$key] ?? null) : null;
            if (! $target || isset($selected[$target['id']]) || isset($numbers[$target['address']])) {
                throw ValidationException::withMessages(['chait_to' => 'Confira os contatos autorizados e escolha um telefone válido e distinto por pessoa.']);
            }
            $selected[$target['id']] = $key;
            $numbers[$target['address']] = true;
        }
        if (! $selected) {
            throw ValidationException::withMessages(['chait_to' => 'Selecione os telefones para WhatsApp.']);
        }

        return $selected;
    }

    public function send(object $delivery, string $name, string $address, #[\SensitiveParameter] string $body): DeliveryStatus
    {
        return $this->sendMessage($delivery->event_uuid, $delivery->integration_version, $name, $address, $body);
    }

    public function sendMessage(string $event, int $integrationVersion, string $name, string $address, #[\SensitiveParameter] string $body): DeliveryStatus
    {
        $integration = ProposalChannels::verified(IntegrationChannel::Chait, $integrationVersion);
        $webhook = $integration->settings()['webhook_url'];
        $deadline = hrtime(true) / 1e9 + 12;
        $ip = app(PublicDestination::class)->resolve(parse_url($webhook, PHP_URL_HOST), $deadline);
        if (! $ip) {
            return DeliveryStatus::Failed;
        }

        return app(CommercialChait::class)->send($webhook, $ip, $event, compact('name', 'address', 'body'), $deadline)[0];
    }
}
