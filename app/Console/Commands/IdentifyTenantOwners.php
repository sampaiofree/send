<?php

namespace App\Console\Commands;

use App\Actions\Platform\DefineTenantOwner;
use App\Models\Tenant;
use Illuminate\Console\Command;

final class IdentifyTenantOwners extends Command
{
    protected $signature = 'send:identify-owners {--apply : Registrar os titulares inequívocos}';

    protected $description = 'Exibe a prévia da identificação de proprietários por aceite inicial';

    public function handle(DefineTenantOwner $owners): int
    {
        $apply = (bool) $this->option('apply');
        $labels = ['eligible' => 'Elegíveis', 'pending' => 'Pendentes', 'defined' => 'Já definidas', 'empty' => 'Sem vínculos'];
        $counts = array_fill_keys(array_keys($labels), 0);
        $this->info($apply ? 'Identificação de proprietários' : 'Prévia sem alterações');
        foreach (Tenant::select('id')->lazyById() as $tenant) {
            $status = $owners->inspect($tenant, $apply);
            $counts[$status]++;
            $this->line("Empresa #{$tenant->id} — ".$labels[$status]);
        }
        $this->table(array_values($labels), [array_values($counts)]);

        return self::SUCCESS;
    }
}
