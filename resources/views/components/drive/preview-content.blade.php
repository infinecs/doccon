@props(['document', 'version' => null])

{{-- Shows the document's current content, or the given version's. --}}
@php
    $previewKind = ($version ?? $document)->previewKind();
    $canDownload = auth()->user()->can('download', $document);
    $previewUrl = $version ? route('documents.versions.preview', [$document, $version]) : route('documents.preview', $document);

    if ($previewKind === 'pdf' && ! $canDownload) {
        // Hides the browser's own save and print buttons. It can't stop somebody determined.
        $previewUrl .= '#toolbar=0';
    }
@endphp

<div class="min-h-0 flex-1 overflow-auto bg-gray-100">
    @if ($previewKind === 'image')
        <div class="flex h-full items-center justify-center p-4">
            <img src="{{ $previewUrl }}" class="max-h-full max-w-full object-contain" alt="{{ $document->original_name }}">
        </div>
    @elseif ($previewKind === 'pdf' || $previewKind === 'text')
        <iframe src="{{ $previewUrl }}" class="h-full w-full bg-white" title="{{ $document->original_name }}"></iframe>
    @elseif ($previewKind === 'docx')
        <div class="h-full overflow-auto bg-white p-6">
            <p class="mb-3 text-xs text-gray-400">Formatting isn't preserved &mdash; showing text content only.</p>
            <pre class="whitespace-pre-wrap break-words font-sans text-sm text-gray-800">{{ $document->previewText($version) ?? "Couldn't read this file's contents." }}</pre>
        </div>
    @else
        <div class="flex h-full flex-col items-center justify-center gap-3 p-8 text-center">
            <svg class="size-12 text-gray-300" viewBox="0 0 24 24" fill="currentColor"><path fill-rule="evenodd" d="M5.625 1.5H9.75a3.75 3.75 0 0 1 3.75 3.75V9h1.875A2.625 2.625 0 0 1 18 11.625v9.375a1.5 1.5 0 0 1-1.5 1.5H5.625a1.5 1.5 0 0 1-1.5-1.5V3a1.5 1.5 0 0 1 1.5-1.5Z" clip-rule="evenodd" /></svg>
            <p class="text-sm text-gray-500">Preview isn't available for this file type. {{ $canDownload ? 'Download it to view it.' : 'Ask the team it belongs to for a copy.' }}</p>
        </div>
    @endif
</div>
