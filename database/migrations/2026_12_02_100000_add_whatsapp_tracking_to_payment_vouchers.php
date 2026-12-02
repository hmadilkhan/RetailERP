<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Meta message id per voucher, so the WhatsApp webhook's delivery status
 * (failed / delivered / read) can be written back to the voucher.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_vouchers', function (Blueprint $table) {
            if (!Schema::hasColumn('payment_vouchers', 'whatsapp_message_id')) {
                $table->string('whatsapp_message_id', 120)->nullable()->after('whatsapp_status');
                $table->index('whatsapp_message_id');
            }
            if (!Schema::hasColumn('payment_vouchers', 'whatsapp_error')) {
                $table->string('whatsapp_error', 500)->nullable()->after('whatsapp_message_id');
            }
            if (!Schema::hasColumn('payment_vouchers', 'whatsapp_status_at')) {
                $table->timestamp('whatsapp_status_at')->nullable()->after('whatsapp_error');
            }
        });
    }

    public function down(): void
    {
        Schema::table('payment_vouchers', function (Blueprint $table) {
            foreach (['whatsapp_message_id', 'whatsapp_error', 'whatsapp_status_at'] as $column) {
                if (Schema::hasColumn('payment_vouchers', $column)) {
                    if ($column === 'whatsapp_message_id') {
                        $table->dropIndex(['whatsapp_message_id']);
                    }
                    $table->dropColumn($column);
                }
            }
        });
    }
};
