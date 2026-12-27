<?php

namespace Tests\Feature\Filament;

use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Custody\RecordAssetCustody;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Platform\DefineTenantOwner;
use App\Enums\AssetCustodyEventType;
use App\Enums\PermissionKey;
use App\Filament\Resources\AssetResource\Pages\ListAssets;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\TenantUserRole;
use App\Models\User;
use App\Services\Numbering\NumberingDefaults;
use App\Services\Tenancy\TenantContext;
use Database\Seeders\PermissionSeeder;
use DOMDocument;
use DOMXPath;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Fixtures\AssetFixture;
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
            $member->tenant->service_case_format = ['initial_counter' => 14756] + NumberingDefaults::SERVICE_CASE;
            $member->tenant->update(['trade_name' => 'Laboratório de Metrologia e Engenharia de Instrumentos Ltda.']);
            $this->membership('segunda', $member->user);
            $this->grant($member, PermissionKey::CustomerRequestsView, PermissionKey::CustomerRequestsManage, PermissionKey::CustomerRequestsCancel,
                PermissionKey::ProposalsManage, PermissionKey::ProposalsRecordDecision, PermissionKey::WorkOrdersManage, PermissionKey::CertificatesDraft,
                PermissionKey::CustomersManage, PermissionKey::AssetsManage, PermissionKey::AssetTypesManage, PermissionKey::ServicesManage,
                PermissionKey::CompanyManage, PermissionKey::NumberingManage, PermissionKey::UsersManage, PermissionKey::AuditView);
            $this->overviewRequests($member);
            $page = $this->actingAs($member->user)->get('/app/'.$member->tenant->slug);
        } else {
            $page = $this->actingAs(User::factory()->platformAdmin()->create(['name' => 'Administrador de teste']), 'platform')
                ->get('/admin/empresas');
        }

        $page->assertOk()->assertSee('--default-theme-mode: light', false)
            ->assertSeeInOrder(['Mudar para tema claro', 'Mudar para tema escuro', 'Mudar para tema do sistema']);

        $this->runBrowser($panel, $page->getContent());
    }

    public function test_overview_demonstration_toggles_in_the_browser_and_resets_on_reload(): void
    {
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $member = $this->membership('apresentacao', User::factory()->create(['name' => 'Marina Silva']));
        $member->tenant->service_case_format = ['initial_counter' => 14756] + NumberingDefaults::SERVICE_CASE;
        $member->tenant->update(['trade_name' => 'Laboratório de Metrologia e Engenharia de Instrumentos Ltda.']);
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $member->tenant, $member->id, 'Apresentação', 'password');
        $member->refresh();
        $this->overviewRequests($member);
        $this->withCredentials()->withCookie(session()->getName(), session()->getId());
        $page = $this->actingAs($member->user)->get('/app/'.$member->tenant->slug)
            ->assertOk()->assertSee('Ver demonstração')->assertSee('8 dias e 3h')->assertDontSee('5h e 32min');

        $this->runBrowser('demonstration', $page->getContent());
    }

    public function test_customer_retention_demonstration_shows_every_segment_and_resets_on_reload(): void
    {
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $member = $this->membership('retencao', User::factory()->create(['name' => 'Marina Silva']));
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $member->tenant, $member->id, 'Apresentação', 'password');
        $this->withCredentials()->withCookie(session()->getName(), session()->getId());
        $page = $this->actingAs($member->user)->get('/app/'.$member->tenant->slug.'/customers/retention')
            ->assertOk()->assertSee('Ver demonstração')->assertSee('Nenhum cliente cadastrado');

        $this->runBrowser('retention', $page->getContent());
    }

    public function test_equipment_movement_filter_search_and_mobile_layout_in_browser(): void
    {
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $this->travelTo(now('America/Sao_Paulo')->setDate(2026, 12, 27)->setTime(14, 0));
        $member = $this->membership('laboratorio', User::factory()->create(['name' => 'Marina Silva']));
        $member->tenant->service_case_format = ['initial_counter' => 14756] + NumberingDefaults::SERVICE_CASE;
        $member->tenant->save();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $member->tenant, $member->id, 'Apresentação', 'password');
        $member->refresh();
        $actor = $member->user;
        $context = app(TenantContext::class);
        $context->activate($actor, $member->tenant);
        $customer = app(ManageCustomers::class)->save($actor, null, [
            'person_type' => 'company', 'legal_name' => 'Indústria Horizonte de Equipamentos e Componentes Ltda.',
        ]);
        $type = app(SaveAssetType::class)->execute($actor, null, ['name' => 'Manômetro', 'active' => true, 'fields' => []]);
        $request = app(ManageCustomerRequests::class)->save($actor, ['customer_id' => $customer->id, 'items' => []]);
        $ids = [];
        foreach (['Pressão de linha', 'Manômetro digital de alta precisão', 'Pressão diferencial', 'Pressão de entrada'] as $index => $name) {
            $ids[] = AssetFixture::existing(['customer_id' => $customer->id, 'asset_type_id' => $type->id,
                'tag' => 'MAN-10'.$index, 'serial_number' => 'P54-B8'.$index, 'name' => $name])->id;
        }
        $record = fn ($type, $assets, $date) => app(RecordAssetCustody::class)->execute($actor, $request, (string) Str::uuid(), $type,
            ['asset_ids' => $assets, 'occurred_at' => $date]);
        $record(AssetCustodyEventType::Received, [$ids[0]], '2026-12-23 12:30:00');
        $record(AssetCustodyEventType::Received, [$ids[1], $ids[2]], '2026-12-27 08:00:00');
        $record(AssetCustodyEventType::Released, [$ids[0]], '2026-12-27 09:00:00');
        $record(AssetCustodyEventType::Returned, [$ids[2]], '2026-12-27 10:00:00');
        $context->clear();
        $this->withCredentials()->withCookie(session()->getName(), session()->getId());
        $page = $this->actingAs($actor)->get('/app/'.$member->tenant->slug.'/assets/movement')->assertOk();
        $this->runBrowser('movement', $page->getContent());
    }

    private function runBrowser(string $panel, string $html): void
    {
        $input = new InputStream;
        $input->write(json_encode($html, JSON_THROW_ON_ERROR)."\n");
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

    private function overviewRequests(TenantMembership $member): void
    {
        $context = app(TenantContext::class);
        $context->activate($member->user, $member->tenant);
        $customer = app(ManageCustomers::class)->save($member->user, null, [
            'person_type' => 'company', 'legal_name' => 'Cliente fictício', 'new_locations' => [],
        ]);
        $requests = app(ManageCustomerRequests::class);
        $save = fn () => $requests->save($member->user, ['customer_id' => $customer->id, 'items' => []]);
        $now = now()->startOfMinute();
        $this->travelTo($now->copy()->subDays(10));
        $closed = $save();
        $this->travelTo($now->copy()->subDays(8)->subHours(3));
        $save();
        $this->travelTo($now->copy()->subDays(7)->addHours(5));
        $requests->cancel($member->user, $closed, $closed->version, 'Retirada pelo cliente');
        $this->travelBack();
        $context->clear();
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

        $this->get('/app/'.$first->tenant->slug.'/settings/users')->assertOk();
        $this->get('/app/'.$second->tenant->slug.'/settings/users')->assertForbidden();
        $this->get('/app/'.$first->tenant->slug.'/preview/formulario')->assertNotFound();
        $this->get('/app/'.$first->tenant->slug.'/preview/listagem')->assertNotFound();
    }

    public function test_registry_navigation_only_exposes_implemented_authorized_modules(): void
    {
        $member = $this->membership('registro-amplo');
        $this->grant($member, PermissionKey::CustomersManage, PermissionKey::AssetsManage,
            PermissionKey::AssetTypesManage, PermissionKey::ServicesManage, PermissionKey::CompanyManage);
        $url = '/app/'.$member->tenant->slug;
        $this->actingAs($member->user)->get($url)->assertOk()
            ->assertSeeInOrder(['Cadastros', 'Clientes', 'Equipamentos e Instrumentos', 'Tipos de equipamentos',
                'Catálogo de serviços', 'Configurações', 'Empresa', 'Padrões da proposta', 'Comunicações'])
            ->assertDontSee('/settings/locations')->assertDontSee('/settings/services/categories')
            ->assertDontSee('Recebimento de equipamentos')->assertDontSee('Ordens de serviço')
            ->assertDontSee('Propostas')->assertDontSee('Certificados');

        $this->get($url.'/settings/locations')->assertNotFound();
        $this->get($url.'/settings/asset-types')->assertOk()->assertSee('Tipos de Equipamentos e Instrumentos');
        $this->get($url.'/settings/services')->assertOk()->assertSee('/settings/services/categories');

        $catalog = $this->membership('somente-servicos', $member->user);
        $this->grant($catalog, PermissionKey::ServicesManage);
        $this->get('/app/'.$catalog->tenant->slug)->assertOk()
            ->assertSeeInOrder(['Cadastros', 'Catálogo de serviços'])->assertDontSee('Configurações')
            ->assertDontSee('/settings/locations')->assertDontSee('/settings/asset-types');

        $limited = $this->membership('registro-limitado', $member->user);
        $this->grant($limited, PermissionKey::CompanyManage);
        $url = '/app/'.$limited->tenant->slug;
        $this->get($url)->assertOk()
            ->assertDontSee('Cadastros')->assertDontSee('Equipamentos e Instrumentos')->assertSee('Configurações');
        foreach (['asset-types', 'services', 'services/categories'] as $path) {
            $this->get($url.'/settings/'.$path)->assertForbidden();
        }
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
            ->assertSee('/settings/integrations')->assertDontSee('/settings/message-templates')
            ->assertSee('data-settings-notice="proposal"', false)->assertSee('data-settings-notice="communications"', false);
        $url = '/app/'.$editor->tenant->slug;
        $this->get($url)->assertOk()->assertSee('Comunicações')
            ->assertSee('/settings/message-templates')->assertDontSee('/settings/integrations')
            ->assertDontSee('data-settings-notice=', false);
        $this->get($url.'/settings/message-templates')->assertOk()->assertSee('Envio de proposta')
            ->assertDontSee('Canais da empresa')->assertDontSee('Fila de envios')
            ->assertDontSee('data-settings-callout=', false)->assertDontSee('data-settings-notice=', false);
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
        $response = $this->get('/app/'.$other->tenant->slug.'/settings/company');
        $this->assertContains($response->status(), [403, 404]);
        $this->get('/app/'.$first->tenant->slug.'/settings/company?tenant_id='.$other->tenant_id)
            ->assertOk()->assertDontSee($other->tenant->legal_name);

        $realTenant = TenantMembership::factory()->for($first->user)->create();
        $this->grant($realTenant, PermissionKey::CompanyManage, PermissionKey::UsersManage);
        $this->get('/app/'.$realTenant->tenant->slug)->assertOk()->assertDontSee('Listagem de exemplo');
        $this->get('/app/'.$realTenant->tenant->slug.'/preview/listagem')->assertNotFound();
    }

    public function test_disabled_membership_and_platform_administrator_without_membership_cannot_open_shell(): void
    {
        $first = $this->membership('atlas');
        $this->grant($first, PermissionKey::CompanyManage);
        $url = '/app/'.$first->tenant->slug.'/settings/company';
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
            ->get('/app/'.$membership->tenant->slug.'/settings/company')->assertOk()->getContent();

        $document = new DOMDocument;
        @$document->loadHTML($html);
        $snapshots = (new DOMXPath($document))->query('//*[@*[name()="wire:snapshot"]]');
        $snapshot = null;
        foreach ($snapshots as $node) {
            $candidate = $node->getAttribute('wire:snapshot');
            $decoded = json_decode($candidate, true);
            if (str_contains(strtolower(str_replace('-', '', $decoded['memo']['name'] ?? '')), 'companysettings')) {
                $snapshot = $candidate;
                break;
            }
        }
        $this->assertNotEmpty($snapshot);
        $payload = ['components' => [[
            'snapshot' => $snapshot,
            'updates' => [],
            'calls' => [['path' => '', 'method' => '$refresh', 'params' => []]],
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

    private function membership(string $slug, ?User $user = null): TenantMembership
    {
        $tenant = Tenant::factory()->create(['slug' => 'empresa-'.$slug, 'legal_name' => ucfirst($slug).' Fictícia']);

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
