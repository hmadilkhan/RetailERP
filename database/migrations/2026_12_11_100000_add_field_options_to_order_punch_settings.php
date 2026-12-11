<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Order Punch: Branch / Order type / Status form me dikhen ya nahi (company-wise, super admin).
// Band (default) = field chhupa: session branch, Take Away, Delivered khud lagte hain.
return new class extends Migration
{
    private const COLUMNS = ['show_branch', 'show_order_type', 'show_status'];

    public function up(): void
    {
        if (!Schema::hasTable('order_punch_settings')) {
            return;
        }

        Schema::table('order_punch_settings', function (Blueprint $table) {
            foreach (self::COLUMNS as $column) {
                if (!Schema::hasColumn('order_punch_settings', $column)) {
                    $table->boolean($column)->default(false)->after('enabled');
                }
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('order_punch_settings')) {
            return;
        }

        $existing = array_values(array_filter(self::COLUMNS, fn ($c) => Schema::hasColumn('order_punch_settings', $c)));
        if ($existing) {
            Schema::table('order_punch_settings', fn (Blueprint $table) => $table->dropColumn($existing));
        }
    }
};
