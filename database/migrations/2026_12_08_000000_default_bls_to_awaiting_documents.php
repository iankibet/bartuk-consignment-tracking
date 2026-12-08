<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->changeDefault('awaiting_documents');

        DB::transaction(function (): void {
            $intakeEvents = DB::table('status_events')
                ->where('subject_type', 'App\\Models\\Bl')
                ->where('field', 'status')
                ->whereNull('from_value')
                ->where('to_value', 'docs_received')
                ->where('remarks', 'BL added');

            // Correct BLs still at the intake default with no status change or receipt activity.
            DB::table('bls')
                ->where('status', 'docs_received')
                ->whereIn('id', (clone $intakeEvents)->select('subject_id'))
                ->whereNotExists(function (Builder $query): void {
                    $query->select('id')->from('documents')->whereColumn('bl_id', 'bls.id');
                })
                ->whereNotExists(function (Builder $query): void {
                    $query->select('id')->from('status_events')
                        ->where('subject_type', 'App\\Models\\Bl')
                        ->whereColumn('subject_id', 'bls.id')
                        ->where(function (Builder $query): void {
                            $query->whereIn('field', ['document_uploaded', 'document_deleted'])
                                ->orWhere(fn (Builder $query) => $query->where('field', 'status')->whereNotNull('from_value'));
                        });
                })
                ->select('id')
                ->chunkById(500, function ($bls) use ($intakeEvents): void {
                    $ids = $bls->pluck('id');
                    DB::table('bls')->whereIn('id', $ids)->update(['status' => 'awaiting_documents']);
                    (clone $intakeEvents)->whereIn('subject_id', $ids)->update(['to_value' => 'awaiting_documents']);
                });
        });
    }

    public function down(): void
    {
        $this->changeDefault('docs_received');

        DB::transaction(function (): void {
            DB::table('bls')->where('status', 'awaiting_documents')->update(['status' => 'docs_received']);

            foreach (['from_value', 'to_value'] as $column) {
                DB::table('status_events')->where('subject_type', 'App\\Models\\Bl')
                    ->where('field', 'status')->where($column, 'awaiting_documents')->update([$column => 'docs_received']);
            }
        });
    }

    private function changeDefault(string $status): void
    {
        Schema::table('bls', function (Blueprint $table) use ($status): void {
            $table->string('status', 30)->default($status)->change();
        });
    }
};
