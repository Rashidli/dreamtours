<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

/**
 * Sprint note 28: contacts exported from WhatsApp / a phone (.vcf vCard) or typed in a Word list (.docx) become a
 * CSV with the usual columns, so they go through the same mapping, matching and "added / already there / needs
 * review" summary as an Excel or CSV import.
 */
class ContactFileConverter
{
    public const HEADER = ['First name', 'Last name', 'Email', 'Phone'];

    /** @return array<int, array<int, string>> header + rows */
    public static function rows(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $text = (string) file_get_contents($file->getRealPath());

        return [self::HEADER, ...($ext === 'docx' ? self::fromLines(self::docxLines($file->getRealPath())) : self::fromVcard($text))];
    }

    /** vCard 2.1 / 3.0 / 4.0: FN or N, EMAIL, TEL (first of each). */
    public static function fromVcard(string $text): array
    {
        $text = preg_replace("/\r\n|\r/", "\n", $text);
        $text = preg_replace("/\n[ \t]/", '', $text); // folded lines
        $rows = [];
        foreach (preg_split('/BEGIN:VCARD/i', $text) as $card) {
            if (!preg_match('/END:VCARD/i', $card)) {
                continue;
            }
            $get = function (string $prop) use ($card): ?string {
                return preg_match('/^'.$prop.'(?:;[^:\n]*)?:(.*)$/mi', $card, $m) ? self::decode(trim($m[1]), $m[0]) : null;
            };
            [$first, $last] = ['', ''];
            if ($n = $get('N')) {
                $parts = explode(';', $n);
                [$last, $first] = [trim($parts[0] ?? ''), trim($parts[1] ?? '')];
            }
            if ($first === '' && $last === '' && ($fn = $get('FN'))) {
                [$first, $last] = array_pad(preg_split('/\s+/', trim($fn), 2), 2, '');
            }
            $phone = $get('TEL') ?? '';
            $email = $get('EMAIL') ?? '';
            if ($phone !== '' || $email !== '') {
                $rows[] = [$first, $last, $email, preg_replace('/^tel:/i', '', $phone)];
            }
        }

        return $rows;
    }

    /** One contact per line (paragraph or table row): an email, a phone number, the rest is the name. */
    public static function fromLines(array $lines): array
    {
        $rows = [];
        foreach ($lines as $line) {
            $line = trim(preg_replace('/\s+/u', ' ', $line));
            $email = preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $line, $m) ? $m[0] : '';
            $phone = preg_match('/\+?\(?\d[\d\s().\-]{6,}\d/', str_replace($email, '', $line), $p) ? trim($p[0]) : '';
            if ($email === '' && strlen(preg_replace('/\D/', '', $phone)) < 7) {
                continue; // a heading or note, not a contact
            }
            $name = trim(preg_replace('/[|,;:\t\-–]+/u', ' ', str_replace([$email, $phone], '', $line)));
            [$first, $last] = array_pad(preg_split('/\s+/', $name, 2), 2, '');
            $rows[] = [$first, $last, $email, $phone];
        }

        return $rows;
    }

    /** Paragraphs and table rows of a .docx, as text lines. */
    public static function docxLines(string $path): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true || ($xml = $zip->getFromName('word/document.xml')) === false) {
            throw new \RuntimeException('Not a Word document');
        }
        $zip->close();
        $xml = preg_replace('~</w:tc>~', ' | ', $xml);          // table cells on one line
        $xml = preg_replace('~</w:p>|<w:br/>~', "\n", $xml);    // paragraphs and line breaks
        $text = html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');

        return array_values(array_filter(array_map('trim', explode("\n", $text)), 'strlen'));
    }

    private static function decode(string $value, string $line): string
    {
        if (stripos($line, 'QUOTED-PRINTABLE') !== false) {
            $value = quoted_printable_decode($value);
        }

        return str_replace(['\\,', '\;', '\\n'], [',', ';', ' '], $value);
    }
}
