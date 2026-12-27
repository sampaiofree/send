<?php

namespace Tests\Feature\Filament;

use App\Actions\Platform\DefineTenantOwner;
use App\Enums\PermissionKey;
use App\Models\Customer;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Vite;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Feature\Authorization\AuthorizationTestCase;

class PostalCodeTest extends AuthorizationTestCase
{
    private const DATA = ['postal_code' => '01001000'];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake([
            'https://viacep.com.br/ws/01001000/json/' => Http::response([
                'cep' => '01001-000', 'logradouro' => 'Praça da Sé', 'bairro' => 'Sé',
                'localidade' => 'São Paulo', 'uf' => 'SP', 'complemento' => 'lado ímpar',
            ]),
            'https://viacep.com.br/ws/29000000/json/' => Http::response([
                'cep' => '29000-000', 'localidade' => 'Vitória', 'uf' => 'ES',
            ]),
            'https://viacep.com.br/ws/00000000/json/' => Http::response(['erro' => 'true']),
            'https://viacep.com.br/ws/99999999/json/' => Http::response('Detalhes internos', 500),
        ]);
    }

    public function test_employee_needs_the_permission_for_the_form_on_the_selected_tenant_even_on_cache_hits(): void
    {
        $member = TenantMembership::factory()->create();
        $foreign = TenantMembership::factory()->create();
        $this->activate($member);
        $role = $this->roleFor($member, PermissionKey::CustomersManage);
        $base = '/app/'.$member->tenant->slug.'/postal-code/';
        $this->postJson($base.'customers', self::DATA)->assertUnauthorized();
        $this->actingAs($member->user);
        $this->postJson('/app/'.$foreign->tenant->slug.'/postal-code/customers',
            self::DATA + ['tenant_id' => $member->tenant_id])->assertForbidden();
        $this->postJson($base.'company', self::DATA)->assertForbidden();
        Http::assertNothingSent();

        $this->postJson($base.'customers', self::DATA + ['tenant_id' => $foreign->tenant_id])
            ->assertOk()->assertExactJson([
                'street' => 'Praça da Sé', 'district' => 'Sé', 'city' => 'São Paulo',
                'state' => 'SP', 'country' => 'Brasil',
            ]);
        $this->activate($member);
        $role->update(['active' => false]);
        $this->postJson($base.'customers', self::DATA)->assertForbidden();
        Http::assertSentCount(1);
    }

    public function test_owner_can_consult_both_forms_unless_restricted_by_selected_profile(): void
    {
        $owner = TenantMembership::factory()->create();
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(),
            $owner->tenant, $owner->id, 'Empresa legada', 'password');
        $this->activate($owner->refresh());
        $role = $this->roleWith([PermissionKey::CompanyManage]);
        $key = app(TenantContext::class)->sessionKey();
        $this->actingAs($owner->user);
        $base = '/app/'.$owner->tenant->slug.'/postal-code/';
        $this->postJson($base.'company', self::DATA)->assertOk();
        $this->postJson($base.'customers', self::DATA)->assertOk();

        $this->withSession([$key => ['role_id' => $role->id, 'revision' => 'restricted']]);
        $this->postJson($base.'customers', self::DATA)->assertForbidden();
        $this->postJson($base.'company', self::DATA)->assertOk();
        Http::assertSentCount(1);
    }

    public function test_invalid_missing_and_unavailable_results_are_distinct_and_do_not_write_the_address(): void
    {
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CompanyManage);
        $this->actingAs($member->user);
        $url = route('app.postal-code', [$member->tenant, 'company']);
        foreach ([null, [], '1234', 'abcdefgh', '01001000/'] as $code) {
            $this->postJson($url, ['postal_code' => $code])->assertUnprocessable();
        }
        Http::assertNothingSent();
        $this->postJson($url, ['postal_code' => '00000000'])->assertNotFound()->assertExactJson([]);
        $this->postJson($url, ['postal_code' => '99999999'])->assertStatus(503)->assertExactJson([]);
        $this->postJson($url, ['postal_code' => '01001-000'])->assertOk();
        $this->assertNull($member->tenant->fresh()->address);
    }

    #[TestWith([1440])]
    #[TestWith([390])]
    public function test_customer_and_location_in_the_same_drawer_are_saved_independently(int $width): void
    {
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CustomersManage);
        $this->actingAs($member->user);
        $base = '/app/'.$member->tenant->slug;
        $html = $this->get($base.'/customers')->assertOk()->getContent();
        $input = new InputStream;
        $input->write(json_encode($html, JSON_THROW_ON_ERROR)."\n");
        $browser = new Process(['node', base_path('tests/Browser/customer-postal-code.cjs'), (string) $width], base_path(),
            config('documents.chrome_path') ? ['PUPPETEER_EXECUTABLE_PATH' => config('documents.chrome_path')] : null, $input);
        $buffer = '';
        $browser->run(function ($type, $chunk) use (&$buffer, $input, $base, $member) {
            if ($type !== Process::OUT) {
                return;
            }
            $buffer .= $chunk;
            while (($end = strpos($buffer, "\n")) !== false) {
                [$path, $payload] = json_decode(substr($buffer, 0, $end), true, flags: JSON_THROW_ON_ERROR);
                $buffer = substr($buffer, $end + 1);
                Livewire::flushState();
                if (in_array($path, ['edit', 'view'], true)) {
                    $this->activate($member);
                    $customer = Customer::sole();
                    if ($path === 'edit') {
                        $this->assertSame('5511912345678', $customer->phones[0]['number']);
                    } else {
                        $this->assertSame($base.'/customers/'.$customer->id.'?aba=dados', $payload);
                    }
                    $html = $this->get($path === 'edit' ? $base.'/customers/'.$customer->id.'/edit?aba=dados' : $payload)
                        ->assertOk()->getContent();
                    $input->write(json_encode($html, JSON_THROW_ON_ERROR)."\n");

                    continue;
                }
                $response = $path === $base.'/postal-code/customers'
                    ? $this->postJson($path, $payload)
                    : $this->postJson(app('livewire')->getUpdateUri(), $payload, ['X-Livewire' => 'true'])->assertOk();
                $input->write(json_encode([$response->status(), $response->json()], JSON_THROW_ON_ERROR)."\n");
            }
        });
        $this->assertTrue($browser->isSuccessful(), $browser->getErrorOutput());
        $this->activate($member);
        $customer = Customer::sole();
        $this->assertSame('Oficina Horizonte', $customer->legal_name);
        $this->assertSame('12345678000195', $customer->tax_id);
        $this->assertSame('551133334444', $customer->phones[0]['number']);
        $this->assertSame('552133334444', $customer->contacts()->sole()->phones[0]['number']);
        $this->assertSame('Terminal portuário', $customer->locations()->where('name', 'Filial')->sole()->type_name);
        $this->assertEquals(['postal_code' => '01001000', 'city' => 'São Paulo', 'state' => 'SP', 'country' => 'Brasil',
            'street' => 'Rua corrigida', 'district' => 'Sé', 'number' => '5', 'complement' => 'Bloco A'], $customer->primaryLocation->address);
        $this->assertEquals(['postal_code' => '29000000', 'city' => 'Vitória', 'state' => 'ES', 'country' => 'Brasil',
            'street' => 'Rua local'], $customer->locations()->where('name', 'Filial')->sole()->address);
    }
}
