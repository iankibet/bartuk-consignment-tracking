<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Containers under a BL, each with its own dates and status.
 * Charge-clock columns (remarshalling/storage start dates) come with CTS006.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('containers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bl_id')->constrained()->cascadeOnDelete();
            $table->string('container_number', 11);          // ISO 6346, e.g. CSQU3054383
            $table->string('size_type', 10)->nullable();     // 20GP, 40GP, 40HC, 20RF, 40RF, ...
            $table->string('seal_number', 50)->nullable();
            $table->decimal('gross_weight_kg', 10, 2)->nullable();
            $table->string('clearance_route', 10)->nullable(); // null: same as the BL
            $table->date('discharged_at')->nullable();       // discharge at Mombasa
            $table->date('railed_at')->nullable();           // loaded on SGR (ICD route)
            $table->date('arrived_icd_at')->nullable();      // arrival at ICD or CFS
            $table->unsignedSmallInteger('remarshalling_free_days')->nullable(); // null: the BL's
            $table->unsignedSmallInteger('storage_free_days')->nullable();
            $table->date('ready_for_loading_at')->nullable();
            $table->date('loaded_at')->nullable();
            $table->date('delivered_at')->nullable();
            $table->date('empty_returned_at')->nullable();
            $table->string('status', 30)->default('on_vessel')->index();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['bl_id', 'container_number']);
            $table->index('container_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('containers');
    }
};
