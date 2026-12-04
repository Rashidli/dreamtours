<?php

namespace App\Support;

/**
 * Turns the plain text of a message template into designed email blocks, so staff keep writing simple text
 * (Messages › Templates) and guests get a structured email:
 *  - "Hello Ana,"                          → greeting
 *  - lines "Label: value" (2+ in a block)  → a details card
 *  - "Your trip page (…): https://…"       → a button (label = text before the colon, note = the brackets)
 *  - "- item" lines                        → a bullet list
 *  - "Thank you, …" block                  → sign-off
 *  - **bold**                              → bold; other links stay clickable
 * The campaign footer (after a line "—") is returned separately for the email's footer area.
 */
class EmailBody
{
    /** @return array{blocks: list<array>, footer: ?string} */
    public static function parse(string $text): array
    {
        $text = str_replace("\r\n", "\n", trim($text));
        $footer = null;
        if (preg_match('/\n\s*—\s*\n(.*)$/s', $text, $m)) {
            $footer = trim($m[1]);
            $text = trim(substr($text, 0, -strlen($m[0])));
        }
        $blocks = [];
        foreach (preg_split("/\n\s*\n/", $text) as $i => $para) {
            $para = trim($para);
            if ($para === '') {
                continue;
            }
            $lines = array_values(array_filter(array_map('trim', explode("\n", $para)), 'strlen'));

            if ($i === 0 && count($lines) === 1 && preg_match('/^(hello|hi|dear|hey)\b.{0,60},$/i', $lines[0])) {
                $blocks[] = ['type' => 'greeting', 'text' => $lines[0]];
                continue;
            }
            // Only a closing line on its own ("Thank you," / "Kind regards,") — not a sentence that starts with "Thank you".
            if (preg_match('/^(thank you|thanks|many thanks|best regards|regards|kind regards|warm regards|see you soon)[,!.]?$/i', $lines[0])) {
                $blocks[] = ['type' => 'signoff', 'lines' => $lines];
                continue;
            }
            if (count($lines) === 1 && preg_match('~^(.{2,90}?)\s*:\s*(https?://\S+)$~u', $lines[0], $b)) {
                $label = trim(preg_replace('/\s*\(([^)]*)\)\s*/u', ' ', $b[1]));
                $note = preg_match('/\(([^)]*)\)/u', $b[1], $n) ? $n[1] : null;
                if (mb_strlen($label) <= 45) {
                    $blocks[] = ['type' => 'button', 'label' => self::buttonLabel($label), 'url' => $b[2], 'note' => $note];
                } else {
                    $blocks[] = ['type' => 'p', 'lines' => [$b[1].':']];
                    $blocks[] = ['type' => 'button', 'label' => 'Open', 'url' => $b[2], 'note' => null];
                }
                continue;
            }
            if (count($lines) >= 1 && collect($lines)->every(fn ($l) => preg_match('/^[-•*]\s+/u', $l))) {
                $blocks[] = ['type' => 'list', 'items' => array_map(fn ($l) => preg_replace('/^[-•*]\s+/u', '', $l), $lines)];
                continue;
            }
            // "Label: value" lines; a line with an empty value (e.g. no tour leader yet) is dropped from the card.
            $pairs = array_map(fn ($l) => preg_match('/^([^:]{1,28}):(?:\s+(.*))?$/u', $l, $p) && !preg_match('~https?://~', $p[1]) ? [$p[1], trim($p[2] ?? '')] : null, $lines);
            if (count($lines) >= 2 && !in_array(null, $pairs, true)) {
                $blocks[] = ['type' => 'rows', 'rows' => array_values(array_filter($pairs, fn ($r) => $r[1] !== ''))];
                continue;
            }
            // A details card that ends with a free sentence, e.g. "Pickup: …\nSeats: …\n\n" mixed with text: split.
            $lead = [];
            while ($lines && ($pairs[count($lead)] ?? null) === null) {
                $lead[] = array_shift($lines);
                array_shift($pairs);
            }
            if ($lead) {
                $blocks[] = ['type' => 'p', 'lines' => $lead];
            }
            if (count($lines) >= 2 && !in_array(null, $pairs, true)) {
                $blocks[] = ['type' => 'rows', 'rows' => array_values(array_filter($pairs, fn ($r) => $r[1] !== ''))];
            } elseif ($lines) {
                $blocks[] = ['type' => 'p', 'lines' => $lines];
            }
        }

        return ['blocks' => $blocks, 'footer' => $footer];
    }

    private static function buttonLabel(string $label): string
    {
        $label = trim($label, " \t:.-—");
        if (preg_match('/^your\s+(.+)$/i', $label, $m)) {
            return 'Open your '.$m[1];
        }

        return mb_strtoupper(mb_substr($label, 0, 1)).mb_substr($label, 1);
    }

    /** Escaped text with **bold** and clickable links. */
    public static function inline(string $text, string $linkColor = '#d0045a'): string
    {
        $html = e($text);
        $html = preg_replace('/\*\*(.+?)\*\*/u', '<strong style="color:#0b1120;">$1</strong>', $html);

        return preg_replace('~(https?://[^\s<]+)~', '<a href="$1" style="color:'.$linkColor.';word-break:break-all;">$1</a>', $html);
    }
}
