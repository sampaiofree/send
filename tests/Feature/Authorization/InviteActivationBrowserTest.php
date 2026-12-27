<?php

namespace Tests\Feature\Authorization;

use App\Actions\Authorization\ManageEmployeeAccess;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Portal\ManageCustomerPortal;
use App\Enums\PermissionKey;
use App\Models\TenantMembership;
use Illuminate\Support\Facades\Vite;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

class InviteActivationBrowserTest extends AuthorizationTestCase
{
    #[TestWith(['portal', 1366])]
    #[TestWith(['employee', 390])]
    public function test_an_invitee_can_correct_errors_without_reopening_the_email(string $area, int $width): void
    {
        Vite::useHotFile(storage_path('framework/testing/no-vite-hot-file'));
        $member = TenantMembership::factory()->create();
        $member->tenant->update(['legal_name' => 'Laboratório Exemplo']);
        $this->activate($member);
        $this->roleFor($member, $area === 'portal' ? PermissionKey::CustomersManage : PermissionKey::UsersManage);
        $mail = $this->captureCompanyMail();
        $email = 'ana@example.test';
        if ($area === 'portal') {
            $registry = app(ManageCustomers::class);
            $customer = $registry->save($member->user, null, ['legal_name' => 'Oficina Exemplo', 'person_type' => 'company']);
            $contact = $registry->saveContact($member->user, $customer, null, ['name' => 'Ana', 'email' => $email]);
            app(ManageCustomerPortal::class)->send($member->user, $customer, $contact);
        } else {
            app(ManageEmployeeAccess::class)->issue($member->user, 'Ana', $email);
        }

        $url = route($area.'.activation', $member->tenant->slug);
        preg_match('/#([a-f0-9]{64})/', $mail->messages()->sole()->getOriginalMessage()->getHtmlBody(), $matches);
        $token = $matches[1];
        $html = $this->get($url)->assertOk()->assertDontSee($token)->getContent();
        $input = new InputStream;
        $input->write(json_encode(compact('url', 'token', 'html', 'email', 'width'), JSON_THROW_ON_ERROR)."\n");
        $browser = new Process(['node', base_path('tests/Browser/invite-activation.cjs')], base_path(),
            config('documents.chrome_path') ? ['PUPPETEER_EXECUTABLE_PATH' => config('documents.chrome_path')] : null, $input);
        $statuses = [];
        $buffer = '';
        $browser->run(function ($type, $chunk) use (&$buffer, &$statuses, $input, $url) {
            if ($type !== Process::OUT) {
                return;
            }
            $buffer .= $chunk;
            while (($end = strpos($buffer, "\n")) !== false) {
                parse_str(substr($buffer, 0, $end), $data);
                $buffer = substr($buffer, $end + 1);
                $response = $this->post($url, $data, ['Accept' => 'application/json']);
                $statuses[] = $response->status();
                $input->write(json_encode(['status' => $response->status(), 'body' => $response->getContent()], JSON_THROW_ON_ERROR)."\n");
            }
        });
        $this->assertTrue($browser->isSuccessful(), $browser->getErrorOutput());
        $this->assertSame([422, 422, 200], $statuses);
    }
}
