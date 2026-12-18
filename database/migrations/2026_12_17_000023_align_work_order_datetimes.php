<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const EVENTS = [
        'work_orders' => ['opened_at', 'completed_at', 'cancelled_at'],
        'work_order_revisions' => ['released_at'],
        'work_order_revision_items' => [],
        'operational_authorizations' => ['occurred_at'],
    ];

    public function up(): void
    {
        $this->changePrecision(6);
    }

    public function down(): void
    {
        $this->changePrecision(0);
    }

    private function changePrecision(int $precision): void
    {
        foreach (self::EVENTS as $name => $events) {
            Schema::table($name, function (Blueprint $table) use ($events, $precision) {
                foreach ($events as $event) {
                    $column = $precision ? $table->dateTime($event, $precision) : $table->timestamp($event);
                    $column->nullable($event !== 'occurred_at')->change();
                }
                foreach (['created_at', 'updated_at'] as $timestamp) {
                    $table->timestamp($timestamp, $precision)->nullable()->change();
                }
            });
        }
    }
};
