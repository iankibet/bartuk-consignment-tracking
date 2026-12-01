<?php

namespace App\Http\Controllers\Community;

use App\Http\Controllers\Controller;
use App\Models\Community\Attachment;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves a community attachment. A file download, so a plain route rather than
 * a Stream: <img> and <a> can't send bearer tokens. Access is the signed URL,
 * which Present only issues to people who can see the post (and expires).
 */
class AttachmentController extends Controller
{
    public function show(Attachment $attachment): StreamedResponse
    {
        $disposition = $attachment->isImage() || $attachment->mime === 'application/pdf' ? 'inline' : 'attachment';

        return Storage::disk($attachment->disk)->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
            'Cache-Control' => 'private, max-age='.(60 * 30),
        ], $disposition);
    }
}
