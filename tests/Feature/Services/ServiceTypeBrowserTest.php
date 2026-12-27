<?php

namespace Tests\Feature\Services;

use App\Enums\PermissionKey;
use App\Models\AssetType;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Support\Facades\Vite;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Feature\Authorization\AuthorizationTestCase;

class ServiceTypeBrowserTest extends AuthorizationTestCase
{
    #[TestWith([1440])]
    #[TestWith([390])]
    public function test_initial_service_accepts_its_first_equipment_type(int $width): void
    {
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $tenant = Tenant::factory()->create(['legal_name' => 'Laboratório Exemplo']);
        $member = TenantMembership::factory()->for($tenant)->for(User::factory()->state(['name' => 'Marina Silva']))->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::ServicesManage, PermissionKey::AssetTypesManage);
        $this->actingAs($member->user);

        $url = '/app/'.$tenant->slug.'/settings/services';
        $input = new InputStream;
        $input->write(json_encode($this->get($url)->assertOk()->getContent(), JSON_THROW_ON_ERROR)."\n");
        $browser = new Process(['node', base_path('tests/Browser/service-type.cjs'), (string) $width], base_path(),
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
        $this->activate($member);
        $service = Service::sole();
        $this->assertSame(1, AssetType::count());
        $this->assertSame('Ensaios', $service->category->name);
        $this->assertSame('Termômetro', $service->assetTypeLinks()->sole()->assetType->name);
    }
}
