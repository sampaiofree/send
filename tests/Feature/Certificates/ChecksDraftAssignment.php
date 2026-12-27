<?php

namespace Tests\Feature\Certificates;

use App\Actions\Certificates\AssignCertificateDraft;
use App\Actions\Certificates\RequestTechnicalCorrection;
use App\Actions\Certificates\SaveCertificateDraft;
use App\Actions\Executions\RecordExecutionItem;
use App\Enums\PermissionKey;
use App\Models\TenantMembership;
use App\Services\Certificates\CertificateContent;
use App\Services\Certificates\CertificateReviewReadiness;
use Illuminate\Validation\ValidationException;

trait ChecksDraftAssignment
{
    public function test_draft_assignment_is_exclusive_scoped_and_versioned(): void
    {
        $actor = $this->member->user;
        $drafts = app(SaveCertificateDraft::class);
        $assign = app(AssignCertificateDraft::class);
        $certificate = $drafts->create($actor, $this->item->id);
        $revision = $certificate->workingRevision;
        $old = $revision->draftFingerprint();
        $this->assertSame($this->member->id, $revision->drafter_membership_id);
        $other = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($other, PermissionKey::CertificatesDraft);
        $this->activate($other);
        $this->assertDenied(fn () => $drafts->save($other->user, $certificate, $old, ['technical' => []]));
        $this->assertDenied(fn () => $assign->run($other->user, $certificate, $revision->workflowFingerprint(), 'transfer', $other->id));
        $this->activate($this->member);
        $released = $assign->run($actor, $certificate, $revision->workflowFingerprint(), 'release');
        $this->assertNull($released->drafter_membership_id);
        $this->assertDenied(fn () => $drafts->save($actor, $certificate, $old, ['technical' => []]));
        $this->activate($other);
        $claimed = $assign->run($other->user, $certificate, $released->workflowFingerprint(), 'claim');
        $this->assertSame($other->id, $claimed->drafter_membership_id);
        $this->assertSame($this->member->id, $claimed->created_by_membership_id);
        $this->activate($this->member);
        $this->assertDenied(fn () => $assign->run($actor, $certificate, $released->workflowFingerprint(), 'claim'));
        $supervisor = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($supervisor, PermissionKey::CertificatesAssign);
        $disabled = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($disabled, PermissionKey::CertificatesDraft);
        $disabled->update(['disabled_at' => now(), 'status' => 'inactive']);
        $foreign = TenantMembership::factory()->create();
        $this->activate($supervisor);
        $this->assertTrue($supervisor->user->can('view', $certificate));
        $this->assertFalse($supervisor->user->can('update', $certificate));
        $this->assertFalse($supervisor->user->can('create', $certificate::class));
        foreach ([$foreign, $disabled, $supervisor] as $invalid) {
            try {
                $assign->run($supervisor->user, $certificate, $claimed->workflowFingerprint(), 'transfer', $invalid->id);
                $this->fail('Destino inelegível aceito.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('membership_id', $exception->errors());
            }
        }
        $returned = $assign->run($supervisor->user, $certificate, $claimed->workflowFingerprint(), 'transfer', $this->member->id);
        $this->activate($this->member);
        $this->assertSame(3, $returned->assignment_version);
        $this->assertSame($revision->content_hash, $returned->content_hash);
        $this->assertNotSame($old, $returned->draftFingerprint());
        $saved = $drafts->save($actor, $certificate, $returned->draftFingerprint(), ['technical' => $returned->technical_snapshot]);
        $this->assertSame($revision->content_hash, $saved->content_hash);
        $this->expectException(ValidationException::class);
        $drafts->save($actor, $certificate, $old, ['technical' => []]);
    }

    public function test_legacy_draft_assignment_keeps_frozen_fields_during_unrelated_updates(): void
    {
        $actor = $this->member->user;
        $drafts = app(SaveCertificateDraft::class);
        $certificate = $drafts->create($actor, $this->item->id);
        $legacy = $certificate->workingRevision;
        $legacy->technical_snapshot = ['results_notes' => 'Texto legado'] + $legacy->technical_snapshot;
        $legacy->content_hash = CertificateContent::hash($legacy);
        $legacy->save();
        $saved = $drafts->save($actor, $certificate, $legacy->draftFingerprint(), [
            'technical' => ['temperature' => '23'], 'issue_date' => '2025-01-04',
        ]);
        $this->assertSame('Texto legado', $saved->technical_snapshot['results_notes']);
        $action = app(RecordExecutionItem::class);
        $action->update($actor, $this->item, $action->fingerprint($this->item), [
            'status' => 'performed', 'performed_on' => '2025-01-03', 'classification' => 'non_accredited',
            'technical' => ['procedure' => 'Versão nova', 'results' => 'Valores manuais registrados'],
            'change_reason' => 'Correção do procedimento',
        ]);
        $this->assertSame('Texto legado', $saved->refresh()->technical_snapshot['results_notes']);
        $this->assertSame('Versão nova', $saved->technical_snapshot['procedure_description']);
    }

    public function test_requested_technical_correction_rebases_only_the_initial_draft(): void
    {
        $actor = $this->member->user;
        $drafts = app(SaveCertificateDraft::class);
        $certificate = $drafts->create($actor, $this->item->id);
        $revision = $certificate->workingRevision;
        $saved = $drafts->save($actor, $certificate, $revision->draftFingerprint(), [
            'technical' => ['procedure_description' => 'Sobrescrita indevida', 'temperature' => '23'],
            'issue_date' => '2025-01-04',
        ]);
        $this->assertSame('Procedimento fictício PT-07', $saved->technical_snapshot['procedure_description']);
        $this->assertSame('23', $saved->technical_snapshot['temperature']);
        $reason = 'Verificar o procedimento';
        app(RequestTechnicalCorrection::class)->run($actor, $certificate, $saved->workflowFingerprint(), $reason);
        $this->assertSame($reason, $this->item->technicalCorrectionReason());
        $this->assertStringContainsString('Aguarde a correção técnica', implode(' ', app(CertificateReviewReadiness::class)->issues($saved)));
        $action = app(RecordExecutionItem::class);
        $input = ['status' => 'performed', 'performed_on' => '2025-01-03', 'classification' => 'non_accredited',
            'technical' => ['procedure' => 'Procedimento corrigido', 'results' => 'Valores manuais registrados']];
        try {
            $action->update($actor, $this->item, $action->fingerprint($this->item), $input);
            $this->fail('Alteração sem justificativa.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('change_reason', $exception->errors());
        }
        $item = $action->update($actor, $this->item, $action->fingerprint($this->item), $input + ['change_reason' => $reason]);
        $this->assertNull($item->technicalCorrectionReason());
        $this->assertSame(2, $item->technicalRecords()->count());
        $this->assertSame('Procedimento fictício PT-07', $this->item->currentTechnicalRecord->data['procedure']);
        $updated = $certificate->refresh()->workingRevision;
        $this->assertSame($item->current_technical_record_id, $updated->technical_record_id);
        $this->assertSame('Procedimento corrigido', $updated->technical_snapshot['procedure_description']);
        $this->assertSame('23', $updated->technical_snapshot['temperature']);
        $this->assertSame('2025-01-04', $updated->issue_date->toDateString());
        $this->assertNotSame($saved->content_hash, $updated->content_hash);
        $this->expectException(ValidationException::class);
        $drafts->save($actor, $certificate, $saved->draftFingerprint(), ['technical' => []]);
    }
}
