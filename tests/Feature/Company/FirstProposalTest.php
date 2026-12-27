<?php

namespace Tests\Feature\Company;

use App\Actions\AssetTypes\SaveAssetType;
use App\Actions\Company\UpdateCompanySettings;
use App\Actions\CustomerRequests\ConvertCustomerRequest;
use App\Actions\CustomerRequests\ManageCustomerRequests;
use App\Actions\Customers\ManageCustomers;
use App\Actions\Numbering\ConfigureServiceCaseNumbering;
use App\Actions\Platform\SaveTenant;
use App\Actions\Proposals\IssueProposalRevision;
use App\Actions\Services\SaveService;
use App\Actions\Services\SaveServiceCategory;
use App\Models\DocumentNumber;
use App\Models\Role;
use App\Models\ServiceCase;
use App\Models\User;
use App\Services\Authorization\InitialPassword;
use App\Services\Company\CompanyReadiness;
use App\Services\Documents\PdfValidator;
use App\Services\Numbering\NumberingDefaults;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Authorization\AuthorizationTestCase;

class FirstProposalTest extends AuthorizationTestCase
{
    public function test_new_owner_can_issue_a_pdf_without_any_optional_templates_or_channels(): void
    {
        Mail::fake();
        config(['filesystems.private_disk' => 'private']);
        $disk = Storage::fake('private');
        $created = app(SaveTenant::class)->create(User::factory()->platformAdmin()->create(), [
            'slug' => 'primeira-proposta', 'legal_name' => 'Laboratório de testes', 'timezone' => 'America/Sao_Paulo',
            'owner_name' => 'Proprietária de teste', 'owner_email' => 'proprietaria@example.test',
        ]);
        $member = $created['tenant']->memberships()->sole();
        $access = app(InitialPassword::class);
        $challenge = $access->begin($member->user, $created['password']);
        $password = Str::random(24);
        $owner = $access->complete($challenge, ['password' => $password, 'password_confirmation' => $password]);
        $this->activate($member);
        $this->actingAs($owner);
        $setup = app(CompanyReadiness::class);
        $this->assertFalse($setup->canStart());
        app(UpdateCompanySettings::class)->execute($owner, [
            'legal_name' => 'Laboratório de testes', 'timezone' => 'America/Sao_Paulo',
            'tax_id' => '12345678000195', 'phone' => '1133334444', 'email' => 'atendimento@example.test',
            'address' => ['street' => 'Praça da Sé', 'number' => '1', 'district' => 'Sé', 'city' => 'São Paulo',
                'state' => 'SP', 'postal_code' => '01001000', 'country' => 'Brasil'],
        ]);
        $category = app(SaveServiceCategory::class)->execute($owner, null, ['name' => 'Calibrações', 'active' => true]);
        $type = app(SaveAssetType::class)->execute($owner, null, ['name' => 'Manômetro de teste', 'active' => true, 'fields' => []]);
        $service = app(SaveService::class)->execute($owner, null, [
            'service_category_id' => $category->id, 'name' => 'Calibração de manômetro', 'active' => true,
            'billing_unit' => 'unidade', 'execution_modes' => 'field', 'default_classification' => 'non_accredited',
            'compatibility_mode' => 'specific', 'asset_type_ids' => [$type->id], 'prices' => ['non_accredited' => '150.00'],
            'requires_document' => true, 'requires_technical_approval' => true,
            'document_kinds' => ['accredited' => 'certificate', 'non_accredited' => 'certificate', 'not_applicable' => 'report'],
        ]);
        $setup->forget();
        $this->assertSame(['numbering'], array_keys(array_filter($setup->steps(), fn ($done) => ! $done)));
        app(ConfigureServiceCaseNumbering::class)->execute($owner, ['initial_counter' => 45, 'prefix' => 'AT-'] + NumberingDefaults::SERVICE_CASE);
        $setup->forget();
        $this->assertTrue($setup->canStart());
        $this->assertFalse(Role::query()->exists());

        $customer = app(ManageCustomers::class)->save($owner, null, [
            'person_type' => 'company', 'legal_name' => 'Oficina de testes', 'new_contacts' => [['name' => 'Solicitante de teste']],
        ]);
        $requests = app(ManageCustomerRequests::class);
        $input = ['customer_id' => $customer->id, 'customer_contact_id' => $customer->contacts()->sole()->id];
        $request = $requests->startCase($owner, $input, (string) Str::uuid());
        $request = $requests->save($owner, $input + ['items' => [[
            'service_id' => $service->id, 'asset_type_id' => $type->id, 'quantity' => 1, 'planned_mode' => 'field',
        ]]], $request, $request->version);
        $this->assertSame('AT-45', ServiceCase::sole()->display_number);
        $this->assertFalse(DocumentNumber::query()->exists());
        $request = $requests->submit($owner, $request, $request->version);
        $conversion = app(ConvertCustomerRequest::class);
        $draft = $conversion->prepare($owner, $request->id);
        $draft['items'][0]['unit_price'] = '150.00';
        $today = now('America/Sao_Paulo');
        $proposal = $conversion->execute($owner, $request->id, [
            'issue_date' => $today->toDateString(), 'valid_until' => $today->addDays(15)->toDateString(),
            'technical_scope' => 'Calibração em campo', 'general_conditions' => 'Acesso combinado com o cliente',
            'payment_terms' => '30 dias', 'delivery_terms' => '5 dias úteis',
        ] + $draft);
        $issued = app(IssueProposalRevision::class)->execute($owner, $proposal, $proposal->draftRevision->id, $proposal->fingerprint());
        $this->assertSame('awaiting_approval', $issued->status);
        $this->assertSame('AT-45', $proposal->refresh()->number->display_number);
        $bytes = $disk->get($issued->pdfFile->storage_key);
        $this->assertGreaterThan(0, app(PdfValidator::class)->inspect($bytes)->getPageCount());
        $this->assertSame($issued->pdfFile->sha256, hash('sha256', $bytes));
        Mail::assertNothingOutgoing();
    }
}
