<?php

namespace App\Services;

use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Sends files to people. Every PDF that leaves the system has a watermark saying who took
 * it and when; the stored file itself is never changed.
 */
class ControlledCopies
{
    public function __construct(protected PdfStamper $stamper) {}

    /**
     * Shown in the browser instead of saved.
     *
     * @param  string  $reader  Who is opening it, for the watermark.
     */
    public function preview(Document $document, string $reader, ?DocumentVersion $version = null): StreamedResponse
    {
        $headers = ['X-Content-Type-Options' => 'nosniff'];

        if (($version ?? $document)->previewKind() === 'text') {
            // Never let an uploaded HTML or script file run on this site.
            $headers['Content-Type'] = 'text/plain; charset=UTF-8';
        }

        return $this->send($document, $version, "viewed by {$reader}", HeaderUtils::DISPOSITION_INLINE, $headers);
    }

    public function download(Document $document, string $reader, ?DocumentVersion $version = null): StreamedResponse
    {
        return $this->send($document, $version, "downloaded by {$reader}", HeaderUtils::DISPOSITION_ATTACHMENT);
    }

    /**
     * How to name somebody in a watermark, which can only show Latin letters.
     */
    public static function readerName(User $user): string
    {
        return mb_convert_encoding(mb_convert_encoding($user->name, 'Windows-1252', 'UTF-8'), 'UTF-8', 'Windows-1252') === $user->name
            ? $user->name
            : $user->email;
    }

    /**
     * What to add to the end of the file to watermark it. Empty for files that aren't PDFs,
     * and for the odd PDF that can't be read, which people still have to be able to open.
     */
    public function watermark(Document $document, string $action, ?DocumentVersion $version = null): string
    {
        $file = $version ?? $document;

        if ($file->mime_type !== 'application/pdf') {
            return '';
        }

        try {
            return $this->stamper->stamp(
                Storage::disk('local')->path($file->path),
                $this->heading($document, $version),
                "Uncontrolled copy - {$action}, ".now()->format('j M Y'),
            );
        } catch (Throwable $exception) {
            Log::warning("Sent document {$document->id} without a watermark: {$exception->getMessage()}", ['path' => $file->path]);

            return '';
        }
    }

    protected function heading(Document $document, ?DocumentVersion $version): string
    {
        return match (true) {
            $document->isObsolete() => 'OBSOLETE',
            ! ($version ?? $document)->isApproved() => 'NOT APPROVED',
            $version !== null => 'SUPERSEDED',
            default => 'UNCONTROLLED COPY',
        };
    }

    /**
     * @param  array<string, string>  $headers
     */
    protected function send(Document $document, ?DocumentVersion $version, string $action, string $disposition, array $headers = []): StreamedResponse
    {
        $disk = Storage::disk('local');
        $path = ($version ?? $document)->path;
        $name = str_replace(['/', '\\'], '-', $version ? $version->fileName() : $document->original_name);

        abort_unless($disk->exists($path), 404);

        $watermark = $this->watermark($document, $action, $version);

        if ($watermark === '') {
            return $disk->response($path, $name, $headers, $disposition);
        }

        return response()->stream(function () use ($disk, $path, $watermark) {
            $file = $disk->readStream($path);
            fpassthru($file);
            fclose($file);
            echo $watermark;
        }, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Length' => (string) ($disk->size($path) + strlen($watermark)),
            'Content-Disposition' => HeaderUtils::makeDisposition($disposition, $name, str_replace('%', '', Str::ascii($name))),
            ...$headers,
        ]);
    }
}
