<?php

namespace Tests\Unit;

use App\Filament\Support\OptionalSection;
use App\Models\Tenant;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class SimplifiedInterfaceTest extends TestCase
{
    public function test_overview_shows_only_the_authorized_summary_links(): void
    {
        $this->view('filament.components.operation-overview', ['indicators' => [
            ['label' => 'Solicitações', 'icon' => 'heroicon-o-inbox', 'count' => 12, 'url' => '/pendentes'],
        ]])->assertSee('Resumo da operação')
            ->assertSeeHtml('aria-label="Solicitações (12)"')
            ->assertSeeHtml('href="/pendentes"')
            ->assertDontSee('Pendências prioritárias')
            ->assertDontSee('Ver todas as filas')
            ->assertDontSee('Certificados');
    }

    public function test_empty_overview_does_not_offer_inaccessible_queues(): void
    {
        $this->view('filament.components.operation-overview', ['indicators' => []])
            ->assertSee('Nenhuma atividade operacional')->assertDontSee('Resumo da operação');
    }

    public function test_optional_section_is_visual_only_and_keeps_zero_and_validation(): void
    {
        $component = new PresentationForm;
        $section = OptionalSection::make('Detalhes', 'heroicon-o-tag', ['value'])->schema([
            TextInput::make('value')->maxLength(3),
        ]);
        $schema = Schema::make($component)->statePath('data')->components([$section]);
        $schema->fill(['value' => '']);
        $this->assertTrue($section->isCollapsed());
        $schema->fill(['value' => '0']);
        $this->assertFalse($section->isCollapsed());
        $section->collapsed();
        $this->assertSame('0', $schema->getState()['value']);
        $schema->fill(['value' => 'abcd']);
        $this->expectException(ValidationException::class);
        $schema->getState();
    }

    public function test_portal_keeps_active_filters_visible_and_discloses_errors(): void
    {
        $this->withoutVite();
        $render = fn (array $filters, ?ViewErrorBag $errors = null) => view('portal.certificates', [
            'company' => (new Tenant)->forceFill(['slug' => 'demo', 'legal_name' => 'Empresa']),
            'link' => (object) ['customer_name' => 'Cliente'],
            'hasOtherCustomers' => false, 'documents' => new LengthAwarePaginator([], 0, 10),
            'filters' => $filters,
            'errors' => $errors ?? new ViewErrorBag,
        ])->render();
        $open = fn (string $html) => preg_match_all('/<details[^>]*\sopen\b/', $html);
        $empty = $render([]);
        $this->assertSame(0, $open($empty));
        $this->assertStringContainsString('Nenhum certificado disponível no momento', $empty);
        $this->assertStringNotContainsString('Limpar filtros', $empty);
        $this->assertSame(1, $open($render(['os' => '0'])));
        $this->assertSame(1, $open($render(['service' => 'Calibração'])));
        $both = $render(['os' => '1234', 'issued_from' => '2026-12-01']);
        $this->assertSame(1, $open($both));
        $this->assertStringContainsString('name="os" value="1234"', $both);
        $this->assertStringContainsString('value="2026-12-01"', $both);
        $errors = new ViewErrorBag;
        $errors->put('default', new MessageBag(['issued_to' => ['Revise a data.']]));
        $invalid = $render([], $errors);
        $this->assertSame(1, $open($invalid));
        $this->assertStringContainsString('Revise a data.', $invalid);
        $this->assertStringNotContainsString('Nenhum certificado', $invalid);
    }

    public function test_portal_paginates_filtered_certificates_and_preserves_original_identifiers(): void
    {
        $this->withoutVite();
        $document = (object) [
            'id' => 21, 'number' => 'ARQ-0001', 'revision_no' => 1, 'original_revision' => '002',
            'issue_date' => '2026-04-01', 'work_order_number' => null, 'service_name' => null,
            'asset_code' => null, 'asset_name' => null, 'tag' => '0', 'serial_number' => '001',
        ];
        $documents = (new LengthAwarePaginator([$document], 16, 15, 2, ['path' => '/portal/demo']))->appends(['q' => 'ARQ']);
        $this->view('portal.certificates', [
            'company' => (new Tenant)->forceFill(['slug' => 'demo', 'legal_name' => 'Empresa']),
            'link' => (object) ['customer_name' => 'Cliente'],
            'hasOtherCustomers' => true, 'documents' => $documents, 'filters' => ['q' => 'ARQ'],
            'errors' => new ViewErrorBag,
        ])->assertSee('Rev. 002')->assertSee('TAG 0 · Série 001')->assertSee('Não informado')
            ->assertSee('Trocar cliente')->assertSee('Página 2 de 2')->assertSee('/portal/demo?q=ARQ&page=1')
            ->assertSee('Anterior')->assertDontSee('rel="next"', false);
    }
}

class PresentationForm extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public array $data = [];
}
