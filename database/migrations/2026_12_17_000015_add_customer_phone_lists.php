<?php

use App\Services\Customers\PhoneNumbers;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['customers', 'customer_contacts'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->json('phones')->nullable();
            });
            // Preserve the original legacy text and migrate only valid numbers.
            DB::table($name)->whereNotNull('phone')->select(['id', 'phone'])->chunkById(200, function ($records) use ($name) {
                foreach ($records as $record) {
                    if ($phones = PhoneNumbers::fromLegacy($record->phone)) {
                        DB::table($name)->where('id', $record->id)->update(['phones' => json_encode($phones, JSON_THROW_ON_ERROR)]);
                    }
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['customers', 'customer_contacts'] as $name) {
            throw_if(DB::table($name)->whereNotNull('phones')->exists(), RuntimeException::class, 'Há telefones cadastrados. Preserve os dados antes de reverter.');
        }
        foreach (['customers', 'customer_contacts'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('phones'));
        }
    }
};
