<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clearance on a BL: which authorities must release it, the charges to pay
 * (KPA and others), and issues/holds raised along the way.
 */
return new class extends Migration
{
    public function up(): void
    {
        // one row per authority that must release this BL (chosen per BL)
        Schema::create('authority_releases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bl_id')->constrained()->cascadeOnDelete();
            $table->string('authority', 30);
            $table->date('released_at')->nullable();
            $table->string('reference', 100)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['bl_id', 'authority']);
        });

        Schema::create('bl_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bl_id')->constrained()->cascadeOnDelete();
            $table->foreignId('container_id')->nullable()->constrained()->nullOnDelete(); // when charged per container
            $table->string('authority', 30)->default('kpa'); // kpa, shipping_line, kra, cfs, other
            $table->string('description');
            $table->decimal('amount', 14, 2);
            $table->string('currency', 3)->default('KES');
            $table->string('status', 20)->default('assessed'); // assessed | paid
            $table->date('paid_at')->nullable();
            $table->string('receipt_number', 100)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['bl_id', 'authority']);
        });

        Schema::create('issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bl_id')->constrained()->cascadeOnDelete();
            $table->foreignId('container_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20)->default('issue'); // hold | query | documents | issue
            $table->string('title');
            $table->text('details')->nullable();
            $table->string('status', 20)->default('open')->index(); // open | resolved
            $table->dateTime('raised_at');
            $table->foreignId('raised_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('resolution')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issues');
        Schema::dropIfExists('bl_charges');
        Schema::dropIfExists('authority_releases');
    }
};
