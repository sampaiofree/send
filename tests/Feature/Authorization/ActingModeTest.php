<?php

namespace Tests\Feature\Authorization;

use App\Actions\Authorization\DeleteRole;
use App\Actions\Authorization\ManageEmployeeAccess;
use App\Actions\Authorization\SwitchActingMode;
use App\Actions\Certificates\ArchiveQr;
use App\Actions\Platform\DefineTenantOwner;
use App\Enums\PermissionKey as Key;
use App\Enums\TechnicalClassification;
use App\Filament\Pages\Overview;
use App\Jobs\PublishCertificate;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\Service;
use App\Models\TechnicalAuthorization;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Authorization\PermissionResolver;
use App\Services\Tenancy\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Symfony\Component\Process\Process;

class ActingModeTest extends AuthorizationTestCase
{
    private TenantMembership $member;

    private TenantContext $context;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->member = TenantMembership::factory()->withServiceApproval()->create();
        $this->base = '/app/'.$this->member->tenant->slug;
        $this->context = app(TenantContext::class);
        app(DefineTenantOwner::class)->resolve(User::factory()->platformAdmin()->create(), $this->member->tenant, $this->member->id, 'Empresa legada', 'password');
        $this->member->refresh();
        $this->activate($this->member);
        $this->actingAs($this->member->user);
    }

    private function change(?Role $role): void
    {
        app(SwitchActingMode::class)->execute($this->member->user, $role?->id, $this->context->modeStamp());
    }

    public function test_owner_cannot_use_a_pending_archive_qr_after_switching_to_a_role_without_import_access(): void
    {
        $qr = app(ArchiveQr::class);
        $reservation = $qr->reserve($this->member->user);
        $this->assertSame($this->member->id, $reservation->membership_id);
        $this->change($this->roleWith([Key::CertificatesDraft]));
        $this->assertDenied(fn () => $qr->reserve($this->member->user));
        $this->get(route('certificates.archive-qr', [
            'tenant' => $this->member->tenant->slug, 'reservation' => $reservation->id,
        ]))->assertForbidden();
    }

    public function test_mode_replaces_even_attached_grants_keeps_real_actor_and_does_not_grant_technical_approval(): void
    {
        $user = $this->member->user;
        $this->roleFor($this->member, Key::ProposalsManage);
        $employee = TenantMembership::factory()->for($this->member->tenant)->create();
        $profile = $this->roleFor($employee, Key::UsersManage, Key::RolesManage, Key::RolesAssign, Key::CertificatesApprove, Key::TechnicalAuthorizationsManage);
        $service = Service::factory()->create();
        $resolver = app(PermissionResolver::class);
        $this->change($profile);
        $keys = $resolver->effectiveKeys($user);
        $this->assertFalse($user->can('proposals.manage'));
        $this->assertFalse($user->can('update', $profile));
        $this->assertFalse($user->can('assign', [$profile, $this->member]));
        $this->assertTrue($resolver->hasCurrentGrant($this->member, Key::ProposalsManage));
        app(ManageEmployeeAccess::class)->changeStatus($user, $employee, false);
        $this->assertNotNull($employee->fresh()->disabled_at);
        $event = ActivityLog::where('tenant_id', $this->member->tenant_id)->where('action', 'employee.status_changed')->sole();
        $this->assertSame($user->id, $event->actor_user_id);
        $this->assertSame($profile->id, $event->context['acting_role_id']);
        $this->assertSame('profile', $event->context['mode']);
        app(ManageEmployeeAccess::class)->changeStatus($user, $employee, true);
        foreach ([$profile, null] as $mode) {
            $this->change($mode);
            $this->assertFalse($user->can('certificates.approve', [$service, TechnicalClassification::Accredited]));
            $this->assertFalse($user->can('grant', [TechnicalAuthorization::class, $this->member, $service]));
        }
        $this->assertTrue($user->can('proposals.manage'));
        $this->assertSame(1, $this->member->roleAssignments()->count());
        $this->activate($employee);
        $this->assertEqualsCanonicalizing($keys, $resolver->effectiveKeys($employee->user));
        $this->assertDenied(fn () => app(SwitchActingMode::class)->execute($employee->user, null, $this->context->modeStamp()));
    }

    public function test_deleted_disabled_and_revoked_profile_deny_access_without_returning_to_full(): void
    {
        $profile = $this->roleWith([Key::AssetsManage]);
        $this->change($profile);
        $user = $this->member->user;
        $this->assertTrue($user->can('assets.manage'));
        $profile->update(['active' => false]);
        $this->assertFalse($user->can('assets.manage'));
        $this->assertFalse($this->context->hasFullAccess());
        $profile->update(['active' => true, 'name' => 'Novo nome']);
        $profile->permissionAssignments()->delete();
        $this->assertFalse($user->can('assets.manage'));
        $this->get($this->base)->assertOk()->assertSee('Atuando como Novo nome')->assertSee('Nenhuma atividade operacional');
        $this->activate($this->member);
        $delete = app(DeleteRole::class);
        $delete->execute($user, $profile, $delete->impact($user, $profile)['fingerprint']);
        Livewire::flushState();
        $this->get($this->base)->assertOk()->assertSee('Este perfil não está mais disponível.')->assertSee('Voltar ao acesso total');
        $this->get($this->base.'/settings/users')->assertRedirect($this->base);
    }

    public function test_http_mode_switch_is_scoped_and_stale_signed_livewire_forms_are_rejected_even_after_return(): void
    {
        $profile = $this->roleWith([Key::UsersManage]);
        $profile->update(['name' => 'Atendimento']);
        $other = TenantMembership::factory()->for($this->member->user)->create();
        $this->activate($other);
        $foreign = $this->roleFor($other, Key::CompanyManage);
        $html = $this->get($this->base.'/settings/users')->assertOk()->assertSee('Acesso total')->getContent();
        $this->withCredentials()->withCookie(session()->getName(), session()->getId());
        $document = new \DOMDocument;
        @$document->loadHTML($html);
        $snapshot = null;
        foreach ((new \DOMXPath($document))->query('//*[@*[name()="wire:snapshot"]]') as $node) {
            $value = $node->getAttribute('wire:snapshot');
            if (str_contains(strtolower(str_replace('-', '', json_decode($value, true)['memo']['name'])), 'teamsettings')) {
                $snapshot = $value;
                break;
            }
        }
        $this->assertNotNull($snapshot);
        $payload = ['components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => [['path' => '', 'method' => 'selectTab', 'params' => ['roles']]]]]];
        $stamp = json_decode($snapshot, true)['memo']['actingMode'];
        Livewire::flushState();
        $this->postJson(app('livewire')->getUpdateUri(), $payload, ['X-Livewire' => 'true'])->assertOk();
        $url = $this->base.'/acting-mode';
        $this->post($url, ['mode' => (string) $profile->id, 'stamp' => $stamp, 'return_to' => $this->base.'/settings/users'])->assertRedirect($this->base.'/settings/users');
        Livewire::flushState();
        $this->get($this->base.'/settings/users')->assertOk()->assertSee('Atuando como Atendimento')->assertDontSee('Novo perfil');
        $this->get($this->base.'/proposals')->assertForbidden();
        $this->get('/app/'.$other->tenant->slug)->assertOk()->assertDontSee('id="acting-mode"', false);
        $this->post('/app/'.$other->tenant->slug.'/acting-mode', ['mode' => 'full', 'stamp' => $stamp])->assertForbidden();
        $this->activate($this->member);
        $this->context->resumeMode();
        $stamp = $this->context->modeStamp();
        $this->post($url, ['mode' => (string) $foreign->id, 'stamp' => $stamp])->assertRedirect($this->base);
        Livewire::flushState();
        $this->postJson(app('livewire')->getUpdateUri(), $payload, ['X-Livewire' => 'true'])->assertStatus(409);
        $this->post($url, ['mode' => 'full', 'stamp' => $stamp])->assertRedirect($this->base);
        Livewire::flushState();
        $this->postJson(app('livewire')->getUpdateUri(), $payload, ['X-Livewire' => 'true'])->assertStatus(409);
        $this->activate($this->member);
        $this->context->resumeMode();
        $this->assertTrue($this->context->hasFullAccess());
        $this->change($profile);
        $key = $this->context->sessionKey();
        Auth::guard('web')->logout();
        $this->assertFalse(session()->has($key));
    }

    public function test_private_upload_and_download_follow_the_owners_current_mode(): void
    {
        Storage::fake('private');
        $role = $this->roleWith([Key::UsersManage]);
        $tenant = $this->member->tenant->slug;
        $url = route('private-files.upload', ['tenant' => $tenant, 'purpose' => 'company_logo']);
        $file = ['file' => UploadedFile::fake()->image('logo.png')];
        $this->withCredentials()->withCookie(session()->getName(), session()->getId());
        $full = ['X-Acting-Mode' => $this->context->modeStamp()];
        $id = $this->postJson($url, $file, $full)->assertCreated()->json('identifier');
        $download = route('private-files.download', ['tenant' => $tenant, 'identifier' => $id]);
        $this->get($download)->assertOk();
        $this->activate($this->member);
        $this->change($role);
        $restricted = ['X-Acting-Mode' => $this->context->modeStamp()];
        session()->save();
        $this->postJson($url, $file, $full)->assertStatus(409);
        $this->postJson($url, $file, $restricted)->assertForbidden();
        $this->get($download)->assertForbidden();
    }

    public function test_overview_demonstration_is_temporary_read_only_and_independent_of_setup(): void
    {
        $this->member->tenant->forceFill(['setup_required_since' => now()])->save();
        $this->activate($this->member);
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $page = Livewire::test(Overview::class)->assertActionVisible('toggleDemonstration')
            ->assertSee('Ver demonstração')->assertSee('Configuração inicial')->assertDontSee('5h e 32min');
        $real = $page->instance()->indicators();
        DB::enableQueryLog();
        try {
            $page->callAction('toggleDemonstration')->assertSet('demonstrating', true)
                ->assertSee('Sair da demonstração')->assertSee('Modo demonstração')->assertSee('Dados fictícios')
                ->assertDontSee('Configuração inicial')->assertDontSee('Nova solicitação')->assertDontSee('Sem histórico');
            $cards = $page->instance()->indicators();
            $this->assertSame([18, 12, 27, 34, 16, 348, 12], array_column($cards, 'count'));
            $metrics = collect($cards)->pluck('metrics')->filter();
            $this->assertSame(['2 dias', '4 dias', '12 dias', '8 dias', '6 dias'], $metrics->pluck('longest')->all());
            $this->assertSame(['5h e 32min', '1 dia e 3h', '3 dias e 6h', '2 dias e 4h', '1 dia e 8h'], $metrics->pluck('average')->all());
            foreach ($cards as $card) {
                $this->assertNull($card['url'] ?? null);
            }
            $page->callAction('toggleDemonstration')->assertSet('demonstrating', false)
                ->assertSee('Ver demonstração')->assertSee('Configuração inicial')->assertDontSee('5h e 32min');
            $this->assertSame($real, $page->instance()->indicators());
            $this->assertEmpty(collect(DB::getQueryLog())->pluck('query')->filter(fn ($sql) => preg_match('/^\s*(insert|replace|update|delete)\b/i', $sql))->all());
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_overview_demonstration_is_unavailable_to_a_restricted_owner_or_an_employee_of_another_company(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $this->change($this->roleWith([Key::CompanyManage, Key::ProposalsManage]));
        Livewire::test(Overview::class)->assertDontSee('Ver demonstração')->assertActionHidden('toggleDemonstration')
            ->call('toggleDemonstration')->assertForbidden();

        $other = TenantMembership::factory()->for($this->member->user)->create();
        $this->activate($other);
        $this->roleFor($other, Key::CompanyManage, Key::ProposalsManage);
        Filament::setTenant($other->tenant);
        Livewire::test(Overview::class)->assertDontSee('Ver demonstração')->assertActionHidden('toggleDemonstration')
            ->call('toggleDemonstration')->assertForbidden();
    }

    public function test_overview_demonstration_cannot_be_activated_by_setting_the_livewire_property(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('app'));
        Filament::setTenant($this->member->tenant);
        $page = Livewire::test(Overview::class)->assertSet('demonstrating', false);
        $this->expectException(CannotUpdateLockedPropertyException::class);
        $page->set('demonstrating', true);
    }

    public function test_registry_menu_follows_the_owners_selected_profile(): void
    {
        $profile = $this->roleWith([Key::AssetTypesManage]);
        $this->get($this->base)->assertOk()
            ->assertSeeInOrder(['Cadastros', 'Tipos de equipamentos', 'Catálogo de serviços', 'Configurações']);

        $this->activate($this->member);
        $this->change($profile);
        Livewire::flushState();
        $this->get($this->base)->assertOk()
            ->assertSeeInOrder(['Cadastros', 'Tipos de equipamentos'])
            ->assertDontSee('/settings/services')->assertDontSee('Configurações');
        $this->get($this->base.'/settings/services')->assertForbidden();
    }

    public function test_switch_keeps_authorized_destination_or_returns_to_overview_when_denied(): void
    {
        $profile = $this->roleWith([Key::UsersManage]);
        $url = $this->base.'/settings/audit';
        $this->get($url)->assertOk();
        $this->withCookie(session()->getName(), session()->getId());
        $this->activate($this->member);
        $this->post($this->base.'/acting-mode', [
            'mode' => (string) $profile->id, 'stamp' => $this->context->modeStamp(), 'return_to' => $url,
        ])->assertRedirect($url);
        Livewire::flushState();
        $this->get($url)->assertRedirect($this->base);
        $this->get($url)->assertForbidden();
    }

    public function test_selector_with_unsaved_changes_in_desktop_and_mobile_browser(): void
    {
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $profile = $this->roleWith([Key::CompanyManage]);
        $profile->update(['name' => 'Atendimento']);
        $url = $this->base.'/settings/company';
        $full = $this->get($url)->assertOk()->getContent();
        $this->activate($this->member);
        $this->change($profile);
        Livewire::flushState();
        $restricted = $this->get($url)->assertOk()->assertSee('Atuando como Atendimento')->getContent();
        $process = new Process(
            ['node', base_path('tests/Browser/acting-mode.cjs')], base_path(),
            config('documents.chrome_path') ? ['PUPPETEER_EXECUTABLE_PATH' => config('documents.chrome_path')] : null,
            json_encode(['full' => $full, 'restricted' => $restricted, 'role' => $profile->id], JSON_THROW_ON_ERROR), 45,
        );
        $process->run();
        $this->assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
    }

    public function test_publication_worker_rechecks_profile_without_the_session(): void
    {
        $role = $this->roleWith([Key::CertificatesPublish]);
        $this->change($role);
        $job = new PublishCertificate($this->member->tenant_id, $this->member->user_id, 1, 'test', $this->context->actingRoleId());
        $this->change(null);
        $role->update(['active' => false]);
        $job->middleware()[0]->handle($job, function () {
            $this->assertFalse($this->context->actor()->can('certificates.publish'));
            $this->assertFalse($this->context->hasFullAccess());
        });
        $this->assertFalse($this->context->isOwner());
    }
}
