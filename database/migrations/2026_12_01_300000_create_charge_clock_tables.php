<?php

use App\Models\PublicHoliday;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Charge clock: admin settings, public holidays, and the computed
 * remarshalling/storage start dates on containers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('public_holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('name');
            // true: the same day and month every year (e.g. Jamhuri Day, 12 Dec)
            $table->boolean('is_recurring')->default(false);
            $table->timestamps();

            $table->unique(['date', 'name']);
        });

        // Kenya's fixed-date holidays repeat every year; moveable ones (Easter, Idd) are added by admins.
        DB::table('public_holidays')->insert(collect(PublicHoliday::KENYA_FIXED)->map(fn (string $name, string $monthDay) => [
            'date' => "2026-{$monthDay}", 'name' => $name, 'is_recurring' => true, 'created_at' => now(), 'updated_at' => now(),
        ])->values()->all());

        Schema::table('containers', function (Blueprint $table) {
            $table->date('remarshalling_starts_on')->nullable()->after('storage_free_days');
            $table->date('storage_starts_on')->nullable()->after('remarshalling_starts_on');
            // the start date we last warned staff about, so each warning goes out once
            $table->date('remarshalling_alerted_for')->nullable()->after('storage_starts_on');
            $table->date('storage_alerted_for')->nullable()->after('remarshalling_alerted_for');
        });
    }

    public function down(): void
    {
        Schema::table('containers', function (Blueprint $table) {
            $table->dropColumn(['remarshalling_starts_on', 'storage_starts_on', 'remarshalling_alerted_for', 'storage_alerted_for']);
        });
        Schema::dropIfExists('public_holidays');
        Schema::dropIfExists('settings');
    }
};
