<?php

namespace Tests\Feature\Customers;

use App\Actions\Customers\ManageCustomers;
use App\Actions\Platform\DefineTenantOwner;
use App\Enums\PermissionKey;
use App\Filament\Resources\CustomerResource;
use App\Filament\Resources\CustomerResource\Pages\EditCustomer;
use App\Filament\Resources\CustomerResource\Pages\ListCustomers;
use App\Filament\Resources\CustomerResource\Pages\ViewCustomer;
use App\Filament\Resources\CustomerResource\RelationManagers\AssetsRelationManager;
use App\Models\Customer;
use App\Models\TenantIntegration;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Feature\Authorization\AuthorizationTestCase;

class CustomerNavigationTest extends AuthorizationTestCase
{
    private TenantMembership $member;

    private Customer $customer;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $this->member = TenantMembership::factory()->create();
        $this->member->tenant->update(['slug' => 'empresa-'.Str::lower(Str::random(12))]);
        $this->signIn($this->member);
        $this->roleFor($this->member, PermissionKey::CustomersManage);
        $this->customer = app(ManageCustomers::class)->save($this->member->user, null, [
            'legal_name' => 'Oficina Horizonte de Serviços Industriais e Manutenção Naval',
            'person_type' => 'company',
            'tax_id' => '12345678000195',
            'phones' => [['country' => 'BR', 'number' => '11912345678'], ['country' => 'US', 'number' => '2025550123']],
            'new_contacts' => [['name' => 'Ana Fictícia']],
        ]);
        $this->url = '/app/'.$this->member->tenant->slug.'/customers/'.$this->customer->id;
    }

    private function signIn(TenantMembership $member): void
    {
        Livewire::flushState();
        $this->activate($member);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);
    }

    public function test_only_authorized_sections_load_including_legacy_links(): void
    {
        DB::enableQueryLog();
        $this->get($this->url.'?relation=2')->assertOk()->assertSee('Endereço principal')
            ->assertSee('Voltar aos clientes')->assertDontSee('aba=equipamentos')->assertDontSee('Abrir portal do cliente');
        $this->assertDoesNotMatchRegularExpression('/from `(customer_contacts|assets)`/i', implode(' ', array_column(DB::getQueryLog(), 'query')));
        DB::disableQueryLog();

        $this->signIn($this->member);
        $this->get($this->url.'?aba=portal')->assertOk()->assertSee('Ir para contatos')->assertSee('Abrir portal do cliente')
            ->assertDontSee('Endereço principal')->assertDontSee('Adicionar contato');
        $this->signIn($this->member);
        $this->get($this->url.'?relation=1')->assertOk()->assertSee('Adicionar unidade ou instalação')->assertDontSee('Adicionar contato');

        DB::table('portal_transition_reports')->insert(['tenant_id' => $this->member->tenant_id, 'blocked' => true, 'summary' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $this->signIn($this->member);
        $this->get($this->url.'?aba=portal')->assertOk()->assertSee('Endereço principal')->assertDontSee('aba=portal');
        $this->signIn($this->member);
        $this->get($this->url.'?relation=0')->assertOk()->assertSee('Ana Fictícia')->assertDontSee('Enviar acesso ao portal')->assertDontSee('Bloquear acesso');
    }

    public function test_assets_require_both_permissions_even_after_mount(): void
    {
        $role = $this->roleFor($this->member, PermissionKey::AssetsManage);
        $page = Livewire::test(AssetsRelationManager::class, ['ownerRecord' => $this->customer, 'pageClass' => ViewCustomer::class])
            ->assertDontSee('Novo equipamento');
        $role->update(['active' => false]);
        $page->call('$refresh')->assertForbidden();

        $other = TenantMembership::factory()->for($this->member->tenant)->create();
        $this->signIn($other);
        $this->roleFor($other, PermissionKey::AssetsManage);
        $this->get($this->url.'?aba=equipamentos')->assertForbidden();
    }

    public function test_owner_can_consult_assets_but_cannot_create_for_inactive_customer(): void
    {
        app(TenantContext::class)->clear();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $this->member->tenant, $this->member->id, 'Empresa legada', 'password');
        $this->signIn($this->member->refresh());
        app(ManageCustomers::class)->changeStatus($this->member->user, $this->customer, false);
        $this->get($this->url.'?relation=2')->assertOk()->assertSee('Equipamentos do cliente')
            ->assertSee('Inativo')->assertDontSee('Novo equipamento');
    }

    public function test_status_change_reopens_the_current_section(): void
    {
        Livewire::withQueryParams(['aba' => 'contatos'])->test(ViewCustomer::class, ['record' => $this->customer->id])
            ->assertSet('section', 'contatos')->callAction('changeStatus')
            ->assertRedirect(CustomerResource::getUrl('view', ['record' => $this->customer, 'aba' => 'contatos']));
        $this->assertFalse($this->customer->fresh()->active);
    }

    public function test_editor_keeps_the_customer_menu_and_links_to_authorized_lists(): void
    {
        $manage = app(ManageCustomers::class);
        foreach (['Bruna', 'Carla', 'Dora'] as $name) {
            $manage->saveContact($this->member->user, $this->customer, null, ['name' => $name]);
        }
        $manage->saveLocation($this->member->user, $this->customer, null, ['name' => 'Unidade Norte', 'type' => 'site']);
        $manage->save($this->member->user, null, [
            'legal_name' => 'Outro cliente', 'person_type' => 'company',
            'new_contacts' => [['name' => 'Contato de outro cliente']],
            'new_locations' => [['name' => 'Unidade de outro cliente', 'type' => 'site']],
        ]);
        $this->get($this->url.'/edit?aba=dados')->assertOk()
            ->assertSee('customer-areas')->assertSee('Voltar aos clientes')
            ->assertSeeInOrder(['Ana Fictícia', 'Bruna', 'Carla', 'Dora'])->assertSee('Gerenciar contatos')
            ->assertSee('Unidade Norte')->assertSee('Gerenciar unidades')
            ->assertDontSee('Contato de outro cliente')->assertDontSee('Unidade de outro cliente')
            ->assertSee($this->url.'?aba=dados')->assertSee($this->url.'?aba=contatos')
            ->assertSee($this->url.'?aba=unidades')->assertDontSee('aba=equipamentos')
            ->assertDontSee('Adicionar contato')->assertDontSee('Adicionar unidade ou instalação');

        $this->signIn($this->member);
        $this->get($this->url.'?aba=contatos')->assertOk()
            ->assertSee('Ana Fictícia')->assertSee('Adicionar contato');
    }

    public function test_editor_does_not_create_contacts_or_locations_from_injected_form_state(): void
    {
        Livewire::test(EditCustomer::class, ['record' => $this->customer->id])
            ->assertFormFieldDoesNotExist('new_contacts')
            ->assertFormFieldDoesNotExist('new_locations')
            ->set('data.new_contacts', [['name' => 'Contato indevido']])
            ->set('data.new_locations', [['name' => 'Unidade indevida', 'type' => 'site']])
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame('Ana Fictícia', $this->customer->contacts()->sole()->name);
        $this->assertFalse($this->customer->locations()->where('name', 'Unidade indevida')->exists());
    }

    public function test_editor_rechecks_legacy_return_destination_after_access_changes(): void
    {
        $role = $this->roleFor($this->member, PermissionKey::AssetsManage);
        $page = Livewire::withQueryParams(['relation' => '2'])->test(EditCustomer::class, ['record' => $this->customer->id])
            ->assertSet('origin', 'equipamentos');
        $role->update(['active' => false]);
        $page->call('save')->assertHasNoFormErrors()
            ->assertRedirect(CustomerResource::getUrl('view', ['record' => $this->customer, 'aba' => 'dados']));
    }

    public function test_filtered_list_and_contextual_navigation_in_chromium(): void
    {
        $this->roleFor($this->member, PermissionKey::AssetsManage);
        Livewire::test(ListCustomers::class)->searchTable('Horizonte')->filterTable('active', '1');
        $return = CustomerResource::listUrl();
        $this->assertStringContainsString('search=Horizonte', $return);
        $this->assertStringContainsString('filters[active][value]=1', urldecode($return));

        $this->withCookie(config('session.cookie'), session()->getId());
        session()->save();
        $pages = [];
        foreach (['dados', 'contatos', 'unidades', 'equipamentos', 'portal'] as $section) {
            $this->signIn($this->member);
            $pages[$section] = $this->get('https://localhost'.$this->url.'?aba='.$section)
                ->assertOk()->assertSee('search=Horizonte')->getContent();
        }
        $this->runBrowser('customer-navigation', $pages);
    }

    public function test_edit_returns_to_contacts_after_save_and_slow_discard(): void
    {
        Livewire::withQueryParams(['aba' => 'contatos'])->test(EditCustomer::class, ['record' => $this->customer->id])
            ->assertSet('origin', 'contatos')->call('save')->assertHasNoFormErrors()
            ->assertRedirect(CustomerResource::getUrl('view', ['record' => $this->customer, 'aba' => 'contatos']));
        $this->signIn($this->member);
        $html = $this->get($this->url.'/edit?aba=contatos')->assertOk()->getContent();
        $this->runBrowser('discard-changes', ['customerEdit' => $html]);
    }

    public function test_customer_list_editor_has_responsive_contact_and_location_buttons(): void
    {
        $this->checkMenuActions('/app/'.$this->member->tenant->slug.'/customers', ['Editar']);
    }

    public function test_portal_actions_open_from_the_contact_menu_on_desktop_and_phone(): void
    {
        config(['services.chait.allowed_hosts' => ['hooks.example.com']]);
        $integration = new TenantIntegration;
        $testedAt = now();
        $integration->forceFill([
            'channel' => 'chait', 'enabled' => true, 'verified_at' => $testedAt, 'last_test_at' => $testedAt, 'last_test_result' => 'success',
            'configuration' => ['webhook_url' => 'https://hooks.example.com/webhooks/'.str_repeat('b', 64)],
        ])->save();
        $contact = $this->customer->contacts()->sole();
        app(ManageCustomers::class)->saveContact($this->member->user, $this->customer, $contact, [
            'name' => $contact->name, 'email' => 'ana@example.test', 'phones' => [['country' => 'BR', 'number' => '11912345678']],
        ]);
        $this->checkMenuActions($this->url.'?aba=contatos', ['Enviar acesso ao portal', 'Bloquear acesso']);
        $this->activate($this->member);
        $this->assertFalse($this->customer->portalInvites()->exists());
        $this->assertNull($contact->fresh()->portal_revoked_at);
    }

    private function checkMenuActions(string $url, array $actions): void
    {
        $input = new InputStream;
        $html = $this->get('https://localhost'.$url)->assertOk()->getContent();
        $input->write(json_encode(compact('html', 'actions'), JSON_THROW_ON_ERROR)."\n");
        $browser = new Process(['node', base_path('tests/Browser/contact-access.cjs')], base_path(),
            config('documents.chrome_path') ? ['PUPPETEER_EXECUTABLE_PATH' => config('documents.chrome_path')] : null, $input);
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
                $response = $this->postJson('https://localhost'.app('livewire')->getUpdateUri(), $payload, ['X-Livewire' => 'true'])->assertOk();
                $input->write($response->getContent()."\n");
            }
        });
        $this->assertTrue($browser->isSuccessful(), $browser->getErrorOutput());
    }

    private function runBrowser(string $script, array $pages): void
    {
        $process = new Process(['node', base_path('tests/Browser/'.$script.'.cjs')], base_path(),
            config('documents.chrome_path') ? ['PUPPETEER_EXECUTABLE_PATH' => config('documents.chrome_path')] : null,
            input: json_encode($pages, JSON_THROW_ON_ERROR), timeout: 60);
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
    }
}
