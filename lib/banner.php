<?php
/*
 * Site banner: an announcement at the top of the public pages, shown
 * while content/banner.md exists and isn't empty. Edited on the server,
 * never committed (see content/banner.md.example). web/banner.php renders
 * it; the pages embed that in an <iframe>, so a broken banner can't break
 * the page around it. Same approach as satellite-status and
 * satellite-pass-predictions.
 */

/** The banner's source, or null when there is no banner. */
function gpdata_banner_text(): ?string
{
    // Outside the web root, like lib/: /var/www/content in the image.
    $file = __DIR__ . '/../content/banner.md';
    $text = is_file($file) ? @file_get_contents($file) : false;
    return $text === false || trim($text) === '' ? null : $text;
}

/**
 * The banner frame, or '' when there is no banner. $theme 'auto' is for
 * pages that follow the visitor's light or dark setting. The frame
 * reports its height by postMessage; only messages from it are trusted.
 */
function gpdata_banner_embed(string $theme = 'light'): string
{
    if (gpdata_banner_text() === null) {
        return '';
    }
    $src = 'banner.php' . ($theme === 'auto' ? '?theme=auto' : '');
    return <<<HTML
        <iframe id="site-banner" class="banner" src="$src" title="Site announcement" scrolling="no"></iframe>
        <script>
        (function () {
          var frame = document.getElementById("site-banner");
          addEventListener("message", function (e) {
            if (e.source !== frame.contentWindow || !e.data || e.data.source !== "gpdata-banner") return;
            if (typeof e.data.height === "number") frame.style.height = e.data.height + "px";
          });
          // In case the frame loaded before the listener above existed.
          frame.addEventListener("load", function () {
            frame.contentWindow.postMessage("gpdata-banner-height", location.origin);
          });
        })();
        </script>

        HTML;
}
