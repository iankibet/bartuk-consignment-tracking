<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bls', function (Blueprint $table): void {
            $table->string('clearance_route', 10)->nullable()->change();
            $table->foreignId('delivery_location_id')->nullable()->constrained('transport_locations')->restrictOnDelete();
            $table->foreignId('pickup_location_id')->nullable()->constrained('transport_locations')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        DB::table('bls')->whereNull('clearance_route')->update(['clearance_route' => 'icd']);

        Schema::table('bls', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('delivery_location_id');
            $table->dropConstrainedForeignId('pickup_location_id');
            $table->string('clearance_route', 10)->default('icd')->change();
        });
    }
};
