<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bl_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bl_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();

            $table->index(['bl_id', 'id']);
        });

        DB::table('department_permissions')->where('module', 'bls')->eachById(function (object $grant): void {
            $blPermissions = json_decode($grant->permissions ?? '[]', true) ?: [];
            if (! in_array('view', $blPermissions, true)) {
                return;
            }

            $permissions = ['list'];
            if (in_array('update', $blPermissions, true)) {
                $permissions = [...$permissions, 'create', 'update'];
            }
            if (in_array('delete', $blPermissions, true)) {
                $permissions[] = 'delete';
            }

            DB::table('department_permissions')->updateOrInsert(
                ['department_id' => $grant->department_id, 'module' => 'bl_notes'],
                fn (bool $exists) => $exists ? [] : [
                    'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
                ],
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bl_notes');
        DB::table('department_permissions')->where('module', 'bl_notes')->delete();
    }
};
