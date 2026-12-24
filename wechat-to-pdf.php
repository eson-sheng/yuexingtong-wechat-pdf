#!/usr/bin/env php
<?php
declare(strict_types=1);

/** Render a public WeChat article as a mobile PDF, using only PHP built-ins and Chrome. */
function fail(string $message, int $code = 1): never
{
    fwrite(STDERR, "Error: {$message}\n");
    exit($code);
}

function fetchArticle(string $url): string
{
    $parts = parse_url($url);
    if (!$parts || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
        fail('URL must use http or https.');
    }
    $host = strtolower($parts['host'] ?? '');
    if ($host !== 'mp.weixin.qq.com' && !str_ends_with($host, '.mp.weixin.qq.com')) {
        fail('Only public WeChat article URLs on mp.weixin.qq.com are supported.');
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,
        CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 90,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130 Safari/537.36',
        CURLOPT_ENCODING => '', CURLOPT_HTTPHEADER => ['Accept-Language: zh-CN,zh;q=0.9,en;q=0.7'],
    ]);
    $html = curl_exec($ch);
    $error = curl_error($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if (!is_string($html) || $html === '') fail('Could not download article: ' . ($error ?: 'empty response'));
    if ($status >= 400) fail("WeChat returned HTTP {$status}.");
    return $html;
}

function nodeText(?DOMNode $node): string
{
    return trim(preg_replace('/\s+/u', ' ', $node?->textContent ?? '') ?? '');
}

function xpathLiteral(string $value): string
{
    if (!str_contains($value, "'")) return "'{$value}'";
    if (!str_contains($value, '"')) return '"' . $value . '"';
    return 'concat(' . implode(', "\'", ', array_map(static fn($p) => "'{$p}'", explode("'", $value))) . ')';
}

function printableHtml(string $source, string $url, string $requestedTitle): string
{
    libxml_use_internal_errors(true);
    $dom = new DOMDocument('1.0', 'UTF-8');
    if (!$dom->loadHTML('<?xml encoding="utf-8" ?><!doctype html><html><head><meta charset="utf-8"></head><body>' . $source . '</body></html>', LIBXML_NONET | LIBXML_COMPACT)) {
        fail('Could not parse the downloaded article HTML.');
    }
    $xp = new DOMXPath($dom);
    $content = $xp->query('//*[@id="js_content"]')->item(0);
    if (!$content instanceof DOMElement) fail('Could not find article body (#js_content); the page may be unavailable or changed.');
    $articleTitle = nodeText($xp->query('//*[@id="activity-name"]')->item(0));
    if ($articleTitle === '') $articleTitle = trim((string)($xp->query('//meta[@property="og:title"]/@content')->item(0)?->nodeValue ?? 'WeChat Article'));
    $title = trim($requestedTitle) !== '' ? trim($requestedTitle) : $articleTitle;

    foreach (['script', 'style', 'iframe', 'noscript', 'button', 'form', 'input', 'textarea', 'video', 'audio'] as $tag) {
        foreach (iterator_to_array($xp->query('.//' . $tag, $content)) as $node) $node->parentNode?->removeChild($node);
    }
    foreach (iterator_to_array($xp->query('.//img', $content)) as $img) {
        if (!$img instanceof DOMElement) continue;
        $src = trim($img->getAttribute('data-src')) ?: trim($img->getAttribute('data-original')) ?: trim($img->getAttribute('src'));
        if ($src !== '') $img->setAttribute('src', $src); else $img->parentNode?->removeChild($img);
        $img->removeAttribute('data-src'); $img->removeAttribute('data-original');
        $img->setAttribute('loading', 'eager'); $img->setAttribute('referrerpolicy', 'no-referrer');
    }
    // Python version omits a repeated article title at the beginning of the body.
    foreach ($content->childNodes as $child) {
        if ($child instanceof DOMElement && nodeText($child) !== '') {
            if (nodeText($child) === $articleTitle) $content->removeChild($child);
            break;
        }
    }
    $head = $dom->getElementsByTagName('head')->item(0);
    $body = $dom->getElementsByTagName('body')->item(0);
    if (!$head || !$body) fail('Could not build printable HTML.');
    while ($head->firstChild) $head->removeChild($head->firstChild);
    while ($body->firstChild) $body->removeChild($body->firstChild);
    $meta = $dom->createElement('meta'); $meta->setAttribute('charset', 'utf-8'); $head->appendChild($meta);
    $base = $dom->createElement('base'); $base->setAttribute('href', $url); $head->appendChild($base);
    $headTitle = $dom->createElement('title'); $headTitle->appendChild($dom->createTextNode($title)); $head->appendChild($headTitle);
    $style = $dom->createElement('style');
    $style->appendChild($dom->createTextNode(<<<'CSS'
@page { size: 480pt 800pt; margin: 52pt 0 34pt; }
* { box-sizing: border-box; }
html, body { margin: 0; padding: 0; background: #fff; color: #1C2633; }
body { font-family: "Arial Unicode MS", "Arial Unicode", "PingFang SC", sans-serif; font-size: 19pt; line-height: 26pt; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.pdf-header { margin: 0 26pt 8pt; color: #10233B; text-align: center; font-size: 27pt; line-height: 33pt; font-weight: 600; overflow-wrap: anywhere; break-after: avoid-page; page-break-after: avoid; }
.pdf-header a { color: inherit; text-decoration: none; }
#js_content { display:block!important; visibility:visible!important; opacity:1!important; width:auto!important; max-width:100%!important; margin:0!important; padding:0 26pt!important; color:#1C2633!important; font:19pt/26pt "Arial Unicode MS", "Arial Unicode", "PingFang SC", sans-serif!important; }
#js_content > * { max-width:100%!important; }
#js_content p { margin:0 0 11pt!important; font-size:19pt!important; line-height:26pt!important; color:#1C2633!important; }
#js_content p span { font-size:inherit!important; line-height:inherit!important; color:inherit!important; }
#js_content h1,#js_content h2,#js_content h3,#js_content h4 { margin:0 0 8pt!important; color:#142B47!important; font-size:23pt!important; line-height:29pt!important; font-weight:600!important; break-after:avoid-page; page-break-after:avoid; }
#js_content h1 { font-size:20pt!important; line-height:25pt!important; font-weight:700!important; }
#js_content blockquote { margin:4pt 0 8pt!important; padding:4pt 6pt 2pt 10pt!important; border:0!important; border-left:2pt solid #5C92CC!important; background:#F2F6FA!important; color:#1C2633!important; }
#js_content blockquote p { margin:0 0 4pt!important; font-size:18pt!important; line-height:24pt!important; }
#js_content ul,#js_content ol { margin:0 0 8pt!important; padding-left:17pt!important;  }
#js_content li { margin:0 0 5pt!important; padding-left:0!important; font-size:18pt!important; line-height:24pt!important; }
#js_content img { display:block; max-width:100%!important; height:auto!important; margin:0 auto 6pt!important; break-inside:avoid; page-break-inside:avoid; }
#js_content table { width:100%!important; max-width:100%!important; min-width:0!important; table-layout:fixed!important; border-collapse:collapse; font-size:14pt; line-height:17pt; }
#js_content th,#js_content td { min-width:0!important; border:.4pt solid #D9E0EA; padding:4pt; overflow-wrap:anywhere; vertical-align:top; }
#js_content th { background:#EAF1F8; }
#js_content pre { box-sizing:border-box; width:100%; max-width:100%; margin:4pt 0 9pt; padding:9pt; border:1pt solid #282C34; border-radius:2pt; background:#282C34!important; color:#E7EDF5!important; white-space:pre-wrap; overflow-wrap:anywhere; font:15pt/18pt Menlo,monospace; }
#js_content pre code { background:transparent!important; color:inherit!important; font:inherit!important; }
#js_content code,#js_content p span code { background:#1E293B!important; color:#FFFFFF!important; padding:2pt 5pt; border:1pt solid #0F172A; border-radius:3pt; font-weight:700!important; font-family:Menlo,monospace!important; font-size:0.84em!important; line-height:1!important; -webkit-print-color-adjust:exact; print-color-adjust:exact; }
#js_content pre code,#js_content pre span code { background:transparent!important; color:inherit!important; font:inherit!important; }
#js_content a { color:#2872C9!important; text-decoration:none!important; }
#js_content hr { margin:5pt 0 9pt; border:0; border-top:.55pt solid #D9E0EA; }
CSS
    ));
    $head->appendChild($style);
    $header = $dom->createElement('header'); $header->setAttribute('class', 'pdf-header');
    $headerLink = $dom->createElement('a'); $headerLink->setAttribute('href', $url); $headerLink->appendChild($dom->createTextNode($title)); $header->appendChild($headerLink); $body->appendChild($header);
    $body->appendChild($dom->importNode($content, true));
    return '<!doctype html>' . $dom->saveHTML($dom->documentElement);
}

function findChrome(): string
{
    $candidates = array_filter([getenv('CHROME_BIN') ?: null,
        '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
        '/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser']);
    foreach ($candidates as $candidate) if (is_executable($candidate)) return $candidate;
    foreach (['google-chrome', 'chromium', 'chromium-browser', 'chrome'] as $name) {
        $path = trim((string)shell_exec('command -v ' . escapeshellarg($name) . ' 2>/dev/null'));
        if ($path !== '' && is_executable($path)) return $path;
    }
    fail('Chrome/Chromium not found. Install Google Chrome or set CHROME_BIN=/path/to/chrome.');
}

if ($argc < 3 || $argc > 4) {
    fwrite(STDERR, "Usage: php wechat-to-pdf.php <wechat-article-url> <title> [output.pdf]\n");
    exit(2);
}
$url = $argv[1];
$title = trim($argv[2]);
if ($title === '') fail('Title must not be empty.', 2);
$slug = preg_replace('/[\\x00-\\x1F\\x7F\\/\\\\:*?"<>|]+/u', ' ', $title) ?? $title;
$slug = trim(preg_replace('/\s+/u', ' ', $slug) ?? $slug, " .\\t\\n\\r\\0\\x0B");
if ($slug === '') $slug = 'wechat-article';
$output = $argv[3] ?? (preg_match('/\.pdf$/i', $slug) ? $slug : $slug . '.pdf');
if (!str_ends_with(strtolower($output), '.pdf')) $output .= '.pdf';
$parent = dirname($output);
if (!is_dir($parent) || !is_writable($parent)) fail("Output directory is not writable: {$parent}");
$tmpBase = tempnam(sys_get_temp_dir(), 'wechat-pdf-');
if ($tmpBase === false) fail('Could not create a temporary HTML file.');
$tmpHtml = $tmpBase . '.html';
if (!rename($tmpBase, $tmpHtml)) fail('Could not prepare a temporary HTML file.');
$profile = sys_get_temp_dir() . '/wechat-pdf-profile-' . bin2hex(random_bytes(5));
try {
    $html = printableHtml(fetchArticle($url), $url, $title);
    if (file_put_contents($tmpHtml, $html) === false) fail('Could not write temporary HTML.');
    $command = escapeshellarg(findChrome())
        . ' --headless --disable-gpu --no-sandbox --disable-dev-shm-usage --no-first-run --no-default-browser-check --hide-scrollbars'
        . ' --run-all-compositor-stages-before-draw --virtual-time-budget=15000'
        . ' --user-data-dir=' . escapeshellarg($profile)
        . ' --print-to-pdf=' . escapeshellarg($output) . ' --no-pdf-header-footer --print-to-pdf-no-header'
        . ' ' . escapeshellarg('file://' . $tmpHtml) . ' 2>&1';
    exec($command, $logs, $exitCode);
} finally {
    @unlink($tmpHtml);
    if (is_dir($profile)) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($profile, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $item) $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        @rmdir($profile);
    }
}
if (($exitCode ?? 1) !== 0 || !is_file($output) || filesize($output) < 1000) {
    @unlink($output);
    fail("Chrome could not render the PDF.\n" . implode("\n", array_slice($logs ?? [], -12)));
}
fwrite(STDOUT, "Created: {$output}\n");
