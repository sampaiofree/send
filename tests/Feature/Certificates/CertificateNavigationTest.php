<?php

namespace Tests\Feature\Certificates;

use App\Enums\PermissionKey;
use App\Models\TenantMembership;
use Illuminate\Support\Str;
use Tests\Feature\Authorization\AuthorizationTestCase;

class CertificateNavigationTest extends AuthorizationTestCase
{
    private function openAs(PermissionKey $permission): string
    {
        $member = TenantMembership::factory()->create();
        $member->tenant->update(['slug' => 'empresa-'.Str::lower(Str::random(12))]);
        $this->activate($member);
        $this->roleFor($member, $permission);
        $this->actingAs($member->user);

        return '/app/'.$member->tenant->slug.'/certificates';
    }

    public function test_drafter_can_navigate_between_the_list_and_queue(): void
    {
        $url = $this->openAs(PermissionKey::CertificatesDraft);
        foreach ([$url, $url.'/queue'] as $page) {
            $this->get($page)->assertOk()->assertSeeInOrder(['Todos os certificados', 'A elaborar'])->assertSee($url.'/queue');
        }
    }

    public function test_importer_sees_only_the_list_and_cannot_open_the_queue(): void
    {
        $url = $this->openAs(PermissionKey::CertificatesImportExisting);
        $this->get($url)->assertOk()->assertSee('Todos os certificados')->assertDontSee($url.'/queue');
        $this->get($url.'/queue')->assertForbidden();
    }
}
