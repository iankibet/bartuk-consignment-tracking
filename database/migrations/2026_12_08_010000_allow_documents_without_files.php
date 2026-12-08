<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->setFileColumnsNullable(true);
    }

    public function down(): void
    {
        if (DB::table('documents')->whereNull('path')->exists()) {
            throw new RuntimeException('Cannot roll back while documents without files are recorded.');
        }

        $this->setFileColumnsNullable(false);
    }

    private function setFileColumnsNullable(bool $nullable): void
    {
        Schema::table('documents', function (Blueprint $table) use ($nullable): void {
            $table->string('disk', 30)->nullable($nullable)->change();
            $table->string('path')->nullable($nullable)->change();
            $table->string('original_name')->nullable($nullable)->change();
        });
    }
};
