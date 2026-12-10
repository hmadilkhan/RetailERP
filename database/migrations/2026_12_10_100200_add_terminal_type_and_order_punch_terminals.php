<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Order Punch shift: har user ka apna "web" terminal (device ke baghair) aur us pe apna shift.
//  - terminal_details.terminal_type: 'device' (Android POS, purane sab) ya 'web' (Order Punch ka) — naam pe bharosa nahi.
//  - order_punch_terminals: kis user ka kis branch me kaun sa web terminal.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('terminal_details') && !Schema::hasColumn('terminal_details', 'terminal_type')) {
            Schema::table('terminal_details', function (Blueprint $table) {
                $table->string('terminal_type', 20)->default('device');
            });
        }

        if (!Schema::hasTable('order_punch_terminals')) {
            Schema::create('order_punch_terminals', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id');
                $table->unsignedBigInteger('branch_id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('terminal_id');
                $table->timestamps();
                $table->unique(['branch_id', 'user_id']);
                $table->index('terminal_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_punch_terminals');

        if (Schema::hasTable('terminal_details') && Schema::hasColumn('terminal_details', 'terminal_type')) {
            Schema::table('terminal_details', function (Blueprint $table) {
                $table->dropColumn('terminal_type');
            });
        }
    }
};
