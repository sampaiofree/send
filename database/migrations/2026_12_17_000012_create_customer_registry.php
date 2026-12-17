<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('internal_code', 80);
            $table->string('person_type', 16)->collation('utf8mb4_0900_as_cs');
            $table->string('legal_name');
            $table->string('trade_name')->nullable();
            $table->string('tax_id', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedBigInteger('primary_location_id')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'internal_code']);
            $table->index(['tenant_id', 'tax_id']);
            $table->index(['tenant_id', 'active', 'legal_name']);
        });

        Schema::create('customer_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('customer_id');
            $table->string('name');
            $table->string('position', 120)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->boolean('active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'customer_id', 'id'], 'contacts_customer_identity_uq');
            $table->index(['tenant_id', 'customer_id', 'active']);
            $table->foreign(['tenant_id', 'customer_id'], 'contacts_customer_fk')->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
        });

        Schema::create('customer_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('customer_id');
            $table->string('code', 80);
            $table->string('name');
            $table->string('type', 32)->collation('utf8mb4_0900_as_cs');
            $table->json('address')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'customer_id', 'id'], 'locations_customer_identity_uq');
            $table->unique(['tenant_id', 'customer_id', 'code']);
            $table->index(['tenant_id', 'customer_id', 'active']);
            $table->foreign(['tenant_id', 'customer_id'], 'locations_customer_fk')->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE customers ADD CONSTRAINT customers_person_type_check CHECK (person_type IN ('individual','company'))");
        DB::statement("ALTER TABLE customer_locations ADD CONSTRAINT locations_type_check CHECK (type IN ('site','vessel','facility','other'))");

        Schema::table('customers', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'id', 'primary_location_id'], 'customers_primary_location_fk')
                ->references(['tenant_id', 'customer_id', 'id'])->on('customer_locations')->restrictOnDelete();
        });

        Schema::table('stored_files', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'customer_id'], 'files_customer_fk')->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE stored_files DROP CHECK files_customer_deferred_check');

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->foreign(['tenant_id', 'customer_id'], 'activity_customer_fk')->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE activity_logs ADD CONSTRAINT activity_customer_tenant_check CHECK (customer_id IS NULL OR tenant_id IS NOT NULL)');
    }

    public function down(): void
    {
        throw_if(DB::table('customers')->exists(), RuntimeException::class, 'O cadastro possui histórico e não pode ser removido por rollback.');
        DB::statement('ALTER TABLE stored_files ADD CONSTRAINT files_customer_deferred_check CHECK (customer_id IS NULL)');
        Schema::table('stored_files', fn (Blueprint $table) => $table->dropForeign('files_customer_fk'));
        DB::statement('ALTER TABLE activity_logs DROP CHECK activity_customer_tenant_check');
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropForeign('activity_customer_fk');
            $table->dropColumn('customer_id');
        });
        Schema::table('customers', fn (Blueprint $table) => $table->dropForeign('customers_primary_location_fk'));
        Schema::dropIfExists('customer_locations');
        Schema::dropIfExists('customer_contacts');
        Schema::dropIfExists('customers');
    }
};
