<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $company = DB::table('permissions')->where('key', 'company.manage')->value('id');
        $sector = DB::table('permissions')->where('key', 'sectors.create')->value('id');
        // These roles can already create sectors through company.manage.
        DB::table('role_permission')->where('permission_id', $company)->orderBy('id')->chunkById(100, function ($grants) use ($sector) {
            foreach ($grants as $grant) {
                DB::table('role_permission')->insertOrIgnore([
                    'tenant_id' => $grant->tenant_id, 'role_id' => $grant->role_id, 'permission_id' => $sector,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('As delegações existentes devem ser preservadas.');
    }
};
