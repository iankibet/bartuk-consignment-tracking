<?php

namespace App\Streams\Ops;

use App\Models\Bl;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

#[Permission('bl_notes')]
class BlNotesStream extends Stream
{
    #[Permission('bl_notes.list')]
    public function list(?int $blId = null): Response
    {
        return $this->bl($blId)->internalNotes()->getQuery()
            ->visibleTo(auth()->user())
            ->with('author:id,name')
            ->tableResponse(['body'])
            ->header('Cache-Control', 'private, no-store');
    }

    /** @return array{status: string, note_id: int} */
    #[Permission('bl_notes.create')]
    public function create(): array
    {
        $bl = $this->bl();
        $body = $this->validatedBody();

        return DB::transaction(function () use ($bl, $body): array {
            $note = $bl->internalNotes()->create(['body' => $body, 'author_id' => auth()->id()]);
            ShRepository::storeLog('bl_internal_note_created', "Added internal note #{$note->id} to BL {$bl->bl_number}", $bl);

            return ['status' => 'success', 'note_id' => $note->id];
        });
    }

    /** @return array{status: string} */
    #[Permission('bl_notes.update')]
    public function update(): array
    {
        $bl = $this->bl();

        return DB::transaction(function () use ($bl): array {
            $note = $bl->internalNotes()->visibleTo(auth()->user())->lockForUpdate()->findOrFail(request()->integer('id'));
            abort_unless($note->author_id === auth()->id(), 403);

            $note->body = $this->validatedBody();
            if ($note->isDirty('body')) {
                $note->edited_at = now();
                $note->save();
                ShRepository::storeLog('bl_internal_note_updated', "Edited internal note #{$note->id} on BL {$bl->bl_number}", $bl);
            }

            return ['status' => 'success'];
        }, attempts: 3);
    }

    /** @return array{status: string, message: string} */
    #[Permission('bl_notes.delete')]
    public function destroy(): array
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
        $bl = $this->bl();

        return DB::transaction(function () use ($bl): array {
            $note = $bl->internalNotes()->visibleTo(auth()->user())->lockForUpdate()->findOrFail(request()->integer('id'));
            $note->delete();
            ShRepository::storeLog('bl_internal_note_deleted', "Removed internal note #{$note->id} from BL {$bl->bl_number}", $bl);

            return ['status' => 'success', 'message' => 'Internal note removed'];
        }, attempts: 3);
    }

    private function bl(?int $id = null): Bl
    {
        abort_unless(auth()->user()?->isBackOffice(), 403);
        Gate::authorize('bls.view');

        return Bl::query()->visibleTo(auth()->user())->findOrFail($id ?? request()->integer('bl_id'));
    }

    private function validatedBody(): string
    {
        return Validator::validate(request()->all(), [
            'body' => ['required', 'string', 'max:5000'],
        ])['body'];
    }
}
