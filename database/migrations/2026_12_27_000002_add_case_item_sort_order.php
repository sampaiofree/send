<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // NULL keeps the original order and appends new items after manually ordered ones.
        Schema::table('customer_request_items', function (Blueprint $table) {
            $table->unsignedInteger('sort_order')->nullable();
            $table->unique(['tenant_id', 'customer_request_id', 'sort_order'], 'cri_sort_order_uq');
        });

        Schema::table('proposal_items', function (Blueprint $table) {
            $table->unsignedInteger('sort_order')->nullable();
            $table->unique(['tenant_id', 'proposal_revision_id', 'sort_order'], 'pi_sort_order_uq');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve a ordem dos itens das solicitações e propostas.');
    }
};
