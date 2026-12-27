<?php

namespace Tests\Feature\Certificates;

use App\Actions\Certificates\SaveCertificateDraft;
use App\Enums\PermissionKey;
use App\Filament\Resources\CertificateResource\Pages\EditCertificateDraft;
use App\Filament\Resources\WorkOrderResource\Pages\ServiceExecutionItemPage;
use App\Models\TenantMembership;
use Filament\Facades\Filament;
use Livewire\Livewire;

trait ChecksCaseEditor
{
    public function test_case_editor_exposes_assignment_actions_and_preserves_unsaved_work(): void
    {
        $certificate = app(SaveCertificateDraft::class)->create($this->member->user, $this->item->id);
        $other = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->roleFor($other, PermissionKey::CertificatesDraft);
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $editor = fn () => Livewire::test(EditCertificateDraft::class, ['record' => $certificate->id]);

        $editor()->assertActionHidden('transferDraft')->assertActionHidden('claimDraft')
            ->set('data.issue_date', '2025-01-04')->callAction('releaseDraft')
            ->assertSet('data.issue_date', '2025-01-04')->assertActionVisible('releaseDraft');
        $this->assertSame($this->member->id, $certificate->workingRevision()->firstOrFail()->drafter_membership_id);

        $editor()->callAction('releaseDraft')->assertHasNoActionErrors()->assertSee('Aguardando responsável')
            ->assertActionHidden('submit')->assertActionVisible('claimDraft')
            ->callAction('claimDraft')->assertHasNoActionErrors()->assertActionVisible('releaseDraft')
            ->set('data.issue_date', '2025-01-04')->call('save')->assertHasNoFormErrors();
        $this->assertSame('2025-01-04', $certificate->workingRevision()->firstOrFail()->issue_date->toDateString());

        $this->roleFor($this->member, PermissionKey::CertificatesAssign);
        $editor()->callAction('transferDraft', ['membership_id' => $other->id])->assertHasNoActionErrors()
            ->assertSee($other->user->name)->assertActionHidden('submit')->assertActionHidden('releaseDraft')
            ->assertFormFieldIsDisabled('issue_date');
        $this->assertSame($other->id, $certificate->workingRevision()->firstOrFail()->drafter_membership_id);
    }

    public function test_case_editor_requests_a_versioned_correction_from_the_technical_sheet(): void
    {
        $certificate = app(SaveCertificateDraft::class)->create($this->member->user, $this->item->id);
        $this->actingAs($this->member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $editor = fn () => Livewire::test(EditCertificateDraft::class, ['record' => $certificate->id]);
        $reason = 'Conferir a condição ambiental';
        $editor()->assertFormFieldIsDisabled('technical.procedure_description')
            ->assertFormFieldIsDisabled('next_intervention.next_due_date')
            ->assertFormFieldIsEnabled('issue_date')
            ->callAction('requestTechnicalCorrection', ['reason' => $reason])->assertHasNoActionErrors()
            ->assertSee($reason)->assertActionDisabled('submit')->assertActionHidden('requestTechnicalCorrection');

        $original = $this->item->current_technical_record_id;
        Livewire::test(ServiceExecutionItemPage::class, ['record' => $this->item->work_order_id, 'item' => $this->item->id])
            ->assertDontSee('Elaborar certificado')->assertDontSee('Concluir e enviar')->assertSee($reason)
            ->assertFormFieldIsDisabled('status')->set('data.technical.conditions', 'Sala controlada')
            ->call('save')->assertHasFormErrors(['change_reason' => 'required'])
            ->set('data.change_reason', 'Complemento do técnico')->call('save')->assertHasNoFormErrors()->assertRedirect();
        $this->assertNotSame($original, $this->item->refresh()->current_technical_record_id);
        $editor()->assertActionEnabled('submit')->assertActionVisible('requestTechnicalCorrection')
            ->assertFormSet(['technical.environment_notes' => 'Sala controlada'])->assertFormFieldIsDisabled('technical.environment_notes');
    }
}
