<?php

namespace App\Services;

use RuntimeException;

/**
 * Prints a watermark on every page of a PDF. It works out what has to be added to the end
 * of the file (an "incremental update"), so the original pages, links and bookmarks are
 * left exactly as they were and the stored file is never changed.
 */
class PdfStamper
{
    protected const MAX_DEPTH = 60;

    protected const MAX_PAGES = 5000;

    /** Far more than a page list or object table needs, so a damaged file can't use up all memory. */
    protected const MAX_STREAM_BYTES = 64 * 1024 * 1024;

    protected string $pdf = '';

    /** @var array<int, array{0: int, 1: int, 2: int}> Object number => [type, offset or container, generation or index] */
    protected array $xref = [];

    /** @var array<string, string> */
    protected array $trailer = [];

    protected bool $usesXrefStream = false;

    /** @var array<int, array<int, string>> Objects inside each object stream that was opened. */
    protected array $objectStreams = [];

    /**
     * What to append to the file to watermark it.
     *
     * @param  string  $heading  Large and faint across the middle of the page.
     * @param  string  $note  Small, along the bottom.
     *
     * @throws RuntimeException if the PDF is encrypted or can't be understood.
     */
    public function stamp(string $file, string $heading, string $note): string
    {
        $start = $this->open($file);

        if (isset($this->trailer['Encrypt'])) {
            throw new RuntimeException('The PDF is protected with a password.');
        }

        $size = max((int) ($this->trailer['Size'] ?? 0), $this->xref === [] ? 0 : max(array_keys($this->xref)) + 1);
        $catalog = $this->dict($this->resolve($this->trailer['Root'] ?? ''));
        $pages = [];
        $visited = [];
        $this->collectPages($catalog['Pages'] ?? '', [], $pages, $visited);

        if ($pages === []) {
            throw new RuntimeException('The PDF has no pages.');
        }

        $objects = [];
        $add = function (string $body) use (&$objects, &$size): string {
            $objects[$size] = [0, $body];

            return $size++.' 0 R';
        };

        $font = $add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');
        $faint = $add('<< /Type /ExtGState /ca 0.13 /CA 0.13 >>');
        $before = $add($this->streamObject("q\n"));
        $stamps = [];

        foreach ($pages as $number => $page) {
            $box = $this->numbers($page['CropBox'] ?? $page['MediaBox'] ?? '');
            $box = count($box) === 4 ? $box : [0, 0, 612, 792];
            $box = [min($box[0], $box[2]), min($box[1], $box[3]), max($box[0], $box[2]), max($box[1], $box[3])];
            $rotation = (((int) $this->resolve($page['Rotate'] ?? '0')) % 360 + 360) % 360;
            $key = implode(',', [...$box, $rotation]);
            $stamps[$key] ??= $add($this->streamObject($this->drawing($box, $rotation, $heading, $note)));

            $resources = $this->dict($this->resolve($page['Resources'] ?? '<< >>'));
            $resources['Font'] = $this->withEntry($resources['Font'] ?? '<< >>', 'DocStampFont', $font);
            $resources['ExtGState'] = $this->withEntry($resources['ExtGState'] ?? '<< >>', 'DocStampFaint', $faint);

            $contents = trim($page['Contents'] ?? '');
            $resolved = $contents === '' ? '' : ltrim($this->resolve($contents));
            // A page's content can be one stream or a list of them.
            $original = str_starts_with($resolved, '[') ? trim(substr(rtrim($resolved), 1, -1)) : $contents;

            $own = $page['own'];
            $own['Resources'] = $this->serialize($resources);
            $own['Contents'] = "[{$before} {$original} {$stamps[$key]}]";
            $objects[$number] = [$this->xref[$number][0] === 1 ? $this->xref[$number][2] : 0, $this->serialize($own)];
        }

        return $this->update($objects, $size, $start);
    }

    /**
     * Whether the file needs a password or restricts what can be done with it.
     */
    public function isEncrypted(string $file): bool
    {
        try {
            $this->open($file);
        } catch (RuntimeException) {
            return false;
        }

        return isset($this->trailer['Encrypt']);
    }

    /**
     * Whether the file is a copy that stamp() was used on.
     */
    public function isStamped(string $file): bool
    {
        return str_contains((string) file_get_contents($file), '/DocStampFont');
    }

    /**
     * Read where every object is. Returns the position of the newest cross-reference section.
     */
    protected function open(string $file): int
    {
        $this->pdf = (string) file_get_contents($file);
        $this->xref = $this->trailer = $this->objectStreams = [];

        if (! preg_match_all('/startxref\s+(\d+)/', substr($this->pdf, -2048), $matches)) {
            throw new RuntimeException('The PDF has no cross-reference table.');
        }

        $start = $offset = (int) end($matches[1]);
        $this->usesXrefStream = substr($this->pdf, $offset + strspn($this->pdf, " \t\r\n", $offset), 4) !== 'xref';
        $queue = [$offset];
        $seen = [];

        while ($queue !== []) {
            $offset = array_shift($queue);

            if (isset($seen[$offset])) {
                continue;
            }

            $seen[$offset] = true;
            $trailer = $this->readXref($offset);
            $this->trailer += $trailer;

            foreach (['XRefStm', 'Prev'] as $next) {
                if (isset($trailer[$next])) {
                    $queue[] = (int) $trailer[$next];
                }
            }
        }

        return $start;
    }

    /**
     * @return array<string, string> The section's trailer.
     */
    protected function readXref(int $offset): array
    {
        if ($offset >= strlen($this->pdf)) {
            throw new RuntimeException('The PDF is cut off.');
        }

        $position = $this->skipSpace($this->pdf, $offset);

        if (substr($this->pdf, $position, 4) === 'xref') {
            $position += 4;

            while (preg_match('/\G\s*(\d+)\s+(\d+)\s*/A', $this->pdf, $match, 0, $position)) {
                $position += strlen($match[0]);

                for ($i = 0; $i < (int) $match[2]; $i++) {
                    if (! preg_match('/\G\s*(\d{1,10})\s+(\d{1,5})\s+([nf])\s*/A', $this->pdf, $entry, 0, $position)) {
                        throw new RuntimeException('The PDF has a damaged cross-reference table.');
                    }

                    $position += strlen($entry[0]);
                    $this->xref[(int) $match[1] + $i] ??= [$entry[3] === 'n' ? 1 : 0, (int) $entry[1], (int) $entry[2]];
                }
            }

            $position = $this->skipSpace($this->pdf, $position);

            if (substr($this->pdf, $position, 7) !== 'trailer') {
                throw new RuntimeException('The PDF has no trailer.');
            }

            return $this->dict(substr($this->pdf, $position + 7, 65536));
        }

        if (! preg_match('/\G\d+\s+\d+\s+obj/A', $this->pdf, $match, 0, $position)) {
            throw new RuntimeException('The PDF has a damaged cross-reference table.');
        }

        [$dictionary, $data] = $this->readStream($position + strlen($match[0]));
        $widths = array_map('intval', $this->numbers($dictionary['W'] ?? ''));
        $index = array_map('intval', $this->numbers($dictionary['Index'] ?? '')) ?: [0, (int) ($dictionary['Size'] ?? 0)];
        $length = array_sum($widths);

        if (count($widths) !== 3 || $length < 1) {
            throw new RuntimeException('The PDF has a damaged cross-reference stream.');
        }

        $row = 0;

        foreach (array_chunk($index, 2) as [$first, $count]) {
            for ($i = 0; $i < $count && ($row + 1) * $length <= strlen($data); $i++, $row++) {
                $at = $row * $length;
                $fields = [];

                foreach ($widths as $width) {
                    $fields[] = $width === 0 ? null : array_reduce(str_split(substr($data, $at, $width)), fn (int $value, string $byte) => $value * 256 + ord($byte), 0);
                    $at += $width;
                }

                $this->xref[$first + $i] ??= [$fields[0] ?? 1, $fields[1] ?? 0, $fields[2] ?? 0];
            }
        }

        return $dictionary;
    }

    /**
     * @return array{0: array<string, string>, 1: string} The stream's dictionary and decoded data.
     */
    protected function readStream(int $position): array
    {
        $end = $this->valueEnd($this->pdf, $position);
        $dictionary = $this->dict(substr($this->pdf, $position, $end - $position));
        $position = $this->skipSpace($this->pdf, $end);

        if (substr($this->pdf, $position, 6) !== 'stream') {
            throw new RuntimeException('The PDF is missing a stream.');
        }

        $position += 6;
        $position += substr($this->pdf, $position, 2) === "\r\n" ? 2 : 1;
        $data = substr($this->pdf, $position, (int) $this->resolve($dictionary['Length'] ?? '0'));
        $filter = trim($this->resolve($dictionary['Filter'] ?? ''), " \t\r\n[]");

        if ($filter === '') {
            return [$dictionary, $data];
        }

        if ($filter !== '/FlateDecode') {
            throw new RuntimeException("The PDF uses {$filter} where it isn't supported.");
        }

        $data = @gzuncompress($data, self::MAX_STREAM_BYTES);

        if ($data === false) {
            throw new RuntimeException('The PDF has a damaged stream.');
        }

        $parameters = trim($this->resolve($dictionary['DecodeParms'] ?? ''), " \t\r\n[]");
        $parameters = str_starts_with($parameters, '<<') ? $this->dict($parameters) : [];

        return [$dictionary, (int) ($parameters['Predictor'] ?? 1) >= 10 ? $this->undoPrediction($data, (int) ($parameters['Columns'] ?? 1)) : $data];
    }

    protected function undoPrediction(string $data, int $columns): string
    {
        $previous = array_fill(0, $columns, 0);
        $result = '';

        foreach (str_split($data, $columns + 1) as $line) {
            $filter = ord($line[0]);
            $row = [];

            for ($i = 0; $i < strlen($line) - 1; $i++) {
                $left = $i > 0 ? $row[$i - 1] : 0;
                $corner = $i > 0 ? $previous[$i - 1] : 0;
                $up = $previous[$i];
                $row[$i] = (ord($line[$i + 1]) + match ($filter) {
                    0 => 0,
                    1 => $left,
                    2 => $up,
                    3 => intdiv($left + $up, 2),
                    4 => $this->paeth($left, $up, $corner),
                    default => throw new RuntimeException('The PDF has a damaged stream.'),
                }) & 255;
            }

            $result .= pack('C*', ...$row);
            $previous = $row + $previous;
        }

        return $result;
    }

    protected function paeth(int $left, int $up, int $corner): int
    {
        $estimate = $left + $up - $corner;
        $distances = [abs($estimate - $left), abs($estimate - $up), abs($estimate - $corner)];

        return [$left, $up, $corner][array_search(min($distances), $distances, true)];
    }

    /**
     * The value itself, following references to other objects.
     */
    protected function resolve(string $value, int $depth = 0): string
    {
        $value = trim($value);

        if (! preg_match('/^(\d+)\s+\d+\s+R$/', $value, $match)) {
            return $value;
        }

        if ($depth > self::MAX_DEPTH) {
            throw new RuntimeException('The PDF refers to itself.');
        }

        return $this->resolve($this->object((int) $match[1]), $depth + 1);
    }

    protected function object(int $number): string
    {
        [$type, $place, $index] = $this->xref[$number] ?? [0, 0, 0];

        if ($type === 1) {
            $position = $this->skipSpace($this->pdf, $place);

            if (! preg_match('/\G(\d+)\s+\d+\s+obj/A', $this->pdf, $match, 0, $position) || (int) $match[1] !== $number) {
                throw new RuntimeException("The PDF's object {$number} isn't where it should be.");
            }

            $position += strlen($match[0]);

            return substr($this->pdf, $position, $this->valueEnd($this->pdf, $position) - $position);
        }

        return $type === 2 ? ($this->objectStream($place)[$number] ?? 'null') : 'null';
    }

    /**
     * @return array<int, string>
     */
    protected function objectStream(int $number): array
    {
        if (! isset($this->objectStreams[$number])) {
            if (($this->xref[$number][0] ?? 0) !== 1 || ! preg_match('/\G\s*\d+\s+\d+\s+obj/A', $this->pdf, $match, 0, $this->xref[$number][1])) {
                throw new RuntimeException('The PDF has a damaged object stream.');
            }

            [$dictionary, $data] = $this->readStream($this->xref[$number][1] + strlen($match[0]));
            $first = (int) $this->resolve($dictionary['First'] ?? '0');
            $objects = [];

            foreach (array_chunk(array_map('intval', $this->numbers(substr($data, 0, $first))), 2) as $pair) {
                if (count($pair) === 2) {
                    $objects[$pair[0]] = substr($data, $first + $pair[1], $this->valueEnd($data, $first + $pair[1]) - $first - $pair[1]);
                }
            }

            $this->objectStreams[$number] = $objects;
        }

        return $this->objectStreams[$number];
    }

    /**
     * @param  array<string, string>  $inherited
     * @param  array<int, array<string, mixed>>  $pages  Filled with each page, by object number.
     * @param  array<int, bool>  $visited
     */
    protected function collectPages(string $reference, array $inherited, array &$pages, array &$visited, int $depth = 0): void
    {
        if (! preg_match('/^\s*(\d+)\s+\d+\s+R\s*$/', $reference, $match) || isset($visited[(int) $match[1]])) {
            return;
        }

        if ($depth > self::MAX_DEPTH || count($pages) >= self::MAX_PAGES) {
            throw new RuntimeException('The PDF has too many pages.');
        }

        $number = (int) $match[1];
        $visited[$number] = true;
        $node = $this->dict($this->object($number));
        $passedOn = array_intersect_key($node, array_flip(['Resources', 'MediaBox', 'CropBox', 'Rotate'])) + $inherited;

        if (! isset($node['Kids'])) {
            $pages[$number] = $node + $inherited + ['own' => $node];

            return;
        }

        preg_match_all('/\d+\s+\d+\s+R/', $this->resolve($node['Kids']), $kids);

        foreach ($kids[0] as $kid) {
            $this->collectPages($kid, $passedOn, $pages, $visited, $depth + 1);
        }
    }

    /**
     * A dictionary's entries, each value still written the way the file has it.
     *
     * @return array<string, string>
     */
    protected function dict(string $source): array
    {
        $position = $this->skipSpace($source, 0);

        if (substr($source, $position, 2) !== '<<') {
            return [];
        }

        $position += 2;
        $entries = [];

        while (true) {
            $position = $this->skipSpace($source, $position);

            if (($source[$position] ?? '') !== '/') {
                return $entries;
            }

            $end = $this->valueEnd($source, $position);
            $name = substr($source, $position + 1, $end - $position - 1);
            $position = $this->skipSpace($source, $end);
            $end = $this->valueEnd($source, $position);
            $entries[$name] = substr($source, $position, $end - $position);
            $position = $end;
        }
    }

    /**
     * Where the value that starts here ends.
     */
    protected function valueEnd(string $source, int $position, int $depth = 0): int
    {
        if ($depth > self::MAX_DEPTH) {
            throw new RuntimeException('The PDF is nested too deeply.');
        }

        $position = $this->skipSpace($source, $position);
        $character = $source[$position] ?? throw new RuntimeException('The PDF is cut off.');

        if ($character === '(') {
            for ($open = 0, $length = strlen($source); $position < $length; $position++) {
                if ($source[$position] === '\\') {
                    $position++;
                } elseif ($source[$position] === '(') {
                    $open++;
                } elseif ($source[$position] === ')' && --$open === 0) {
                    return $position + 1;
                }
            }

            throw new RuntimeException('The PDF is cut off.');
        }

        $dictionary = substr($source, $position, 2) === '<<';

        if ($dictionary || $character === '[') {
            $close = $dictionary ? '>>' : ']';
            $position += strlen($close);

            while (true) {
                $position = $this->skipSpace($source, $position);

                if (substr($source, $position, strlen($close)) === $close) {
                    return $position + strlen($close);
                }

                $position = $this->valueEnd($source, $position, $depth + 1);
            }
        }

        if ($character === '<') {
            $end = strpos($source, '>', $position);

            return $end === false ? throw new RuntimeException('The PDF is cut off.') : $end + 1;
        }

        if (preg_match('/\G\d+\s+\d+\s+R(?![A-Za-z0-9])/A', $source, $match, 0, $position)) {
            return $position + strlen($match[0]);
        }

        $length = ($character === '/' ? 1 : 0);
        $length += strcspn($source, " \t\r\n\f\0()<>[]{}/%", $position + $length);

        return $length === 0 ? throw new RuntimeException('The PDF has something unexpected in it.') : $position + $length;
    }

    protected function skipSpace(string $source, int $position): int
    {
        while (true) {
            $position += strspn($source, " \t\r\n\f\0", $position);

            if (($source[$position] ?? '') !== '%') {
                return $position;
            }

            $position += strcspn($source, "\r\n", $position);
        }
    }

    /**
     * @return array<int, float>
     */
    protected function numbers(string $value): array
    {
        $value = $this->resolve($value);
        preg_match_all('/[-+]?(?:\d+\.?\d*|\.\d+)/', $value, $matches);

        return array_map('floatval', $matches[0]);
    }

    /**
     * @param  array<string, string>  $entries
     */
    protected function serialize(array $entries): string
    {
        return '<< '.implode(' ', array_map(fn (string $name, string $value) => "/{$name} {$value}", array_map('strval', array_keys($entries)), $entries)).' >>';
    }

    protected function withEntry(string $dictionary, string $name, string $value): string
    {
        return $this->serialize([$name => $value] + $this->dict($this->resolve($dictionary)));
    }

    protected function streamObject(string $data): string
    {
        return '<< /Length '.strlen($data)." >>\nstream\n{$data}\nendstream";
    }

    /**
     * @param  array<int, float>  $box
     */
    protected function drawing(array $box, int $rotation, string $heading, string $note): string
    {
        [$left, $bottom, $right, $top] = $box;
        [$width, $height] = $rotation % 180 === 0 ? [$right - $left, $top - $bottom] : [$top - $bottom, $right - $left];

        // Makes (0, 0) the bottom left corner of the page the way it's displayed.
        $upright = match ($rotation) {
            90 => [0, 1, -1, 0, $right, $bottom],
            180 => [-1, 0, 0, -1, $right, $top],
            270 => [0, -1, 1, 0, $left, $top],
            default => [1, 0, 0, 1, $left, $bottom],
        };

        $angle = atan2($height, $width);
        $fontSize = min(90, 0.75 * hypot($width, $height) / max(0.1, $this->textWidth($heading, 1)));
        $reach = $this->textWidth($heading, $fontSize) / 2;
        $x = $width / 2 - $reach * cos($angle) + $fontSize * 0.35 * sin($angle);
        $y = $height / 2 - $reach * sin($angle) - $fontSize * 0.35 * cos($angle);

        $noteSize = min(8, ($width - 24) / max(0.1, $this->textWidth($note, 1)));
        $noteWidth = $this->textWidth($note, $noteSize);
        $noteX = max(0, ($width - $noteWidth) / 2);

        return implode("\n", [
            '', 'Q', 'q',
            $this->format(...$upright).' cm',
            'q /DocStampFaint gs 0.6 0.1 0.1 rg BT /DocStampFont '.$this->format($fontSize).' Tf',
            $this->format(cos($angle), sin($angle), -sin($angle), cos($angle), $x, $y).' Tm '.$this->text($heading).' Tj ET Q',
            '1 1 1 rg '.$this->format($noteX - 3, 6, $noteWidth + 6, $noteSize + 5).' re f',
            '0.45 0.1 0.1 rg BT /DocStampFont '.$this->format($noteSize).' Tf '.$this->format($noteX, 9.5).' Td '.$this->text($note).' Tj ET',
            'Q', '',
        ]);
    }

    protected function format(float ...$numbers): string
    {
        return implode(' ', array_map(fn (float $number) => rtrim(rtrim(number_format($number, 4, '.', ''), '0'), '.'), $numbers));
    }

    protected function text(string $text): string
    {
        return '<'.bin2hex($this->encode($text)).'>';
    }

    protected function encode(string $text): string
    {
        return mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
    }

    /**
     * How wide the text is in Helvetica Bold, closely enough to centre it.
     */
    protected function textWidth(string $text, float $size): float
    {
        $units = 0;

        foreach (str_split($this->encode($text)) as $character) {
            $units += match (true) {
                str_contains(" ,.:;'|!/\\ijlI()-", $character) => 300,
                str_contains('ftr', $character) => 350,
                str_contains('mwMW', $character) => 860,
                ctype_upper($character) => 710,
                default => 580,
            };
        }

        return $units / 1000 * $size;
    }

    /**
     * The changed and added objects, with a cross-reference section that says where they are.
     *
     * @param  array<int, array{0: int, 1: string}>  $objects
     */
    protected function update(array $objects, int $size, int $previous): string
    {
        $base = strlen($this->pdf);
        $added = "\n";
        $rows = [];
        ksort($objects);

        foreach ($objects as $number => [$generation, $body]) {
            $rows[$number] = [$base + strlen($added), $generation];
            $added .= "{$number} {$generation} obj\n{$body}\nendobj\n";
        }

        $start = $base + strlen($added);
        $trailer = array_intersect_key($this->trailer, array_flip(['Root', 'Info', 'ID'])) + ['Prev' => (string) $previous];

        if ($this->usesXrefStream) {
            $rows[$size] = [$start, 0];
            $data = implode('', array_map(fn (array $row) => pack('CNn', 1, ...$row), $rows));
            $index = implode(' ', array_map(fn (array $run) => $run[0].' '.count($run), $this->runs(array_keys($rows))));
            $trailer += ['Type' => '/XRef', 'Size' => (string) ($size + 1), 'W' => '[1 4 2]', 'Index' => "[{$index}]", 'Length' => (string) strlen($data)];

            return $added."{$size} 0 obj\n".$this->serialize($trailer)."\nstream\n{$data}\nendstream\nendobj\nstartxref\n{$start}\n%%EOF\n";
        }

        $added .= "xref\n";

        foreach ($this->runs(array_keys($rows)) as $run) {
            $added .= "{$run[0]} ".count($run)."\n";

            foreach ($run as $number) {
                $added .= sprintf("%010d %05d n \n", ...$rows[$number]);
            }
        }

        return $added."trailer\n".$this->serialize($trailer + ['Size' => (string) $size])."\nstartxref\n{$start}\n%%EOF\n";
    }

    /**
     * @param  array<int, int>  $numbers
     * @return array<int, array<int, int>> The numbers, in groups that follow each other.
     */
    protected function runs(array $numbers): array
    {
        $runs = [];

        foreach ($numbers as $i => $number) {
            if ($i === 0 || $number !== $numbers[$i - 1] + 1) {
                $runs[] = [];
            }

            $runs[array_key_last($runs)][] = $number;
        }

        return $runs;
    }
}
