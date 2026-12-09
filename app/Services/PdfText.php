<?php

namespace App\Services;

use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Throwable;

class PdfText
{
    protected const MAX_CHARACTERS = 200000;

    /**
     * The text in a PDF, on one line so that a phrase is found even where it wraps. Null if
     * there's none to read: the file is a scan, protected, or damaged.
     */
    public function extract(string $file): ?string
    {
        $config = new Config;
        $config->setRetainImageContent(false);

        try {
            $text = '';

            foreach ((new Parser([], $config))->parseFile($file)->getPages() as $page) {
                $text .= ' '.$page->getText();

                if (strlen($text) > self::MAX_CHARACTERS * 4) {
                    break;
                }
            }
        } catch (Throwable) {
            return null;
        }

        $text = preg_replace('/[\s\x00-\x1F]+/u', ' ', mb_scrub($text, 'UTF-8'));
        $text = mb_substr(trim($text), 0, self::MAX_CHARACTERS);

        return $text !== '' ? $text : null;
    }
}
