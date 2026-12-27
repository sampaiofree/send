<?php

namespace Tests\Feature\Filament;

use App\Enums\PermissionKey;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use Illuminate\Support\Facades\Vite;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Feature\Authorization\AuthorizationTestCase;

class AuditHistoryBrowserTest extends AuthorizationTestCase
{
    #[TestWith([1440])]
    #[TestWith([768])]
    #[TestWith([390])]
    public function test_audit_explains_events_and_opens_technical_details_by_keyboard(int $width): void
    {
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $tenant = Tenant::factory()->create(['legal_name' => 'Laboratório Exemplo']);
        $member = TenantMembership::factory()->for($tenant)->for(User::factory()->state(['name' => 'Marina Silva']))->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::AuditView);
        $this->actingAs($member->user);
        $audit = app(ActivityRecorder::class);
        $audit->current($member->user, 'company.settings_updated', 'tenant_settings', 8);
        $audit->current($member->user, 'role.revoked', 'tenant_user', 12);
        $audit->current($member->user, 'proposal.link_accessed', 'proposal_share_link', 50);
        $audit->current($member->user, 'certificate.publication_failed', 'certificate_publication_request', 64);
        $audit->current($member->user, 'work_order.opened', 'work_order', 42, ['operational_status' => 'draft'], ['operational_status' => 'open']);

        $url = '/app/'.$tenant->slug.'/settings/audit';
        $input = new InputStream;
        $input->write(json_encode($this->get($url)->assertOk()->getContent(), JSON_THROW_ON_ERROR)."\n");
        $browser = new Process(['node', base_path('tests/Browser/audit-history.cjs'), (string) $width], base_path(),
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
                $body = $this->postJson(app('livewire')->getUpdateUri(), $payload, ['X-Livewire' => 'true'])->assertOk()->getContent();
                $input->write($body."\n");
            }
        });
        $this->assertTrue($browser->isSuccessful(), $browser->getErrorOutput());
    }
}
