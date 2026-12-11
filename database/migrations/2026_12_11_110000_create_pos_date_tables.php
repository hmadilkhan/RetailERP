<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// POS Date Review (PD.1): machine ki ghalat ghadi wale POS bills / shifts ka note + terminal ki "aakhri sahi bill" yaad.
// sales_receipts me column nahi (badi table, ALTER ke liye arzi jagah nahi) — machine wali date yahan mehfooz.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('pos_date_flags')) {
            Schema::create('pos_date_flags', function (Blueprint $table) {
                $table->id();
                $table->string('type', 10);                       // bill | shift
                $table->unsignedInteger('company_id');
                $table->unsignedInteger('branch_id')->nullable();
                $table->unsignedInteger('terminal_id');
                $table->unsignedInteger('receipt_id')->nullable(); // type bill
                $table->unsignedInteger('opening_id')->nullable(); // bill ki shift / type shift
                $table->unsignedInteger('machine_count')->nullable();
                $table->string('device_date', 20);                 // machine ne jo bheja, waisa hi
                $table->string('device_time', 20)->nullable();
                $table->dateTime('received_at')->nullable();       // server ka waqt (Asia/Karachi)
                $table->string('rule', 20);                        // impossible | future | backwards | history
                $table->unsignedInteger('last_good_receipt_id')->nullable();
                $table->dateTime('last_good_at')->nullable();
                $table->string('status', 10)->default('pending');  // pending | approved | ignored
                $table->string('old_date', 20)->nullable();
                $table->string('new_date', 20)->nullable();
                $table->string('new_time', 20)->nullable();
                $table->unsignedInteger('action_by')->nullable();
                $table->dateTime('action_at')->nullable();
                $table->string('note', 255)->nullable();
                $table->timestamps();

                $table->unique(['type', 'receipt_id']);       // shift rows me receipt_id NULL — un ka dohraana code rokta hai
                $table->index(['type', 'opening_id']);
                $table->index(['company_id', 'status', 'type']);
                $table->index(['terminal_id', 'machine_count']);
            });
        }

        if (!Schema::hasTable('pos_terminal_clock')) {
            Schema::create('pos_terminal_clock', function (Blueprint $table) {
                $table->unsignedInteger('terminal_id')->primary();
                $table->dateTime('last_good_at');
                $table->unsignedInteger('last_good_receipt_id')->nullable();
                $table->unsignedInteger('last_machine_count')->nullable();
                $table->dateTime('updated_at')->nullable();
            });
        }

        // cron (pos-date:scan) kahan tak dekh chuka — receipt / opening ka aakhri id
        if (!Schema::hasTable('pos_date_scan_state')) {
            Schema::create('pos_date_scan_state', function (Blueprint $table) {
                $table->string('name', 30)->primary();
                $table->unsignedBigInteger('last_id');
                $table->dateTime('updated_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_date_scan_state');
        Schema::dropIfExists('pos_terminal_clock');
        Schema::dropIfExists('pos_date_flags');
    }
};
