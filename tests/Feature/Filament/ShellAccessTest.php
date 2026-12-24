<?php

namespace Tests\Feature\Filament;

use App\Enums\PermissionKey;
use App\Filament\Pages\Preview\ComponentList;
use App\Filament\Pages\Preview\FormExample;
use App\Filament\Resources\AssetResource\Pages\ListAssets;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\TenantUserRole;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\PermissionSeeder;
use DOMDocument;
use DOMXPath;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Vite;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ShellAccessTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    #[TestWith(['app'])]
    #[TestWith(['admin'])]
    public function test_panel_offers_the_native_theme_switcher_with_light_as_default(string $panel): void
    {
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        if ($panel === 'app') {
            $member = $this->membership('tema', User::factory()->create(['name' => 'Operadora de teste']));
            $member->tenant->update(['trade_name' => 'Laboratório de Metrologia e Engenharia de Demonstração Ltda.']);
            $this->membership('segunda', $member->user);
            $this->grant($member, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::CustomersManage, PermissionKey::AssetsManage);
            $page = $this->actingAs($member->user)->get('/app/'.$member->tenant->slug);
        } else {
            $page = $this->actingAs(User::factory()->platformAdmin()->create(['name' => 'Administrador de teste']), 'platform')
                ->get('/admin/empresas');
        }

        $page->assertOk()->assertSee('--default-theme-mode: light', false)
            ->assertSeeInOrder(['Mudar para tema claro', 'Mudar para tema escuro', 'Mudar para tema do sistema']);

        $input = new InputStream;
        $input->write(json_encode($page->getContent(), JSON_THROW_ON_ERROR)."\n");
        $browser = new Process(
            ['node', base_path('tests/Browser/theme.cjs'), $panel],
            base_path(),
            config('documents.chrome_path') ? ['PUPPETEER_EXECUTABLE_PATH' => config('documents.chrome_path')] : null,
            $input,
        );
        $buffer = '';
        $browser->run(function ($type, $chunk) use (&$buffer, $input) {
            if ($type !== Process::OUT) {
                return;
            }
            $buffer .= $chunk;
            while (($end = strpos($buffer, "\n")) !== false) {
                $payload = json_decode(substr($buffer, 0, $end), true, flags: JSON_THROW_ON_ERROR);
                $buffer = substr($buffer, $end + 1);
                Livewire::flushState();
                $response = $this->postJson(app('livewire')->getUpdateUri(), $payload, ['X-Livewire' => 'true'])->assertOk();
                $input->write($response->getContent()."\n");
            }
        });
        $this->assertTrue($browser->isSuccessful(), $browser->getErrorOutput());
    }

    public function test_shell_navigation_and_direct_page_access_follow_the_selected_memberships_permissions(): void
    {
        $first = $this->membership('atlas');
        $second = $this->membership('norte', $first->user);
        $this->grant($first, PermissionKey::CompanyManage, PermissionKey::UsersManage);
        $this->grant($second, PermissionKey::CompanyManage);

        $this->actingAs($first->user)->get('/app/'.$first->tenant->slug)
            ->assertOk()->assertSee('Configurações')->assertDontSee('Homologação visual')
            ->assertDontSee('Listagem de exemplo')->assertDontSee('Formulário completo')
            ->assertDontSee('Estados da interface')->assertDontSee('/preview/');

        $this->get('/app/'.$first->tenant->slug.'/preview/listagem')
            ->assertOk()->assertSee('Listagem de exemplo')->assertDontSee('Formulário completo')
            ->assertSee($first->tenant->legal_name)->assertSee($second->tenant->legal_name)
            ->assertDontSee('Ordens de serviço');

        $this->get('/app/'.$second->tenant->slug.'/preview/listagem')
            ->assertOk()->assertDontSee('Formulário completo')->assertSee('Listagem de exemplo');

        $this->get('/app/'.$second->tenant->slug.'/preview/formulario')->assertForbidden();
        $this->get('/app/'.$first->tenant->slug.'/preview/formulario')->assertOk();
    }

    public function test_registry_navigation_only_exposes_implemented_authorized_modules(): void
    {
        $member = $this->membership('registro-amplo');
        $this->grant($member, PermissionKey::CustomersManage, PermissionKey::AssetsManage, PermissionKey::AssetTypesManage, PermissionKey::CompanyManage);
        $url = '/app/'.$member->tenant->slug;
        $this->actingAs($member->user)->get($url)->assertOk()
            ->assertSeeInOrder(['Cadastros', 'Clientes', 'Equipamentos e Instrumentos', 'Configurações', 'Empresa', 'Padrões da proposta', 'Comunicações'])
            ->assertDontSee('Recebimento de equipamentos')->assertDontSee('Ordens de serviço')
            ->assertDontSee('Propostas')->assertDontSee('Certificados');

        $limited = $this->membership('registro-limitado', $member->user);
        $this->grant($limited, PermissionKey::CompanyManage);
        $this->get('/app/'.$limited->tenant->slug)->assertOk()
            ->assertDontSee('Cadastros')->assertDontSee('Equipamentos e Instrumentos')->assertSee('Configurações');
    }

    public function test_communications_has_one_menu_entry_and_opens_the_first_permitted_tab(): void
    {
        $both = $this->membership('completo');
        $editor = $this->membership('modelos', $both->user);
        $neither = $this->membership('sem-acesso', $both->user);
        $this->grant($both, PermissionKey::CompanyManage, PermissionKey::MessageTemplatesManage);
        $this->grant($editor, PermissionKey::MessageTemplatesManage);
        $this->actingAs($both->user);
        $this->get('/app/'.$both->tenant->slug)->assertOk()->assertSee('Comunicações')
            ->assertSee('/settings/integrations')->assertDontSee('/settings/message-templates');
        $url = '/app/'.$editor->tenant->slug;
        $this->get($url)->assertOk()->assertSee('Comunicações')
            ->assertSee('/settings/message-templates')->assertDontSee('/settings/integrations');
        $this->get($url.'/settings/message-templates')->assertOk()->assertSee('Envio de proposta')
            ->assertDontSee('Canais da empresa')->assertDontSee('Fila de envios');
        $this->get($url.'/settings/integrations')->assertForbidden();
        $url = '/app/'.$neither->tenant->slug;
        $this->get($url)->assertOk()->assertDontSee('Comunicações');
        $this->get($url.'/settings/integrations')->assertForbidden();
        $this->get($url.'/settings/message-templates')->assertForbidden();
    }

    public function test_operational_shell_denies_foreign_tenants_and_preview_is_not_available_on_real_tenants(): void
    {
        $first = $this->membership('atlas');
        $other = $this->membership('foreign');
        $this->grant($first, PermissionKey::CompanyManage);

        $this->actingAs($first->user);
        $response = $this->get('/app/'.$other->tenant->slug.'/preview/listagem');
        $this->assertContains($response->status(), [403, 404]);
        $this->get('/app/'.$first->tenant->slug.'/preview/listagem?tenant_id='.$other->tenant_id)
            ->assertOk()->assertDontSee($other->tenant->legal_name);

        $realTenant = TenantMembership::factory()->for($first->user)->create();
        $this->grant($realTenant, PermissionKey::CompanyManage, PermissionKey::UsersManage);
        $this->get('/app/'.$realTenant->tenant->slug)->assertOk()->assertDontSee('Listagem de exemplo');
        $this->get('/app/'.$realTenant->tenant->slug.'/preview/listagem')->assertForbidden();
    }

    public function test_disabled_membership_and_platform_administrator_without_membership_cannot_open_shell(): void
    {
        $first = $this->membership('atlas');
        $this->grant($first, PermissionKey::CompanyManage);
        $url = '/app/'.$first->tenant->slug.'/preview/listagem';
        $this->actingAs($first->user)->get($url)->assertOk();

        $first->update(['disabled_at' => now()]);
        $response = $this->get($url);
        $this->assertContains($response->status(), [403, 404]);

        $this->actingAs(User::factory()->platformAdmin()->create());
        $this->assertContains($this->get($url)->status(), [403, 404]);
    }

    public function test_livewire_update_checks_retracted_permission_even_when_page_was_already_open(): void
    {
        $membership = $this->membership('atlas');
        $role = $this->grant($membership, PermissionKey::CompanyManage);
        $html = $this->actingAs($membership->user)
            ->get('/app/'.$membership->tenant->slug.'/preview/estados')->assertOk()->getContent();

        $document = new DOMDocument;
        @$document->loadHTML($html);
        $snapshots = (new DOMXPath($document))->query('//*[@*[name()="wire:snapshot"]]');
        $snapshot = null;
        foreach ($snapshots as $node) {
            $candidate = $node->getAttribute('wire:snapshot');
            $decoded = json_decode($candidate, true);
            if (str_contains(strtolower(str_replace('-', '', $decoded['memo']['name'] ?? '')), 'interfacestates')) {
                $snapshot = $candidate;
                break;
            }
        }
        $this->assertNotEmpty($snapshot);
        $payload = ['components' => [[
            'snapshot' => $snapshot,
            'updates' => [],
            'calls' => [['path' => '', 'method' => 'retry', 'params' => []]],
        ]]];

        $this->withHeader('X-Livewire', 'true')->postJson(app('livewire')->getUpdateUri(), $payload)->assertOk();

        $context = app(TenantContext::class);
        $context->activate($membership->user, $membership->tenant);
        RolePermission::query()->where('role_id', $role->id)->delete();
        $context->clear();
        $this->postJson(app('livewire')->getUpdateUri(), $payload)->assertForbidden();
    }

    public function test_open_operational_list_rechecks_revoked_permission_on_livewire_update(): void
    {
        $member = $this->membership('lista-autorizada');
        $role = $this->grant($member, PermissionKey::AssetsManage);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
        $context = app(TenantContext::class);
        $context->activate($member->user, $member->tenant);
        $page = Livewire::test(ListAssets::class)->assertOk();
        RolePermission::query()->where('role_id', $role->id)->delete();
        $page->set('tableSearch', 'teste')->assertForbidden();
    }

    public function test_demo_form_actions_validate_and_store_only_temporary_records(): void
    {
        $membership = $this->membership('atlas');
        $this->grant($membership, PermissionKey::CompanyManage, PermissionKey::UsersManage);
        $this->actingAs($membership->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($membership->tenant);
        app(TenantContext::class)->activate($membership->user, $membership->tenant);

        $component = Livewire::test(ComponentList::class)
            ->callAction('newSample', data: [
                'title' => 'Amostra de teste', 'category' => 'Interface',
                'person' => 'Pessoa fictícia', 'status' => 'draft',
            ])
            ->assertHasNoActionErrors();

        $samples = $component->get('samples');
        $sample = collect($samples)->firstWhere('title', 'Amostra de teste');
        $this->assertNotNull($sample);
        $this->assertSame('draft', $sample['status']);
        $this->assertCount(31, $samples);

        $component->call('loadTable')
            ->callTableAction('editSample', $sample['__key'], data: [
                'title' => 'Amostra editada', 'category' => 'Navegação',
                'person' => 'Pessoa fictícia', 'status' => 'complete',
            ])->assertHasNoActionErrors();
        $this->assertSame('complete', $component->get('samples')[$sample['__key']]['status']);
        $component->callTableAction('removeSample', $sample['__key'])->assertHasNoActionErrors();
        $this->assertCount(30, $component->get('samples'));

        Livewire::test(FormExample::class)
            ->call('save')->assertHasFormErrors(['summary' => 'required'])
            ->fillForm(['summary' => 'Descrição fictícia'])
            ->call('save')->assertHasNoFormErrors();
    }

    private function membership(string $slug, ?User $user = null): TenantMembership
    {
        $tenant = Tenant::factory()->create(['slug' => 'ui-preview-'.$slug, 'legal_name' => ucfirst($slug).' Fictícia']);

        return TenantMembership::factory()->for($tenant)->for($user ?? User::factory()->create())->create();
    }

    private function grant(TenantMembership $membership, PermissionKey ...$keys): Role
    {
        $context = app(TenantContext::class);
        $context->clear();
        $context->activate($membership->user, $membership->tenant);

        try {
            $role = Role::factory()->create();
            foreach ($keys as $key) {
                RolePermission::query()->create([
                    'role_id' => $role->id,
                    'permission_id' => Permission::query()->where('key', $key->value)->firstOrFail()->id,
                ]);
            }
            TenantUserRole::query()->create(['tenant_user_id' => $membership->id, 'role_id' => $role->id]);

            return $role;
        } finally {
            $context->clear();
        }
    }
}
