<?php

/**
 * @file classes/chapterAdmin/InvitationText.php
 *
 * Copyright (c) 2024-2026 Christian Boulanger
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class InvitationText
 * @ingroup plugins_generic_ompCollectionManager
 * @brief The text of an individual invitation: the press template filled in
 *        and turned into plain text for the editor to edit, the volume's
 *        shared note inserted after the salutation, and the edited text
 *        turned back into email HTML.
 */

namespace APP\plugins\generic\ompCollectionManager\classes\chapterAdmin;

class InvitationText
{
    /**
     * Replace {$name} placeholders; placeholders without a value stay.
     *
     * @param array<string,mixed> $vars
     */
    public static function fill(string $template, array $vars): string
    {
        return preg_replace_callback('/\{\$(\w+)\}/', function (array $m) use ($vars) {
            return array_key_exists($m[1], $vars) && is_scalar($vars[$m[1]]) ? (string) $vars[$m[1]] : $m[0];
        }, $template);
    }

    public static function toPlainText(string $html): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $html);
        $text = preg_replace('#<br\s*/?>#i', "\n", $text);
        $text = preg_replace('#</p\s*>\s*<p[^>]*>#i', "\n\n", $text);
        $text = preg_replace('#</?p[^>]*>#i', "\n\n", $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+\n/", "\n", $text);
        $text = preg_replace("/\n{3,}/", "\n\n", $text);

        return trim($text);
    }

    public static function insertNote(string $text, string $note): string
    {
        $note = trim($note);
        if ($note === '') {
            return $text;
        }
        $pos = strpos($text, "\n\n");
        if ($pos === false) {
            return $text . "\n\n" . $note;
        }

        return substr($text, 0, $pos) . "\n\n" . $note . "\n\n" . substr($text, $pos + 2);
    }

    /**
     * Insert the volume's shared note as its own paragraph after the first
     * paragraph (the salutation) of an HTML text.
     */
    public static function insertNoteHtml(string $html, string $note): string
    {
        $note = trim(str_replace(["\r\n", "\r"], "\n", $note));
        if ($note === '') {
            return $html;
        }
        $paragraph = '<p>' . str_replace("\n", '<br>', htmlspecialchars($note, ENT_QUOTES, 'UTF-8')) . '</p>';
        $pos = stripos($html, '</p>');
        if ($pos === false) {
            return $html . $paragraph;
        }

        return substr($html, 0, $pos + 4) . $paragraph . substr($html, $pos + 4);
    }

    /**
     * Turn bare web addresses in the text (not in tags, not inside a link)
     * into links. Punctuation that ends a sentence is not part of the address.
     */
    public static function linkify(string $html): string
    {
        $parts = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        $inLink = 0;
        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) {
                if (preg_match('#^<a\b#i', $part)) {
                    $inLink++;
                } elseif (preg_match('#^</a\s*>#i', $part)) {
                    $inLink = max(0, $inLink - 1);
                }
                continue;
            }
            if ($inLink === 0) {
                $parts[$i] = preg_replace('#https?://[^\s<"]*[^\s<".,;:!?)\]]#', '<a href="$0">$0</a>', $part);
            }
        }

        return implode('', $parts);
    }

    /**
     * Turn block elements OMP's allowed HTML lacks (div, headings, quotes,
     * table rows: what mail programs and the browser's Enter key produce)
     * into paragraphs, and keep table cells apart, so that sanitizing does
     * not run their lines together.
     */
    public static function blocksToParagraphs(string $html): string
    {
        $blocks = 'div|blockquote|h[1-6]|tr|section|article|header|footer|pre|address';
        $html = preg_replace('#<(?:' . $blocks . ')\b[^>]*>#i', '<p>', $html);
        $html = preg_replace('#</(?:' . $blocks . ')\s*>#i', '</p>', $html);

        return preg_replace('#</t[dh]\s*>#i', ' $0', $html);
    }

    /** Whether some link target in the HTML contains the needle. */
    public static function hasLink(string $html, string $needle): bool
    {
        if ($needle === '' || !preg_match_all('/href\s*=\s*("|\')(.*?)\1/is', $html, $m)) {
            return false;
        }
        foreach ($m[2] as $href) {
            if (str_contains(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $needle)) {
                return true;
            }
        }

        return false;
    }
}
