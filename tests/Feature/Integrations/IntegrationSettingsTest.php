<?php

namespace Tests\Feature\Integrations;

use App\Actions\Company\UpdateCompanySettings;
use App\Actions\Integrations\ManageIntegrations;
use App\Actions\Integrations\SendTemplateSample;
use App\Actions\Platform\DefineTenantOwner;
use App\Enums\FilePurpose;
use App\Enums\IntegrationChannel as Channel;
use App\Enums\IntegrationError as Failure;
use App\Enums\MessageEvent;
use App\Enums\PermissionKey;
use App\Filament\Pages\IntegrationSettings;
use App\Filament\Pages\MessageTemplates;
use App\Models\TenantIntegration;
use App\Models\TenantMembership;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\Files\PrivateFiles;
use App\Services\Integrations\AuthenticatedSmtp;
use App\Services\Integrations\ChaitTest;
use App\Services\Integrations\CommunicationQueue;
use App\Services\Integrations\IntegrationConfiguration;
use App\Services\Integrations\ProbeProcess;
use App\Services\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\Events\JobPopping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Feature\Authorization\AuthorizationTestCase;

class IntegrationSettingsTest extends AuthorizationTestCase
{
    private TenantMembership $member;

    private ManageIntegrations $manage;

    private ProbeProcess $process;

    private ChaitTest $http;

    private const RECIPIENT = 'teste+smtp@example.net';

    private const SMTP = [
        'host' => ' Smtp.Example.COM ', 'port' => 587, 'encryption' => 'starttls',
        'username' => 'user', 'password' => '  distinctive-PaSsWoRd  ',
        'from_address' => 'sender@example.org', 'from_name' => 'Remetente de teste',
    ];

    private const URL = 'https://hooks.example.com/webhooks/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        app('url')->forceScheme('https');
        config(['services.chait.allowed_hosts' => [' HOOKS.example.com ']]);
        $this->process = new class extends ProbeProcess
        {
            public array $calls = [];

            public array $addresses = ['8.8.8.8', '2606:4700:4700::1111'];

            public string $result = 'success';

            public $during = null;

            public function run(string $operation, array $data, float $deadline): string
            {
                $this->calls[] = [$operation, $data, $deadline];
                if ($operation === 'dns') {
                    return json_encode($this->addresses);
                }
                if ($this->during) {
                    ($this->during)();
                }

                return $this->result;
            }
        };
        $this->http = new class extends ChaitTest
        {
            public array $calls = [];

            public int $status = 200;

            public int $errno = 0;

            public string $body = '{"status":"received"}';

            protected function post(array $options): array
            {
                $write = $options[CURLOPT_WRITEFUNCTION];
                unset($options[CURLOPT_WRITEFUNCTION]);
                $this->calls[] = $options;
                foreach (str_split($this->body, 8192) as $chunk) {
                    if ($write(null, $chunk) !== strlen($chunk)) {
                        return [200, CURLE_WRITE_ERROR];
                    }
                }

                return [$this->status, $this->errno];
            }
        };
        $this->app->instance(ProbeProcess::class, $this->process);
        $this->app->instance(ChaitTest::class, $this->http);
        $this->manage = app(ManageIntegrations::class);
        $this->member = $this->manager();
    }

    private function manager(): TenantMembership
    {
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CompanyManage);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);

        return $member;
    }

    private function invalid(callable $operation, string $field): void
    {
        try {
            $operation();
            $this->fail('Expected validation failure for '.$field);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    private function events(): string
    {
        return DB::table('activity_logs')->where('tenant_id', $this->member->tenant_id)
            ->where('subject_type', 'tenant_integration')->get()->toJson();
    }

    public function test_communications_keeps_tab_permissions_and_audits_only_the_customization_change(): void
    {
        $this->manage->save(Channel::Smtp, 0, self::SMTP);
        $settings = TenantSetting::firstOrNew([]);
        $settings->document_defaults = ['footer' => 'Preservar'];
        $settings->save();
        $page = Livewire::test(IntegrationSettings::class)->assertSee('Comunicações')->assertSee('Fila de envios')
            ->assertDontSee('Modelos de mensagens')->assertSee('Edição antes do envio')
            ->mountAction('customization')->assertMountedActionModalSee('Permitir edição antes do envio?');
        $this->assertFalse($settings->fresh()->allow_message_customization);
        $page->callMountedAction()->assertHasNoErrors()->assertSee('Permitida');
        $this->assertTrue($settings->fresh()->allow_message_customization);
        $this->assertSame(['footer' => 'Preservar'], $settings->fresh()->document_defaults);
        Livewire::test(MessageTemplates::class)->assertForbidden();

        $this->roleFor($this->member, PermissionKey::MessageTemplatesManage);
        Livewire::test(IntegrationSettings::class)->assertSee('Modelos de mensagens')->assertDontSee('Edição antes do envio');
        Livewire::test(MessageTemplates::class)->assertSee('Integrações')->assertSee('Edição antes do envio')
            ->mountAction('customization')->assertMountedActionModalSee('Envios personalizados ainda pendentes serão bloqueados.')
            ->callMountedAction()->assertHasNoErrors()->assertSee('Bloqueada');
        $this->assertFalse($settings->fresh()->allow_message_customization);
        $this->assertSame(2, DB::table('activity_logs')->where('tenant_id', $this->member->tenant_id)
            ->where('action', 'company.message_customization_changed')->count());

        $editor = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($editor);
        $this->actingAs($editor->user);
        $this->roleFor($editor, PermissionKey::MessageTemplatesManage);
        Livewire::test(MessageTemplates::class)->assertSee('Envio de proposta')->assertDontSee('Integrações')
            ->assertDontSee('sender@example.org')->assertDontSee('Fila de envios')->assertDontSee('Edição antes do envio')
            ->mountAction('customization')->assertActionNotMounted('customization');
        Livewire::test(IntegrationSettings::class)->assertForbidden();
        $this->assertDenied(fn () => CommunicationQueue::summary());
        $this->assertDenied(fn () => app(UpdateCompanySettings::class)->setMessageCustomization($editor->user, true));
        $this->assertFalse($settings->fresh()->allow_message_customization);
        $this->assertSame([], $this->process->calls);
    }

    public function test_queue_signal_is_specific_to_the_connection_and_queue_and_expires(): void
    {
        config(['queue.default' => 'redis']);
        event(new JobPopping('redis', 'send'));
        event(new JobPopping('other', 'communications'));
        Livewire::test(IntegrationSettings::class)->assertSee('Sem sinal recente');
        event(new JobPopping('redis', 'send,communications'));
        Livewire::test(IntegrationSettings::class)->assertSee('Atividade recente');
        Queue::pause('redis', 'communications');
        $this->assertSame('Pausada', CommunicationQueue::summary()['label']);
        Queue::resume('redis', 'communications');
        $this->travel(61)->seconds();
        $this->assertSame('Sem sinal recente', CommunicationQueue::summary()['label']);
    }

    public function test_page_and_drawer_only_return_public_fields_and_save_explicit_credentials(): void
    {
        $args = ['channel' => 'smtp', 'version' => 0];
        $page = Livewire::test(IntegrationSettings::class)->assertSee('Não configurado')->assertSee('Webhook ausente');
        $this->assertSame(0, TenantIntegration::count());
        $form = self::SMTP;
        $secret = $form['password'];
        unset($form['password']);
        $page->mountAction('configure', arguments: $args)->assertMountedActionModalDontSee('Senha cadastrada')
            ->setActionData($form)
            ->call('callMountedAction', ['credential' => $secret])->assertHasNoActionErrors()
            ->assertSee('Pendente de teste')->assertSee('sender@example.org')->assertDontSee('distinctive-PaSsWoRd');
        $record = TenantIntegration::sole();
        $this->assertSame($secret, $record->configuration['password']);
        $this->assertSame('smtp.example.com', $record->configuration['host']);
        $cipher = $record->getRawOriginal('configuration');
        $this->assertStringNotContainsString('distinctive-PaSsWoRd', $cipher.$record->toJson().$this->events());
        $args['version'] = 1;
        $page->mountAction('configure', arguments: $args)->assertDontSee($cipher)->assertDontSee('distinctive-PaSsWoRd')
            ->assertMountedActionModalSee('Senha cadastrada')
            ->setActionData(['host' => 'different.example.net'])->callMountedAction()->assertHasActionErrors(['password'])
            ->assertSet('mountedActions.0.data.from_address', 'sender@example.org')
            ->call('callMountedAction', ['credential' => 'new-secret'])->assertHasNoActionErrors();
        $this->assertSame(2, $record->fresh()->version);
        $page->mountAction('configure', arguments: ['channel' => 'chait', 'version' => 0])
            ->assertMountedActionModalDontSee('Senha cadastrada')
            ->call('callMountedAction', ['credential' => self::URL.'?bad'])->assertHasActionErrors(['webhook_url'])
            ->assertDontSee(self::URL)->call('callMountedAction', ['credential' => self::URL])->assertHasNoActionErrors()
            ->assertSee('Webhook cadastrado')->assertDontSee(self::URL);
        $this->assertSame(2, TenantIntegration::count());
        $this->assertSame([], $this->process->calls);
        $this->assertSame([], $this->http->calls);
        $this->assertStringNotContainsString(self::URL, $this->events().json_encode(session()->all()).$page->html());
    }

    public function test_integration_test_results_refresh_the_menu_and_page_without_disclosing_credentials(): void
    {
        $this->manage->save(Channel::Smtp, 0, self::SMTP);
        $args = ['channel' => 'smtp', 'version' => 1];
        $this->process->result = 'auth_failed';
        $page = Livewire::test(IntegrationSettings::class)
            ->assertSee('data-settings-callout="communications"', false)
            ->mountAction('test', arguments: $args)->setActionData(['recipient' => self::RECIPIENT])
            ->callMountedAction()->assertDispatched('refresh-sidebar')
            ->assertSee('data-level="danger"', false)->assertDontSee('distinctive-PaSsWoRd');
        $this->get('https://localhost/app/'.$this->member->tenant->slug)->assertOk()
            ->assertSee('data-settings-notice="communications"', false)->assertSee('data-level="danger"', false)
            ->assertDontSee('distinctive-PaSsWoRd')->assertDontSee(self::RECIPIENT);

        $this->activate($this->member);
        Filament::setTenant($this->member->tenant);
        $this->process->result = 'success';
        $page->mountAction('test', arguments: $args)->setActionData(['recipient' => self::RECIPIENT])
            ->callMountedAction()->assertDispatched('refresh-sidebar')
            ->assertDontSee('data-settings-callout="communications"', false);
        $page->mountAction('disable', arguments: $args)->callMountedAction()->assertDispatched('refresh-sidebar')
            ->assertSee('data-settings-callout="communications"', false)->assertSee('data-level="warning"', false);
        $args['version']++;
        $page->mountAction('enable', arguments: $args)->callMountedAction()->assertDispatched('refresh-sidebar')
            ->assertSee('Pendente de teste');
    }

    public function test_smtp_lifecycle_and_isolation_in_one_process(): void
    {
        $global = config('mail');
        $this->manage->save(Channel::Smtp, 0, self::SMTP);
        $this->assertNull($this->manage->test(Channel::Smtp, 1, self::RECIPIENT));
        $record = TenantIntegration::sole();
        $this->assertTrue($record->verified_at->equalTo($record->last_test_at));
        [$dns, $smtp] = $this->process->calls;
        $this->assertSame('dns', $dns[0]);
        $this->assertSame('smtp', $smtp[0]);
        $this->assertSame($dns[2], $smtp[2]);
        $this->assertSame('8.8.8.8', $smtp[1]['ip']);
        $this->assertSame(self::RECIPIENT, $smtp[1]['recipient']);
        $this->assertStringContainsString('sender@example.org', $smtp[1]['message']);
        $this->assertStringContainsString('Teste de e-mail do SEND', $smtp[1]['message']);
        $this->assertSame(self::SMTP['password'], $smtp[1]['settings']['password']);
        $this->manage->save(Channel::Smtp, 1, ['password' => '', 'host' => 'smtp.example.com', 'port' => '587'] + self::SMTP);
        $this->assertSame(1, $record->fresh()->version);
        $this->assertNotNull($record->fresh()->verified_at);
        foreach (['port' => 465, 'encryption' => 'tls', 'username' => 'other', 'host' => 'new.example.com'] as $field => $value) {
            $this->invalid(fn () => $this->manage->save(Channel::Smtp, 1, [$field => $value, 'password' => ''] + self::SMTP), 'password');
        }
        $this->process->result = 'auth_failed';
        $this->assertSame(Failure::Auth, $this->manage->test(Channel::Smtp, 1, self::RECIPIENT));
        $this->assertNull($record->fresh()->verified_at);
        $this->manage->save(Channel::Smtp, 1, ['from_name' => 'Atualizado', 'password' => ''] + self::SMTP);
        $this->assertNull($record->fresh()->last_test_at);
        $this->manage->setEnabled(Channel::Smtp, 2, false);
        $this->invalid(fn () => $this->manage->test(Channel::Smtp, 3, self::RECIPIENT), 'test');
        $this->manage->setEnabled(Channel::Smtp, 3, true);
        $this->assertSame('Pendente de teste', $record->fresh()->statusLabel());
        $this->assertSame(self::SMTP['password'], $record->fresh()->settings()['password']);
        $this->invalid(fn () => $this->manage->test(Channel::Smtp, 1, self::RECIPIENT), 'version');
        $this->assertCount(4, $this->process->calls);
        $this->process->result = 'tls_failed';
        $this->assertSame(Failure::Tls, $this->manage->test(Channel::Smtp, 4, self::RECIPIENT));
        $this->invalid(fn () => $this->manage->test(Channel::Smtp, 4, 'outro@example.net'), 'test');
        $other = $this->manager();
        $this->assertSame(0, TenantIntegration::count());
        $this->manage->save(Channel::Smtp, 0, ['port' => 465, 'encryption' => 'tls', 'password' => 'other', 'from_address' => 'other@example.org'] + self::SMTP);
        $this->process->result = 'success';
        $this->assertNull($this->manage->test(Channel::Smtp, 1, $other->user->email));
        $second = $this->process->calls[7][1];
        $this->assertSame('tls', $second['settings']['encryption']);
        $this->assertSame('other', $second['settings']['password']);
        $this->assertSame($other->user->email, $second['recipient']);
        $this->assertSame($global, config('mail'));
        $this->activate($this->member);
        $this->assertSame(Failure::Tls, TenantIntegration::sole()->last_error_code);
    }

    public function test_chait_example_manual_confirmation_and_last_result_in_tenant_timezone(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 20)->setTime(1, 30, 0));
        $this->manage->save(Channel::Chait, 0, ['webhook_url' => self::URL]);
        $args = ['channel' => 'chait', 'version' => 1];
        $page = Livewire::test(IntegrationSettings::class)->mountAction('sample')->assertActionMounted('sample');
        $example = $page->instance()->getMountedAction()->getModalContent()->render();
        $this->assertStringContainsString(e(json_encode(ChaitTest::sample(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)), $example);
        $this->assertSame(1, substr_count($example, '<textarea'));
        $this->assertStringNotContainsString(self::URL, $example);
        $page->unmountAction()->mountAction('test', arguments: $args)->assertActionMounted('test');
        $this->assertStringContainsString('modo Teste', $page->instance()->getMountedAction()->getModalDescription());
        $this->assertSame([], $this->http->calls);
        $page->callMountedAction()->assertSee('Teste concluído')->assertSee('19/12/2026 às 22:30:00')->assertDontSee(self::URL);
        $this->http->body = '{"status":"processed","message":"private-provider-text"}';
        $page->callAction('test', arguments: $args)->assertSee('Falha no teste')->assertSee('Ver orientação')
            ->assertDontSee('private-provider-text')->assertDontSee(self::URL);
        $this->assertCount(2, $this->http->calls);
    }

    public function test_chait_contract_and_domain_revalidation(): void
    {
        $this->manage->save(Channel::Chait, 0, ['webhook_url' => self::URL]);
        $this->manage->save(Channel::Smtp, 0, self::SMTP, false);
        $this->assertNull($this->manage->test(Channel::Chait, 1));
        $this->assertNull($this->manage->test(Channel::Chait, 1));
        $request = $this->http->calls[0];
        $this->assertSame(self::URL, $request[CURLOPT_URL]);
        $this->assertSame(['hooks.example.com:443:8.8.8.8'], $request[CURLOPT_RESOLVE]);
        $this->assertFalse($request[CURLOPT_FOLLOWLOCATION]);
        $this->assertTrue($request[CURLOPT_SSL_VERIFYPEER]);
        $this->assertSame(2, $request[CURLOPT_SSL_VERIFYHOST]);
        $this->assertSame('', $request[CURLOPT_PROXY]);
        $this->assertSame(3000, $request[CURLOPT_CONNECTTIMEOUT_MS]);
        $this->assertSame(5000, $request[CURLOPT_TIMEOUT_MS]);
        $this->assertSame(['Content-Type: application/json', 'Accept: application/json'], $request[CURLOPT_HTTPHEADER]);
        $payload = json_decode($request[CURLOPT_POSTFIELDS], true);
        $this->assertMatchesRegularExpression('/^send-test-[a-z]{12}$/', $payload['event_id']);
        $this->assertSame([
            'event_id' => $payload['event_id'],
            'whatsapp' => 'telefone-ficticio',
            'nome' => 'Contato de teste',
            'mensagem' => 'Olá! Esta é uma mensagem de teste do SEND.',
        ], $payload);
        $this->assertSame(array_replace(ChaitTest::sample(), ['event_id' => $payload['event_id']]), $payload);
        $this->assertDoesNotMatchRegularExpression('/\d/', $request[CURLOPT_POSTFIELDS]);
        $this->assertNotSame($payload['event_id'], json_decode($this->http->calls[1][CURLOPT_POSTFIELDS], true)['event_id']);
        $this->manage->save(Channel::Chait, 1, ['webhook_url' => '']);
        $record = TenantIntegration::where('channel', 'chait')->sole();
        $this->assertNotNull($record->verified_at);
        $this->manage->save(Channel::Chait, 1, ['webhook_url' => substr(self::URL, 0, -1).'b']);
        $this->assertNull($record->fresh()->verified_at);
        config(['services.chait.allowed_hosts' => []]);
        $this->invalid(fn () => $this->manage->test(Channel::Chait, 2), 'test');
        $this->manage->setEnabled(Channel::Chait, 2, false);
        $this->invalid(fn () => $this->manage->setEnabled(Channel::Chait, 3, true), 'webhook_url');
        $this->invalid(fn () => $this->manage->save(Channel::Chait, 3, ['webhook_url' => self::URL]), 'webhook_url');
        $this->assertCount(2, $this->http->calls);
        $this->assertSame(1, TenantIntegration::where('channel', 'smtp')->sole()->version);
    }

    public function test_template_preview_and_sample_use_only_the_current_members_address_and_verified_smtp(): void
    {
        $event = MessageEvent::Proposal;
        $args = ['event' => $event->value];
        $this->manage->save(Channel::Smtp, 0, self::SMTP);
        $sample = app(SendTemplateSample::class);
        $this->assertDenied(fn () => $sample->execute($event, 1, 'denied'));
        $this->roleFor($this->member, PermissionKey::MessageTemplatesManage);
        $this->invalid(fn () => $sample->execute($event, 1, 'unverified'), 'smtp');
        $this->assertNull($this->manage->test(Channel::Smtp, 1, self::RECIPIENT));
        $this->process->calls = [];
        $editor = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->activate($editor);
        $this->actingAs($editor->user);
        $this->roleFor($editor, PermissionKey::MessageTemplatesManage);
        $this->invalid(fn () => $sample->execute($event, 2, 'stale'), 'test');
        $preview = Livewire::test(MessageTemplates::class)
            ->mountAction('previewTemplate', $args + ['recipient' => 'other@example.org'])
            ->assertMountedActionModalSee('Enviar teste para mim')
            ->assertMountedActionModalSee('Visualizar proposta')
            ->assertMountedActionModalDontSee('R$ 150,00');
        $this->assertSame([], $this->process->calls);
        $attempt = $preview->get('selection')['attempt'];
        $preview->callMountedAction()->assertHasNoErrors()->assertNotified('Teste aceito pelo servidor de e-mail');
        $this->assertSame(['dns', 'smtp'], array_column($this->process->calls, 0));
        $data = $this->process->calls[1][1];
        $this->assertSame($editor->user->email, $data['recipient']);
        $message = quoted_printable_decode($data['message']);
        $this->assertStringContainsString('text/plain', $message);
        $this->assertStringContainsString('text/html', $message);
        $this->assertStringContainsString('Visualizar proposta', $message);
        $this->assertStringNotContainsString('href=', $message);
        $this->assertStringNotContainsString('other@example.org', $message);
        $this->assertStringNotContainsString($editor->user->email, $this->events());
        $this->assertStringContainsString('message_template.sample_requested', $this->events());
        $this->invalid(fn () => $sample->execute($event, 1, $attempt), 'test');
        $this->process->result = 'timeout';
        Livewire::test(MessageTemplates::class)->mountAction('previewTemplate', ['event' => MessageEvent::Certificate->value])
            ->assertMountedActionModalSee('Acessar meus certificados')->callMountedAction()
            ->assertNotified('Teste de e-mail não confirmado');
        $this->invalid(fn () => $sample->execute($event, 1, 'limited'), 'test');
        $this->assertCount(4, $this->process->calls);
        $this->assertNotNull(TenantIntegration::sole()->verified_at);
        $this->assertSame(0, DB::table('message_templates')->where('tenant_id', $editor->tenant_id)->count());
        $this->assertSame(0, DB::table('proposal_share_links')->where('tenant_id', $editor->tenant_id)->count());
    }

    public function test_browser_drawer_desktop_mobile_keyboard_and_slow_navigation(): void
    {
        $this->manage->save(Channel::Smtp, 0, self::SMTP);
        $this->roleFor($this->member, PermissionKey::MessageTemplatesManage);
        $this->member->tenant->update(['trade_name' => 'Laboratório de demonstração', 'legal_name' => 'Laboratório Exemplo Ltda.', 'tax_id' => '00000000000000',
            'phone' => '(11) 0000-0000', 'website' => 'www.example.org', 'email' => 'contato@example.org']);
        $this->member->user->update(['name' => 'Administrador de teste', 'email' => 'operador@example.org']);
        Storage::fake('private');
        $logo = imagecreatetruecolor(128, 96);
        imagefill($logo, 0, 0, imagecolorallocate($logo, 255, 255, 255));
        imagefilledpolygon($logo, [4, 88, 56, 6, 76, 37, 43, 88], imagecolorallocate($logo, 32, 59, 86));
        imagefilledpolygon($logo, [56, 88, 90, 36, 124, 88], imagecolorallocate($logo, 64, 124, 173));
        ob_start();
        imagepng($logo);
        $file = UploadedFile::fake()->createWithContent('logo.png', ob_get_clean());
        app(PrivateFiles::class)->upload($this->member->user, FilePurpose::CompanyLogo, $file);
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $input = new InputStream;
        $browser = new Process(['node', base_path('tests/Browser/integrations.cjs')], base_path(),
            config('documents.chrome_path') ? ['PUPPETEER_EXECUTABLE_PATH' => config('documents.chrome_path')] : null, $input, 60);
        $buffer = '';
        $browser->run(function ($type, $chunk) use (&$buffer, $input) {
            if ($type !== Process::OUT) {
                return;
            }
            $buffer .= $chunk;
            while (($end = strpos($buffer, "\n")) !== false) {
                $line = substr($buffer, 0, $end);
                $buffer = substr($buffer, $end + 1);
                Livewire::flushState();
                if (in_array($line, ['fixture', 'templates'], true)) {
                    $tab = $line === 'fixture' ? 'integrations' : 'message-templates';
                    $html = $this->get('https://localhost/app/'.$this->member->tenant->slug.'/settings/'.$tab)->assertOk()->getContent();
                    $input->write(json_encode($html, JSON_THROW_ON_ERROR)."\n");
                } else {
                    $result = $this->postJson('https://localhost'.app('livewire')->getUpdateUri(), json_decode($line, true), ['X-Livewire' => 'true'])->assertOk();
                    $input->write($result->getContent()."\n");
                }
            }
        });
        $this->assertTrue($browser->isSuccessful(), $browser->getErrorOutput());
        $this->activate($this->member);
        $this->assertSame('browser-FICTITIOUS-value', TenantIntegration::sole()->settings()['password']);
        $this->assertSame(['dns', 'smtp', 'dns', 'smtp'], array_column($this->process->calls, 0));
        $this->assertSame('destino-1440@example.org', $this->process->calls[1][1]['recipient']);
        $this->assertSame('destino-390@example.org', $this->process->calls[3][1]['recipient']);
    }

    public function test_forbidden_fields_destinations_and_headers_are_rejected_even_when_disabled(): void
    {
        foreach (['127.0.0.1', '10.42.2.3', '::1', 'smtp', 'smtp.com:465', 'https://smtp.example.com', 'a.b/path', 'a..b', '*.example.com'] as $host) {
            $this->invalid(fn () => $this->manage->save(Channel::Smtp, 0, ['host' => $host] + self::SMTP, false), 'host');
        }
        foreach (['from_name' => "Test\r\n", 'from_address' => "x@example.com\nBcc: other@example.org", 'encryption' => 'none', 'port' => 65536, 'username' => '', 'password' => str_repeat('x', 1025)] as $key => $value) {
            $this->invalid(fn () => $this->manage->save(Channel::Smtp, 0, [$key => $value] + self::SMTP, false), $key);
        }
        foreach (['tenant_id', 'id', 'channel', 'enabled', 'last_test_result', 'verified_at', 'to', 'subject', 'body'] as $key) {
            $this->invalid(fn () => $this->manage->save(Channel::Smtp, 0, [$key => 1] + self::SMTP), 'configuration');
        }
        foreach (['http://hooks.example.com', 'https://user@hooks.example.com', 'https://hooks.example.com:444', 'https://hooks.example.com.attacker.net', 'https://127.0.0.1', 'https://*.example.com', 'https://hooks.example.com/whatsapp'] as $base) {
            $this->invalid(fn () => $this->manage->save(Channel::Chait, 0, ['webhook_url' => $base.substr(self::URL, 25)]), 'webhook_url');
        }
        foreach (['?', '#a', 'a', '/'] as $suffix) {
            $this->invalid(fn () => $this->manage->save(Channel::Chait, 0, ['webhook_url' => self::URL.$suffix]), 'webhook_url');
        }
        $this->assertSame(0, TenantIntegration::count());
        $this->assertSame(['webhook_url' => self::URL], IntegrationConfiguration::normalize(Channel::Chait, [
            'webhook_url' => str_replace('hooks.example.com', 'HOOKS.EXAMPLE.COM:443', self::URL),
        ]));
    }

    public function test_mixed_dns_rebinding_private_and_reserved_ranges_never_open_transport(): void
    {
        $this->manage->save(Channel::Chait, 0, ['webhook_url' => self::URL]);
        foreach ([[], ['8.8.8.8', '10.0.0.1'], ['::1'], ['::ffff:127.0.0.1'], ['fc00::1'], ['ff02::1'], ['2001:db8::1'], ['224.0.0.1'], ['169.254.169.254'], ['0.0.0.0'], ['192.0.2.4'], ['100.64.0.1'], ['64:ff9b::1']] as $answers) {
            $this->process->addresses = $answers;
            $this->assertSame(Failure::Destination, $this->manage->test(Channel::Chait, 1));
            $this->travel(61)->seconds();
        }
        $this->assertSame([], $this->http->calls);
        $this->process->addresses = ['2606:4700:4700::1111'];
        $this->assertNull($this->manage->test(Channel::Chait, 1));
        $this->assertSame(['hooks.example.com:443:[2606:4700:4700::1111]'], $this->http->calls[0][CURLOPT_RESOLVE]);
        $this->process->addresses = ['127.0.0.1'];
        $this->assertSame(Failure::Destination, $this->manage->test(Channel::Chait, 1));
        $this->assertCount(1, $this->http->calls);
    }

    public function test_only_received_on_http_200_is_confirmation_and_failures_clear_verification(): void
    {
        $this->manage->save(Channel::Chait, 0, ['webhook_url' => self::URL]);
        $this->assertNull($this->manage->test(Channel::Chait, 1));
        $received = $this->http->body;
        foreach ([
            [200, '{"status":"ignored"}', Failure::Unexpected],
            [200, '{"status":"processed"}', Failure::Unexpected],
            [200, '{"status":"invalid_phone"}', Failure::Unexpected],
            [200, '["received"]', Failure::Unexpected],
            [201, $received, Failure::Unexpected],
            [302, $received, Failure::Connection],
            [401, '', Failure::Webhook], [403, '', Failure::Webhook], [404, '', Failure::Webhook],
            [429, '', Failure::Limit], [200, 'private-provider-text', Failure::Connection],
            [200, str_pad($received, 16385), Failure::Connection],
        ] as [$status, $body, $expected]) {
            $this->travel(61)->seconds();
            $this->http->status = $status;
            $this->http->body = $body;
            $this->assertSame($expected, $this->manage->test(Channel::Chait, 1));
            $this->assertNull(TenantIntegration::sole()->verified_at);
        }
        $this->http->body = '';
        $this->http->errno = CURLE_OPERATION_TIMEDOUT;
        $this->assertSame(Failure::Timeout, $this->manage->test(Channel::Chait, 1));
        $this->assertStringNotContainsString('private-provider-text', $this->events());
    }

    public function test_double_click_and_simultaneous_edit_discard_old_result_without_replay(): void
    {
        $this->manage->save(Channel::Smtp, 0, self::SMTP);
        $this->manage->save(Channel::Chait, 0, ['webhook_url' => self::URL]);
        $this->process->during = function () {
            $this->assertSame(1, DB::transactionLevel()); // Only the PHPUnit fixture transaction.
            $this->invalid(fn () => $this->manage->test(Channel::Smtp, 1, self::RECIPIENT), 'test');
            $this->assertNull($this->manage->test(Channel::Chait, 1));
            $this->manage->setEnabled(Channel::Smtp, 1, false);
        };
        $this->invalid(fn () => $this->manage->test(Channel::Smtp, 1, self::RECIPIENT), 'test');
        $this->assertCount(3, $this->process->calls);
        $this->assertSame(1, substr_count($this->events(), 'integration.test_discarded'));
        $this->assertStringContainsString('configuration_changed', $this->events());
        $this->assertNull(TenantIntegration::where('channel', 'smtp')->sole()->last_test_at);
        $this->assertNotNull(TenantIntegration::where('channel', 'chait')->sole()->verified_at);
        $this->invalid(fn () => $this->manage->save(Channel::Smtp, 1, self::SMTP), 'version');
        $this->process->during = null;
        $this->manage->setEnabled(Channel::Smtp, 2, true);
        $this->assertNull($this->manage->test(Channel::Smtp, 3, self::RECIPIENT));
        $this->assertNull($this->manage->test(Channel::Smtp, 3, self::RECIPIENT));
        $this->invalid(fn () => $this->manage->test(Channel::Smtp, 3, self::RECIPIENT), 'test');
        $this->assertNotNull(TenantIntegration::where('channel', 'smtp')->sole()->verified_at);
        $this->travel(61)->seconds();
        $this->assertNull($this->manage->test(Channel::Smtp, 3, self::RECIPIENT));
    }

    public function test_smtp_respects_full_and_restricted_owner_access(): void
    {
        $this->manage->save(Channel::Smtp, 0, self::SMTP);
        $owner = TenantMembership::factory()->for($this->member->tenant)->create();
        app(TenantContext::class)->clear();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $owner->tenant, $owner->id, 'Empresa legada', 'password');
        $this->activate($owner);
        $this->actingAs($owner->user);
        $this->assertTrue(IntegrationSettings::canAccess() && MessageTemplates::canAccess());
        $this->assertSame(0, CommunicationQueue::summary()['pending']);
        $this->assertNull($this->manage->test(Channel::Smtp, 1, self::RECIPIENT));

        $restricted = $this->roleWith([PermissionKey::CustomersManage]);
        app(TenantContext::class)->activate($owner->user, $owner->tenant, $restricted->id);
        $this->assertFalse(IntegrationSettings::canAccess() || MessageTemplates::canAccess());
        $this->assertDenied(fn () => CommunicationQueue::summary());
        $this->assertDenied(fn () => app(UpdateCompanySettings::class)->setMessageCustomization($owner->user, true));
        $this->assertDenied(fn () => $this->manage->test(Channel::Smtp, 1, self::RECIPIENT));
        $this->assertCount(2, $this->process->calls);
    }

    public function test_no_access_by_url_livewire_or_direct_action_and_revocation_during_send(): void
    {
        $this->manage->save(Channel::Smtp, 0, self::SMTP);
        $page = Livewire::test(IntegrationSettings::class)->mountAction('test', arguments: ['channel' => 'smtp', 'version' => 1])
            ->assertActionMounted('test')->setActionData(['recipient' => self::RECIPIENT]);
        $this->process->during = fn () => $this->member->update(['disabled_at' => now()]);
        $this->assertDenied(fn () => $this->manage->test(Channel::Smtp, 1, self::RECIPIENT));
        $this->assertNull(TenantIntegration::sole()->last_test_at);
        $this->assertStringNotContainsString('test_completed', $this->events());
        $page->callMountedAction()->assertForbidden();
        $other = TenantMembership::factory()->for($this->member->tenant)->create();
        $other->user->forceFill(['is_platform_admin' => true])->save();
        $this->activate($other);
        $this->actingAs($other->user);
        $this->assertFalse(IntegrationSettings::canAccess());
        $this->assertDenied(fn () => $this->manage->save(Channel::Smtp, 1, self::SMTP));
        $this->assertDenied(fn () => $this->manage->test(Channel::Smtp, 1, self::RECIPIENT));
        $this->assertDenied(fn () => $this->manage->setEnabled(Channel::Smtp, 1, false));
        Livewire::test(IntegrationSettings::class)->assertForbidden();
        $this->get('/app/'.$other->tenant->slug.'/settings/integrations')->assertForbidden()->assertDontSee('sender@example.org');
        $this->assertCount(2, $this->process->calls);
    }

    public function test_confirmation_is_bound_to_channel_and_version_and_rejects_extra_arguments(): void
    {
        $this->manage->save(Channel::Smtp, 0, self::SMTP);
        $this->manage->save(Channel::Chait, 0, ['webhook_url' => self::URL]);
        $args = ['channel' => 'smtp', 'version' => 1];
        foreach (['channel' => 'chait', 'version' => 2] as $key => $value) {
            Livewire::test(IntegrationSettings::class)->mountAction('test', arguments: $args)
                ->set('mountedActions.0.arguments.'.$key, $value)->assertForbidden();
        }
        Livewire::test(IntegrationSettings::class)->mountAction('test', arguments: $args + ['tenant_id' => 1])->assertForbidden();
        Livewire::test(IntegrationSettings::class)->mountAction('test', arguments: $args)
            ->call('callMountedAction', ['to' => 'client@example.com'])->assertForbidden();
        Livewire::test(IntegrationSettings::class)->mountAction('test', arguments: $args)
            ->set('mountedActions.0.data.subject', 'Outro assunto')->assertForbidden();
        Livewire::test(IntegrationSettings::class)->mountAction('test', arguments: ['channel' => 'chait', 'version' => 1])
            ->set('mountedActions.0.data.recipient', self::RECIPIENT)->assertForbidden();
        $this->assertSame([], $this->process->calls);
        Livewire::test(IntegrationSettings::class)->callAction('test', ['recipient' => self::RECIPIENT], arguments: $args)->assertSee('Teste concluído')
            ->callAction('disable', arguments: $args)->assertSee('Desativado')
            ->callAction('enable', arguments: ['channel' => 'smtp', 'version' => 2])->assertSee('Pendente de teste');
        $this->assertCount(2, $this->process->calls);
    }

    public function test_damaged_configuration_can_be_replaced_and_raw_transport_errors_are_not_logged(): void
    {
        $this->manage->save(Channel::Smtp, 0, self::SMTP);
        TenantIntegration::query()->update(['configuration' => 'damaged-ciphertext']);
        Livewire::test(IntegrationSettings::class)->mountAction('configure', arguments: ['channel' => 'smtp', 'version' => 1])
            ->assertMountedActionModalDontSee(['Senha cadastrada', 'Deixe em branco para manter']);
        $this->assertSame(Failure::Configuration, $this->manage->test(Channel::Smtp, 1, self::RECIPIENT));
        $this->invalid(fn () => $this->manage->save(Channel::Smtp, 1, ['password' => ''] + self::SMTP), 'password');
        $this->manage->save(Channel::Smtp, 1, self::SMTP);
        $this->assertSame(self::SMTP['password'], TenantIntegration::sole()->settings()['password']);
        $this->process->during = fn () => throw new \RuntimeException('private-provider-text'.self::URL);
        Log::spy();
        $this->assertSame(Failure::Connection, $this->manage->test(Channel::Smtp, 2, self::RECIPIENT));
        Log::shouldNotHaveReceived('error');
        Log::shouldNotHaveReceived('warning');
        $this->assertStringNotContainsString('private-provider-text', $this->events());
    }

    public function test_mysql_rejects_inconsistent_states_and_nonempty_migration_rollback(): void
    {
        $this->manage->save(Channel::Smtp, 0, self::SMTP);
        $record = TenantIntegration::sole();
        $time = now();
        foreach ([['channel' => 'other'], ['version' => 0], ['enabled' => 2], ['last_test_at' => $time],
            ['verified_at' => $time], ['last_test_result' => 'success', 'last_test_at' => $time],
            ['last_test_result' => 'failure', 'last_test_at' => $time, 'last_error_code' => 'private-provider-text'],
            ['enabled' => false, 'last_test_result' => 'success', 'last_test_at' => $time, 'verified_at' => $time],
        ] as $invalid) {
            try {
                TenantIntegration::query()->update($invalid);
                $this->fail('MySQL accepted an invalid integration.');
            } catch (QueryException $e) {
                $this->assertSame(3819, $e->errorInfo[1]);
            }
        }
        try {
            $record->replicate(['tenant_id'])->save();
            $this->fail('Duplicate channel.');
        } catch (QueryException $e) {
            $this->assertSame(1062, $e->errorInfo[1]);
        }
        $this->expectException(\RuntimeException::class);
        (require database_path('migrations/2026_12_20_000055_create_tenant_integrations.php'))->down();
    }

    public function test_starttls_and_implicit_tls_use_pinned_ip_and_verified_name_and_require_authentication(): void
    {
        foreach (['starttls' => 2525, 'tls' => 465] as $mode => $port) {
            $settings = IntegrationConfiguration::normalize(Channel::Smtp, ['encryption' => $mode, 'port' => $port] + self::SMTP);
            $transport = AuthenticatedSmtp::forConnection($settings, '2606:4700:4700::1111');
            $stream = $transport->getStream();
            $this->assertSame('[2606:4700:4700::1111]', $stream->getHost());
            $this->assertSame($port, $stream->getPort());
            $this->assertSame(5.0, $stream->getTimeout());
            $this->assertTrue($transport->isTlsRequired());
            $this->assertSame($mode === 'tls', $stream->isTLS());
            $ssl = $stream->getStreamOptions()['ssl'];
            $this->assertSame('smtp.example.com', $ssl['peer_name']);
            $this->assertTrue($ssl['verify_peer'] && $ssl['verify_peer_name'] && $ssl['SNI_enabled']);
            $this->assertFalse($ssl['allow_self_signed']);
            try {
                $transport->executeCommand("MAIL FROM:<sender@example.org>\r\n", [250]);
                $this->fail('Mail requires authentication.');
            } catch (TransportException $error) {
                $this->assertSame(535, $error->getCode());
            }
        }
    }

    public function test_failed_completion_rolls_back_result_and_does_not_send_again(): void
    {
        $this->manage->save(Channel::Smtp, 0, self::SMTP);
        $this->process->during = function () {
            DB::connection()->beforeExecuting(function (string $query) {
                if (str_starts_with($query, 'insert into `activity_logs`')) {
                    throw new \RuntimeException('private-provider-text');
                }
            });
        };
        Log::spy();
        $this->invalid(fn () => $this->manage->test(Channel::Smtp, 1, self::RECIPIENT), 'test');
        $this->assertCount(2, $this->process->calls);
        $this->assertNull(TenantIntegration::sole()->verified_at);
        $this->assertStringContainsString('test_started', $this->events());
        $this->assertStringNotContainsString('test_completed', $this->events());
        Log::shouldHaveReceived('error')->once()->with('integration.test_inconclusive', \Mockery::on(fn ($args) => array_keys($args) === ['attempt_id']));
    }

    public function test_smtp_requires_one_recipient_per_attempt_without_saving_it(): void
    {
        $this->manage->save(Channel::Smtp, 0, self::SMTP);
        $args = ['channel' => 'smtp', 'version' => 1];
        $page = Livewire::test(IntegrationSettings::class)->mountAction('test', arguments: $args)
            ->assertSet('mountedActions.0.data.recipient', null)
            ->callMountedAction()->assertHasActionErrors(['recipient' => 'required'])
            ->setActionData(['recipient' => 'invalid'])->callMountedAction()->assertHasActionErrors(['recipient' => 'email'])
            ->assertSet('mountedActions.0.data.recipient', 'invalid');
        $this->assertSame([], $this->process->calls);
        $this->assertStringNotContainsString('test_started', $this->events());

        $page->setActionData(['recipient' => self::RECIPIENT])->callMountedAction()
            ->assertHasNoActionErrors()->assertSee('Teste concluído')->assertActionNotMounted('test');
        $this->assertCount(2, $this->process->calls);
        $smtp = $this->process->calls[1][1];
        $this->assertSame(self::RECIPIENT, $smtp['recipient']);
        $this->assertStringContainsString('To: '.self::RECIPIENT, $smtp['message']);
        $this->assertStringNotContainsString(self::RECIPIENT, $this->events().json_encode(TenantIntegration::sole()->settings()).$page->html());
        $page->mountAction('test', arguments: $args)->assertSet('mountedActions.0.data.recipient', null)
            ->setActionData(['recipient' => 'outro@example.net'])->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame('outro@example.net', $this->process->calls[3][1]['recipient']);
    }

    public function test_invalid_recipients_and_unprotected_form_are_blocked_before_any_delivery(): void
    {
        $this->manage->save(Channel::Smtp, 0, self::SMTP);
        foreach ([null, '', 'invalid', 'a@example.org,b@example.org', "a@example.org\r\nBcc: b@example.org", str_repeat('x', 255).'@example.org'] as $recipient) {
            $this->invalid(fn () => $this->manage->test(Channel::Smtp, 1, $recipient), 'recipient');
        }
        $this->invalid(fn () => $this->manage->test(Channel::Chait, 1, self::RECIPIENT), 'recipient');
        $this->assertStringNotContainsString('test_started', $this->events());
        $this->assertNull(TenantIntegration::sole()->last_test_at);
        app('url')->forceScheme('http');
        Livewire::test(IntegrationSettings::class)->mountAction('configure', arguments: ['channel' => 'smtp', 'version' => 1])
            ->assertActionNotMounted('configure')->assertDontSee('data-credential');
        $this->assertSame([], $this->process->calls);
    }
}
