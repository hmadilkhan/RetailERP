<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Website Stock In / Out (WS.1): item website pe dikhta rahe magar "Out of stock" (Add to Cart band).
 * Item level — company ki saari websites pe ek jaisa; sirf haath se (products list ka "In stock" toggle).
 * Row na ho = in stock. Sabify API (ProductResource) "in_stock" bhejti hai, generateOrder out of stock
 * item ka order rokta hai. inventory_general / website_products nahi chhede — unlink / dobara link pe bhi yaad rahe.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('website_stock_status')) {
            return;
        }

        Schema::create('website_stock_status', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('inventory_id');
            $table->boolean('in_stock')->default(true);
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->timestamps();

            $table->unique('inventory_id');
            $table->index(['company_id', 'in_stock']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_stock_status');
    }
};
