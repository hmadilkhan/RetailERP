<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Website item timing: product website pe sirf in waqton me dikhe (masalan 12:00–15:00).
 * day NULL = roz; 1 (Mon) … 7 (Sun) = sirf us din. Ek product ke ya sab rows NULL (roz)
 * ya sab din wale — din wale mode me jis din ki row nahi, us din poora din chhupa.
 * end_time <= start_time = aadhi raat ke paar (20:00–02:00).
 * Waqt ke bahar website_products.status 1 → 4 (ProductScheduleService, har minute cron).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('website_product_schedules')) {
            return;
        }

        Schema::create('website_product_schedules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('inventory_id');
            $table->unsignedTinyInteger('day')->nullable(); // NULL = every day, 1 = Mon … 7 = Sun
            $table->time('start_time');
            $table->time('end_time');
            $table->timestamps();

            $table->index('inventory_id');
            $table->index('company_id');
        });
    }

    public function down(): void
    {
        // timing ki wajah se chhupe items wapas website pe
        DB::table('website_products')->where('status', 4)->update(['status' => 1, 'updated_at' => now()]);
        Schema::dropIfExists('website_product_schedules');
    }
};
