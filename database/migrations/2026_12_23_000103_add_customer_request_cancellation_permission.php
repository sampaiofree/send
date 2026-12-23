<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('permissions')->insertOrIgnore(['key' => 'customer_requests.cancel']);
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve a permissão de cancelamento de solicitações e suas atribuições.');
    }
};
