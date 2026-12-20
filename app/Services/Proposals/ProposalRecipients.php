<?php

namespace App\Services\Proposals;

use App\Enums\IntegrationChannel as Channel;
use App\Models\ProposalRevision;
use App\Services\Customers\PhoneNumbers;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ProposalRecipients
{
    public static function options(ProposalRevision $revision): array
    {
        $customer = $revision->proposal->customer;
        $contacts = $customer->contacts()->where('active', true)->orderBy('name')->get()
            ->sortByDesc(fn ($c) => $c->id === $revision->customer_contact_id);
        $options = ['smtp' => [], 'chait' => []];
        foreach ([...$contacts, $customer] as $person) {
            $client = $person === $customer;
            $requester = ! $client && $person->id === $revision->customer_contact_id;
            $name = $client ? ($customer->trade_name ?: $customer->legal_name) : $person->name;
            $source = $client ? 'Cliente' : ($requester ? 'Solicitante' : 'Contato');
            $snapshot = $client ? $revision->snapshot['customer'] : ($requester ? $revision->snapshot['contact'] : null);
            $changed = $snapshot && ($person->email !== $snapshot['email'] || ($person->phones ?? []) != ($snapshot['phones'] ?? []) || $name !== ($client ? ProposalMessage::company($snapshot) : $snapshot['name']));
            $phones = $person->phones ?? PhoneNumbers::fromLegacy($person->phone) ?? [];
            $targets = ['smtp' => filter_var($person->email, FILTER_VALIDATE_EMAIL) ? [$person->email] : [], 'chait' => array_column($phones, 'number')];
            foreach ($targets as $channel => $addresses) {
                foreach ($addresses as $address) {
                    $email = $channel === 'smtp';
                    $address = $email ? strtolower($address) : PhoneNumbers::fromLegacy('+'.$address)[0]['number'] ?? null;
                    if (! $address) {
                        continue;
                    }
                    $key = ($client ? 'customer' : 'contact-'.$person->id).'-'.substr(hash('sha256', $address), 0, 20);
                    $label = implode(' · ', array_filter([$name, $person->position, $source, ($email ? '' : '+').$address, $changed ? 'Cadastro alterado desde a emissão' : null]));
                    $options[$channel][$key] = compact('key', 'name', 'source', 'address', 'changed', 'label') + ['suggested' => $requester && count($addresses) === 1];
                }
            }
        }

        return $options;
    }

    public static function resolve(Channel $channel, array $options, array $data, string $fallback): array
    {
        $id = $channel->value;
        $email = $channel === Channel::Smtp;
        $manual = $id.'_manual';
        $rows = [];
        foreach (['to', 'cc'] as $kind) {
            $field = $id.'_'.$kind;
            if (! is_array($data[$field] ?? [])) {
                self::invalid($field, 'Confira os destinos selecionados.');
            }
            foreach ($data[$field] ?? [] as $key) {
                if (! is_string($key) || ! isset($options[$key]) || (! $email && $kind === 'cc')) {
                    self::invalid($field, 'O destino mudou ou está indisponível. Selecione novamente.');
                }
                $rows[] = $options[$key] + compact('kind', 'field');
            }
        }
        Validator::make($data, [$manual => 'sometimes|array', "$manual.*" => 'array:name,address,kind,confirmed', "$manual.*.name" => ['nullable', 'string', 'max:255', 'not_regex:/[\r\n\x00]/'],
            "$manual.*.address" => ['required', 'string', 'max:255', 'not_regex:/[\r\n\x00]/'], "$manual.*.kind" => $email ? 'required|in:to,cc' : 'required|in:to',
            "$manual.*.confirmed" => 'accepted'], ["$manual.*.confirmed.accepted" => 'Confirme o destino informado.'])->validate();
        foreach ($data[$manual] ?? [] as $i => $entry) {
            $field = "$manual.$i.address";
            $raw = trim($entry['address']);
            $address = $email ? (filter_var($raw, FILTER_VALIDATE_EMAIL) ? strtolower($raw) : null)
                : (str_starts_with($raw, '+') ? (PhoneNumbers::fromLegacy($raw)[0]['number'] ?? null) : null);
            if (! $address) {
                self::invalid($field, $email ? 'Informe um e-mail válido.' : 'Inclua +, DDI e um telefone válido.');
            }
            $rows[] = ['key' => null, 'name' => trim($entry['name'] ?? '') ?: $fallback, 'source' => 'Informado manualmente', 'kind' => $entry['kind'], 'address' => $address, 'field' => $field, 'changed' => false];
        }
        $unique = [];
        foreach ($rows as $row) {
            $address = $row['address'];
            if (isset($unique[$address]) && $unique[$address]['name'] !== $row['name']) {
                self::invalid($row['field'], 'Há nomes diferentes para o mesmo destino. Escolha apenas um.');
            }
            if (! isset($unique[$address]) || $row['kind'] === 'to') {
                $unique[$address] = $row;
            }
        }
        $to = array_values(array_filter($unique, fn ($r) => $r['kind'] === 'to'));
        $cc = array_values(array_filter($unique, fn ($r) => $r['kind'] === 'cc'));
        if (! $to) {
            self::invalid($id.'_to', 'Escolha ou adicione um destinatário principal.');
        }
        if ($cc && count($to) > 1) {
            self::invalid('smtp_cc', 'Envie individualmente ou remova as cópias para usar vários principais.');
        }
        if (array_filter($unique, fn ($r) => $r['changed']) && ! in_array($data[$id.'_changed'] ?? false, [true, 1, '1'], true)) {
            self::invalid($id.'_changed', 'Confirme os dados alterados desde a emissão.');
        }
        if (! $email && ! in_array($data['chait_confirm'] ?? false, [true, 1, '1'], true)) {
            self::invalid('chait_confirm', 'Confirme os números de WhatsApp e o modo Ativo.');
        }

        return array_map(function ($row) use ($to, $cc) {
            $principal = $row['kind'] === 'to' ? $row : $to[0];
            unset($row['field'],$row['label'],$row['suggested']);

            return $row + ['to' => $principal['address'], 'greeting' => $principal['name'], 'cc' => array_column($cc, 'address')];
        }, [...$to, ...$cc]);
    }

    private static function invalid(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }
}
