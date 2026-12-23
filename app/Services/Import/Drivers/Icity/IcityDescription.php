<?php

namespace App\Services\Import\Drivers\Icity;

use App\Support\Html;
use DOMDocument;
use DOMElement;
use DOMXPath;

class IcityDescription
{
    protected const STORE_TALK = '/icity|ჩვენთან წარმოდგენილ|ავტორიზებულ და სანდო მაღაზია|საკონტაქტო (?:ინფორმაცი|ფორმ)|პროდუქტის გვერდზე შეამოწმ/iu';

    protected const SUMMARY_TALK = '/icity|მიწოდებ|ხელმისაწვდომ|საკონტაქტო|გარანტი|ნახე ფასი/iu';

    protected const MAX_NAME = 60;

    protected const MAX_VALUE = 200;

    /**
     * @return array{html: ?string, specs: array<int, array{name: string, value: string}>}
     */
    public static function read(?string $html): array
    {
        $html = preg_replace(
            ['~<img\b[^>]*>~i', '~</?a\b[^>]*>~i', '~<(/?)h1\b[^>]*>~i', '~<(/?)summary\b[^>]*>~i'],
            ['', '', '<$1h2>', '<$1h4>'],
            (string) $html,
        );
        $html = Html::clean($html);

        if ($html === '') {
            return ['html' => null, 'specs' => []];
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><div id="icity">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($document);
        $specs = self::takeTables($xpath);
        self::dropStoreTalk($xpath);
        self::dropEmpty($xpath);

        $clean = '';

        foreach ($xpath->query('//div[@id="icity"]')->item(0)->childNodes as $node) {
            $clean .= $document->saveHTML($node);
        }

        $clean = trim((string) preg_replace('/(?:\s*\R){2,}/u', "\n", $clean));

        return ['html' => self::text($clean) === '' ? null : $clean, 'specs' => $specs];
    }

    public static function summary(?string $html): ?string
    {
        $lines = preg_split('~<br\s*/?>|</p>|</li>|</div>|\R~iu', (string) $html) ?: [];
        $lines = array_filter(
            array_map(self::text(...), $lines),
            fn (string $line) => $line !== '' && ! preg_match(self::SUMMARY_TALK, $line),
        );

        return $lines ? implode('. ', array_map(fn (string $line) => rtrim($line, '.'), $lines)) : null;
    }

    public static function text(?string $html): string
    {
        $text = html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/[\s\x{00A0}\x{200B}]+/u', ' ', $text));
    }

    protected static function takeTables(DOMXPath $xpath): array
    {
        $specs = [];

        foreach (iterator_to_array($xpath->query('//table')) as $table) {
            $found = [];
            $whole = true;

            foreach ($xpath->query('.//tr', $table) as $row) {
                $cells = iterator_to_array($xpath->query('./td|./th', $row));

                if (count($cells) !== 2) {
                    $whole = false;

                    break;
                }

                if ($cells[0]->nodeName === 'th' && $cells[1]->nodeName === 'th') {
                    continue;
                }

                $name = rtrim(self::text($cells[0]->textContent), ' :');
                $value = self::text($cells[1]->textContent);

                if ($name === '' || $value === '' || mb_strlen($name) > self::MAX_NAME || mb_strlen($value) > self::MAX_VALUE) {
                    $whole = false;

                    continue;
                }

                $found[$name] ??= ['name' => $name, 'value' => $value];
            }

            $specs += $found;

            if ($whole) {
                self::removeWithHeading($table);
            }
        }

        return array_values($specs);
    }

    protected static function dropStoreTalk(DOMXPath $xpath): void
    {
        foreach (iterator_to_array($xpath->query('//p|//li|//h2|//h3|//h4|//h5|//blockquote')) as $block) {
            $text = self::text($block->textContent);

            if ($block->parentNode === null || ! preg_match(self::STORE_TALK, $text)) {
                continue;
            }

            if (str_ends_with($text, ':') && in_array(self::next($block)?->nodeName, ['ul', 'ol'], true)) {
                self::next($block)->remove();
            }

            $kept = $block->nodeName !== 'p' ? [] : array_filter(
                preg_split('/(?<=[.!?])\s+/u', $text) ?: [],
                fn (string $sentence) => ! preg_match(self::STORE_TALK, $sentence) && ! str_ends_with($sentence, ':'),
            );

            if ($kept) {
                $block->textContent = implode(' ', $kept);
            } else {
                $block->remove();
            }
        }
    }

    protected static function dropEmpty(DOMXPath $xpath): void
    {
        foreach (iterator_to_array($xpath->query('//li|//p|//h2|//h3|//h4|//h5|//ul|//ol')) as $node) {
            if (self::text($node->textContent) === '') {
                $node->remove();
            }
        }
    }

    protected static function removeWithHeading(DOMElement $table): void
    {
        $before = $table->previousElementSibling;

        if ($before && preg_match('/^h[2-5]$/', $before->nodeName)) {
            $before->remove();
        }

        $table->remove();
    }

    protected static function next(DOMElement $node): ?DOMElement
    {
        return $node->nextElementSibling;
    }
}
