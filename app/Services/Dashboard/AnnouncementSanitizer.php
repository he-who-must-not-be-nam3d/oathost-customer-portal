<?php

namespace App\Services\Dashboard;

class AnnouncementSanitizer
{
    public function toPlainText(string $html): string
    {
        $withoutScripts = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html) ?? '';
        $withLineBreaks = preg_replace('#<(br\s*/?|/p|/div|/li|/h[1-6])>#i', "\n", $withoutScripts) ?? $withoutScripts;
        $text = html_entity_decode(strip_tags($withLineBreaks), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s*\n\s*/u', "\n", $text) ?? $text;

        return trim($text);
    }
}
