<?php

namespace App\Rules;

use App\Services\PdfStamper;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * An uploaded file that's really a PDF, and not a copy that was watermarked here.
 */
class PdfFile implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            return;
        }

        $name = $value->getClientOriginalName();

        if (Str::lower(pathinfo($name, PATHINFO_EXTENSION)) !== 'pdf' || ! $this->hasPdfContent($value)) {
            $fail("\"{$name}\" isn't a PDF. Save it as a PDF first, then upload that.");
        } elseif (app(PdfStamper::class)->isStamped($value->getRealPath())) {
            $fail("\"{$name}\" is a watermarked copy that was downloaded from here. Upload the original PDF instead.");
        }
    }

    protected function hasPdfContent(UploadedFile $file): bool
    {
        // Livewire goes by the name when it doesn't recognize a file, so look inside. The
        // marker may come after a little junk.
        return str_contains((string) file_get_contents($file->getRealPath(), length: 1024), '%PDF-');
    }
}
