<?php
/*
 * Renders content/banner.md (Markdown and raw HTML) as a small HTML
 * document for the <iframe> that gpdata_banner_embed() puts on the pages.
 *
 * Raw HTML is allowed because only server admins can write the file.
 * Don't reuse this for anything users submit. No database access, so a
 * banner can still show during a database outage.
 */
require_once __DIR__ . '/../lib/banner.php';
require_once __DIR__ . '/../lib/Parsedown.php';

function gpdata_banner_document(string $body, bool $autoTheme): string
{
    $style = 'body{display:flow-root;margin:0;font:14px/1.43 "Helvetica Neue",Helvetica,Arial,sans-serif;color:#333}body>p{margin:8px 12px}a{color:#0b5cad}';
    if ($autoTheme) {
        $style .= '@media (prefers-color-scheme:dark){body{color:#e6e9ef}a{color:#6db3ff}}';
    }
    // Tells the page how tall the banner is, again whenever it changes
    // (a narrower window wraps the text onto more lines).
    $script = <<<'JS'
        function send() {
          parent.postMessage({ source: "gpdata-banner", height: Math.ceil(document.body.getBoundingClientRect().height) }, location.origin);
        }
        addEventListener("load", send);
        addEventListener("message", function (e) { if (e.source === parent) send(); });
        new ResizeObserver(send).observe(document.body);
        JS;
    $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Site announcement</title>'
        . "<style>$style</style></head><body>$body<script>$script</script></body></html>";

    // Balance the tags (an unclosed one can't swallow the script) and open
    // every link in a new tab, not inside the frame.
    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="utf-8">' . $html);
    libxml_clear_errors();
    foreach (iterator_to_array($dom->childNodes) as $node) {
        if ($node->nodeType === XML_PI_NODE) {
            $dom->removeChild($node);
        }
    }
    foreach ($dom->getElementsByTagName('a') as $link) {
        $link->setAttribute('target', '_blank');
        $link->setAttribute('rel', 'noopener');
    }
    return (string) $dom->saveHTML();
}

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
try {
    $text = gpdata_banner_text();
    echo $text === null ? '' : gpdata_banner_document((new Parsedown())->text($text), ($_GET['theme'] ?? '') === 'auto');
} catch (Throwable $e) {
    error_log('banner.php: ' . $e->getMessage()); // never an error on the page
}
