<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// AI Sales Assistant (AI.1): company-wise on / off, kin users ko access, aur chats.
// Koi row na ho = assistant band (kisi company pe asar nahi).
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ai_assistant_settings')) {
            Schema::create('ai_assistant_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id')->unique();
                $table->boolean('enabled')->default(false);
                // Sales ki tareekh ka default: receipt = sales_receipts.date, opening = shift (sales_opening.date)
                $table->string('date_basis', 10)->default('receipt');
                // Din bhar ki model calls (NULL = config ai_assistant.daily_calls)
                $table->unsignedInteger('daily_calls')->nullable();
                // Business kya karta hai (laundry, restaurant, wholesale…) — prompt me jata hai, taake mashware usi hisaab se hon
                $table->string('business_note', 500)->nullable();
                $table->unsignedBigInteger('enabled_by')->nullable();
                $table->timestamp('enabled_at')->nullable();
                $table->timestamps();
            });
        }

        // Admin / Sub-Admin (roles 2 / 17) ko hamesha access; baaqi users sirf jinhe yahan diya gaya
        if (!Schema::hasTable('ai_assistant_users')) {
            Schema::create('ai_assistant_users', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id');
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('granted_by')->nullable();
                $table->timestamps();
                $table->unique(['company_id', 'user_id']);
            });
        }

        if (!Schema::hasTable('ai_conversations')) {
            Schema::create('ai_conversations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id');
                $table->unsignedBigInteger('user_id');
                // Model API ki wire shape me, byte-by-byte wapas jati hai — JSON column nahi (MySQL keys ka order badalta hai)
                $table->longText('messages');
                $table->json('state')->nullable();
                $table->unsignedInteger('turns')->default(0);
                $table->timestamp('ended_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'ended_at']);
                $table->index(['company_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_conversations');
        Schema::dropIfExists('ai_assistant_users');
        Schema::dropIfExists('ai_assistant_settings');
    }
};
