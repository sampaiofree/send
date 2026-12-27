<?php

namespace Tests\Feature\Filament;

use App\Enums\PermissionKey;
use App\Filament\Pages\AuditHistory;
use App\Filament\Support\AuditChanges;
use App\Models\ActivityLog;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Tests\Feature\Authorization\AuthorizationTestCase;

class AuditHistoryTest extends AuthorizationTestCase
{
    public function test_audit_translates_search_and_filters_without_crossing_tenant_boundaries(): void
    {
        $audit = app(ActivityRecorder::class);
        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $audit->current($foreign->user, 'certificate.publication_failed', 'certificate_publication_request', 13);
        $hidden = ActivityLog::where('tenant_id', $foreign->tenant_id)->where('action', 'certificate.publication_failed')->sole();

        $member = TenantMembership::factory()->for(User::factory()->state(['name' => 'Márcia Alves']))->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::AuditView);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $audit->ownerIdentified($member->tenant, $member);
        $system = ActivityLog::where('tenant_id', $member->tenant_id)->where('action', 'tenant.owner_defined')->latest('id')->firstOrFail();
        $audit->current($member->user, 'work_order.opened', 'work_order', 42, ['operational_status' => 'draft'],
            ['operational_status' => 'open', 'private_notes' => 'PRIVATE-TEST'], ['reason' => 'PRIVATE-CONTEXT']);
        $audit->current($member->user, 'proposal.link_accessed', 'proposal_share_link', 43);
        $release = ActivityLog::where('tenant_id', $member->tenant_id)->where('action', 'work_order.opened')->sole();
        $link = ActivityLog::where('tenant_id', $member->tenant_id)->where('action', 'proposal.link_accessed')->sole();

        $page = Livewire::test(AuditHistory::class)
            ->assertSee('Ordem de serviço liberada')->assertSee('A OS recebeu sua numeração e a autorização para execução.')
            ->assertSee('A equipe obteve o link para compartilhar a proposta.')->assertSee('#42')
            ->assertDontSee('Falha na publicação do certificado')->assertDontSee('PRIVATE-TEST')
            ->searchTable('Sistema')->assertCanSeeTableRecords([$system])->assertCanNotSeeTableRecords([$release, $hidden])
            ->searchTable('🔎')->assertCanNotSeeTableRecords([$release, $link, $system, $hidden])
            ->searchTable('Márcia')->assertCanSeeTableRecords([$release, $link])->assertCanNotSeeTableRecords([$hidden])
            ->searchTable('#42')->assertCanSeeTableRecords([$release])->assertCanNotSeeTableRecords([$link])
            ->searchTable('numeracao')->assertCanSeeTableRecords([$release])->assertCanNotSeeTableRecords([$link, $hidden])
            ->searchTable('link da proposta')->assertCanSeeTableRecords([$link])->assertCanNotSeeTableRecords([$release])
            ->searchTable('work_order.opened')->assertCanSeeTableRecords([$release])->assertCanNotSeeTableRecords([$link])
            ->searchTable('publicacao')->assertCanNotSeeTableRecords([$release, $link, $hidden])
            ->searchTable('certificate.publication_failed')->assertCanNotSeeTableRecords([$hidden])
            ->searchTable('')->filterTable('action', 'work_order.opened')->assertCanSeeTableRecords([$release])->assertCanNotSeeTableRecords([$link])
            ->filterTable('subject_type', 'work_order')->assertCanSeeTableRecords([$release]);

        $filters = $page->instance()->getTable()->getFilters();
        $this->assertSame('Ordem de serviço liberada', $filters['action']->getOptions()['work_order.opened']);
        $this->assertArrayNotHasKey('certificate.publication_failed', $filters['action']->getOptions());
        $this->assertSame('Ordem de serviço', $filters['subject_type']->getOptions()['work_order']);
        $this->assertArrayNotHasKey('certificate_publication_request', $filters['subject_type']->getOptions());

        $page->mountAction(TestAction::make('details')->table($release))
            ->assertActionMounted(TestAction::make('details')->table($release));
        $content = $page->instance()->getMountedAction()->getModalContent()->render();
        $this->assertStringContainsString('Em planejamento', $content);
        $this->assertStringContainsString('Liberada', $content);
        $this->assertStringContainsString('Informações técnicas', $content);
        $this->assertStringNotContainsString('PRIVATE-TEST', $content);
        $this->assertStringNotContainsString('PRIVATE-CONTEXT', $content);
        $this->assertSame('work_order.opened', $release->fresh()->action);
    }

    public function test_results_use_only_labels_from_the_matching_event(): void
    {
        $event = (new ActivityLog)->forceFill([
            'action' => 'proposal.delivery_result',
            'context' => ['status' => 'smtp_accepted', 'result' => 'failure', 'reason' => 'PRIVATE'],
        ]);
        $this->assertSame('Aceito pelo SMTP', AuditChanges::result($event));
        $event->action = 'integration.test_completed';
        $this->assertSame('Falha no teste', AuditChanges::result($event));
        $event->action = 'integration.test_started';
        $this->assertNull(AuditChanges::result($event));
        $event->action = 'proposal.delivery_result';
        $event->context = ['status' => 'PRIVATE'];
        $this->assertNull(AuditChanges::result($event));
    }

    public function test_changes_show_only_known_and_distinct_values(): void
    {
        $event = (new ActivityLog)->forceFill([
            'action' => 'proposal.decision_recorded', 'subject_type' => 'proposal',
            'before_data' => ['status' => 'awaiting_approval', 'revision_no' => 5],
            'after_data' => ['decision' => 'approved', 'revision_no' => '5', 'impact' => 'PRIVATE', 'active' => false],
        ]);
        $this->assertSame(['Situação' => ['Aguardando aprovação', 'Aceita'], 'Ativo' => [null, 'Não']], AuditChanges::forEvent($event));
        $event->before_data = [];
        $event->after_data = ['decision' => 'unknown', 'status' => 'PRIVATE', 'impact' => ['private']];
        $this->assertSame([], AuditChanges::forEvent($event));
    }
}
