<?php

namespace Tests\Feature\Integrations;

use App\Actions\Integrations\SaveMessageTemplate;
use App\Enums\IntegrationChannel;
use App\Enums\MessageEvent;
use App\Enums\PermissionKey;
use App\Filament\Pages\MessageTemplates;
use App\Models\MessageTemplate;
use App\Models\TenantMembership;
use App\Services\Portal\CertificateMessage;
use App\Services\Proposals\ProposalMessage;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Feature\Authorization\AuthorizationTestCase;

class MessageTemplatesTest extends AuthorizationTestCase
{
    private function editor(): TenantMembership
    {
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::MessageTemplatesManage);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);

        return $member;
    }

    public function test_certificate_template_is_tenant_scoped_versioned_and_does_not_change_proposals(): void
    {
        $member = $this->editor();
        $event = MessageEvent::Certificate;
        $args = ['event' => $event->value];
        $text = ['subject' => 'Portal da {empresa}', 'body' => 'Mensagem reservada para {nome} {link_portal}'];
        $stale = Livewire::test(MessageTemplates::class)->mountAction('editTemplate', $args);
        $page = Livewire::test(MessageTemplates::class)->assertSee('Envio de proposta')->assertSee($event->label())
            ->mountAction('editTemplate', $args)->assertMountedActionModalSee('Assunto do e-mail')
            ->assertMountedActionModalSee('{link_portal}')->assertMountedActionModalDontSee('{link_proposta}')
            ->fillForm(['body' => '{link_proposta}'])->callMountedAction()->assertHasActionErrors(['body'])
            ->fillForm($text)->assertMountedActionModalSee('Mensagem reservada para Ana')
            ->callMountedAction()->assertHasNoActionErrors()->assertNotified('Modelo salvo');
        $this->assertSame($text, $event->current()['text']);
        $this->assertSame(1, MessageEvent::Proposal->current()['version']);
        $stale->callMountedAction()->assertHasActionErrors(['body']);
        $this->assertSame(2, $event->current()['version']);
        $this->assertStringNotContainsString('Mensagem reservada', DB::table('message_templates')->where('tenant_id', $member->tenant_id)->sole()->body);
        $this->assertStringNotContainsString('Mensagem reservada', DB::table('activity_logs')->where('tenant_id', $member->tenant_id)->get()->toJson());
        $page->mountAction('restoreTemplate', $args)->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame(3, $event->current()['version']);
        $this->assertSame($event->defaults(), $event->current()['text']);
        $this->editor();
        $this->assertSame(1, $event->current()['version']);
        $this->assertSame(0, MessageTemplate::count());
    }

    public function test_existing_distinct_proposal_messages_are_preserved_until_review_then_both_use_one_version(): void
    {
        $member = $this->editor();
        $event = MessageEvent::Proposal;
        $this->assertSame(ProposalMessage::defaults(IntegrationChannel::Smtp)['body'], ProposalMessage::defaults(IntegrationChannel::Chait)['body']);
        foreach (['smtp' => 2, 'chait' => 4] as $channel => $version) {
            MessageTemplate::create(['event' => $event->value, 'version' => $version, 'default_version' => 1,
                'membership_id' => $member->id, 'channel' => $channel, 'subject' => $channel === 'smtp' ? 'Oferta' : null,
                'body' => "Anterior $channel {link_proposta}"]);
        }
        $this->assertSame(2, ProposalMessage::current(IntegrationChannel::Smtp)['version']);
        $this->assertSame(4, ProposalMessage::current(IntegrationChannel::Chait)['version']);
        $this->assertSame('Anterior chait {link_proposta}', ProposalMessage::current(IntegrationChannel::Chait)['text']['body']);
        $page = Livewire::test(MessageTemplates::class)->assertSee('Revise e salve para unificar')
            ->mountAction('editTemplate', ['event' => $event->value])->assertMountedActionModalSee('Anterior chait')
            ->fillForm(['body' => str_repeat('a', 4000).' {link_proposta}'])->callMountedAction()->assertHasActionErrors(['body'])
            ->fillForm(['body' => 'Confira {link_proposta}'])->callMountedAction()->assertHasNoActionErrors()
            ->assertDontSee('Revise e salve para unificar');
        foreach (IntegrationChannel::cases() as $channel) {
            $current = ProposalMessage::current($channel);
            $this->assertSame(5, $current['version']);
            $this->assertSame('Confira {link_proposta}', $current['text']['body']);
            $this->assertSame($channel === IntegrationChannel::Smtp ? 'Oferta' : null, $current['text']['subject']);
        }
        $this->assertSame(3, MessageTemplate::count());
    }

    public function test_certificate_notice_rejects_wrong_variables_header_injection_and_unapproved_links(): void
    {
        $this->editor();
        $save = app(SaveMessageTemplate::class);
        foreach ([
            ['subject', "Erro\nBcc: outro"], ['subject', '{link_portal}'], ['body', '{nome}'],
            ['body', '{link_portal} {link_portal}'], ['body', '{link_portal} {numero_proposta}'],
            ['body', '<script> {link_portal}'], ['body', 'https://example.test {link_portal}'],
            ['body', str_repeat('a', 4000).'{link_portal}'],
        ] as [$field, $raw]) {
            try {
                $save->execute(MessageEvent::Certificate, 1, [$field => $raw] + CertificateMessage::DEFAULTS);
                $this->fail('Modelo inválido salvo');
            } catch (ValidationException $error) {
                $this->assertArrayHasKey($field, $error->errors());
            }
        }
        $this->assertSame(0, MessageTemplate::count());
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CertificatesImportExisting, PermissionKey::CompanyManage);
        $this->assertDenied(fn () => $save->execute(MessageEvent::Certificate, 1, CertificateMessage::DEFAULTS));
    }
}
