<?php

namespace App\Filament\Support;

use App\Enums\ProposalModelType;
use App\Enums\ServiceClassification;
use App\Models\ProposalRevision;
use App\Models\ServiceCase;
use App\Services\Customers\PhoneNumbers;
use App\Services\PlannedMode;
use App\Services\Proposals\ProposalSnapshot;
use App\Services\Proposals\ProposalTotals;
use Carbon\CarbonImmutable;

/** FM-COM-001, shared by the working copy, issued revision and PDF. */
final class CaseProposalSheet
{
    public static function data(ServiceCase $case, ProposalRevision $revision, array $terms, array $lines): array
    {
        if (! $case->commercial_changes && ProposalSnapshot::usesSharedSheet($revision->snapshot['template'] ?? null)) {
            return self::fromSnapshot($revision->snapshot, false, ProposalSnapshot::logo($revision->snapshot));
        }

        $customer = $case->customer;
        $contact = $terms['customer_contact_id'] ? $customer->contacts()->find($terms['customer_contact_id']) : null;
        $assets = $customer->assets()->whereKey(array_filter(array_column($lines, 'asset_id')))->get()->keyBy('id');
        $locations = $customer->locations()->whereKey(array_filter([...array_column($lines, 'customer_location_id'), $terms['customer_location_id']]))->pluck('name', 'id');
        foreach ($lines as $index => $line) {
            $lines[$index]['asset'] = $assets->get($line['asset_id'] ?? null)?->only('tag', 'name');
            if (! array_key_exists('location', $line)) {
                $lines[$index]['location'] = ['name' => $locations->get($line['customer_location_id'] ?? $terms['customer_location_id'])];
            }
        }

        $total = $revision->hasPendingPrices() ? null : ($terms['grand_total'] ?? $revision->grand_total);
        $pending = $case->commercial_changes && $revision->status !== 'draft';

        return CaseSheetHeader::data() + [
            'template' => ProposalSnapshot::CURRENT_TEMPLATE,
            'number' => $case->proposal?->number?->display_number ?? $case->display_number,
            'revision' => $revision->revision_no + (int) $pending,
            'draft' => $pending || $revision->status === 'draft',
        ] + self::content($terms, $lines, $customer, $contact, $total, PlannedMode::OPTIONS);
    }

    public static function fromSnapshot(array $snapshot, bool $draft, ?string $logo): array
    {
        $issuer = (object) $snapshot['issuer'];

        return [
            'template' => $snapshot['template'],
            'issuer' => $issuer, 'address' => CaseSheetHeader::address($issuer->address),
            'logo' => $logo ? 'data:image/png;base64,'.$logo : null,
            'number' => $snapshot['number'] ?? $snapshot['case_number'] ?? '—',
            'revision' => $snapshot['revision_no'], 'draft' => $draft,
            'legacy_sheet' => $snapshot['template'] === 'pdf.proposal-v3',
        ] + self::content(ProposalRevision::snapshotTerms($snapshot), $snapshot['items'], (object) $snapshot['customer'],
            $snapshot['contact'] ? (object) $snapshot['contact'] : null, $snapshot['totals']['grand_total'],
            $snapshot['mode_labels'] ?? ['field' => 'Campo', 'laboratory' => 'Laboratório']);
    }

    private static function content(array $terms, array $lines, object $customer, ?object $contact, ?string $total, array $modeLabels): array
    {
        $phones = PhoneNumbers::display($contact?->phones ?: $customer->phones, $contact?->phone ?: $customer->phone);
        $rows = [];
        foreach ($lines as $index => $line) {
            $tag = $line['tag'] ?? $line['asset']['tag'] ?? null;
            $classification = ServiceClassification::tryFrom($line['classification_hint'] ?? '');
            $description = $line['description'] ?? $line['asset']['name'] ?? null;
            $extra = [];
            if (filled($line['technical_instructions'] ?? null)) {
                $extra[] = 'Instruções técnicas: '.$line['technical_instructions'];
            }
            if (filled($line['notes'] ?? null)) {
                $extra[] = 'Observações comerciais: '.$line['notes'];
            }
            $identity = $tag && ! str_contains(implode(' ', [$description, ...$extra]), $tag) ? 'TAG: '.$tag : null;
            $mode = $line['planned_mode'] ?? null;
            if ($mode === 'field') {
                $extra[] = implode(' · ', array_filter([$identity, $modeLabels[$mode], $line['location']['name'] ?? null], filled(...)));
            } elseif ($identity) {
                $extra[] = $identity.($mode === 'laboratory' ? ' · '.$modeLabels[$mode] : '');
            }
            if (bccomp($line['discount'] ?? '0', '0', 2) > 0) {
                $extra[] = 'Desconto: '.ProposalTotals::format($line['discount']);
            }
            $amount = ProposalTotals::previewLine($line);
            $rows[] = [
                'item' => $index + 1,
                'quantity' => str_replace('.', ',', rtrim(rtrim(bcadd($line['quantity'], '0', 3), '0'), '.')),
                'description' => implode("\n", array_filter([$description, ...$extra], filled(...))),
                'type' => $classification?->getLabel(),
                'price' => $amount ? substr(ProposalTotals::format($line['unit_price']), 3) : '',
                'total' => $amount ? substr(ProposalTotals::format($line['line_total'] ?? $amount['line_total']), 3) : '',
            ];
        }

        $date = filled($terms['issue_date'] ?? null) ? CarbonImmutable::parse($terms['issue_date']) : null;
        $valid = filled($terms['valid_until'] ?? null) ? CarbonImmutable::parse($terms['valid_until']) : null;
        $days = $date && $valid ? (int) $date->diffInDays($valid) : null;

        return [
            'conditions' => $terms['general_conditions'] ?? '',
            'title' => ProposalModelType::from($terms['model_type'])->pdfTitle(), 'customer' => $customer,
            'contact' => $contact?->name, 'phone' => $phones[0] ?? '', 'email' => $contact?->email ?: $customer->email,
            'date' => $date?->format('d/m/Y'), 'validity' => $days === null ? $valid?->format('d/m/Y') : $days.($days === 1 ? ' dia' : ' dias'),
            'rows' => $rows, 'total' => $total !== null ? ProposalTotals::format($total) : '',
            'terms' => $terms,
        ];
    }
}
