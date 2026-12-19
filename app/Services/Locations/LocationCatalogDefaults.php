<?php

namespace App\Services\Locations;

use Illuminate\Support\Facades\DB;

final class LocationCatalogDefaults
{
    public const TYPES = [
        'site' => ['Unidade empresarial', 'site', ['Administrativo', 'Operacional', 'Manutenção']],
        'industrial' => ['Unidade industrial', 'facility', ['Produção', 'Manutenção', 'Qualidade', 'Almoxarifado']],
        'vessel' => ['Embarcação', 'vessel', ['ROV', 'Convés', 'Casa de máquinas', 'Passadiço', 'Oficina', 'Sala de controle', 'Sala de bombas']],
        'offshore' => ['Plataforma offshore', 'facility', ['Produção', 'Utilidades', 'Manutenção', 'Convés']],
        'hospital' => ['Unidade hospitalar', 'facility', ['UTI', 'Emergência', 'Centro cirúrgico', 'Enfermaria']],
        'laboratory' => ['Laboratório', 'facility', ['Pressão', 'Temperatura', 'Elétrica', 'Dimensional']],
        'other' => ['Outro', 'other', []],
        'facility' => ['Instalação', 'facility', []],
    ];

    public static function provisionTypes(int $tenantId): void
    {
        $rows = [];
        foreach (self::TYPES as $code => [$name, $type]) {
            $rows[] = [
                'tenant_id' => $tenantId, 'code' => $code, 'name' => $name, 'type' => $type,
                'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ];
        }
        DB::table('customer_location_types')->insertOrIgnore($rows);
    }

    public static function provisionSectors(int $tenantId): void
    {
        $types = DB::table('customer_location_types')->where('tenant_id', $tenantId)->pluck('id', 'code');
        $rows = [];
        foreach (self::TYPES as $code => [, , $sectors]) {
            foreach ($sectors as $name) {
                $rows[] = [
                    'tenant_id' => $tenantId, 'customer_location_type_id' => $types[$code], 'name' => $name,
                    'active' => true, 'created_at' => now(), 'updated_at' => now(),
                ];
            }
        }
        DB::table('sector_catalog')->insertOrIgnore($rows);
    }
}
