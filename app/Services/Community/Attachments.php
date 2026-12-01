<?php

namespace App\Services\Community;

use App\Models\Community\Answer;
use App\Models\Community\Attachment;
use App\Models\Community\Post;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Images and PDFs on posts and answers. Files live on a private disk and are
 * only reachable through short-lived signed URLs handed to people who can
 * already see the post. Photos are re-encoded to drop EXIF data (GPS, device)
 * so a file can't unmask an alias.
 */
class Attachments
{
    public const MAX_FILES = 5;

    public const MAX_KB = 10 * 1024;

    public const TYPES = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf'];

    public const URL_MINUTES = 60;

    public const MAX_PIXELS = 40_000_000;

    /**
     * Validate `files[]` from the request, counting what the item already has.
     *
     * @return array<int, UploadedFile>
     */
    public static function fromRequest(int $existing = 0): array
    {
        $files = array_values(array_filter((array) request()->file('files', [])));
        if ($files === []) {
            return [];
        }

        $validator = Validator::make(['files' => $files], [
            'files' => ['array', 'max:'.max(self::MAX_FILES - $existing, 0)],
            'files.*' => [File::types(self::TYPES)->max(self::MAX_KB)],
        ], [
            'files.max' => 'You can attach up to '.self::MAX_FILES.' files.',
            'files.*.mimes' => 'Attach images (JPG, PNG, GIF, WebP) or PDFs.',
            'files.*.max' => 'Each file must be 10 MB or smaller.',
        ]);
        if ($validator->fails()) {
            // ShForm shows errors by field name, so report them all on `files`.
            throw ValidationException::withMessages(['files' => $validator->errors()->first()]);
        }
        foreach ($files as $file) {
            if ($file->getMimeType() === 'application/pdf' && ! str_starts_with((string) file_get_contents($file->getRealPath(), length: 5), '%PDF-')) {
                throw ValidationException::withMessages(['files' => "“{$file->getClientOriginalName()}” isn’t a readable PDF."]);
            }
        }

        return $files;
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    public static function store(User $user, Post|Answer $item, array $files): void
    {
        $disk = config('filesystems.community_disk');
        $postId = $item instanceof Post ? $item->id : $item->post_id;

        foreach ($files as $file) {
            $mime = (string) $file->getMimeType();
            $image = str_starts_with($mime, 'image/');
            $contents = $image ? self::cleanImage($file, $mime) : null;
            $path = $postId.'/'.Str::uuid().'.'.($file->guessExtension() ?: 'bin');

            $contents === null
                ? Storage::disk($disk)->putFileAs(dirname($path), $file, basename($path))
                : Storage::disk($disk)->put($path, $contents);

            $size = $image ? @getimagesizefromstring($contents ?? (string) file_get_contents($file->getRealPath())) : false;
            Attachment::query()->create([
                'user_id' => $user->id,
                'attachable_type' => $item instanceof Post ? 'post' : 'answer',
                'attachable_id' => $item->id,
                'post_id' => $postId,
                'disk' => $disk,
                'path' => $path,
                'original_name' => Str::limit(self::safeName($file->getClientOriginalName()), 200, ''),
                'mime' => $mime,
                'size' => $contents !== null ? strlen($contents) : $file->getSize(),
                'width' => $size[0] ?? null,
                'height' => $size[1] ?? null,
            ]);
        }
    }

    /** @return Collection<int, Attachment> */
    public static function forPost(Post $post): Collection
    {
        return Attachment::query()->where('post_id', $post->id)->orderBy('id')->get();
    }

    /** @return array<string, mixed> */
    public static function present(Attachment $attachment): array
    {
        return [
            'id' => $attachment->id,
            'name' => $attachment->original_name,
            'mime' => $attachment->mime,
            'size' => $attachment->size,
            'image' => $attachment->isImage(),
            'width' => $attachment->width,
            'height' => $attachment->height,
            'url' => URL::temporarySignedRoute('community.attachment', now()->addMinutes(self::URL_MINUTES), ['attachment' => $attachment->id]),
        ];
    }

    public static function delete(Attachment $attachment): void
    {
        rescue(fn () => Storage::disk($attachment->disk)->delete($attachment->path), report: false);
        $attachment->delete();
    }

    /**
     * Re-encode a still image without its metadata, upright. GIFs are kept as
     * they are (re-encoding would drop animation; they carry no EXIF). Returns
     * null to store the original bytes.
     */
    private static function cleanImage(UploadedFile $file, string $mime): ?string
    {
        if ($mime === 'image/gif') {
            return null;
        }
        // Refuse decompression bombs before decoding: a small file can expand to gigabytes of pixels.
        $dimensions = @getimagesize($file->getRealPath());
        if (! $dimensions || $dimensions[0] * $dimensions[1] > self::MAX_PIXELS) {
            throw ValidationException::withMessages(['files' => "“{$file->getClientOriginalName()}” is too large an image."]);
        }
        try {
            if (class_exists(\Imagick::class)) {
                $image = new \Imagick($file->getRealPath());
                $image->autoOrient();
                $image->stripImage();

                return $image->getImageBlob();
            }
            if (function_exists('imagecreatefromstring')) {
                return self::cleanWithGd($file, $mime);
            }
        } catch (Throwable) {
            throw ValidationException::withMessages(['files' => "“{$file->getClientOriginalName()}” couldn’t be read as an image."]);
        }

        return null;
    }

    private static function cleanWithGd(UploadedFile $file, string $mime): ?string
    {
        $image = imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $image) {
            throw ValidationException::withMessages(['files' => "“{$file->getClientOriginalName()}” couldn’t be read as an image."]);
        }
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $angle = [3 => 180, 6 => -90, 8 => 90][@exif_read_data($file->getRealPath())['Orientation'] ?? 1] ?? 0;
            if ($angle) {
                $image = imagerotate($image, $angle, 0);
            }
        }
        imagesavealpha($image, true);
        ob_start();
        match ($mime) {
            'image/png' => imagepng($image),
            'image/webp' => imagewebp($image, null, 90),
            default => imagejpeg($image, null, 90),
        };

        return (string) ob_get_clean();
    }

    private static function safeName(string $name): string
    {
        $name = preg_replace('/[^\pL\pN ._()-]+/u', '_', $name) ?? 'file';

        return trim($name, ' ._') ?: 'file';
    }
}
