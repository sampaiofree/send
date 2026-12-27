<?php

namespace Tests\Feature\Filament;

use App\Enums\PermissionKey;
use App\Models\Tenant;
use App\Models\TenantMembership;
use Illuminate\Support\Facades\Vite;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Feature\Authorization\AuthorizationTestCase;

class CompanyMasksBrowserTest extends AuthorizationTestCase
{
    #[TestWith([1440])]
    #[TestWith([390])]
    public function test_company_masks_preserve_values_and_submit_through_livewire(int $width): void
    {
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $tenant = Tenant::factory()->create([
            'legal_name' => 'Laboratório de Exemplo', 'tax_id' => '12345678000195',
            'phone' => '1133334444', 'address' => ['state' => 'SP', 'postal_code' => '01001000'],
        ]);
        $member = TenantMembership::factory()->for($tenant)->create();
        $this->activate($member);
        $this->roleFor($member, PermissionKey::CompanyManage);
        $this->actingAs($member->user);

        $url = '/app/'.$tenant->slug.'/settings/company';
        $input = new InputStream;
        $input->write(json_encode($this->get($url)->assertOk()->getContent(), JSON_THROW_ON_ERROR)."\n");
        $browser = new Process(['node', base_path('tests/Browser/company-masks.cjs'), (string) $width], base_path(),
            config('documents.chrome_path') ? ['PUPPETEER_EXECUTABLE_PATH' => config('documents.chrome_path')] : null, $input);
        $buffer = '';
        $browser->run(function ($type, $chunk) use (&$buffer, $input, $url) {
            if ($type !== Process::OUT) {
                return;
            }
            $buffer .= $chunk;
            while (($end = strpos($buffer, "\n")) !== false) {
                $payload = json_decode(substr($buffer, 0, $end), true, flags: JSON_THROW_ON_ERROR);
                $buffer = substr($buffer, $end + 1);
                Livewire::flushState();
                $body = $payload === 'reload'
                    ? json_encode($this->get($url)->assertOk()->getContent(), JSON_THROW_ON_ERROR)
                    : $this->postJson(app('livewire')->getUpdateUri(), $payload, ['X-Livewire' => 'true'])->assertOk()->getContent();
                $input->write($body."\n");
            }
        });
        $this->assertTrue($browser->isSuccessful(), $browser->getErrorOutput());
        $tenant->refresh();
        $this->assertSame('Laboratório  Horizonte', $tenant->legal_name);
        $this->assertSame('Marca  Exemplo', $tenant->trade_name);
        $this->assertSame('00ABC123TEST90', $tenant->tax_id);
        $this->assertSame('11912345678', $tenant->phone);
        $this->assertSame('01234567', $tenant->address['postal_code']);
        $this->assertSame('Brasil', $tenant->address['country']);
        $this->assertSame('MG', $tenant->address['state']);
        $this->assertSame('Viçosa', $tenant->address['city']);
        $this->assertSame('https://empresa.example', $tenant->website);
    }
}
