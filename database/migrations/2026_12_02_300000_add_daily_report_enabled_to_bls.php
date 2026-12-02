<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The daily status report is switched on per BL; off unless staff turn it on. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bls', function (Blueprint $table) {
            $table->boolean('daily_report_enabled')->default(false)->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('bls', function (Blueprint $table) {
            $table->dropColumn('daily_report_enabled');
        });
    }
};
