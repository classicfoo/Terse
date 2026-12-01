<?php
require_once __DIR__ . '/vendor/autoload.php';

use League\CommonMark\CommonMarkConverter;

function unwrap_markdown_document_fences(string $text): string {
    $trimmed = trim($text);
    $fencePattern = '/```(?:markdown|md)[ \t]*\R(.*?)\R```[ \t]*/is';

    if (
        preg_match_all($fencePattern, $trimmed, $matches)
        && trim(preg_replace($fencePattern, '', $trimmed)) === ''
    ) {
        return implode("\n\n", $matches[1]);
    }

    return $text;
}

function get_post_heading_title(string $text): ?string {
    $normalized = unwrap_markdown_document_fences($text);
    $lines = preg_split('/\R/', $normalized, 2);
    $first_line = $lines[0] ?? '';

    if (!preg_match('/^# (.+)$/u', $first_line)) {
        return null;
    }

    $rendered = render_markdown($first_line);
    if (!preg_match('/<h1>(.*?)<\/h1>/s', $rendered, $matches)) {
        return null;
    }

    $title = trim(html_entity_decode(strip_tags($matches[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    return $title !== '' ? $title : null;
}

function render_markdown(string $text): string {
    static $converter = null;

    if (!$converter) {
        $converter = new CommonMarkConverter([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
        ]);
    }

    return $converter->convert(unwrap_markdown_document_fences($text))->getContent();
}
