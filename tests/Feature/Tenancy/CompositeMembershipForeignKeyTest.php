<?php

namespace Tests\Feature\Tenancy;

use App\Models\TenantMembership;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class CompositeMembershipForeignKeyTest extends TestCase
{
    public function test_mysql_composite_membership_key_rejects_a_foreign_tenant_reference(): void
    {
        // Test-only table: prove the exact candidate key can be referenced
        // by future tenant-scoped tables, before those modules are built.
        $tableName = 'dev003_fk_probe_'.Str::lower(Str::random(12));
        Schema::create($tableName, function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('membership_id');
            $table->foreign(['tenant_id', 'membership_id'], 'dev003_probe_'.Str::lower(Str::random(12)))
                ->references(['tenant_id', 'id'])->on('tenant_user')->restrictOnDelete();
        });

        DB::beginTransaction();

        try {
            $first = TenantMembership::factory()->create();
            $second = TenantMembership::factory()->create();
            $this->assertTrue(DB::table($tableName)->insert(['tenant_id' => $first->tenant_id, 'membership_id' => $first->id]));

            try {
                DB::table($tableName)->insert(['tenant_id' => $first->tenant_id, 'membership_id' => $second->id]);
                $this->fail('The composite foreign key accepted a different tenant.');
            } catch (QueryException $exception) {
                $this->assertSame(1452, $exception->errorInfo[1]);
            }

            $this->assertSame(1, DB::table($tableName)->count());
        } finally {
            DB::rollBack();
            Schema::dropIfExists($tableName);
        }
    }
}
