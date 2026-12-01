<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bills of lading and what they hang off: shipping lines and voyages, plus a
 * status history shared by BLs and (later) containers.
 * See the Kaziflow CTS doc "Data model & ERD".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipping_lines', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('code', 20)->nullable()->unique();
            // Only a suggestion pre-filled on new BLs; free days are entered per BL.
            $table->unsignedSmallInteger('default_free_days')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // A vessel call, shared by every BL on it: set ETA/ATA once here.
        Schema::create('voyages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipping_line_id')->nullable()->constrained()->nullOnDelete();
            $table->string('vessel_name');
            $table->string('voyage_number', 50);
            $table->string('port_of_loading')->nullable();
            $table->date('eta')->nullable();
            $table->date('ata')->nullable();
            $table->dateTime('berthed_at')->nullable();
            $table->string('source', 30)->default('manual'); // manual | shipping_line_api (later)
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['vessel_name', 'voyage_number']);
        });

        Schema::create('bls', function (Blueprint $table) {
            $table->id();
            $table->string('bl_number', 50)->unique();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('shipping_line_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('voyage_id')->nullable()->constrained()->nullOnDelete();
            $table->string('mode', 10)->default('sea');            // sea | air
            $table->string('clearance_route', 10)->default('icd');  // icd | cfs | direct
            $table->string('cfs_name')->nullable();
            $table->string('consignee')->nullable();
            $table->string('supplier_name')->nullable();
            $table->text('goods_description')->nullable();
            $table->string('hs_code', 20)->nullable();
            $table->string('idf_number', 50)->nullable();
            $table->string('entry_number', 50)->nullable();
            $table->date('entry_lodged_at')->nullable();
            $table->date('delivery_order_received_at')->nullable();
            $table->date('eta_override')->nullable();              // when the BL's documents differ from the voyage
            $table->date('released_at')->nullable();               // set from authority releases (CTS007)
            $table->string('kpa_charges_status', 20)->default('not_assessed'); // CTS007
            $table->unsignedSmallInteger('remarshalling_free_days')->nullable();
            $table->unsignedSmallInteger('storage_free_days')->nullable();
            $table->string('status', 30)->default('docs_received')->index();
            $table->date('allocated_at')->nullable();              // when the client handed the BL to us
            $table->date('closed_at')->nullable();
            $table->text('notes')->nullable();
            $table->string('source', 30)->default('manual');
            $table->timestamp('last_synced_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['client_id', 'status']);
        });

        // History of status, location and date changes on BLs and containers.
        Schema::create('status_events', function (Blueprint $table) {
            $table->id();
            $table->morphs('subject');
            $table->string('field', 50);           // status, location, or a date field
            $table->string('from_value')->nullable();
            $table->string('to_value')->nullable();
            $table->dateTime('occurred_at');       // when it happened on the ground
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('remarks')->nullable();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('status_events');
        Schema::dropIfExists('bls');
        Schema::dropIfExists('voyages');
        Schema::dropIfExists('shipping_lines');
    }
};
