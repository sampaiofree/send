<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Vite;
use Livewire\Livewire;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class FirstAccessBrowserTest extends TestCase
{
    use DatabaseTransactions;

    public function test_owner_password_is_shown_once_then_replaced_before_the_first_session(): void
    {
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $this->actingAs(User::factory()->platformAdmin()->create(), 'platform');
        $input = new InputStream;
        $input->write(json_encode($this->get('/admin/empresas')->assertOk()->getContent(), JSON_THROW_ON_ERROR)."\n");
        $browser = new Process(['node', base_path('tests/Browser/owner-first-access.cjs')], base_path(),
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
                if ($payload === 'login') {
                    Filament::setCurrentPanel(Filament::getPanel('app'));
                    $this->app['auth']->shouldUse('web');
                    $input->write(json_encode($this->get('/app/login')->assertOk()->getContent(), JSON_THROW_ON_ERROR)."\n");

                    continue;
                }
                $response = $this->postJson(app('livewire')->getUpdateUri(), $payload, ['X-Livewire' => 'true'])->assertOk();
                $input->write($response->getContent()."\n");
            }
        });
        $this->assertTrue($browser->isSuccessful(), $browser->getErrorOutput());
        $owner = User::whereEmail('owner-browser@example.test')->sole();
        $this->assertAuthenticatedAs($owner, 'web');
        $this->assertNull($owner->initial_password_hash);
    }
}
