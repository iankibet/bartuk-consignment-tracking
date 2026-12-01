<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BL categories (by cargo type) and their preset charges. Picking a preset
 * fills a BL charge; a new charge typed on a BL is saved to its category
 * so it shows in the list next time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bl_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('charge_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bl_category_id')->constrained()->cascadeOnDelete();
            $table->string('authority', 30)->default('kpa'); // payable to
            $table->string('name');
            $table->decimal('amount', 14, 2)->default(0);     // default amount; editable per BL
            $table->string('currency', 3)->default('KES');
            $table->boolean('is_active')->default(true);
            $table->string('source', 10)->default('preset');  // preset (set up by staff) | custom (saved from a BL)
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['bl_category_id', 'authority', 'name']);
        });

        Schema::table('bls', function (Blueprint $table) {
            $table->foreignId('bl_category_id')->nullable()->after('client_id')->constrained()->nullOnDelete();
        });

        Schema::table('bl_charges', function (Blueprint $table) {
            $table->foreignId('charge_template_id')->nullable()->after('container_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bl_charges', fn (Blueprint $table) => $table->dropConstrainedForeignId('charge_template_id'));
        Schema::table('bls', fn (Blueprint $table) => $table->dropConstrainedForeignId('bl_category_id'));
        Schema::dropIfExists('charge_templates');
        Schema::dropIfExists('bl_categories');
    }
};
