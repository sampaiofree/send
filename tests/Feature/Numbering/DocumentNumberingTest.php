<?php

namespace Tests\Feature\Numbering;

use App\Actions\Numbering\ConfigureDocumentNumbering;
use App\Actions\Numbering\ConfigureServiceCaseNumbering;
use App\Actions\Numbering\SaveDocumentSequence;
use App\Enums\DocumentNumberState;
use App\Enums\DocumentType;
use App\Enums\IssuanceScope;
use App\Enums\PermissionKey;
use App\Enums\TechnicalClassification;
use App\Filament\Pages\NumberingSettings;
use App\Models\DocumentNumber;
use App\Models\DocumentSequence;
use App\Models\DocumentSequenceCounter;
use App\Models\TenantMembership;
use App\Services\Numbering\DocumentNumberAllocator;
use App\Services\Numbering\NumberFormat;
use App\Services\Numbering\NumberingDefaults;
use App\Services\Numbering\SequenceCounters;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Authorization\AuthorizationTestCase;

class DocumentNumberingTest extends AuthorizationTestCase
{
    private function manager(): TenantMembership
    {
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::NumberingManage);

        return $member;
    }

    public function test_service_case_settings_recheck_permissions_and_lock_after_first_use(): void
    {
        $member = $this->manager();
        $member->tenant->service_case_format = NumberingDefaults::SERVICE_CASE;
        $member->tenant->save();
        $this->activate($member);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $format = ['prefix' => 'AT-', 'initial_counter' => 20, 'padding' => 4] + $member->tenant->service_case_format;
        Livewire::test(NumberingSettings::class)
            ->assertSeeInOrder(['Atendimentos', 'Numeração contínua', 'Editar', 'Certificados', 'Editar', 'Laudos', 'Editar'])
            ->callAction('configureCases', data: $format)
            ->assertHasNoActionErrors()->assertSee('AT-0020');
        $this->assertEquals($format, $member->tenant->fresh()->service_case_format);
        $this->assertDatabaseMissing('service_case_counters', ['tenant_id' => $member->tenant_id]);
        $configure = app(ConfigureServiceCaseNumbering::class);
        $this->invalid(fn () => $configure->execute($member->user, ['reset_annually' => true] + $format), 'year_format');
        DB::table('service_case_counters')->insert(['tenant_id' => $member->tenant_id, 'period_key' => 0, 'last_allocated' => 20]);
        $this->invalid(fn () => $configure->execute($member->user, $format), 'initial_counter');
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->assertDenied(fn () => $configure->execute($other->user, $format));
        $this->assertNull($other->tenant->fresh()->service_case_format);
    }

    private function data(array $overrides = []): array
    {
        return array_replace([
            'document_type' => 'certificate', 'series_key' => 'demo-accredited', 'prefix' => 'DEMO-A-',
            'suffix' => '-TEST', 'year_format' => 'yyyy', 'reset_annually' => true,
            'padding' => 5, 'initial_counter' => 12, 'active' => true,
        ], $overrides);
    }

    private function sequence(TenantMembership $member, array $overrides = []): DocumentSequence
    {
        return app(SaveDocumentSequence::class)->execute($member->user, null, $this->data($overrides));
    }

    private function invalid(callable $operation, string $field): void
    {
        try {
            $operation();
            $this->fail('Invalid numbering operation was accepted.');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey($field, $failure->errors());
        }
    }

    public function test_preview_reserves_nothing_and_abandoned_and_assigned_numbers_remain_occupied(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 18:00:00', 'UTC'));
        $member = $this->manager();
        $sequence = $this->sequence($member);
        $counters = app(SequenceCounters::class);
        $this->assertSame(12, $counters->next($sequence, 2026));
        $this->assertSame('DEMO-A-00012/2026-TEST', NumberFormat::display($sequence, 12, 2026));
        $this->assertSame(0, DocumentNumber::query()->count());
        $this->assertSame(0, DocumentSequenceCounter::query()->count());

        $allocator = app(DocumentNumberAllocator::class);
        $first = $allocator->reserve($member->user, $sequence, 'demo-request-1');
        $this->assertSame(12, $first->counter_value);
        $this->assertSame($first->id, $allocator->reserve($member->user, $sequence, 'demo-request-1')->id);
        $this->assertSame(1, $sequence->numbers()->count());
        $allocator->abandon($member->user, $first, 'Falha fictícia após reserva');
        $this->assertSame(DocumentNumberState::Abandoned, $allocator->reserve($member->user, $sequence, 'demo-request-1')->state);
        $this->invalid(fn () => $allocator->assign($member->user, $first, DocumentType::Certificate), 'state');

        $second = $allocator->reserve($member->user, $sequence, 'demo-request-2');
        $this->assertSame(13, $second->counter_value);
        $this->invalid(fn () => $allocator->assign($member->user, $second, DocumentType::Proposal), 'document_type');
        $this->assertSame(DocumentNumberState::Assigned, $allocator->assign($member->user, $second, DocumentType::Certificate)->state);
        $this->assertSame($second->id, $allocator->assign($member->user, $second, DocumentType::Certificate)->id);
        $this->invalid(fn () => $allocator->abandon($member->user, $second, 'Tentativa de reutilização'), 'state');

        $save = app(SaveDocumentSequence::class);
        $save->execute($member->user, $sequence, $this->data(['prefix' => 'DEMO-NEW-']));
        $updated = $sequence->fresh();
        $third = $allocator->reserve($member->user, $updated, 'demo-request-3');
        $this->assertSame('DEMO-NEW-00014/2026-TEST', $third->display_number);
        $this->assertSame('DEMO-A-00013/2026-TEST', $second->fresh()->display_number);
        $this->assertSame('DEMO-A-', $second->fresh()->format_snapshot['prefix']);
        $this->assertDenied(fn () => $second->update(['display_number' => 'FORGED']));
        $this->assertDenied(fn () => DocumentNumber::query()->update(['normalized_number' => 'FORGED']));
        $this->assertDenied(fn () => DocumentNumber::query()->delete());
        $this->assertDenied(fn () => DocumentNumber::query()->touch('display_number'));
        $this->assertSame(0, DocumentSequenceCounter::query()->update(['last_allocated' => 1]));
        $this->assertDenied(fn () => $sequence->delete());
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'document_number', 'subject_id' => $first->id, 'action' => 'document_number.abandoned']);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'document_sequence', 'subject_id' => $sequence->id, 'action' => 'document_sequence.updated']);
        $this->travelBack();
    }

    public function test_year_rollover_uses_tenant_civil_date_and_retries_keep_original_number(): void
    {
        $member = $this->manager();
        $annual = $this->sequence($member);
        $continuous = $this->sequence($member, ['series_key' => 'demo-continuous', 'prefix' => 'DEMO-C-', 'reset_annually' => false, 'year_format' => 'none']);
        $allocator = app(DocumentNumberAllocator::class);
        $this->travelTo(Carbon::parse('2027-01-01 02:59:59', 'UTC'));
        $before = $allocator->reserve($member->user, $annual, 'demo-before');
        $continuousBefore = $allocator->reserve($member->user, $continuous, 'demo-continuous-before');
        $this->assertSame(2026, $before->period_key);
        $this->assertSame(0, $continuousBefore->period_key);
        $this->travelTo(Carbon::parse('2027-01-01 03:00:00', 'UTC'));
        $after = $allocator->reserve($member->user, $annual, 'demo-after');
        $continuousAfter = $allocator->reserve($member->user, $continuous, 'demo-continuous-after');

        $this->assertSame(2027, $after->period_key);
        $this->assertSame(12, $after->counter_value);
        $this->assertSame('DEMO-A-00012/2027-TEST', $after->display_number);
        $this->assertSame($before->id, $allocator->reserve($member->user, $annual, 'demo-before')->id);
        $this->assertSame(13, $continuousAfter->counter_value);
        $this->assertSame(2, $annual->counters()->count());
        $this->assertSame(1, $continuous->counters()->count());
        $this->travelBack();
    }

    public function test_format_conflicts_counter_adjustment_and_idempotency_scope(): void
    {
        $member = $this->manager();
        $save = app(SaveDocumentSequence::class);
        $allocator = app(DocumentNumberAllocator::class);
        $sequence = $this->sequence($member);
        $this->invalid(fn () => $this->sequence($member, ['series_key' => 'demo-duplicate']), 'prefix');
        $this->invalid(fn () => $this->sequence($member, ['series_key' => 'demo-invalid', 'year_format' => 'none']), 'year_format');
        $this->invalid(fn () => $this->sequence($member, ['series_key' => 'demo-zero', 'initial_counter' => 0]), 'initial_counter');
        $other = $this->sequence($member, ['series_key' => 'demo-non-accredited', 'prefix' => 'DEMO-N-']);
        $number = $allocator->reserve($member->user, $sequence, 'demo-idempotent');
        $this->invalid(fn () => $allocator->reserve($member->user, $other, 'demo-idempotent'), 'request_key');
        $this->invalid(fn () => $save->execute($member->user, $sequence, $this->data(['initial_counter' => 20])), 'initial_counter');
        $this->invalid(fn () => $save->execute($member->user, $sequence, $this->data(['prefix' => 'DEMO-N-'])), 'prefix');
        $this->invalid(fn () => $save->adjustCounter($member->user, $sequence, ['next_counter' => 12, 'initial_counter' => 1, 'reason' => 'Tentativa fictícia']), 'next_counter');
        $save->adjustCounter($member->user, $sequence, ['next_counter' => 30, 'initial_counter' => 1, 'reason' => 'Ajuste fictício']);
        $this->assertSame(30, $allocator->reserve($member->user, $sequence, 'demo-after-adjustment')->counter_value);
        $this->assertSame(12, $number->fresh()->counter_value);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'document_sequence', 'subject_id' => $sequence->id, 'action' => 'document_sequence.counter_adjusted']);

        // A different type may legitimately use the same visible number.
        $proposal = $this->sequence($member, ['document_type' => 'proposal']);
        $this->assertSame($number->display_number, $allocator->reserve($member->user, $proposal, 'demo-proposal')->display_number);
    }

    public function test_initial_counter_can_be_corrected_before_reservation_and_period_confirmation_is_checked(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 18:00:00', 'UTC'));
        $member = $this->manager();
        $sequence = $this->sequence($member, ['prefix' => 'DEMO # ', 'suffix' => ' /X']);
        $save = app(SaveDocumentSequence::class);
        $save->adjustCounter($member->user, $sequence, ['initial_counter' => 3, 'next_counter' => 3, 'expected_period' => 2026, 'reason' => 'Correção antes de reservar']);
        $this->assertSame(0, $sequence->counters()->count());
        $this->assertSame(3, $sequence->fresh()->initial_counter);
        $allocator = app(DocumentNumberAllocator::class);
        $number = $allocator->reserve($member->user, $sequence, 'demo-corrected');
        $this->assertSame('DEMO # 00003/2026 /X', $number->display_number);
        $this->assertSame(3, NumberFormat::counterFor($sequence->fresh(), $number->display_number, 2026));
        $this->travelTo(Carbon::parse('2027-01-01 03:00:00', 'UTC'));
        $this->invalid(fn () => $save->adjustCounter($member->user, $sequence, [
            'initial_counter' => 3, 'next_counter' => 10, 'expected_period' => 2026, 'reason' => 'Confirmação anterior à virada',
        ]), 'next_counter');
        $this->assertSame(3, $allocator->reserve($member->user, $sequence, 'demo-new-year')->counter_value);
        $save->changeStatus($member->user, $sequence, false);
        $this->invalid(fn () => $allocator->reserve($member->user, $sequence, 'demo-inactive'), 'sequence');
        $this->assertSame($number->id, $allocator->reserve($member->user, $sequence, 'demo-corrected')->id);
        $save->changeStatus($member->user, $sequence, true);
        $this->assertSame(4, $allocator->reserve($member->user, $sequence, 'demo-reactivated')->counter_value);
        $this->travelBack();
    }

    public function test_legacy_numbers_preserve_display_and_advance_recognized_future_counter(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 18:00:00', 'UTC'));
        $member = $this->manager();
        $sequence = $this->sequence($member);
        $allocator = app(DocumentNumberAllocator::class);
        $legacy = $allocator->import($member->user, $sequence, 'demo-legacy-one', 'DEMO-A-00060/2026-TEST', 2026);
        $this->assertSame(60, $legacy->counter_value);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'document_sequence', 'subject_id' => $sequence->id, 'action' => 'document_sequence.legacy_counter_advanced']);
        $this->assertSame(61, $allocator->reserve($member->user, $sequence, 'demo-after-legacy')->counter_value);
        $external = $allocator->import($member->user, $sequence, 'demo-external', 'Identificação Externa 123', 2025);
        $this->assertNull($external->counter_value);
        $this->assertSame('Identificação Externa 123', $external->display_number);
        $this->assertSame($external->id, $allocator->import($member->user, $sequence, 'demo-external', 'Identificação Externa 123', 2025)->id);
        $this->invalid(fn () => $allocator->import($member->user, $sequence, 'demo-external', 'Outro número', 2025), 'request_key');
        $other = $this->sequence($member, ['series_key' => 'demo-other', 'prefix' => 'DEMO-OTHER-']);
        $this->invalid(fn () => $allocator->import($member->user, $other, 'demo-external-duplicate', 'identificação externa 123', 2025), 'display_number');
        $allocator->import($member->user, $other, 'demo-external-future', 'DEMO-FUTURE-00080/2026-TEST', 2026);
        $this->invalid(fn () => $this->sequence($member, ['series_key' => 'demo-future', 'prefix' => 'DEMO-FUTURE-']), 'prefix');

        // After a format change, the former numerical slot is still occupied,
        // even when the imported display differs from the current format.
        app(SaveDocumentSequence::class)->execute($member->user, $sequence, $this->data(['prefix' => 'DEMO-CHANGED-']));
        $this->invalid(fn () => $allocator->import($member->user, $sequence, 'demo-legacy-counter-conflict', 'DEMO-CHANGED-00060/2026-TEST', 2026), 'display_number');
        $this->travelBack();
    }

    public function test_legacy_collision_blocks_new_reservation_without_consuming_counter(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 18:00:00', 'UTC'));
        $member = $this->manager();
        $sequence = $this->sequence($member);
        $other = $this->sequence($member, ['series_key' => 'demo-other', 'prefix' => 'DEMO-OTHER-']);
        $allocator = app(DocumentNumberAllocator::class);
        $allocator->import($member->user, $other, 'demo-external', 'DEMO-A-00012/2026-TEST', 2026);
        $this->invalid(fn () => $allocator->reserve($member->user, $sequence, 'demo-blocked'), 'next_counter');
        $this->assertSame(0, $sequence->counters()->count());
        $this->assertSame(0, $sequence->numbers()->count());
        app(SaveDocumentSequence::class)->adjustCounter($member->user, $sequence, [
            'initial_counter' => 12, 'next_counter' => 13, 'reason' => 'Identificação externa preservada',
        ]);
        $this->assertSame(13, $allocator->reserve($member->user, $sequence, 'demo-blocked')->counter_value);
        $this->travelBack();
    }

    public function test_tenant_permission_and_mysql_composite_constraints(): void
    {
        $foreign = $this->manager();
        $foreignSequence = $this->sequence($foreign);
        $foreignNumber = app(DocumentNumberAllocator::class)->reserve($foreign->user, $foreignSequence, 'demo-request-shared');
        $member = $this->manager();
        $sequence = $this->sequence($member);
        $allocator = app(DocumentNumberAllocator::class);
        $number = $allocator->reserve($member->user, $sequence, 'demo-request-shared');
        $this->assertSame($foreignNumber->display_number, $number->display_number);
        $this->assertNull(DocumentNumber::query()->find($foreignNumber->id));
        $this->assertDenied(fn () => $allocator->reserve($member->user, $foreignSequence, 'demo-cross'));
        $this->assertDenied(fn () => $allocator->abandon($member->user, $foreignNumber, 'Acesso inválido'));

        $original = (array) DB::table('document_numbers')->where('id', $number->id)->first();
        unset($original['id']);
        foreach ([
            ['sequence_id' => $foreignSequence->id, 'request_key' => 'demo-fk-cross'],
            ['reserved_by_membership_id' => $foreign->id, 'request_key' => 'demo-fk-member'],
            ['document_type' => 'proposal', 'request_key' => 'demo-fk-type'],
            ['request_key' => 'demo-duplicate-slot', 'normalized_number' => 'DUPLICATE-SLOT'],
            ['request_key' => 'demo-duplicate-display', 'counter_value' => 999],
            ['counter_value' => 999, 'normalized_number' => 'DUPLICATE-KEY'],
        ] as $changes) {
            try {
                DB::table('document_numbers')->insert(array_replace($original, $changes));
                $this->fail('MySQL accepted a duplicate or cross-tenant reservation.');
            } catch (QueryException $exception) {
                $this->assertSame('23000', $exception->getCode());
            }
        }
        $unprivileged = TenantMembership::factory()->for($member->tenant)->create();
        $this->activate($unprivileged);
        $this->assertDenied(fn () => $allocator->reserve($unprivileged->user, $sequence, 'demo-no-permission'));
        $this->assertDenied(fn () => app(SaveDocumentSequence::class)->execute($unprivileged->user, null, $this->data()));
    }

    public function test_new_company_can_reserve_without_setup_and_keep_separate_counters(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 18:00:00', 'UTC'));
        $member = $this->manager();
        $allocator = app(DocumentNumberAllocator::class);
        $this->invalid(fn () => $allocator->reserveForIssuance($member->user, DocumentType::Certificate, 'no-classification'), 'classification');
        $this->assertSame(0, DocumentSequence::count());
        foreach ([
            [DocumentType::Proposal, null, 'PROP-00001/2026'],
            [DocumentType::WorkOrder, null, 'OS-00001/2026'],
            [DocumentType::Certificate, TechnicalClassification::Accredited, 'CERT-00001/2026'],
        ] as [$type, $classification, $expected]) {
            $first = $allocator->reserveForIssuance($member->user, $type, $type->value, $classification);
            $this->assertSame($expected, $first->display_number);
            $this->assertSame($first->id, $allocator->reserveForIssuance($member->user, $type, $type->value, $classification)->id);
        }
        $this->assertSame('CERT-00002/2026', $allocator->reserveForIssuance($member->user, DocumentType::Certificate, 'demo-second', TechnicalClassification::NonAccredited)->display_number);
        $this->assertSame(3, DocumentSequence::count());
        $this->assertSame(3, DocumentSequenceCounter::count());
        $this->assertSame(4, DocumentNumber::count());
        $other = $this->manager();
        $this->assertSame('PROP-00001/2026', $allocator->reserveForIssuance($other->user, DocumentType::Proposal, 'proposal')->display_number);
        $this->travelBack();
    }

    public function test_filament_toggle_uses_ready_formats_and_restores_each_mode_without_restarting(): void
    {
        $member = $this->manager();
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $issue = fn (string $key) => app(DocumentNumberAllocator::class)->reserveForIssuance($member->user, DocumentType::Certificate, $key, TechnicalClassification::Accredited);
        $shared = $issue('demo-first');
        $toggle = fn (bool $split) => Livewire::test(NumberingSettings::class)
            ->callAction('configure', arguments: ['type' => 'certificate'], data: ['split' => $split])->assertHasNoActionErrors();
        $toggle(true)->assertSee('CERT-A-00001/')->assertSee('CERT-NA-00001/');
        $first = $issue('demo-first-split');
        $toggle(false)->assertSee('CERT-00002/');
        $second = $issue('demo-second');
        $this->assertSame($shared->sequence_id, $second->sequence_id);
        $this->assertSame(2, $second->counter_value);
        $toggle(true)->assertSee('CERT-A-00002/');
        $this->assertSame($first->sequence_id, $issue('demo-second-split')->sequence_id);
        $this->assertSame(3, DocumentSequence::count());
    }

    public function test_mysql_rejects_duplicate_and_invalid_automatic_assignments(): void
    {
        $member = $this->manager();
        app(DocumentNumberAllocator::class)->reserveForIssuance($member->user, DocumentType::Proposal, 'demo-proposal');
        $other = $this->sequence($member, ['document_type' => 'proposal', 'prefix' => 'DEMO-ALT-']);
        foreach ([
            ['issuance_scope' => 'default'],
            ['issuance_scope' => 'accredited'],
            ['issuance_scope' => 'other'],
            ['issuance_paused' => 1],
        ] as $attributes) {
            try {
                DB::table('document_sequences')->where('tenant_id', $member->tenant_id)->where('id', $other->id)->update($attributes);
                $this->fail('MySQL accepted an invalid automatic assignment.');
            } catch (QueryException $exception) {
                $this->assertContains($exception->errorInfo[1], [1062, 3819]);
            }
        }
    }

    public function test_overview_shows_ready_defaults_and_configures_without_exposing_internal_keys(): void
    {
        $member = $this->manager();
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $page = Livewire::test(NumberingSettings::class)
            ->assertSeeInOrder(['Sequência de numeração', 'Propostas', 'Ordens de Serviço', 'Certificados', 'Laudos'])
            ->assertDontSee('Opções avançadas')->assertDontSee('Nova sequência')
            ->assertActionDoesNotExist('create')->assertActionDoesNotExist('changeStatus')->assertActionDoesNotExist('edit')
            ->assertSee('PROP-00001/')->assertSee('OS-00001/')->assertSee('CERT-00001/')->assertSee('LAU-00001/')->assertDontSee('Série documental');
        $this->assertSame(0, DocumentSequence::count());
        $page->callAction('configure', arguments: ['type' => 'proposal'], data: [
            'default' => ['prefix' => 'DEMO-P-', 'initial_counter' => 27, 'series_key' => 'forged'],
        ])->assertHasNoActionErrors()->assertSee('DEMO-P-00027');
        $proposal = DocumentSequence::query()->sole();
        $this->assertTrue(Str::isUuid($proposal->series_key));
        $this->assertSame(DocumentType::Proposal, $proposal->document_type);
        $page->assertDontSee($proposal->series_key)->assertDontSee('Identificação da série')
            ->callAction('configure', arguments: ['type' => 'proposal'], data: [
                'default' => ['prefix' => 'DEMO-EDIT-'],
            ])->assertHasNoActionErrors()->assertSee('DEMO-EDIT-00027');
        $this->assertSame('DEMO-EDIT-', $proposal->fresh()->prefix);
        $this->assertSame(1, DocumentSequence::count());

        $page->callAction('configure', arguments: ['type' => 'certificate'], data: [
            'split' => true,
            'accredited' => ['prefix' => 'DEMO-A-'], 'non_accredited' => ['prefix' => 'DEMO-A-'],
        ])->assertHasActionErrors(['non_accredited.prefix']);
        $this->assertSame(1, DocumentSequence::count());
        $page->setActionData(['non_accredited' => ['prefix' => 'DEMO-N-']])->callMountedAction()
            ->assertHasNoActionErrors()->assertSee('Acreditados')->assertSee('Não acreditados')
            ->assertSee('DEMO-A-00001')->assertSee('DEMO-N-00001');
        $this->assertSame(3, DocumentSequence::count());
        $this->assertSame(0, DocumentSequenceCounter::count());
        $this->assertSame(0, DocumentNumber::count());
    }

    public function test_automatic_issuance_preserves_history_across_shared_and_split_modes(): void
    {
        $member = $this->manager();
        $configure = app(ConfigureDocumentNumbering::class);
        $allocator = app(DocumentNumberAllocator::class);
        $issue = fn (string $key, ?TechnicalClassification $classification) => $allocator->reserveForIssuance($member->user, DocumentType::Certificate, $key, $classification);
        $a = TechnicalClassification::Accredited;
        $n = TechnicalClassification::NonAccredited;
        $shared = $this->sequence($member, ['series_key' => 'demo-any-key']);
        $this->invalid(fn () => $issue('demo-retry', $a), 'sequence');
        $configure->execute($member->user, DocumentType::Certificate, [], bindings: ['default' => $shared->id]);
        $this->invalid(fn () => $issue('demo-retry', null), 'classification');
        $first = $issue('demo-retry', $a);
        $assigned = $allocator->assign($member->user, $first, DocumentType::Certificate);
        $this->assertSame($shared->id, $first->sequence_id);
        $this->assertSame(13, $issue('demo-shared', $n)->counter_value);
        $this->assertSame('default', $first->format_snapshot['issuance_scope']);
        $this->assertSame('accredited', $first->format_snapshot['classification']);

        $split = [
            'split' => true,
            'accredited' => $this->data(['prefix' => 'DEMO-X-']),
            'non_accredited' => $this->data(['prefix' => 'DEMO-Y-']),
        ];
        $configure->execute($member->user, DocumentType::Certificate, $split);
        $this->assertTrue($shared->fresh()->issuance_paused);
        $this->assertSame($assigned->id, $issue('demo-retry', $a)->id);
        $this->invalid(fn () => $issue('demo-retry', $n), 'request_key');
        $accredited = $issue('demo-split-a', $a);
        $nonAccredited = $issue('demo-split-n', $n);
        $this->assertStringStartsWith('DEMO-X-00012', $accredited->display_number);
        $this->assertStringStartsWith('DEMO-Y-00012', $nonAccredited->display_number);
        $this->assertNotSame($accredited->sequence_id, $nonAccredited->sequence_id);
        $save = app(SaveDocumentSequence::class);
        $save->changeStatus($member->user, $nonAccredited->sequence, false);
        $this->invalid(fn () => $issue('demo-inactive', $n), 'sequence');
        $this->assertSame(13, $issue('demo-still-active', $a)->counter_value);
        $allocator->abandon($member->user, $nonAccredited, 'Exemplo fictício');
        $configure->execute($member->user, DocumentType::Certificate, ['default' => ['prefix' => $shared->prefix]]);
        $this->assertSame(DocumentNumberState::Abandoned, $issue('demo-split-n', $n)->state);
        $this->assertSame(14, $issue('demo-return', $n)->counter_value);
        $this->assertSame($assigned->format_snapshot, $assigned->fresh()->format_snapshot);
        $this->assertSame($assigned->display_number, $assigned->fresh()->display_number);
        $this->invalid(fn () => $save->execute($member->user, $shared, array_replace($shared->attributesToArray(), ['reset_annually' => false])), 'reset_annually');
        $this->assertDatabaseHas('activity_logs', ['subject_id' => $shared->id, 'subject_type' => 'document_sequence', 'action' => 'document_sequence.issuance_changed']);
    }

    public function test_issuance_scopes_enforce_type_tenant_permissions_and_atomic_selection(): void
    {
        $foreign = $this->manager();
        $foreignSequence = $this->sequence($foreign);
        $member = $this->manager();
        $configure = app(ConfigureDocumentNumbering::class);
        $allocator = app(DocumentNumberAllocator::class);
        $sequence = $this->sequence($member);
        $this->invalid(fn () => $configure->execute($member->user, DocumentType::Certificate, [], bindings: ['default' => $foreignSequence->id]), 'default');
        $this->invalid(fn () => $configure->execute($member->user, DocumentType::Certificate, [
            'split' => true, 'accredited' => ['prefix' => 'DEMO-ROLLBACK-'],
        ], bindings: ['accredited' => $sequence->id, 'non_accredited' => $sequence->id]), 'non_accredited');
        $this->assertSame($sequence->prefix, $sequence->fresh()->prefix);
        $this->invalid(fn () => $configure->execute($member->user, DocumentType::Proposal, ['split' => true]), 'split');
        $this->invalid(fn () => $configure->execute($member->user, DocumentType::Proposal, [], bindings: ['default' => $sequence->id]), 'default');
        foreach ([DocumentType::Proposal, DocumentType::WorkOrder] as $type) {
            $configure->execute($member->user, $type, ['default' => $this->data()]);
            $number = $allocator->reserveForIssuance($member->user, $type, 'demo-'.$type->value);
            $this->assertSame($type, $number->document_type);
            $this->assertSame(12, $number->counter_value);
        }
        $this->invalid(fn () => $allocator->reserveForIssuance($member->user, DocumentType::Proposal, 'demo-work_order'), 'request_key');
        $this->invalid(fn () => $allocator->reserveForIssuance($member->user, DocumentType::Proposal, 'demo-extra', TechnicalClassification::Accredited), 'classification');
        $unprivileged = TenantMembership::factory()->for($member->tenant)->create();
        $this->activate($unprivileged);
        $this->assertDenied(fn () => $configure->execute($unprivileged->user, DocumentType::Proposal, ['default' => $this->data()]));
        $this->assertDenied(fn () => $allocator->reserveForIssuance($unprivileged->user, DocumentType::Proposal, 'demo-proposal'));
    }

    public function test_central_numbering_previews_only_the_current_tenant_period_and_forbids_independent_edits(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 18:00:00', 'UTC'));
        $member = $this->manager();
        foreach ([DocumentType::Proposal, DocumentType::WorkOrder] as $type) {
            app(ConfigureDocumentNumbering::class)->execute($member->user, $type, ['default' => ['prefix' => 'ANTIGA-']]);
        }
        $member->tenant->service_case_format = [
            'prefix' => 'ATD-', 'initial_counter' => 50, 'year_format' => 'yyyy', 'reset_annually' => true, 'padding' => 4,
        ];
        $member->tenant->save();
        $this->activate($member);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $other = TenantMembership::factory()->create();
        DB::table('service_case_counters')->insert([
            ['tenant_id' => $other->tenant_id, 'period_key' => 2026, 'last_allocated' => 120],
            ['tenant_id' => $member->tenant_id, 'period_key' => 2025, 'last_allocated' => 97],
        ]);
        $page = Livewire::test(NumberingSettings::class)
            ->assertSeeInOrder(['Atendimentos', 'ATD-0050/2026', 'A proposta herda esse número na emissão e a OS, na liberação.', 'Certificados', 'Laudos'])
            ->assertDontSee('ANTIGA-')->assertDontSee('A numeração anterior precisa de conferência.');
        $this->assertDatabaseMissing('service_case_counters', ['tenant_id' => $member->tenant_id, 'period_key' => 2026]);
        DB::table('service_case_counters')->insert(['tenant_id' => $member->tenant_id, 'period_key' => 2026, 'last_allocated' => 82]);
        $page->callAction('configure', arguments: ['type' => 'report'], data: ['default' => ['prefix' => 'LAUDO-']])
            ->assertHasNoActionErrors()->assertSee('ATD-0083/2026')->assertSee('LAUDO-00001/2026');
        foreach (['proposal', 'work_order'] as $type) {
            Livewire::test(NumberingSettings::class)->mountAction('configure', arguments: ['type' => $type])->assertForbidden();
            Livewire::test(NumberingSettings::class)->mountAction('adjustCounter', arguments: ['type' => $type, 'scope' => 'default'])->assertForbidden();
        }
        $this->assertSame(2, DocumentSequence::query()->where('prefix', 'ANTIGA-')->count());
        $this->assertSame(0, DocumentNumber::count());
        $this->assertDatabaseHas('service_case_counters', ['tenant_id' => $member->tenant_id, 'period_key' => 2026, 'last_allocated' => 82]);
    }

    public function test_central_numbering_preserves_the_warning_for_an_unlinked_document_route(): void
    {
        $member = $this->manager();
        $this->sequence($member, ['document_type' => 'proposal']);
        $member->tenant->service_case_format = ['initial_counter' => 14757, 'year_format' => 'none', 'reset_annually' => false, 'padding' => 1];
        $member->tenant->save();
        $this->activate($member);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);

        Livewire::test(NumberingSettings::class)->assertSee('14757')->assertSee('Numeração contínua')
            ->assertSee('Propostas · A numeração anterior precisa de conferência.')
            ->assertDontSee('OS-00001/')->assertSee('CERT-00001/')->assertSee('LAU-00001/');
        $this->assertSame(1, DocumentSequence::count());
        $this->assertNull(DocumentSequence::query()->sole()->issuance_scope);
    }

    public function test_settings_do_not_allow_arbitrary_sequences_or_reassignment_to_a_legacy_record(): void
    {
        $member = $this->manager();
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $configure = app(ConfigureDocumentNumbering::class);
        $type = DocumentType::WorkOrder;
        $configure->execute($member->user, $type, ['default' => ['prefix' => 'DEMO-OS-']]);
        $current = DocumentSequence::query()->sole();
        $legacy = $this->sequence($member, ['document_type' => 'work_order', 'prefix' => 'DEMO-LEGACY-']);
        $original = $legacy->fresh()->attributesToArray();
        $this->invalid(fn () => $configure->execute($member->user, $type, ['default' => ['sequence_id' => $legacy->id]]), 'default.sequence_id');
        $this->invalid(fn () => $configure->execute($member->user, $type, [], bindings: ['default' => $legacy->id]), 'sequence');
        $this->invalid(fn () => $configure->execute($member->user, DocumentType::Report, ['split' => true, 'default' => $this->data()]), 'split');

        Livewire::test(NumberingSettings::class)->assertDontSee('DEMO-LEGACY-')
            ->callAction('configure', arguments: ['type' => 'work_order'], data: [
                'default' => ['prefix' => 'DEMO-EDIT-', 'series_key' => 'forged', 'sequence_id' => $legacy->id],
                'accredited' => $this->data(),
            ])->assertHasNoActionErrors()->assertSee('DEMO-EDIT-');
        $this->assertSame(2, DocumentSequence::count());
        $this->assertSame('DEMO-EDIT-', $current->fresh()->prefix);
        $this->assertSame($current->series_key, $current->fresh()->series_key);
        $this->assertSame($original, $legacy->fresh()->attributesToArray());

        Livewire::test(NumberingSettings::class)->mountAction('configure', arguments: ['type' => 'unknown'])->assertForbidden();
        $this->assertSame(2, DocumentSequence::count());
    }

    public function test_adjustment_targets_only_the_selected_classification_and_rechecks_mode_on_confirmation(): void
    {
        $member = $this->manager();
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $arguments = ['type' => 'certificate', 'scope' => 'non_accredited'];
        $adjustment = ['next_counter' => '25', 'initial_counter' => 1, 'reason' => 'Ajuste fictício'];
        $page = Livewire::test(NumberingSettings::class)
            ->callAction('configure', arguments: ['type' => 'certificate'], data: ['split' => true])
            ->assertHasNoActionErrors()->assertSee('Ajustar contador de não acreditados')
            ->callAction('adjustCounter', arguments: $arguments, data: $adjustment)
            ->assertHasNoActionErrors()->assertSee('CERT-NA-00025/')->assertSee('CERT-A-00001/');
        $this->assertSame(2, DocumentSequence::count());
        $this->assertSame(24, DocumentSequenceCounter::query()->sole()->last_allocated);
        $page->mountAction('adjustCounter', arguments: $arguments);
        app(ConfigureDocumentNumbering::class)->execute($member->user, DocumentType::Certificate, ['default' => ['prefix' => 'DEMO-UNICO-']]);
        $page->setActionData(['next_counter' => '80', 'reason' => 'Confirmação desatualizada'])->callMountedAction()
            ->assertHasActionErrors(['next_counter']);
        $this->assertSame(24, DocumentSequenceCounter::query()->sole()->last_allocated);
        $this->assertSame(0, DocumentNumber::count());
        $unprivileged = TenantMembership::factory()->for($member->tenant)->create();
        $this->activate($unprivileged);
        $this->assertDenied(fn () => app(ConfigureDocumentNumbering::class)->adjustCounter($unprivileged->user, DocumentType::Certificate, IssuanceScope::Shared, $adjustment));
    }

    public function test_unlinked_history_is_preserved_until_reconciliation(): void
    {
        $member = $this->manager();
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $legacy = $this->sequence($member);
        $number = app(DocumentNumberAllocator::class)->reserve($member->user, $legacy, 'demo-before-reconciliation');
        Livewire::test(NumberingSettings::class)->assertSee('A numeração anterior precisa de conferência.')
            ->assertDontSee($legacy->series_key)
            ->callAction('configure', arguments: ['type' => 'certificate'], data: ['split' => true])
            ->assertHasActionErrors(['accredited.prefix']);
        $this->assertSame(1, DocumentSequence::count());
        $this->assertNull($legacy->fresh()->issuance_scope);
        $this->assertSame($number->display_number, $number->fresh()->display_number);
    }

    public function test_filament_configuration_and_counter_adjustment_without_exposing_reservations(): void
    {
        $member = $this->manager();
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);

        $arguments = ['type' => 'certificate'];
        $counter = $arguments + ['scope' => 'default'];
        $page = Livewire::test(NumberingSettings::class)
            ->callAction('configure', arguments: $arguments, data: ['default' => ['initial_counter' => 12]])
            ->assertHasNoActionErrors()->assertSee('Ajustar contador');
        $sequence = DocumentSequence::query()->sole();
        $this->assertTrue(Str::isUuid($sequence->series_key));
        $this->assertSame(IssuanceScope::Shared, $sequence->issuance_scope);
        $this->assertSame(0, DocumentSequenceCounter::count());
        $page->mountAction('configure', arguments: $arguments)
            ->assertDontSee('Criar nova sequência')->assertDontSee('sequence_id')->assertDontSee($sequence->series_key)
            ->unmountAction()
            ->callAction('adjustCounter', arguments: $counter, data: ['next_counter' => '5', 'initial_counter' => 12, 'reason' => 'Teste inválido'])
            ->assertHasActionErrors(['next_counter'])
            ->setActionData(['next_counter' => '50', 'reason' => 'Ajuste fictício'])->callMountedAction()
            ->assertHasNoActionErrors()->assertSee('CERT-00050/')
            ->callAction('configure', arguments: $arguments, data: ['default' => ['suffix' => '-DEMO', 'initial_counter' => 1]])
            ->assertHasNoActionErrors()->assertSee('-DEMO');
        $this->assertSame(50, app(SequenceCounters::class)->next($sequence->fresh(), app(SequenceCounters::class)->year()));
        $this->assertSame(12, $sequence->fresh()->initial_counter);
        $this->assertSame(0, DocumentNumber::count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'document_sequence.counter_adjusted', 'subject_id' => $sequence->id]);
        $url = '/app/'.$member->tenant->slug.'/settings/numbering';
        $this->get($url)->assertOk()->assertSee('Numeração de documentos');
        $unprivileged = TenantMembership::factory()->create();
        $this->actingAs($unprivileged->user)->get('/app/'.$unprivileged->tenant->slug.'/settings/numbering')->assertForbidden();
    }
}
