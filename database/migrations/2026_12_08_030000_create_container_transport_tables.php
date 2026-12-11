<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trucks', function (Blueprint $table): void {
            $table->id();
            $table->string('registration', 30)->unique();
            $table->string('transporter');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('transport_locations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('type', 30);
            $table->string('address', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('container_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('container_id')->constrained()->cascadeOnDelete();
            $table->foreignId('truck_id')->constrained()->restrictOnDelete();
            $table->foreignId('origin_id')->constrained('transport_locations')->restrictOnDelete();
            $table->foreignId('destination_id')->constrained('transport_locations')->restrictOnDelete();
            $table->string('driver')->nullable();
            $table->dateTime('eta_at')->nullable();
            $table->dateTime('departed_at')->nullable();
            $table->dateTime('arrived_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('dispatch_note', 1000)->nullable();
            $table->timestamps();

            $table->index(['container_id', 'departed_at', 'id']);
            $table->index(['destination_id', 'arrived_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('container_movements');
        Schema::dropIfExists('transport_locations');
        Schema::dropIfExists('trucks');
    }
};
