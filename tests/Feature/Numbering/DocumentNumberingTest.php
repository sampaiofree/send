<?php

namespace Tests\Feature\Numbering;

use App\Actions\Numbering\SaveDocumentSequence;
use App\Enums\DocumentNumberState;
use App\Enums\DocumentType;
use App\Enums\PermissionKey;
use App\Filament\Resources\DocumentSequenceResource\Pages\ListDocumentSequences;
use App\Models\DocumentNumber;
use App\Models\DocumentSequence;
use App\Models\DocumentSequenceCounter;
use App\Models\TenantMembership;
use App\Services\Numbering\DocumentNumberAllocator;
use App\Services\Numbering\NumberFormat;
use App\Services\Numbering\SequenceCounters;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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

    public function test_filament_configuration_and_counter_adjustment_without_exposing_reservations(): void
    {
        $member = $this->manager();
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);

        Livewire::test(ListDocumentSequences::class)
            ->callAction('create', data: $this->data())->assertHasNoActionErrors();
        $sequence = DocumentSequence::query()->sole();
        $this->assertSame(0, DocumentSequenceCounter::query()->count());
        $this->assertSame(0, DocumentNumber::query()->count());
        Livewire::test(ListDocumentSequences::class)->assertCanSeeTableRecords([$sequence])
            ->callAction(TestAction::make('adjustCounter')->table($sequence), data: ['next_counter' => '5', 'initial_counter' => 12, 'reason' => 'Teste inválido'])->assertHasActionErrors(['next_counter']);
        Livewire::test(ListDocumentSequences::class)
            ->callAction(TestAction::make('adjustCounter')->table($sequence), data: ['next_counter' => '50', 'initial_counter' => 12, 'reason' => 'Ajuste fictício'])->assertHasNoActionErrors()
            ->callAction(TestAction::make('edit')->table($sequence), data: ['suffix' => '-DEMO'])->assertHasNoActionErrors();
        $this->assertSame(50, app(SequenceCounters::class)->next($sequence->fresh(), app(SequenceCounters::class)->year()));
        $this->assertSame(0, DocumentNumber::query()->count());
        Livewire::test(ListDocumentSequences::class)->callAction(TestAction::make('changeStatus')->table($sequence))->assertHasNoActionErrors();
        $this->assertFalse($sequence->fresh()->active);
        $url = '/app/'.$member->tenant->slug.'/settings/numbering';
        $this->get($url)->assertOk()->assertSee('Numeração de documentos');
        $unprivileged = TenantMembership::factory()->create();
        $this->actingAs($unprivileged->user)->get('/app/'.$unprivileged->tenant->slug.'/settings/numbering')->assertForbidden();
    }
}
