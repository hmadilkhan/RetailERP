<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// AI Sales Assistant: kab order ko sale ginein. ALL BURGER CUISINE (124) ke orders Pending hi rehte hain
// (paisa mil chuka) → assistant ne 23.5 lakh ki jagah 3.18 lakh bataye (2026-12-01).
// auto = pichle 60 din ke open orders 80%+ paid hon to sab orders, warna sirf Delivered.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ai_assistant_settings') && !Schema::hasColumn('ai_assistant_settings', 'sale_rule')) {
            Schema::table('ai_assistant_settings', function (Blueprint $table) {
                $table->string('sale_rule', 10)->default('auto')->after('date_basis'); // auto | delivered | booked
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ai_assistant_settings', 'sale_rule')) {
            Schema::table('ai_assistant_settings', function (Blueprint $table) {
                $table->dropColumn('sale_rule');
            });
        }
    }
};
