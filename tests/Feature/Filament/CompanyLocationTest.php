<?php

namespace Tests\Feature\Filament;

use App\Actions\Company\UpdateCompanySettings;
use App\Enums\PermissionKey;
use App\Filament\Pages\CompanySettings;
use App\Models\TenantMembership;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Authorization\AuthorizationTestCase;

class CompanyLocationTest extends AuthorizationTestCase
{
    private function manager(?array $address = null): TenantMembership
    {
        $member = TenantMembership::factory()->create();
        $member->tenant->update(['address' => $address]);
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CompanyManage);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($member->tenant);

        return $member;
    }

    public function test_city_follows_the_selected_state_and_foreign_addresses_accept_free_text(): void
    {
        $member = $this->manager();
        $form = Livewire::test(CompanySettings::class)
            ->assertSet('data.address.country', 'Brasil')
            ->assertDontSee('Boa Esperança do Norte')
            ->set('data.address.state', 'SP')
            ->set('data.address.city', 'Campinas')
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('Campinas', $member->tenant->fresh()->address['city']);

        $form->set('data.address.state', 'MG')->assertSet('data.address.city', null)
            ->set('data.address.city', 'Belo Horizonte')
            ->set('data.address.country', 'Portugal')
            ->assertSet('data.address.city', null)->assertSet('data.address.state', null)
            ->set('data.address.city', 'Lisboa')->set('data.address.state', 'Lisboa')
            ->set('data.address.postal_code', '1000-123')
            ->call('save')->assertHasNoFormErrors();
        $address = $member->tenant->fresh()->address;
        $this->assertSame('Portugal', $address['country']);
        $this->assertSame('Lisboa', $address['state']);
        $this->assertSame('Lisboa', $address['city']);
        $this->assertSame('1000-123', $address['postal_code']);
        $form->set('data.address.country', 'Brasil')
            ->assertSet('data.address.city', null)->assertSet('data.address.state', null);
    }

    #[TestWith([['country' => 'BR', 'state' => 'sao paulo', 'city' => 'Sao Jose dos Campos']])]
    #[TestWith([['state' => 'SP', 'city' => 'Local antigo']])]
    #[TestWith([['state' => 'Região anterior', 'city' => 'Outra localidade']])]
    #[TestWith([['city' => 'Cidade sem UF']])]
    #[TestWith([['country' => 'País anterior', 'state' => 'Província', 'city' => 'Cidade antiga']])]
    public function test_editing_the_company_preserves_existing_address_values(array $address): void
    {
        $member = $this->manager($address);
        Livewire::test(CompanySettings::class)->set('data.trade_name', 'Outro nome')
            ->call('save')->assertHasNoFormErrors();
        $company = $member->tenant->fresh();
        $this->assertSame('Outro nome', $company->trade_name);
        $this->assertEquals($address, array_filter($company->address, filled(...)));
    }

    public function test_action_rejects_forged_locations_and_only_updates_the_active_company(): void
    {
        $member = $this->manager(['state' => 'SP', 'city' => 'Local antigo']);
        $other = TenantMembership::factory()->for($member->user)->create();
        $update = app(UpdateCompanySettings::class);
        $data = ['tenant_id' => $other->tenant_id, 'legal_name' => 'Alteração', 'timezone' => 'UTC'];
        foreach ([
            ['country', ['country' => 'País inventado']],
            ['state', ['state' => 'XX']],
            ['city', ['state' => 'RJ', 'city' => 'Campinas']],
            ['city', ['country' => 'Brasíl', 'state' => 'RJ', 'city' => 'Campinas']],
            ['city', ['state' => 'RJ', 'city' => 'Local antigo']],
            ['city', ['city' => 'Campinas']],
        ] as [$field, $address]) {
            try {
                $update->execute($member->user, $data + ['address' => $address]);
                $this->fail('Invalid location accepted');
            } catch (ValidationException $failure) {
                $this->assertArrayHasKey('address.'.$field, $failure->errors());
            }
        }
        $this->assertSame('Local antigo', $member->tenant->fresh()->address['city']);
        $update->execute($member->user, $data + ['address' => ['country' => 'BR', 'state' => 'mg', 'city' => 'agua boa']]);
        $this->assertEquals(['country' => 'Brasil', 'state' => 'MG', 'city' => 'Água Boa'], $member->tenant->fresh()->address);
        $this->assertNull($other->tenant->fresh()->address);
        $this->activate($other);
        $this->assertDenied(fn () => $update->execute($other->user, $data));
    }
}
