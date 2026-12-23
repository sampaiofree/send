<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposal_items', function (Blueprint $table) {
            $table->decimal('suggested_price', 14, 2)->nullable();
            $table->enum('price_source', ['manual', 'automatic'])->default('manual');
        });
        DB::statement('ALTER TABLE proposal_items ADD CONSTRAINT proposal_item_price_nonnegative CHECK (suggested_price >= 0)');
    }

    public function down(): void
    {
        if (DB::table('proposal_items')->whereNotNull('suggested_price')->orWhere('price_source', 'automatic')->exists()) {
            throw new RuntimeException('Preserve as referências de preço antes de reverter a migração.');
        }
        DB::statement('ALTER TABLE proposal_items DROP CHECK proposal_item_price_nonnegative');
        Schema::table('proposal_items', fn (Blueprint $table) => $table->dropColumn(['suggested_price', 'price_source']));
    }
};
