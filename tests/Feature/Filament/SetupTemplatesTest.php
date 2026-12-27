<?php

namespace Tests\Feature\Filament;

use App\Actions\Authorization\ImportRoleTemplates;
use App\Actions\Authorization\SaveRole;
use App\Actions\Numbering\ConfigureDocumentNumbering;
use App\Actions\Numbering\ImportNumberingDefaults;
use App\Actions\Platform\SaveTenant;
use App\Enums\DocumentType;
use App\Enums\PermissionKey;
use App\Filament\Pages\NumberingSettings;
use App\Filament\Pages\Overview;
use App\Filament\Pages\TeamSettings;
use App\Filament\Support\SettingsNotices;
use App\Models\DocumentSequence;
use App\Models\Role;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Company\CompanyStorageCheck;
use App\Services\Numbering\NumberingDefaults;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Authorization\AuthorizationTestCase;

class SetupTemplatesTest extends AuthorizationTestCase
{
    private function owner(): TenantMembership
    {
        config(['filesystems.private_disk' => 'private']);
        Storage::fake('private');
        $company = app(SaveTenant::class)->create(User::factory()->platformAdmin()->create(), [
            'slug' => 'modelos', 'legal_name' => 'Empresa de testes', 'timezone' => 'America/Sao_Paulo',
            'owner_name' => 'Nome Teste', 'owner_email' => 'owner@example.test',
        ])['tenant'];
        $member = $company->memberships()->sole();
        $this->activate($member);
        $this->actingAs($member->user);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($company);

        return $member;
    }

    public function test_manual_confirmation_and_import_preserve_custom_numbering_and_reserve_nothing(): void
    {
        $member = $this->owner();
        $this->get(Overview::getUrl())->assertOk()->assertSee('data-settings-notice="company"', false)
            ->assertSee('data-settings-notice="roles"', false)->assertSee('data-settings-notice="numbering"', false);
        $this->activate($member);
        $format = ['initial_counter' => 87, 'prefix' => 'AT-'] + NumberingDefaults::SERVICE_CASE;
        Livewire::test(NumberingSettings::class)->assertSee('Aguardando confirmação')->assertSee('Não configurada')
            ->assertDontSee('CERT-00001')->assertActionVisible('importNumbering')
            ->callAction('configureCases', data: $format)->assertHasNoActionErrors()->assertSee('AT-87');
        $this->assertNotNull($member->tenant->fresh()->numbering_confirmed_at);
        $this->assertDatabaseHas('activity_logs', ['tenant_id' => $member->tenant_id, 'action' => 'service_case.numbering_confirmed']);
        app(ConfigureDocumentNumbering::class)->execute($member->user, DocumentType::Certificate, [
            'default' => ['prefix' => 'ORIGINAL-', 'initial_counter' => 45] + NumberingDefaults::SERVICE_CASE,
        ]);
        Livewire::test(NumberingSettings::class)->callAction('importNumbering')->assertHasNoActionErrors()
            ->assertSee('ORIGINAL-45')->assertSee('LAU-00001')->assertActionHidden('importNumbering');
        $this->assertEquals($format, $member->tenant->fresh()->service_case_format);
        $this->assertSame(2, DocumentSequence::count());
        $this->assertDatabaseMissing('document_numbers', ['tenant_id' => $member->tenant_id]);
        $this->assertDatabaseMissing('service_case_counters', ['tenant_id' => $member->tenant_id]);
    }

    public function test_import_from_empty_settings_confirms_the_first_number_and_preserves_existing_roles(): void
    {
        $member = $this->owner();
        Livewire::test(NumberingSettings::class)->callAction('importNumbering')->assertHasNoActionErrors()
            ->assertDontSee('Aguardando confirmação')->assertSee('CERT-00001')->assertSee('LAU-00001');
        $this->assertNotNull($member->tenant->fresh()->numbering_confirmed_at);
        Livewire::test(TeamSettings::class)->assertActionDisabled(TestAction::make('createEmployee')->table());
        $role = app(SaveRole::class)->execute($member->user, null, 'Comercial', 'Personalizado', false, []);
        Livewire::test(TeamSettings::class)->call('selectTab', 'roles')
            ->callAction(TestAction::make('importRoles')->table())->assertHasNoActionErrors()
            ->assertSee('Laboratório')->assertSee('Atendimento')
            ->call('selectTab', 'members')->assertActionEnabled(TestAction::make('createEmployee')->table());
        $this->assertSame(3, Role::count());
        $this->assertFalse($role->fresh()->active);
        $this->assertFalse($role->permissionAssignments()->exists());
        $this->assertFalse($member->roleAssignments()->exists());
        $this->assertSame(0, app(ImportRoleTemplates::class)->execute($member->user));
    }

    public function test_restricted_manager_cannot_grant_missing_permissions_or_refresh_private_storage(): void
    {
        $this->owner();
        $member = TenantMembership::factory()->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::RolesManage);
        $this->actingAs($member->user);
        $this->assertDenied(fn () => app(ImportRoleTemplates::class)->execute($member->user));
        $this->assertDenied(fn () => app(ImportNumberingDefaults::class)->execute($member->user));
        $this->assertDenied(fn () => app(CompanyStorageCheck::class)->refresh());
        $this->assertSame(1, Role::count());
        $this->assertFalse(DocumentSequence::query()->exists());
        $this->assertSame([], app(SettingsNotices::class)->forNavigation());
    }

    public function test_remote_check_is_isolated_expires_and_cleans_up_the_temporary_object(): void
    {
        $first = $this->owner();
        config(['filesystems.private_disk' => 's3']);
        $disk = Storage::fake('s3');
        $storage = app(CompanyStorageCheck::class);
        $this->assertFalse($storage->ready());
        $this->artisan('company:check-storage')->assertSuccessful();
        $this->assertTrue($storage->ready());
        $this->activate(TenantMembership::factory()->create());
        $this->assertFalse($storage->ready());
        $this->activate($first);
        $this->travel(31)->minutes();
        $this->assertFalse($storage->ready());
        $this->assertTrue($storage->refresh());
        $this->assertSame([], $disk->allFiles());
    }
}
