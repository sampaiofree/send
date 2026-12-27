<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_sequence_counters', fn (Blueprint $table) => $table->unsignedBigInteger('archive_limit')->nullable());
        Schema::table('portal_certificate_deliveries', fn (Blueprint $table) => $table->boolean('initial_import')->default(false));
    }

    public function down(): void
    {
        throw_if(DB::table('document_sequence_counters')->whereNotNull('archive_limit')->exists()
            || DB::table('portal_certificate_deliveries')->where('initial_import', true)->exists(), RuntimeException::class, 'Há histórico de virada ou entrega.');
        Schema::table('portal_certificate_deliveries', fn (Blueprint $table) => $table->dropColumn('initial_import'));
        Schema::table('document_sequence_counters', fn (Blueprint $table) => $table->dropColumn('archive_limit'));
    }
};
