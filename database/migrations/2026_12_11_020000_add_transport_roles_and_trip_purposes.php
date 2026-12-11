<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transport_locations', function (Blueprint $table): void {
            $table->json('roles')->nullable();
        });
        Schema::table('container_movements', function (Blueprint $table): void {
            $table->string('purpose', 25)->nullable();
        });

        DB::table('transport_locations')->select('id', 'type')->chunkById(500, function ($locations): void {
            foreach ($locations as $location) {
                DB::table('transport_locations')->where('id', $location->id)->update(['roles' => json_encode([$location->type], JSON_THROW_ON_ERROR)]);
            }
        });

        foreach (['yard' => 'yard_transfer', 'client_site' => 'delivery', 'return_depot' => 'empty_return'] as $type => $purpose) {
            DB::table('container_movements')->whereIn('destination_id', DB::table('transport_locations')->where('type', $type)->select('id'))
                ->update(['purpose' => $purpose]);
        }
    }

    public function down(): void
    {
        Schema::table('container_movements', fn (Blueprint $table) => $table->dropColumn('purpose'));
        Schema::table('transport_locations', fn (Blueprint $table) => $table->dropColumn('roles'));
    }
};
