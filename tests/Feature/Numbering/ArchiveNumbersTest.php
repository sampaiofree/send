<?php

namespace Tests\Feature\Numbering;

use App\Actions\Numbering\ConfigureDocumentNumbering;
use App\Enums\DocumentType;
use App\Enums\IssuanceScope;
use App\Enums\PermissionKey;
use App\Enums\TechnicalClassification;
use App\Models\DocumentNumber;
use App\Models\DocumentSequence;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Numbering\DocumentNumberAllocator;
use App\Services\Numbering\NumberingDefaults;
use App\Services\Numbering\SequenceCounters;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Authorization\AuthorizationTestCase;

class ArchiveNumbersTest extends AuthorizationTestCase
{
    private User $actor;

    private int $year;

    private ConfigureDocumentNumbering $config;

    protected function setUp(): void
    {
        parent::setUp();
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::NumberingManage, PermissionKey::CertificatesImportExisting);
        $this->actor = $member->user;
        $this->year = app(SequenceCounters::class)->year();
        $this->config = app(ConfigureDocumentNumbering::class);
    }

    private function reserve(string $number, string $classification = 'accredited'): DocumentNumber
    {
        return app(DocumentNumberAllocator::class)->recordArchive($this->actor, compact('number', 'classification') + ['issue_date' => $this->year.'-01-01']);
    }

    private function blocked(string $number): void
    {
        try {
            $this->reserve($number);
            $this->fail('Aceitou número indisponível.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('number', $error->errors());
        }
    }

    public function test_cutover_is_fixed_even_after_internal_reservations_and_abandonment(): void
    {
        $this->config->execute($this->actor, DocumentType::Certificate, ['default' => NumberingDefaults::format(DocumentType::Certificate)]);
        $this->config->adjustCounter($this->actor, DocumentType::Certificate, IssuanceScope::Shared, ['initial_counter' => 1, 'next_counter' => 5001, 'reason' => 'Virada fictícia']);
        $year = $this->year;
        $this->assertSame(3500, $this->reserve("CERT-03500/$year")->counter_value);
        $this->assertSame(5000, $this->reserve("CERT-5000/$year")->counter_value);
        $this->blocked("CERT-05000/$year");
        $this->blocked("CERT-05001/$year");
        $allocator = app(DocumentNumberAllocator::class);
        $first = $allocator->reserveForIssuance($this->actor, DocumentType::Certificate, 'first', TechnicalClassification::Accredited);
        $this->assertSame(5001, $first->counter_value);
        $this->blocked($first->display_number);
        $allocator->abandon($this->actor, $first, 'Teste');
        $this->blocked($first->display_number);
        $this->config->adjustCounter($this->actor, DocumentType::Certificate, IssuanceScope::Shared, ['initial_counter' => 1, 'next_counter' => 5300, 'reason' => 'Avanço fictício']);
        $this->blocked("CERT-05100/$year");
        $this->reserve("CERT-03499/$year");
        $this->assertSame(5300, app(SequenceCounters::class)->next(DocumentSequence::sole(), $year));
    }

    public function test_period_series_classification_and_external_identifiers_are_distinct(): void
    {
        $this->config->execute($this->actor, DocumentType::Certificate, ['split' => true, 'accredited' => ['initial_counter' => 5001], 'non_accredited' => ['initial_counter' => 5]]);
        $previous = $this->year - 1;
        $number = $this->reserve("cert-A-09000/$previous");
        $this->assertSame($previous, $number->period_key);
        $this->assertSame("cert-A-09000/$previous", $number->display_number);
        $this->assertSame(9000, $number->counter_value);
        $this->assertSame(3500, $this->reserve("CERT-A-03500/$this->year")->counter_value);
        $this->blocked("CERT-NA-00001/$this->year");
        $this->assertSame(1, $this->reserve("CERT-NA-00001/$this->year", 'non_accredited')->counter_value);
        $this->assertNull($this->reserve('CAL-0001/2025')->counter_value);
        $this->blocked('cal-0001/2025');
        $this->assertFalse(DocumentSequence::query()->has('counters')->exists());
    }
}
