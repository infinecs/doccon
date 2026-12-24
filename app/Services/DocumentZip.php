<?php

namespace App\Services;

use App\Models\Document;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/**
 * A zip of documents to download, each PDF watermarked for whoever is downloading it.
 */
class DocumentZip
{
    protected ZipArchive $zip;

    protected string $path;

    /** @var array<int, string> Watermarked copies, which have to exist until the zip is written. */
    protected array $copies = [];

    public function __construct(protected string $reader)
    {
        $this->path = $this->temporaryPath('zip');
        $this->zip = new ZipArchive;
        $result = $this->zip->open($this->path, ZipArchive::CREATE);

        abort_unless($result === true, 500, "Could not create zip archive (error code {$result}).");

        if (! app()->runningInConsole()) {
            // Watermarking a big folder can take longer than one page normally may.
            set_time_limit(300);
        }
    }

    public function addFolder(string $path): void
    {
        $this->zip->addEmptyDir($path);
    }

    /**
     * Files missing from storage are left out.
     */
    public function addDocument(Document $document, string $entry): void
    {
        $disk = Storage::disk('local');

        if (! $disk->exists($document->path)) {
            return;
        }

        $file = $disk->path($document->path);
        $watermark = app(ControlledCopies::class)->watermark($document, "downloaded by {$this->reader}");

        if ($watermark !== '') {
            $copy = $this->temporaryPath('pdf');
            $this->copies[] = $copy;

            abort_unless(copy($file, $copy) && file_put_contents($copy, $watermark, FILE_APPEND) !== false, 500, 'Could not prepare the files for download.');

            $file = $copy;
        }

        $this->zip->addFile($file, $entry);
    }

    public function download(string $name): BinaryFileResponse
    {
        $written = $this->zip->close();
        $this->removeCopies();

        abort_unless($written && file_exists($this->path), 500, 'Zip archive was not written.');

        return response()->download($this->path, $name)->deleteFileAfterSend(true);
    }

    protected function temporaryPath(string $extension): string
    {
        $directory = storage_path('app/tmp');

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        return $directory.'/'.Str::uuid().'.'.$extension;
    }

    protected function removeCopies(): void
    {
        foreach ($this->copies as $copy) {
            @unlink($copy);
        }

        $this->copies = [];
    }

    public function __destruct()
    {
        $this->removeCopies();
    }
}
