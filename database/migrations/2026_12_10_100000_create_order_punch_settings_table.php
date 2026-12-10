<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Order Punch: super admin jis company pe on kare, sirf usi ke menu me page dikhe.
// Koi row na ho = band (kisi company pe asar nahi).
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('order_punch_settings')) {
            Schema::create('order_punch_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id')->unique();
                $table->boolean('enabled')->default(false);
                $table->unsignedBigInteger('enabled_by')->nullable();
                $table->timestamp('enabled_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_punch_settings');
    }
};
