<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = [
        'customer_requests' => 'default_mode',
        'customer_request_items' => 'planned_mode',
        'proposal_revisions' => 'default_mode',
        'proposal_items' => 'mode_override',
        'work_order_revisions' => 'default_mode',
        'work_order_revision_items' => 'mode_override',
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $name) {
            Schema::table($table, fn (Blueprint $t) => $t->enum($name, ['laboratory', 'field'])->nullable());
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::COLUMNS) as $table => $name) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn($name));
        }
    }
};
