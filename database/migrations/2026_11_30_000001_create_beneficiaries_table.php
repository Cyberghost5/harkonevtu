<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('beneficiaries')) {
            Schema::create('beneficiaries', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('service_type', 30)->default('airtime'); // airtime, data, etc.
                $table->string('network', 30)->nullable();             // mtn, airtel, glo, etisalat
                $table->string('phone', 20);
                $table->string('name', 100)->nullable();
                $table->timestamps();

                $table->index(['user_id', 'service_type']);
                $table->unique(['user_id', 'service_type', 'phone']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('beneficiaries');
    }
};
