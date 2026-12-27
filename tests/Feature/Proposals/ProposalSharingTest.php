<?php

namespace Tests\Feature\Proposals;

use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Authorization\SwitchActingMode;
use App\Actions\Company\UpdateCompanySettings;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Integrations\SaveMessageTemplate;
use App\Actions\Platform\DefineTenantOwner;
use App\Actions\Proposals\CreateProposalRevision;
use App\Actions\Proposals\IssueProposalRevision;
use App\Actions\Proposals\RecordProposalDecision;
use App\Actions\Proposals\SendProposal;
use App\Actions\Proposals\ShareProposal;
use App\Actions\ServiceCases\TransitionCases;
use App\Enums\DeliveryStatus;
use App\Enums\FilePurpose;
use App\Enums\IntegrationChannel as Channel;
use App\Enums\MessageEvent;
use App\Enums\PermissionKey;
use App\Enums\TenantStatus;
use App\Filament\Pages\MessageTemplates;
use App\Filament\Resources\ProposalResource\Pages\ViewProposal;
use App\Filament\Resources\ServiceCaseResource;
use App\Filament\Resources\ServiceCaseResource\Pages\ViewServiceCase;
use App\Jobs\DeliverProposal;
use App\Livewire\ServiceCases\CaseProposalDelivery;
use App\Models\CommunicationDelivery;
use App\Models\Proposal;
use App\Models\ProposalDecision;
use App\Models\ProposalRevision;
use App\Models\ProposalShareLink;
use App\Models\Service;
use App\Models\ServiceCase;
use App\Models\TenantIntegration;
use App\Models\TenantMembership;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\Documents\PdfRenderer;
use App\Services\Files\LogoThumbnail;
use App\Services\Files\PrivateFiles;
use App\Services\Integrations\CommercialChait;
use App\Services\Integrations\CommunicationQueue;
use App\Services\Integrations\ProbeProcess;
use App\Services\Integrations\SmtpTest;
use App\Services\Proposals\ProposalMessage;
use App\Services\Proposals\ProposalRecipients;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Feature\Authorization\AuthorizationTestCase;

class ProposalSharingTest extends AuthorizationTestCase
{
    use CreatesProposalFromRequest;

    private Proposal $proposal;

    private ProposalRevision $revision;

    private SendProposal $send;

    private ShareProposal $share;

    private array $input;

    private ProbeProcess $process;

    private CommercialChait $chait;

    private TenantMembership $member;

    private array $data;

    private string $bytes;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        config(['filesystems.private_disk' => 'private']);
        $this->member = $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::CustomerRequestsConvert, PermissionKey::ProposalsManage, PermissionKey::ProposalsRecordDecision, PermissionKey::WorkOrdersManage, PermissionKey::WorkOrdersRelease, PermissionKey::WorkOrdersRevise, PermissionKey::WorkOrdersReconcile, PermissionKey::CustodyRecord, PermissionKey::ExecutionsRecord, PermissionKey::CustomersManage, PermissionKey::AssetTypesManage, PermissionKey::AssetsManage, PermissionKey::CompanyManage);
        $customer = app(ManageCustomers::class)->save($member->user, null, ['person_type' => 'company', 'legal_name' => 'Cliente fictício CT-03', 'new_locations' => [['name' => 'Local fictício', 'type' => 'site']]]);
        $type = app(SaveAssetType::class)->execute($member->user, null, ['name' => 'Manômetro fictício CT-03', 'active' => true, 'fields' => []]);
        $service = Service::factory()->create(['default_classification' => 'non_accredited', 'active' => true, 'execution_modes' => 'laboratory', 'commercial_description' => 'Calibração fictícia']);
        $service->assetTypeLinks()->create(['asset_type_id' => $type->id]);
        $this->data = [
            'registration_key' => (string) Str::uuid(), 'customer_id' => $customer->id, 'model_type' => 'commercial',
            'issue_date' => now($member->tenant->timezone)->toDateString(), 'valid_until' => now($member->tenant->timezone)->addDays(30)->toDateString(),
            'technical_scope' => 'Calibração de manômetros', 'general_conditions' => 'Agendar a entrega.', 'payment_terms' => '30 dias', 'delivery_terms' => '5 dias úteis',
            'items' => [['service_id' => $service->id, 'asset_type_id' => $type->id, 'quantity' => '20', 'unit_price' => '165.50', 'discount' => '100.00', 'planned_mode' => 'laboratory']],
        ];
        $this->roleFor($member, PermissionKey::MessageTemplatesManage, PermissionKey::ProposalsShare, PermissionKey::ProposalsDeliveryHistory);
        $contact = app(ManageCustomers::class)->saveContact($member->user, $customer, null, ['name' => 'Ana', 'email' => 'ana@example.com', 'phones' => [['country' => 'BR', 'number' => '11912345678'], ['country' => 'BR', 'number' => '11922345678']]]);
        app(ManageCustomers::class)->saveContact($member->user, $customer, null, ['name' => 'Carlos', 'email' => 'carlos@example.com']);
        $this->data['customer_contact_id'] = $contact->id;
        $pdf = new \FPDF;
        $pdf->AddPage();
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(40, 10, 'FICTICIO CT03');
        $this->bytes = $pdf->Output('S');
        $this->mock(PdfRenderer::class, fn ($mock) => $mock->shouldReceive('renderProposal')->andReturn($this->bytes));
        Queue::fake([DeliverProposal::class]);
        config(['services.proposal_origin' => 'https://localhost', 'services.chait.allowed_hosts' => ['hooks.example.com']]);
        $this->proposal = $this->issue($this->proposalFromRequest());
        $this->revision = $this->proposal->currentRevision;
        $this->share = app(ShareProposal::class);
        $this->send = app(SendProposal::class);
        $options = ProposalRecipients::options($this->revision);
        $this->input = ['smtp' => true, 'smtp_to' => array_keys($options['smtp']), 'chait' => true, 'chait_to' => [array_key_first($options['chait'])], 'chait_confirm' => true];
        $this->process = new class extends ProbeProcess
        {
            public array $sent = [];

            public function run(string $operation, array $data, float $deadline): string
            {
                if ($operation === 'dns') {
                    return '["8.8.8.8"]';
                }
                $this->sent[] = $data;

                return 'success';
            }
        };
        $this->chait = new class extends CommercialChait
        {
            public array $payloads = [];

            public array $response = [200, 0, '{"status":"processed","receipt_id":"abc"}'];

            protected function post(array $options): array
            {
                $this->payloads[] = json_decode($options[CURLOPT_POSTFIELDS], true);
                [$status,$errno,$body] = $this->response;
                $options[CURLOPT_WRITEFUNCTION](null, $body);

                return [$status, $errno];
            }
        };
        app()->instance(ProbeProcess::class, $this->process);
        app()->instance(CommercialChait::class, $this->chait);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
    }

    private function enableCase(): ServiceCase
    {
        $this->roleFor($this->member, PermissionKey::NumberingManage);
        app(TransitionCases::class)->execute($this->member->user, ['initial_counter' => 14757, 'year_format' => 'none', 'reset_annually' => false, 'padding' => 1], true);
        $this->activate($this->member->refresh());
        Filament::setTenant($this->member->tenant);
        Filament::bootCurrentPanel();

        return ServiceCase::whereProposalId($this->proposal->id)->sole();
    }

    public function test_case_delivery_reviews_before_queuing_and_offers_response_afterwards(): void
    {
        $this->channels();
        $case = $this->enableCase();
        $url = ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'proposta', 'subaba' => 'enviar']);
        $flow = fn () => Livewire::test(ViewServiceCase::class, ['record' => $case->id]);
        $flow()->assertSee('Enviar ao cliente')->assertSee('subaba=enviar');
        Livewire::test(ViewProposal::class, ['record' => $this->proposal->id])->assertActionHasUrl('caseDelivery', $url);
        $this->get($url)->assertOk()->assertSee('data-proposal-delivery')->assertSee('Proposta emitida')
            ->assertSee('data-issued-proposal')->assertSee('Visualizar proposta')->assertSee('Baixar PDF')
            ->assertSee('data-delivery-channel="smtp"', false)->assertSee('data-delivery-channel="chait"', false)
            ->assertSee('data-delivery-filters-toggle')
            ->assertSee('data-case-delivery')->assertSee('Canais e destinatários')->assertSee('Histórico de envios')
            ->assertSeeInOrder(['data-proposal-preview', 'data-proposal-delivery', 'data-proposal-response'], false);
        $this->activate($this->member);
        Filament::setTenant($this->member->tenant);
        $params = ['caseId' => $case->id, 'revisionId' => $this->revision->id];
        $page = Livewire::test(CaseProposalDelivery::class, $params)
            ->assertSee('Copiar link público')->assertSee('Conferir envio')->assertSee('WhatsApp')
            ->call('review')->assertSee('Selecione pelo menos um canal.')
            ->set('data.smtp', true)->call('review')->assertHasNoErrors()
            ->assertActionMounted('confirmDelivery')->assertMountedActionModalSee('ana@example.com')->assertMountedActionModalSee('Olá, Ana!');
        Queue::assertNothingPushed();
        $this->assertSame(0, ProposalShareLink::count());
        $page->callMountedAction()->assertHasNoErrors()->assertRedirect(ServiceCaseResource::getUrl('view', ['record' => $case, 'aba' => 'proposta', 'subaba' => 'enviar']));
        Queue::assertPushed(DeliverProposal::class, 1);
        $delivery = CommunicationDelivery::sole();
        $flow()->assertSee('Registrar resposta')->assertSee('subaba=resposta');
        Livewire::test(CaseProposalDelivery::class, $params)->assertSee('Pendente')->assertDontSee('Reenviar')
            ->assertDontSee(ProposalShareLink::sole()->token);
        $this->runDelivery($delivery);
        Livewire::test(CaseProposalDelivery::class, $params)->assertSee('Aceito pelo SMTP')->assertSee('reenviar='.$delivery->id)
            ->mountAction('deliveryDetails', ['id' => $delivery->id])->assertActionMounted('deliveryDetails');
        Livewire::withQueryParams(['reenviar' => $delivery->id])->test(CaseProposalDelivery::class, $params)
            ->assertSee('Reenvio individual')->assertSet('data.smtp', true)->call('review')->assertActionMounted('confirmDelivery');
        Queue::assertPushed(DeliverProposal::class, 1);
    }

    public function test_manual_recipient_type_is_selectable_only_for_new_email_deliveries(): void
    {
        $this->channels();
        $case = $this->enableCase();
        $params = ['caseId' => $case->id, 'revisionId' => $this->revision->id];
        $page = Livewire::test(CaseProposalDelivery::class, $params)
            ->assertSet('unavailable', null)
            ->set('data.smtp', true)->callAction(TestAction::make('add')->schemaComponent('smtp_manual'))
            ->set('data.chait', true)->callAction(TestAction::make('add')->schemaComponent('chait_manual'));
        $email = array_key_first($page->get('data.smtp_manual'));
        $phone = array_key_first($page->get('data.chait_manual'));
        $page->assertFormFieldExists("smtp_manual.$email.kind", fn (Select $field) => array_keys($field->getOptions()) === ['to', 'cc'])
            ->assertFormFieldExists("chait_manual.$phone.kind", fn ($field) => $field instanceof Hidden)
            ->assertSet("data.chait_manual.$phone.kind", 'to')
            ->set("data.smtp_manual.$email.address", 'copia@example.com')
            ->set("data.smtp_manual.$email.kind", 'cc')
            ->set("data.smtp_manual.$email.confirmed", true)
            ->set("data.chait_manual.$phone.address", '+55 (11) 91234-5678')
            ->set("data.chait_manual.$phone.confirmed", true)
            ->set('data.chait_confirm', true)
            ->call('review')->assertHasNoErrors()->assertActionMounted('confirmDelivery');
        Queue::assertNothingPushed();

        [$delivery] = $this->batch(['smtp' => true, 'smtp_manual' => [
            ['address' => 'manual@example.com', 'kind' => 'to', 'confirmed' => true],
        ]]);
        $this->runDelivery($delivery);
        $retry = Livewire::withQueryParams(['reenviar' => $delivery->id])->test(CaseProposalDelivery::class, $params);
        $key = array_key_first($retry->get('data.smtp_manual'));
        $retry->assertFormFieldExists("smtp_manual.$key.kind", fn ($field) => $field instanceof Hidden)
            ->assertSet("data.smtp_manual.$key.kind", 'to')
            ->assertSet("data.smtp_manual.$key.confirmed", false)
            ->set("data.smtp_manual.$key.confirmed", true)
            ->call('review')->assertHasNoErrors()->assertActionMounted('confirmDelivery');
    }

    public function test_case_delivery_requires_separate_grants_and_the_current_revision(): void
    {
        $case = $this->enableCase();
        $params = ['caseId' => $case->id, 'revisionId' => $this->revision->id];
        Livewire::test(CaseProposalDelivery::class, ['caseId' => $case->id, 'revisionId' => $this->revision->id + 1])->assertNotFound();
        $as = function (PermissionKey ...$keys) {
            $member = TenantMembership::factory()->for($this->member->tenant)->create();
            $this->activate($member);
            $this->roleFor($member, PermissionKey::ProposalsManage, ...$keys);
            $this->actingAs($member->user);
            Filament::setTenant($member->tenant);
        };
        $as(PermissionKey::ProposalsDeliveryHistory);
        Livewire::test(CaseProposalDelivery::class, $params)->assertSee('Histórico de envios')
            ->assertSee('data-delivery-filters-toggle')->assertDontSee('data-delivery-channel')
            ->assertDontSee('Conferir envio')->assertDontSee('Copiar link público')->call('review')->assertForbidden();
        $as(PermissionKey::ProposalsShare);
        Livewire::test(CaseProposalDelivery::class, $params)->assertDontSee('Histórico de envios')
            ->assertDontSee('data-delivery-filters-toggle')
            ->assertSee('Configure a integração')->assertSee('Copiar link público')->call('copyProposalLink');
        $this->assertSame(1, ProposalShareLink::count());
        Livewire::withQueryParams(['reenviar' => 1])->test(CaseProposalDelivery::class, $params)->assertForbidden();
        $as();
        Livewire::withQueryParams(['aba' => 'proposta', 'subaba' => 'enviar'])
            ->test(ViewServiceCase::class, ['record' => $case->id])->assertDontSee('data-proposal-delivery')->assertDontSee('data-case-delivery');
        Livewire::test(CaseProposalDelivery::class, $params)->assertForbidden();

        $foreign = TenantMembership::factory()->create();
        $this->activate($foreign);
        $this->roleFor($foreign, PermissionKey::ProposalsManage, PermissionKey::ProposalsShare, PermissionKey::ProposalsDeliveryHistory, PermissionKey::NumberingManage);
        app(TransitionCases::class)->execute($foreign->user, ['initial_counter' => 14757, 'year_format' => 'none', 'reset_annually' => false, 'padding' => 1], true);
        $this->activate($foreign->refresh());
        $this->actingAs($foreign->user);
        Filament::setTenant($foreign->tenant);
        Livewire::test(CaseProposalDelivery::class, $params)->assertNotFound();
        Queue::assertNothingPushed();
    }

    public function test_case_delivery_checks_both_channels_and_custom_text_before_confirmation(): void
    {
        $this->channels();
        $member = $this->member;
        app(UpdateCompanySettings::class)->execute($member->user, [
            'legal_name' => $member->tenant->legal_name, 'timezone' => $member->tenant->timezone,
            'allow_message_customization' => true,
        ]);
        $case = $this->enableCase();
        $params = ['caseId' => $case->id, 'revisionId' => $this->revision->id];
        $page = Livewire::test(CaseProposalDelivery::class, $params)
            ->set('data.smtp', true)->set('data.smtp_body', 'Saudações, {nome}! {link_proposta}')
            ->set('data.chait', true)->set('data.chait_to', $this->input['chait_to'])
            ->set('data.chait_confirm', true)->call('review')->assertHasNoErrors()
            ->assertMountedActionModalSee('Saudações, Ana!')->assertMountedActionModalSee('WhatsApp');
        Queue::assertNothingPushed();
        $page->callMountedAction()->assertHasNoErrors()->assertRedirect();
        Queue::assertPushed(DeliverProposal::class, 2);
        Livewire::test(CaseProposalDelivery::class, $params)->assertSet('data.smtp_body', ProposalMessage::defaults(Channel::Smtp)['body']);
    }

    private function channels(): void
    {
        foreach (['smtp' => ['host' => 'smtp.example.com', 'port' => 465, 'encryption' => 'tls', 'username' => 'test', 'password' => 'FICTITIOUS', 'from_name' => 'Equipe', 'from_address' => 'test@example.com'], 'chait' => ['webhook_url' => 'https://hooks.example.com/webhooks/'.str_repeat('a', 64)]] as $channel => $configuration) {
            $row = new TenantIntegration;
            $row->forceFill(compact('channel', 'configuration') + ['enabled' => true, 'last_test_at' => $time = now(), 'verified_at' => $time, 'last_test_result' => 'success'])->save();
        }
    }

    private function invalid(callable $operation, string $field): void
    {
        try {
            $operation();
            $this->fail('Invalid operation accepted.');
        } catch (ValidationException $failure) {
            $this->assertArrayHasKey($field, $failure->errors());
        }
    }

    private function decisionData(string $decision = 'approved'): array
    {
        return ['decision' => $decision, 'decided_at' => now($this->member->tenant->timezone)->format('Y-m-d H:i:s'), 'method' => 'email', 'authorized_by_name' => 'Cliente fictício', 'reference' => 'CT03-ACEITE'];
    }

    private function issue(Proposal $proposal): Proposal
    {
        app(IssueProposalRevision::class)->execute($this->member->user, $proposal, $proposal->draftRevision->id, $proposal->fingerprint());

        return $proposal->refresh();
    }

    private function approve(Proposal $proposal, ?array $data = null, ?UploadedFile $evidence = null): ProposalDecision
    {
        $revision = $proposal->currentRevision;

        return app(RecordProposalDecision::class)->execute($this->member->user, $proposal, $revision->id, $revision->content_hash, $data ?? $this->decisionData(), $evidence);
    }

    private function copyLink(): string
    {
        return $this->share->copy($this->member->user, $this->proposal->id, $this->revision->id);
    }

    private function batch(array $data, ?int $previous = null): array
    {
        $args = [$this->proposal->id, $this->revision->id, $data];
        $preview = $this->send->preview(...[...$args, $previous]);
        $args = [...$args, (string) Str::uuid(), $preview['signature'], $previous];
        $batch = $this->send->confirm(...$args);
        $this->assertSame($batch->id, $this->send->confirm(...$args)->id);

        return $batch->deliveries()->orderBy('id')->get()->all();
    }

    private function runDelivery(CommunicationDelivery $delivery): DeliveryStatus
    {
        $job = new DeliverProposal($delivery->tenant_id, $this->member->user_id, $delivery->id);
        try {
            $job->middleware()[0]->handle($job, fn () => app()->call([$job, 'handle']));
        } finally {
            $this->assertDenied(fn () => app(TenantContext::class)->membership());
            $this->activate($this->member);
        }

        return $delivery->refresh()->status;
    }

    public function test_link_lifecycle_and_public_integrity(): void
    {
        $url = $this->copyLink();
        $this->assertSame($url, $this->copyLink());
        $this->assertSame(1, ProposalShareLink::count());
        $this->assertSame(0, CommunicationDelivery::count());
        auth()->forgetGuards();
        $this->assertGuest();
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Cache-Control', 'no-store, private')->assertContent($this->bytes);
        $this->head($url)->assertOk()->assertContent('');
        $this->get($url.'a')->assertNotFound()->assertSee('Este link está indisponível');
        $this->activate($this->member);
        $this->share->revoke($this->member->user, $this->proposal->id, $this->revision->id, ProposalShareLink::sole()->id, 'Teste');
        $this->assertNull(ProposalShareLink::sole()->token);
        $new = $this->copyLink();
        $this->assertNotSame($url, $new);
        $this->get($url)->assertNotFound();
        $this->activate($this->member);
        Storage::disk('private')->put($this->revision->pdfFile->storage_key, 'corrupt');
        $this->get($new, ['Range' => 'bytes=0-20'])->assertNotFound();
        $this->activate($this->member);
        $this->invalid(fn () => $this->copyLink(), 'document');
    }

    public function test_proposal_smtp_preserves_the_link_in_both_formats_and_the_issued_logo_in_html(): void
    {
        $this->channels();
        $actor = $this->member->user;
        $files = app(PrivateFiles::class);
        $this->member->tenant->update(['trade_name' => 'Mar & Sol', 'website' => 'https://original.example.org']);
        $image = UploadedFile::fake()->image('marca.png', 120, 40);
        $logo = $files->upload($actor, FilePurpose::CompanyLogo, $image);
        app(CreateProposalRevision::class)->execute($actor, $this->proposal, $this->revision->id, 'Atualizar marca da proposta');
        $this->revision = $this->issue($this->proposal->refresh())->currentRevision;
        [$delivery] = $this->batch(['smtp' => true, 'smtp_to' => [$this->input['smtp_to'][0]]]);
        $link = $this->copyLink();

        $this->member->tenant->update(['trade_name' => 'Nova marca', 'website' => 'https://changed.example.org']);
        $files->upload($actor, FilePurpose::CompanyLogo, UploadedFile::fake()->image('novo.png', 150, 70));
        $this->assertSame(DeliveryStatus::Accepted, $this->runDelivery($delivery));
        $mime = $this->process->sent[0]['message'];
        $this->assertStringContainsString('Content-Type: multipart/alternative', $mime);
        $this->assertStringContainsString('Content-Type: text/plain', $mime);
        $this->assertStringContainsString('Content-Type: text/html', $mime);
        [$text, $html] = explode('Content-Type: text/html', quoted_printable_decode($mime), 2);
        $this->assertStringContainsString($link, $text);
        $this->assertStringContainsString('href="'.$link.'"', $html);
        $this->assertStringContainsString('Visualizar proposta', $html);
        $this->assertStringContainsString('Mar &amp; Sol', $html);
        $this->assertStringNotContainsString('Nova marca', $html);
        $this->assertStringContainsString('https://original.example.org', $html);
        $this->assertStringNotContainsString('https://changed.example.org', $html);
        $this->assertStringNotContainsString('Valor total', $html);
        $this->assertStringContainsString('src="cid:', $html);
        $this->assertStringContainsString(base64_encode(LogoThumbnail::png($image->get(), 256, 108)), str_replace(["\r", "\n"], '', $mime));
        $this->assertStringNotContainsString($logo->identifier, $mime);
        $this->assertStringNotContainsString('application/pdf', $mime);
    }

    public function test_private_messages_partial_results_and_selective_resend(): void
    {
        $this->channels();
        [$ana,$carlos,$wa] = $this->batch($this->input);
        Queue::assertPushed(DeliverProposal::class, 3);
        $this->assertStringContainsString('Olá, Ana!', $ana->payload['body']);
        $this->assertStringContainsString('Olá, Carlos!', $carlos->payload['body']);
        $this->assertStringNotContainsString('ana@', $ana->getRawOriginal('payload'));
        $this->assertSame(DeliveryStatus::Accepted, $this->runDelivery($ana));
        $this->runDelivery($ana);
        $this->runDelivery($carlos);
        $this->assertCount(2, $this->process->sent);
        $this->assertStringNotContainsString('carlos@', $this->process->sent[0]['message']);
        $this->assertStringNotContainsString('attachment', $this->process->sent[0]['message']);
        $this->chait->response = [403, 0, '{}'];
        $this->assertSame(DeliveryStatus::Failed, $this->runDelivery($wa));
        [$again] = $this->batch(['smtp' => false] + $this->input, $wa->id);
        $this->assertSame($wa->id, $again->resent_from);
        $this->assertNotSame($wa->event_id, $again->event_id);
        $this->chait->response = [200, 0, '{"status":"processed"}'];
        $this->assertSame(DeliveryStatus::Processed, $this->runDelivery($again));
        $link = $this->copyLink();
        foreach ([$wa, $again] as $index => $delivery) {
            $this->assertSame([
                'event_id' => $delivery->event_id,
                'whatsapp' => '5511912345678',
                'nome' => 'Ana',
                'mensagem' => str_replace(ProposalMessage::LINK, $link, $delivery->payload['body']),
            ], $this->chait->payloads[$index]);
            $this->assertStringContainsString($link, $this->chait->payloads[$index]['mensagem']);
        }
        $this->assertCount(2, $this->process->sent);
    }

    public function test_drawer_confirmation_and_history(): void
    {
        $this->channels();
        $page = Livewire::test(ViewProposal::class, ['record' => $this->proposal->id])
            ->assertSee('Enviar ao cliente')->mountAction('sendProposal')->assertActionMounted('sendProposal')
            ->assertSet('mountedActions.0.data.smtp', false)->assertSet('mountedActions.0.data.chait_to', []);
        $this->assertSame(0, ProposalShareLink::count());
        $page->set('mountedActions.0.data.smtp', true)->callMountedAction()->assertHasNoErrors()
            ->assertSet('reviewSignature', fn ($v) => filled($v));
        $this->assertSame(0, ProposalShareLink::count());
        $page->callMountedAction()->assertHasNoErrors()->assertSee('Pendente')->assertSee('ana@example.com');
        $row = CommunicationDelivery::sole();
        $this->runDelivery($row);
        $page->mountAction('deliveryDetails', ['id' => $row->id])->assertActionMounted('deliveryDetails')->assertDontSee(ProposalShareLink::sole()->token);
        $page->unmountAction()->mountAction('sendProposal', ['previous' => $row->id])->assertActionMounted('sendProposal');
    }

    public function test_queue_counts_only_open_deliveries_in_the_active_company_without_sending(): void
    {
        $this->channels();
        [$first, $second] = $this->batch(['smtp' => true, 'smtp_to' => $this->input['smtp_to']]);
        $first->update(['status' => DeliveryStatus::Processing]);
        $status = CommunicationQueue::summary();
        $this->assertSame(1, $status['pending']);
        $this->assertSame(1, $status['processing']);
        $this->assertFalse($status['delayed']);
        $this->travel(121)->seconds();
        $this->assertTrue(CommunicationQueue::summary()['delayed']);
        $second->update(['status' => DeliveryStatus::Cancelled]);
        $this->assertSame(0, CommunicationQueue::summary()['pending']);
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::CompanyManage);
        $this->actingAs($other->user);
        $this->assertSame(0, CommunicationQueue::summary()['processing']);
        $this->assertFalse(CommunicationQueue::summary()['delayed']);
        $this->assertSame([], $this->process->sent);
        Queue::assertPushed(DeliverProposal::class, 2);
    }

    public function test_template_page_and_validation(): void
    {
        $args = ['event' => MessageEvent::Proposal->value];
        $page = Livewire::test(MessageTemplates::class)->assertSee('Envio de proposta')
            ->mountAction('editTemplate', $args)->assertActionMounted('editTemplate')
            ->set('mountedActions.0.data.body', 'Oi {nome} {link_proposta}')->callMountedAction()->assertHasNoErrors()->assertSee('Personalizado');
        $this->assertSame(2, ProposalMessage::current(Channel::Smtp)['version']);
        $page->mountAction('restoreTemplate', $args)->callMountedAction()->assertHasNoErrors();
        $this->assertSame(3, ProposalMessage::current(Channel::Smtp)['version']);
        $this->assertFalse(ProposalMessage::current(Channel::Smtp)['custom']);
        $this->invalid(fn () => app(SaveMessageTemplate::class)->execute(MessageEvent::Proposal, 1, ProposalMessage::defaults(Channel::Smtp)), 'body');
        foreach (['{nome}', '{abc} {link_proposta}', '<script> {link_proposta}', '{{nome}} {link_proposta}'] as $body) {
            $this->invalid(fn () => ProposalMessage::render(Channel::Chait, ['body' => $body]), 'body');
        }
        $this->invalid(fn () => ProposalMessage::render(Channel::Smtp, ['subject' => "Header\nInjected", 'body' => '{link_proposta}']), 'subject');
    }

    public function test_browser_drawer_desktop_mobile_keyboard_and_slow_navigation(): void
    {
        $this->checkBrowser();
    }

    public function test_browser_case_delivery_with_keyboard_and_discard(): void
    {
        $this->checkBrowser($this->enableCase());
    }

    private function checkBrowser(?ServiceCase $case = null): void
    {
        $this->channels();
        $this->member->tenant->update(['trade_name' => 'Laboratório de demonstração']);
        $this->member->user->update(['name' => 'Administrador de teste']);
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $input = new InputStream;
        $browser = new Process(['node', base_path('tests/Browser/proposal-sharing.cjs'), $case ? 'case' : 'drawer'], base_path(),
            config('documents.chrome_path') ? ['PUPPETEER_EXECUTABLE_PATH' => config('documents.chrome_path')] : null, $input, 60);
        $buffer = '';
        $browser->run(function ($type, $chunk) use (&$buffer, $input, $case) {
            if ($type !== Process::OUT) {
                return;
            }
            $buffer .= $chunk;
            while (($end = strpos($buffer, "\n")) !== false) {
                $line = substr($buffer, 0, $end);
                $buffer = substr($buffer, $end + 1);
                Livewire::flushState();
                if ($line === 'fixture') {
                    $path = $case ? 'atendimentos/'.$case->id.'?aba=proposta&subaba=enviar' : 'proposals/'.$this->proposal->id;
                    $html = $this->get('https://localhost/app/'.$this->member->tenant->slug.'/'.$path)->assertOk()->getContent();
                    $input->write(json_encode($html, JSON_THROW_ON_ERROR)."\n");
                } else {
                    $result = $this->postJson('https://localhost'.app('livewire')->getUpdateUri(), json_decode($line, true), ['X-Livewire' => 'true'])->assertOk();
                    $input->write($result->getContent()."\n");
                }
            }
        });
        $this->assertTrue($browser->isSuccessful(), $browser->getErrorOutput());
        $this->activate($this->member);
        $this->assertSame(2, CommunicationDelivery::count());
    }

    public function test_first_order_draft_blocks_stale_composition_copy_and_queued_delivery_until_issue(): void
    {
        $this->channels();
        $case = $this->enableCase();
        $data = ['smtp' => true, 'smtp_to' => [$this->input['smtp_to'][0]]];
        $args = [$this->proposal->id, $this->revision->id, $data];
        [$queued] = $this->batch($data);
        $signature = $this->send->preview(...$args)['signature'];
        $composer = Livewire::test(CaseProposalDelivery::class, ['caseId' => $case->id, 'revisionId' => $this->revision->id]);
        app(CreateProposalRevision::class)->execute($this->member->user, $this->proposal, $this->revision->id, 'Rever preço');

        $this->invalid(fn () => $this->copyLink(), 'document');
        $this->invalid(fn () => $this->send->preview(...$args), 'document');
        $this->invalid(fn () => $this->send->confirm(...[...$args, (string) Str::uuid(), $signature]), 'document');
        $composer->call('review')->assertHasErrors(['delivery']);
        $this->assertSame(DeliveryStatus::Cancelled, $this->runDelivery($queued));
        $this->assertSame([], $this->process->sent);
        Livewire::withQueryParams(['aba' => 'proposta', 'subaba' => 'enviar'])->test(ViewServiceCase::class, ['record' => $case->id])
            ->assertSee(Proposal::DRAFT_DELIVERY_BLOCKER)->assertDontSee('Conferir envio')->assertSee('Revogar link');
        $this->revision = $this->issue($this->proposal->refresh())->currentRevision;
        $this->assertNotEmpty($this->copyLink());
    }

    public function test_decision_retains_link_until_local_midnight_and_draft_until_issue(): void
    {
        $url = $this->copyLink();
        app(CreateProposalRevision::class)->execute($this->member->user, $this->proposal, $this->revision->id, 'Teste de revisão');
        $this->get($url)->assertOk();
        $this->activate($this->member);
        $this->issue($this->proposal->refresh());
        $this->get($url)->assertNotFound();
        $this->activate($this->member);
        $this->revision = $this->proposal->currentRevision;
        $new = $this->copyLink();
        $this->assertNotSame($new, $url);
        $this->approve($this->proposal);
        $this->invalid(fn () => $this->copyLink(), 'document');
        $this->travelTo($this->revision->valid_until->shiftTimezone($this->member->tenant->timezone)->endOfDay());
        $this->get($new)->assertOk();
        $this->travel(1)->second();
        $this->get($new)->assertNotFound();
    }

    public function test_rejection_never_extends_expiry(): void
    {
        $url = $this->copyLink();
        $this->approve($this->proposal, $this->decisionData('rejected'));
        Queue::assertNotPushed(DeliverProposal::class);
        $this->assertSame(0, CommunicationDelivery::count());
        $this->invalid(fn () => $this->copyLink(), 'document');
        $this->get($url)->assertOk();
        $this->travel(32)->days();
        $this->get($url)->assertNotFound();
    }

    public function test_cc_one_envelope_per_address_deduplication_and_selective_resend(): void
    {
        $this->channels();
        [$a,$b] = $this->input['smtp_to'];
        $manual = ['name' => 'Bruna', 'address' => 'bruna@example.com', 'kind' => 'cc', 'confirmed' => true];
        $input = ['smtp' => true, 'smtp_to' => [$a], 'smtp_cc' => [$a, $b], 'smtp_manual' => [$manual, $manual]];
        [$ana,$carlos,$bruna] = $this->batch($input);
        foreach ([$ana, $carlos, $bruna] as $row) {
            $this->assertStringContainsString('Olá, Ana!', $row->payload['body']);
            $this->runDelivery($row);
        }
        $this->assertSame(['ana@example.com', 'carlos@example.com', 'bruna@example.com'], array_column($this->process->sent, 'recipient'));
        foreach ($this->process->sent as $envelope) {
            $this->assertStringContainsString('To: ana@example.com', $envelope['message']);
            $this->assertStringContainsString('Cc: carlos@example.com, bruna@example.com', $envelope['message']);
        }
        $this->invalid(fn () => $this->batch(['smtp' => true, 'smtp_to' => [$a], 'smtp_manual' => [$manual]], $carlos->id), 'review');
        [$again] = $this->batch(['smtp' => true, 'smtp_to' => [$b]], $carlos->id);
        $this->runDelivery($again);
        $this->assertStringNotContainsString('Cc:', $this->process->sent[3]['message']);
        $this->assertSame('carlos@example.com', $this->process->sent[3]['recipient']);
        $this->assertSame(2, $this->proposal->customer->contacts()->count());
        $this->invalid(fn () => $this->batch(['smtp_to' => [$a, $b]] + $input), 'smtp_cc');
        $this->invalid(fn () => $this->batch(['smtp_manual' => [['name' => 'A', 'address' => 'ana@example.com'] + $manual]] + $input), 'smtp_manual.0.address');
        $this->invalid(fn () => $this->batch(['smtp_to' => ['forged']] + $input), 'smtp_to');
        $this->invalid(fn () => $this->batch(['smtp_manual' => [['address' => "bad@example.com\r\nBcc: test@example.com"] + $manual]] + $input), 'smtp_manual.0.address');
    }

    public function test_recheck_policy_integration_template_and_cancellation(): void
    {
        $this->channels();
        $args = [$this->proposal->id, $this->revision->id];
        $single = ['smtp' => true, 'smtp_to' => [$this->input['smtp_to'][0]]];
        $custom = ['smtp_body' => 'Oi {nome}! {link_proposta}'] + $single;
        $this->invalid(fn () => $this->batch($custom), 'review');
        $page = Livewire::test(ViewProposal::class, ['record' => $this->proposal->id])->mountAction('sendProposal')
            ->set('mountedActions.0.data.smtp', true)->set('mountedActions.0.data.smtp_body', 'Forjado {link_proposta}')->callMountedAction();
        $this->assertNull($page->get('reviewSignature'));
        $this->assertSame(0, ProposalShareLink::count());
        $this->activate($this->member);
        $policy = TenantSetting::firstOrCreate([]);
        $policy->update(['allow_message_customization' => true]);
        $signature = $this->send->preview(...[...$args, $single])['signature'];
        app(SaveMessageTemplate::class)->execute(MessageEvent::Proposal, 1, ['subject' => 'Atualizado', 'body' => 'Nova mensagem {link_proposta}']);
        $this->invalid(fn () => $this->send->confirm(...[...$args, $single, (string) Str::uuid(), $signature]), 'review');
        [$one] = $this->batch($custom);
        $policy->update(['allow_message_customization' => false]);
        $this->assertSame(DeliveryStatus::Cancelled, $this->runDelivery($one));
        [$two] = $this->batch($single);
        TenantIntegration::where('channel', 'smtp')->increment('version');
        $this->assertSame(DeliveryStatus::Cancelled, $this->runDelivery($two));
        [$three] = $this->batch($single);
        $url = $this->copyLink();
        $this->share->revoke($this->member->user, $this->proposal->id, $this->revision->id, ProposalShareLink::sole()->id, 'Teste');
        $this->assertNotSame($url, $this->copyLink());
        $this->assertSame(DeliveryStatus::Cancelled, $this->runDelivery($three));
        $this->assertSame([], $this->process->sent);
        $this->assertStringContainsString('Oi Ana!', $one->payload['body']);
        $audit = json_encode(DB::table('activity_logs')->where('tenant_id', $this->member->tenant_id)->whereIn('subject_type', ['communication_batch', 'communication_delivery', 'proposal_share_link', 'message_template'])->get());
        foreach (['ana@example.com', 'Oi Ana!', basename($url), 'FICTITIOUS'] as $raw) {
            $this->assertStringNotContainsString($raw, $audit);
        }
    }

    public function test_history_scope_and_revoked_access_on_worker(): void
    {
        $this->channels();
        [$row] = $this->batch($this->input);
        $other = TenantMembership::factory()->create();
        $this->activate($other);
        $this->roleFor($other, PermissionKey::ProposalsManage, PermissionKey::ProposalsShare, PermissionKey::ProposalsDeliveryHistory);
        $this->assertSame(0, CommunicationDelivery::count());
        $this->assertDenied(fn () => $this->share->copy($other->user, $this->proposal->id, $this->revision->id));
        $this->activate($this->member);
        $this->member->roleAssignments()->latest('id')->first()->role->update(['active' => false]);
        $this->assertDenied(fn () => $this->copyLink());
        Livewire::test(ViewProposal::class, ['record' => $this->proposal->id])->assertDontSee('Enviar ao cliente')->assertDontSee('Histórico de envios');
        $this->assertSame(DeliveryStatus::Cancelled, $this->runDelivery($row));
        $this->assertSame('access', $row->reason);
        $this->assertSame([], $this->process->sent);
    }

    public function test_recovered_delivery_keeps_the_owners_original_profile_and_rechecks_its_grants(): void
    {
        $this->channels();
        $context = app(TenantContext::class);
        $member = $this->member;
        $context->clear();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(),
            $member->tenant, $member->id, 'Teste de envio', 'password');
        $this->activate($member);
        $role = $this->roleWith([PermissionKey::ProposalsManage, PermissionKey::ProposalsShare]);
        $switch = app(SwitchActingMode::class);
        $switch->execute($member->user, $role->id, $context->modeStamp());
        [$row] = $this->batch($this->input);
        $switch->execute($member->user, null, $context->modeStamp());
        $role->update(['active' => false]);
        $this->travel(3)->minutes();
        $this->artisan('send:recover-proposals', ['tenant' => $member->tenant->slug])->assertSuccessful();
        $jobs = Queue::pushed(DeliverProposal::class, fn ($job) => $job->deliveryId === $row->id);
        $this->assertGreaterThanOrEqual(1, $jobs->count());
        $job = $jobs->last();
        $this->assertSame($role->id, $job->actingRoleId);
        $job->middleware()[0]->handle($job, fn () => app()->call([$job, 'handle']));
        $this->activate($member);
        $this->assertSame(DeliveryStatus::Cancelled, $row->refresh()->status);
        $this->assertSame('access', $row->reason);
        $this->assertSame([], $this->process->sent);
        $this->assertDatabaseHas('activity_logs', ['tenant_id' => $member->tenant_id, 'action' => 'proposal.delivery_result',
            'subject_id' => $row->id, 'context->acting_role_id' => $role->id]);
    }

    public function test_stale_processing_never_retransmits_and_pending_requeues(): void
    {
        $this->channels();
        [$row] = $this->batch($this->input);
        $row->update(['status' => DeliveryStatus::Processing]);
        $row->attempts()->create(['sequence' => 1]);
        $this->travel(3)->minutes();
        $this->artisan('send:recover-proposals', ['tenant' => $this->member->tenant->slug])->assertSuccessful();
        Queue::assertPushed(DeliverProposal::class, 5);
        $this->assertSame(DeliveryStatus::Unknown, $this->runDelivery($row));
        $this->assertSame('unknown', $row->attempts()->sole()->result);
        $this->assertSame([], $this->process->sent);
    }

    public function test_chait_responses(): void
    {
        foreach ([[200, '{"status":"received"}', 'test_mode'], [200, '{"status":"ignored"}', 'ignored'], [200, '{"duplicate":true,"original_receipt_id":12}', 'duplicate'],
            [200, '{"status":"processed","warnings":["secret"]}', 'mapping'], [409, '{}', 'conflict'], [200, 'not json', 'network'], [400, '{}', 'rejected']] as [$http,$body,$code]) {
            $this->chait->response = [$http, 0, $body];
            $result = $this->chait->send('https://hooks.example.com', '8.8.8.8', (string) Str::uuid(), ['name' => 'Ana', 'address' => 'fake', 'body' => 'fictitious'], hrtime(true) / 1e9 + 5);
            $this->assertSame($code, $result[1]);
        }
    }

    public function test_no_channel_copy_revoke_and_inactive_tenant(): void
    {
        $page = Livewire::test(ViewProposal::class, ['record' => $this->proposal->id])
            ->mountAction('sendProposal')->assertActionMounted('sendProposal')
            ->call('copyProposalLink');
        $link = ProposalShareLink::sole();
        $page->mountAction('revokeLink')->assertActionMounted('revokeLink')
            ->set('mountedActions.1.data.reason', 'Substituir acesso')->callMountedAction()->assertHasNoErrors();
        $this->assertNotNull($link->refresh()->revoked_at);
        $url = $this->copyLink();
        $this->member->tenant->update(['status' => TenantStatus::Inactive]);
        $this->get($url)->assertNotFound()->assertDontSee(basename($url));
        Queue::assertNotPushed(DeliverProposal::class);
    }

    public function test_unavailable_routes_rate_limit_and_nondisclosure(): void
    {
        $url = $this->copyLink();
        $this->get(str_replace('https://', 'http://', $url))->assertNotFound();
        for ($i = 0; $i < 29; $i++) {
            $this->head('https://localhost/p/invalid')->assertNotFound();
        }
        $this->get($url)->assertStatus(429)->assertHeader('Referrer-Policy', 'no-referrer')->assertDontSee(basename($url));
    }

    public function test_inactive_contacts_and_changed_recipient_are_rechecked(): void
    {
        $this->channels();
        $args = [$this->proposal->id, $this->revision->id, $this->input];
        $signature = $this->send->preview(...$args)['signature'];
        $ana = $this->revision->contact;
        app(ManageCustomers::class)->saveContact($this->member->user, $this->proposal->customer, $ana, ['name' => 'Ana', 'email' => 'updated@example.com']);
        $this->invalid(fn () => $this->send->confirm(...[...$args, (string) Str::uuid(), $signature]), 'smtp_to');
        $options = ProposalRecipients::options($this->revision);
        $this->assertTrue(array_values($options['smtp'])[0]['changed']);
        $this->invalid(fn () => $this->batch(['smtp' => true, 'smtp_to' => array_keys($options['smtp'])]), 'smtp_changed');
        app(ManageCustomers::class)->changeStatus($this->member->user, $this->proposal->customer, false, $ana);
        $this->assertCount(1, ProposalRecipients::options($this->revision)['smtp']);
        $this->assertSame(0, ProposalShareLink::count());
    }

    public function test_rollback_and_operation_key_reuse(): void
    {
        $this->channels();
        $preview = $this->send->preview($this->proposal->id, $this->revision->id, $this->input);
        $args = [$this->proposal->id, $this->revision->id, $this->input, (string) Str::uuid(), $preview['signature']];
        DB::beginTransaction();
        $this->send->confirm(...$args);
        DB::rollBack();
        Queue::assertNotPushed(DeliverProposal::class);
        $this->assertSame(0, ProposalShareLink::count());
        $this->assertSame(0, CommunicationDelivery::count());
        $this->send->confirm(...$args);
        $args[2]['chait'] = false;
        $this->invalid(fn () => $this->send->confirm(...$args), 'review');
        Queue::assertPushed(DeliverProposal::class, 3);
    }

    public function test_context_failure_closes_pending_and_omits_payload_from_job(): void
    {
        $this->channels();
        [$row] = $this->batch($this->input);
        $job = new DeliverProposal($row->tenant_id, $this->member->user_id, $row->id);
        foreach (['ana@example.com', 'FICTITIOUS', 'Olá', ProposalShareLink::sole()->token] as $raw) {
            $this->assertStringNotContainsString($raw, serialize($job));
        }
        $this->member->user->forceFill(['disabled_at' => now()])->save();
        try {
            $job->middleware()[0]->handle($job, fn () => $this->fail('Inactive actor'));
        } catch (AuthorizationException $error) {
            $job->failed($error);
        }
        $this->assertDenied(fn () => app(TenantContext::class)->membership());
        $this->assertDatabaseHas('communication_deliveries', ['id' => $row->id, 'tenant_id' => $row->tenant_id, 'status' => 'cancelled', 'reason' => 'access']);
        $this->assertSame([], $this->process->sent);
    }

    public function test_explicit_admin_grant_is_idempotent_and_scoped(): void
    {
        $role = $this->roleFor($this->member, PermissionKey::CompanyManage, PermissionKey::RolesManage, PermissionKey::RolesAssign, PermissionKey::UsersManage, PermissionKey::ProposalsManage);
        $args = ['tenant' => $this->member->tenant->slug, 'membership' => $this->member->id, 'role' => $role->id];
        foreach ([1, 2] as $round) {
            $this->artisan('send:grant-communications', $args)->assertSuccessful();
            $this->activate($this->member);
            $this->assertSame(8, $role->permissionAssignments()->count());
        }
        $this->assertSame(1, DB::table('activity_logs')->where('tenant_id', $role->tenant_id)->where('action', 'role.communications_provisioned')->count());
    }

    public function test_two_tenants_isolate_templates_test_and_commercial_smtp_in_one_process(): void
    {
        $this->channels();
        [$first] = $this->batch(['smtp' => true, 'smtp_to' => [$this->input['smtp_to'][0]]]);
        app(SaveMessageTemplate::class)->execute(MessageEvent::Proposal, 1, ['subject' => 'Assunto de A', 'body' => 'Só em A {link_proposta}']);
        $firstMember = $this->member;
        $this->member = $second = TenantMembership::factory()->create();
        $this->activate($second);
        $this->roleFor($second, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::CustomerRequestsConvert, PermissionKey::ProposalsManage, PermissionKey::ProposalsShare, PermissionKey::CustomersManage, PermissionKey::AssetTypesManage, PermissionKey::CompanyManage, PermissionKey::MessageTemplatesManage);
        $this->assertSame(1, ProposalMessage::current(Channel::Smtp)['version']);
        $this->assertSame(0, CommunicationDelivery::count());
        $customer = app(ManageCustomers::class)->save($second->user, null, ['person_type' => 'company', 'legal_name' => 'Empresa B', 'email' => 'destino@example.org']);
        $service = Service::factory()->create(['default_classification' => 'non_accredited', 'active' => true, 'execution_modes' => 'laboratory', 'requires_asset' => false, 'compatibility_mode' => 'all', 'commercial_description' => 'Inspeção']);
        $data = $this->data;
        unset($data['customer_contact_id'],$data['items'][0]['asset_type_id']);
        $data['customer_id'] = $customer->id;
        $data['items'][0]['service_id'] = $service->id;
        $this->proposal = $this->issue($this->proposalFromRequest($data));
        $this->revision = $this->proposal->currentRevision;
        $this->channels();
        $smtp = TenantIntegration::where('channel', 'smtp')->sole();
        $settings = $smtp->settings();
        $settings['from_address'] = 'sender-b@example.org';
        $settings['username'] = 'user-b';
        $smtp->configuration = $settings;
        $smtp->save();
        $this->assertNull(app(SmtpTest::class)->send($settings, '8.8.8.8', $second->user->email, 'Empresa B', hrtime(true) / 1e9 + 10));
        [$secondDelivery] = $this->batch(['smtp' => true, 'smtp_to' => array_keys(ProposalRecipients::options($this->revision)['smtp'])]);
        $this->assertSame(DeliveryStatus::Accepted, $this->runDelivery($secondDelivery));
        $this->member = $firstMember;
        $this->assertSame(DeliveryStatus::Accepted, $this->runDelivery($first));
        $this->assertSame(['user-b', 'user-b', 'test'], array_column(array_column($this->process->sent, 'settings'), 'username'));
        $this->assertStringContainsString('sender-b@example.org', $this->process->sent[1]['message']);
        $this->assertStringNotContainsString('sender-b@example.org', $this->process->sent[2]['message']);
        $this->assertStringNotContainsString('Assunto de A', $this->process->sent[2]['message']);
    }

    public function test_message_customization_is_local_to_one_confirmation(): void
    {
        $this->channels();
        $member = $this->member;
        $settings = app(UpdateCompanySettings::class)->execute($member->user, [
            'legal_name' => $member->tenant->legal_name, 'timezone' => $member->tenant->timezone,
            'allow_message_customization' => true,
        ]);
        $this->assertTrue($settings->allow_message_customization);
        $page = Livewire::test(ViewProposal::class, ['record' => $this->proposal->id])->mountAction('sendProposal')
            ->set('mountedActions.0.data.smtp', true)
            ->set('mountedActions.0.data.smtp_body', 'Saudações, {nome}! {link_proposta}')
            ->callMountedAction()->assertHasNoErrors()->callMountedAction()->assertHasNoErrors();
        $this->assertTrue(CommunicationDelivery::sole()->customized);
        $this->assertStringContainsString('Saudações, Ana!', CommunicationDelivery::sole()->payload['body']);
        $page->mountAction('sendProposal')->assertSet('mountedActions.0.data.smtp_body', ProposalMessage::defaults(Channel::Smtp)['body']);
    }

    public function test_manual_phone_requires_confirmation_and_both_channels_are_atomic(): void
    {
        $this->channels();
        $manual = ['address' => '+55 (11) 91234-5678', 'kind' => 'to', 'confirmed' => true, 'name' => 'Ana'];
        $data = $this->input + ['chait_manual' => [$manual]];
        $this->invalid(fn () => $this->batch(['chait_confirm' => false] + $data), 'chait_confirm');
        $this->invalid(fn () => $this->batch(['chait_manual' => [['kind' => 'cc'] + $manual]] + $data), 'chait_manual.0.kind');
        $this->invalid(fn () => $this->batch(['chait_manual' => [['confirmed' => false] + $manual]] + $data), 'chait_manual.0.confirmed');
        $this->assertSame(0, ProposalShareLink::count());
        Queue::assertNotPushed(DeliverProposal::class);
        $this->assertCount(3, $this->batch($data));
    }
}
