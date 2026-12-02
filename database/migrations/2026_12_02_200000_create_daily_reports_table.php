<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The daily consignment status report sent for each open BL: what was sent,
 * to whom, and a snapshot of the data so it can be reopened later exactly as sent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bl_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->date('report_date');
            $table->string('status', 20); // sent | skipped (no recipients) | failed
            $table->json('sent_to')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->json('snapshot');
            $table->text('error')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete(); // null = the daily schedule
            $table->timestamps();

            $table->index(['bl_id', 'report_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_reports');
    }
};
