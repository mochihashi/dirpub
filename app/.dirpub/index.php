<?php
// dirpub - simple tool for directory publishing.
// Put files in a directory and they become a website.
// No database, no plugins. UTF-8 only.
//
// Site layout:
//   .htaccess      routes everything to .dirpub/index.php
//   .dirpub/       this program (may be a symlink to a shared copy)
//   .config.php    per-site settings (returns an array)
//   custom.css     per-site CSS overrides (optional)
//   .index.txt     optional: "slug: Title" lines, in display order.
//                  When present, unlisted items are hidden from listings.
//   *.md / *.txt / *.csv / *.tsv / images / subdirectories...

declare(strict_types=1);

// Base path of the site (e.g. "/dev"), derived from the request.
$requestUri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
$requestUri = rawurldecode($requestUri);
// SCRIPT_NAME is like /dev/.dirpub/index.php ; strip the suffix.
$scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
$basePath = preg_replace('#/\.dirpub/index\.php$#', '', $scriptName) ?? '';
if ($basePath === '/' ) {
    $basePath = '';
}

// The site root is the directory containing .dirpub/.
// .dirpub may be a symlink to a shared copy, so __DIR__ (which resolves
// symlinks) cannot be trusted. Prefer DOCUMENT_ROOT + base path, then
// the path from SCRIPT_FILENAME, which Apache reports unresolved.
$siteRoot = null;
$docRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
if ($docRoot !== '') {
    $candidate = rtrim($docRoot, '/') . $basePath;
    if (is_dir($candidate) && (is_file($candidate . '/.config.php') || file_exists($candidate . '/.dirpub'))) {
        $siteRoot = $candidate;
    }
}
if ($siteRoot === null) {
    $scriptDir = dirname($_SERVER['SCRIPT_FILENAME'] ?? __FILE__);
    $siteRoot = dirname($scriptDir);
    if (!is_file($siteRoot . '/.config.php') && is_file(dirname(__DIR__) . '/.config.php')) {
        $siteRoot = dirname(__DIR__);
    }
}

$config = [];
if (is_file($siteRoot . '/.config.php')) {
    $loaded = require $siteRoot . '/.config.php';
    if (is_array($loaded)) {
        $config = $loaded;
    }
}
$siteTitle = (string)($config['title'] ?? 'dirpub');
$siteDescription = (string)($config['description'] ?? '');
$lang = (string)($config['lang'] ?? 'ja');
$gaId = (string)($config['ga_id'] ?? '');
$path = $requestUri;
if ($basePath !== '' && str_starts_with($path, $basePath)) {
    $path = substr($path, strlen($basePath));
}
$path = '/' . trim($path, '/');
if ($path !== '/') {
    $path .= '/';
}

function e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

// Resolve a URL path to a filesystem path inside the site root.
// Returns null when it escapes the root or does not exist.
function resolve_path(string $siteRoot, string $urlPath): ?string
{
    $rel = trim($urlPath, '/');
    $fs = $rel === '' ? $siteRoot : $siteRoot . '/' . $rel;
    $real = realpath($fs);
    if ($real === false) {
        return null;
    }
    $rootReal = realpath($siteRoot);
    if ($rootReal === false || ($real !== $rootReal && !str_starts_with($real, $rootReal . DIRECTORY_SEPARATOR))) {
        return null;
    }
    return $real;
}

// Parse .index.txt: lines of "slug: Title". Returns ordered map slug => title.
function read_index(string $dir): ?array
{
    $file = $dir . '/.index.txt';
    if (!is_file($file)) {
        return null;
    }
    $items = [];
    foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $pos = strpos($line, ':');
        if ($pos === false) {
            $items[$line] = $line;
        } else {
            $slug = trim(substr($line, 0, $pos));
            $title = trim(substr($line, $pos + 1));
            if ($slug !== '') {
                $items[$slug] = $title !== '' ? $title : $slug;
            }
        }
    }
    return $items;
}

// Title of a markdown/text file: first "# heading", else filename.
function file_title(string $fsPath): string
{
    $ext = strtolower(pathinfo($fsPath, PATHINFO_EXTENSION));
    if (in_array($ext, ['md', 'txt'], true)) {
        $head = file_get_contents($fsPath, false, null, 0, 4096);
        if ($head !== false && preg_match('/^#\s+(.+)$/m', $head, $m)) {
            return trim($m[1]);
        }
    }
    return pathinfo($fsPath, PATHINFO_FILENAME);
}

const CONTENT_EXTS = ['md', 'txt', 'csv', 'tsv', 'htm', 'html'];
const IMAGE_EXTS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'avif'];

// List displayable items in a directory.
// Returns list of ['slug','title','is_dir','fs'].
function list_items(string $dir): array
{
    $index = read_index($dir);
    $items = [];
    if ($index !== null) {
        foreach ($index as $slug => $title) {
            $fs = $dir . '/' . $slug;
            if (is_dir($fs)) {
                $items[] = ['slug' => $slug, 'title' => $title, 'is_dir' => true, 'kind' => 'dir', 'fs' => $fs];
                continue;
            }
            // slug may omit the extension: try known content extensions.
            $found = null;
            if (is_file($fs)) {
                $found = $fs;
            } else {
                foreach (array_merge(CONTENT_EXTS, IMAGE_EXTS) as $ext) {
                    if (is_file($fs . '.' . $ext)) {
                        $found = $fs . '.' . $ext;
                        break;
                    }
                }
            }
            if ($found !== null) {
                $items[] = ['slug' => $slug, 'title' => $title, 'is_dir' => false, 'kind' => in_array(strtolower(pathinfo($found, PATHINFO_EXTENSION)), IMAGE_EXTS, true) ? 'image' : 'file', 'fs' => $found];
            }
        }
        return $items;
    }
    $entries = scandir($dir) ?: [];
    sort($entries, SORT_NATURAL | SORT_FLAG_CASE);
    foreach ($entries as $name) {
        if ($name === '.' || $name === '..' || str_starts_with($name, '.')
            || $name === 'favicon.png' || $name === 'apple-touch-icon.png') {
            continue;
        }
        $fs = $dir . '/' . $name;
        if (is_dir($fs)) {
            $items[] = ['slug' => $name, 'title' => $name, 'is_dir' => true, 'kind' => 'dir', 'fs' => $fs];
        } elseif (in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), CONTENT_EXTS, true)) {
            $items[] = [
                'slug' => pathinfo($name, PATHINFO_FILENAME),
                'title' => file_title($fs),
                'is_dir' => false,
                'kind' => 'file',
                'fs' => $fs,
            ];
        } elseif (in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), IMAGE_EXTS, true)) {
            $items[] = [
                'slug' => $name,
                'title' => pathinfo($name, PATHINFO_FILENAME),
                'is_dir' => false,
                'kind' => 'image',
                'fs' => $fs,
            ];
        }
    }
    return $items;
}

// Excerpt of a text/markdown file for listing cards.
function excerpt(string $fs, int $len = 140): string
{
    $ext = strtolower(pathinfo($fs, PATHINFO_EXTENSION));
    if (!in_array($ext, ['md', 'txt'], true)) {
        return '';
    }
    $body = (string)file_get_contents($fs);
    $body = (string)preg_replace('/^#{1,6}\s+.*$/m', '', $body);
    $body = (string)preg_replace('/!\[[^\]]*\]\([^)]*\)/', '', $body);
    $body = (string)preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $body);
    $body = str_replace(['**', '__', '`', '>'], '', $body);
    $body = trim((string)preg_replace('/\s+/u', ' ', $body));
    // Do not depend on the mbstring extension being installed.
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        if (mb_strlen($body) > $len) {
            $body = mb_substr($body, 0, $len) . '…';
        }
    } elseif (preg_match_all('/./us', $body, $chars) > $len) {
        $body = implode('', array_slice($chars[0], 0, $len)) . '…';
    }
    return $body;
}

// Page URLs end with /slug/, so relative links in content need ../
// to reach files sitting next to the source file.
function fix_relative_urls(string $html): string
{
    return (string)preg_replace(
        '/(\b(?:src|href)=")(?!https?:\/\/|\/|#|data:|mailto:)/',
        '$1../',
        $html
    );
}

function render_csv(string $fsPath, string $delimiter): string
{
    $rows = [];
    $fh = fopen($fsPath, 'r');
    if ($fh === false) {
        return '';
    }
    while (($row = fgetcsv($fh, 0, $delimiter, '"', '')) !== false) {
        $rows[] = $row;
    }
    fclose($fh);
    if ($rows === []) {
        return '';
    }
    $html = '<table>';
    foreach ($rows as $i => $row) {
        $tag = $i === 0 ? 'th' : 'td';
        $html .= '<tr>';
        foreach ($row as $cell) {
            $html .= "<$tag>" . e((string)$cell) . "</$tag>";
        }
        $html .= '</tr>';
    }
    return $html . '</table>';
}

function layout(string $title, string $content, array $nav, string $currentPath, string $sidebar = ''): void
{
    global $siteTitle, $siteDescription, $lang, $basePath, $siteRoot, $gaId;
    $fullTitle = $title === $siteTitle ? $siteTitle : $title . ' | ' . $siteTitle;
    $hasCustomCss = is_file($siteRoot . '/custom.css');
    $iconLinks = '';
    if (is_file($siteRoot . '/favicon.png')) {
        $iconLinks .= '<link rel="icon" type="image/png" href="' . e($basePath) . '/favicon.png">';
    }
    if (is_file($siteRoot . '/apple-touch-icon.png')) {
        $iconLinks .= '<link rel="apple-touch-icon" href="' . e($basePath) . '/apple-touch-icon.png">';
    }
    $gaTag = '';
    if (preg_match('/^G-[A-Z0-9]+$/', $gaId)) {
        $gaTag = '<script async src="https://www.googletagmanager.com/gtag/js?id=' . e($gaId) . '"></script>'
            . '<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}'
            . "gtag('js',new Date());gtag('config','" . e($gaId) . "');</script>";
    }
    echo '<!DOCTYPE html><html lang="' . e($lang) . '"><head><meta charset="UTF-8">'
        . $gaTag
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . e($fullTitle) . '</title>'
        . ($siteDescription !== '' ? '<meta name="description" content="' . e($siteDescription) . '">' : '')
        . $iconLinks
        . '<link rel="stylesheet" href="' . e($basePath) . '/.dirpub/assets/style.css?v='
            . (string)@filemtime(__DIR__ . '/assets/style.css') . '">'
        . ($hasCustomCss ? '<link rel="stylesheet" href="' . e($basePath) . '/custom.css?v='
            . (string)@filemtime($siteRoot . '/custom.css') . '">' : '')
        . '</head><body' . ($sidebar !== '' ? ' class="has-sidebar"' : '') . '>'
        . '<header class="site-header"><div class="wrap">'
        . '<a class="site-title" href="' . e($basePath) . '/">' . e($siteTitle) . '</a>'
        . '<nav class="site-nav">';
    foreach ($nav as $item) {
        $href = $basePath . '/' . $item['slug'] . '/';
        $active = str_starts_with($currentPath, '/' . $item['slug'] . '/') ? ' class="active"' : '';
        echo '<a href="' . e($href) . '"' . $active . '>' . e($item['title']) . '</a>';
    }
    echo '</nav></div></header>'
        . ($sidebar !== ''
            ? '<div class="wrap layout"><aside class="sidebar">' . $sidebar . '</aside><main>' . $content . '</main></div>'
            : '<main class="wrap">' . $content . '</main>')
        . '<footer class="site-footer"><div class="wrap">powered by dirpub</div></footer>'
        . '</body></html>';
}

// Navigation: top-level directories from the root listing.
$rootItems = list_items($siteRoot);
$nav = array_values(array_filter($rootItems, fn($i) => $i['is_dir']));

// Dotfiles (.config.php, .index.txt, .htaccess, .dirpub/...) are never
// served as content, whatever the web server routing does.
foreach (explode('/', trim($path, '/')) as $segment) {
    if ($segment !== '' && str_starts_with($segment, '.')) {
        http_response_code(404);
        layout('404', '<h1>ページが見つかりません</h1>', $nav, $path);
        return;
    }
}

// Sitemap: /?sitemap
if (isset($_GET['sitemap'])) {
    $renderTree = function (string $dir, string $urlPath) use (&$renderTree, $basePath): string {
        $html = '<ul class="sitemap">';
        foreach (list_items($dir) as $item) {
            if (($item['kind'] ?? '') === 'image') { continue; }
            $href = $basePath . $urlPath . $item['slug'] . '/';
            $html .= '<li><a href="' . e($href) . '">' . e($item['title']) . '</a>';
            if ($item['is_dir']) {
                $html .= $renderTree($item['fs'], $urlPath . $item['slug'] . '/');
            }
            $html .= '</li>';
        }
        return $html . '</ul>';
    };
    layout('サイトマップ', '<h1>サイトマップ</h1>' . $renderTree($siteRoot, '/'), $nav, $path);
    return;
}

// Resolve the requested path: directory, or file (extension may be omitted).
$fsPath = resolve_path($siteRoot, $path);
$isDir = $fsPath !== null && is_dir($fsPath);
if ($fsPath === null || (!$isDir && !is_file($fsPath))) {
    // Try adding a content extension: /api/posts/ -> api/posts.md
    $trimmed = trim($path, '/');
    $found = null;
    foreach (CONTENT_EXTS as $ext) {
        $candidate = resolve_path($siteRoot, '/' . $trimmed . '.' . $ext);
        if ($candidate !== null && is_file($candidate)) {
            $found = $candidate;
            break;
        }
    }
    if ($found !== null) {
        $fsPath = $found;
        $isDir = false;
    }
}

if ($fsPath === null) {
    http_response_code(404);
    layout('404', '<h1>ページが見つかりません</h1>', $nav, $path);
    return;
}

// Breadcrumbs from .index.txt titles along the way.
function breadcrumbs(string $siteRoot, string $urlPath, string $basePath, string $siteTitle): string
{
    $parts = array_values(array_filter(explode('/', trim($urlPath, '/'))));
    if ($parts === []) {
        return '';
    }
    $html = '<nav class="breadcrumbs"><a href="' . e($basePath) . '/">' . e($siteTitle) . '</a>';
    $dir = $siteRoot;
    $acc = '';
    foreach ($parts as $part) {
        $index = read_index($dir);
        $title = $index[$part] ?? $part;
        $acc .= '/' . $part;
        $html .= ' <span class="sep">/</span> <a href="' . e($basePath . $acc) . '/">' . e($title) . '</a>';
        $dir .= '/' . $part;
    }
    return $html . '</nav>';
}

// Sidebar: listings of each ancestor directory (parent first, then upward),
// like fidip's side menu. $depth = number of directory segments to show.
function sidebar(string $siteRoot, string $urlPath, string $basePath, int $depth): string
{
    $parts = array_values(array_filter(explode('/', trim($urlPath, '/'))));
    if ($depth < 1 || $parts === []) {
        return '';
    }
    // Collect ancestor directories, then render inner (parent) first.
    $levels = [];
    $dir = $siteRoot;
    $acc = '';
    for ($i = 0; $i < $depth; $i++) {
        $parentIndex = read_index($dir);
        $title = $parentIndex[$parts[$i]] ?? $parts[$i];
        $dir .= '/' . $parts[$i];
        $acc .= '/' . $parts[$i];
        if (!is_dir($dir)) {
            break;
        }
        $levels[] = ['i' => $i, 'dir' => $dir, 'acc' => $acc, 'title' => $title];
    }
    $html = '';
    foreach (array_reverse($levels) as $level) {
        $i = $level['i'];
        $dir = $level['dir'];
        $acc = $level['acc'];
        $title = $level['title'];
        $items = array_filter(list_items($dir), fn($it) => ($it['kind'] ?? '') !== 'image');
        if ($items === []) {
            continue;
        }
        $html .= '<section class="side-section"><h2><a href="' . e($basePath . $acc) . '/">'
            . e($title) . '</a></h2><ul>';
        foreach ($items as $item) {
            $href = $basePath . $acc . '/' . $item['slug'] . '/';
            $active = isset($parts[$i + 1]) && $parts[$i + 1] === $item['slug']
                ? ' class="active"' : '';
            $html .= '<li><a href="' . e($href) . '"' . $active . '>' . e($item['title']) . '</a></li>';
        }
        $html .= '</ul></section>';
    }
    return $html;
}

$segments = array_values(array_filter(explode('/', trim($path, '/'))));
$sidebar = sidebar($siteRoot, $path, $basePath, count($segments) - 1);

if ($isDir) {
    $items = list_items($fsPath);
    // Directory title: from parent .index.txt, else site title / dirname.
    $title = $siteTitle;
    if ($path !== '/') {
        $parentDir = dirname($fsPath);
        $slug = basename($fsPath);
        $parentIndex = read_index($parentDir);
        $title = $parentIndex[$slug] ?? $slug;
    }
    $html = breadcrumbs($siteRoot, $path, $basePath, $siteTitle);
    if ($path !== '/') {
        $html .= '<h1>' . e($title) . '</h1>';
    }
    // If the directory has an index.md / index.txt content file, show it first.
    foreach (['index.md', 'index.txt'] as $indexFile) {
        $indexFs = $fsPath . '/' . $indexFile;
        // .index.txt is the listing definition, not content; plain index.txt is content.
        if (is_file($indexFs)) {
            $body = (string)file_get_contents($indexFs);
            $html .= '<article>' . (str_ends_with($indexFile, '.md')
                ? render_markdown($body)
                : '<pre class="text-body">' . e($body) . '</pre>') . '</article>';
            break;
        }
    }
    $pages = array_filter($items, fn($i) => ($i['kind'] ?? 'file') !== 'image');
    $images = array_filter($items, fn($i) => ($i['kind'] ?? '') === 'image');
    if ($pages !== []) {
        $html .= '<ul class="item-list">';
        foreach ($pages as $item) {
            $href = $basePath . $path . $item['slug'] . '/';
            $ex = $item['is_dir'] ? '' : excerpt($item['fs']);
            $html .= '<li><a href="' . e($href) . '"><span class="item-body"><span class="item-title">'
                . e($item['title']) . '</span>'
                . ($ex !== '' ? '<span class="item-excerpt">' . e($ex) . '</span>' : '')
                . '</span></a></li>';
        }
        $html .= '</ul>';
    }
    if ($images !== []) {
        $html .= '<div class="gallery">';
        foreach ($images as $item) {
            $src = $basePath . $path . rawurlencode(basename($item['fs']));
            $html .= '<figure><a href="' . e($src) . '">'
                . '<img src="' . e($src) . '" alt="' . e($item['title']) . '" loading="lazy"></a>'
                . '<figcaption>' . e($item['title']) . '</figcaption></figure>';
        }
        $html .= '</div>';
    }
    layout($title, $html, $nav, $path, $sidebar);
    return;
}

// Single file page. Only content files are rendered; anything else
// (php, html, images...) is either served as-is by the web server or 404.
$ext = strtolower(pathinfo($fsPath, PATHINFO_EXTENSION));
if (!in_array($ext, CONTENT_EXTS, true)) {
    http_response_code(404);
    layout('404', '<h1>ページが見つかりません</h1>', $nav, $path);
    return;
}
$title = file_title($fsPath);
// Prefer the title from the parent .index.txt when listed there.
$parentIndex = read_index(dirname($fsPath));
$slug = pathinfo($fsPath, PATHINFO_FILENAME);
if ($parentIndex !== null && isset($parentIndex[$slug])) {
    $title = $parentIndex[$slug];
}
$body = (string)file_get_contents($fsPath);
$content = match ($ext) {
    'md' => fix_relative_urls(render_markdown($body)),
    'csv' => render_csv($fsPath, ','),
    'tsv' => render_csv($fsPath, "\t"),
    // HTML files are the site owner's own content: show as-is,
    // extracting <body> when it is a full document.
    'htm', 'html' => fix_relative_urls(preg_match('/<body[^>]*>(.*)<\/body>/is', $body, $m) ? $m[1] : $body),
    default => '<pre class="text-body">' . e($body) . '</pre>',
};
$html = breadcrumbs($siteRoot, $path, $basePath, $siteTitle)
    . '<article>' . $content . '</article>';
layout($title, $html, $nav, $path, $sidebar);

// ---- Markdown renderer (from myblog) ----
// Minimal Markdown renderer (no external dependencies).
// Raw HTML in the source is always escaped (XSS-safe by design).
// Supported: headings, paragraphs, bold/italic/strikethrough, inline code,
// code blocks, links, images, ul/ol lists, blockquotes, hr, tables.

function md_escape(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function md_inline(string $text): string
{
    // $text is already HTML-escaped.
    // Protect inline code spans from further processing.
    $codes = [];
    $text = preg_replace_callback('/`([^`]+)`/', function ($m) use (&$codes) {
        $codes[] = '<code>' . $m[1] . '</code>';
        return "\x00" . (count($codes) - 1) . "\x00";
    }, $text);

    // Images ![alt](src) — only http(s) or site-relative paths.
    $text = preg_replace_callback('/!\[([^\]]*)\]\(([^)\s]+)\)/', function ($m) {
        $src = $m[2];
        if (preg_match('#^(javascript|data|vbscript):#i', $src)) {
            return $m[0];
        }
        return '<img src="' . $src . '" alt="' . $m[1] . '" loading="lazy">';
    }, $text);

    // Links [label](url) — only http(s), mailto, or site-relative.
    $text = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function ($m) {
        $url = $m[2];
        if (!preg_match('#^(https?://|mailto:|/|#)#', $url)) {
            return $m[0];
        }
        $ext = preg_match('#^https?://#', $url) ? ' rel="noopener noreferrer"' : '';
        return '<a href="' . $url . '"' . $ext . '>' . $m[1] . '</a>';
    }, $text);

    $text = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $text);
    $text = preg_replace('/__([^_]+)__/', '<strong>$1</strong>', $text);
    $text = preg_replace('/(?<!\*)\*([^*\n]+)\*(?!\*)/', '<em>$1</em>', $text);
    $text = preg_replace('/~~([^~]+)~~/', '<del>$1</del>', $text);

    // Restore code spans.
    $text = preg_replace_callback('/\x00(\d+)\x00/', function ($m) use ($codes) {
        return $codes[(int)$m[1]] ?? '';
    }, $text);

    return $text;
}

function md_is_table_separator(string $line): bool
{
    return (bool)preg_match('/^\s*\|?[\s:|-]+\|?\s*$/', $line)
        && strpos($line, '-') !== false
        && strpos($line, '|') !== false;
}

function md_table_cells(string $line): array
{
    $line = trim($line);
    $line = preg_replace('/^\||\|$/', '', $line);
    return array_map('trim', explode('|', $line));
}

function render_markdown(string $md): string
{
    $md = str_replace(["\r\n", "\r"], "\n", $md);
    $lines = explode("\n", $md);
    $html = [];
    $i = 0;
    $n = count($lines);

    while ($i < $n) {
        $line = $lines[$i];

        if (trim($line) === '') {
            $i++;
            continue;
        }

        // Fenced code block
        if (preg_match('/^```(\S*)\s*$/', trim($line), $m)) {
            $lang = $m[1];
            $buf = [];
            $i++;
            while ($i < $n && !preg_match('/^```\s*$/', trim($lines[$i]))) {
                $buf[] = $lines[$i];
                $i++;
            }
            $i++; // closing fence
            $cls = $lang !== '' ? ' class="language-' . md_escape($lang) . '"' : '';
            $html[] = '<pre><code' . $cls . '>' . md_escape(implode("\n", $buf)) . '</code></pre>';
            continue;
        }

        // Heading
        if (preg_match('/^(#{1,6})\s+(.*?)\s*#*\s*$/', $line, $m)) {
            $level = strlen($m[1]);
            $html[] = "<h{$level}>" . md_inline(md_escape($m[2])) . "</h{$level}>";
            $i++;
            continue;
        }

        // Horizontal rule
        if (preg_match('/^\s*(-{3,}|\*{3,}|_{3,})\s*$/', $line)) {
            $html[] = '<hr>';
            $i++;
            continue;
        }

        // Table: header row + separator row
        if ($i + 1 < $n && strpos($line, '|') !== false && md_is_table_separator($lines[$i + 1])) {
            $header = md_table_cells($line);
            $i += 2;
            $rows = [];
            while ($i < $n && trim($lines[$i]) !== '' && strpos($lines[$i], '|') !== false) {
                $rows[] = md_table_cells($lines[$i]);
                $i++;
            }
            $t = '<table><thead><tr>';
            foreach ($header as $c) {
                $t .= '<th>' . md_inline(md_escape($c)) . '</th>';
            }
            $t .= '</tr></thead><tbody>';
            foreach ($rows as $row) {
                $t .= '<tr>';
                foreach ($header as $idx => $_) {
                    $t .= '<td>' . md_inline(md_escape($row[$idx] ?? '')) . '</td>';
                }
                $t .= '</tr>';
            }
            $t .= '</tbody></table>';
            $html[] = $t;
            continue;
        }

        // Blockquote
        if (preg_match('/^\s*>\s?/', $line)) {
            $buf = [];
            while ($i < $n && preg_match('/^\s*>\s?(.*)$/', $lines[$i], $m)) {
                $buf[] = $m[1];
                $i++;
            }
            $html[] = '<blockquote>' . render_markdown(implode("\n", $buf)) . '</blockquote>';
            continue;
        }

        // Unordered list
        if (preg_match('/^\s*[-*+]\s+/', $line)) {
            $items = [];
            while ($i < $n && preg_match('/^\s*[-*+]\s+(.*)$/', $lines[$i], $m)) {
                $items[] = $m[1];
                $i++;
            }
            $html[] = '<ul>' . implode('', array_map(
                fn($it) => '<li>' . md_inline(md_escape($it)) . '</li>',
                $items
            )) . '</ul>';
            continue;
        }

        // Ordered list
        if (preg_match('/^\s*\d+[.)]\s+/', $line)) {
            $items = [];
            while ($i < $n && preg_match('/^\s*\d+[.)]\s+(.*)$/', $lines[$i], $m)) {
                $items[] = $m[1];
                $i++;
            }
            $html[] = '<ol>' . implode('', array_map(
                fn($it) => '<li>' . md_inline(md_escape($it)) . '</li>',
                $items
            )) . '</ol>';
            continue;
        }

        // Paragraph: consume until blank line or block start
        $buf = [$line];
        $i++;
        while ($i < $n && trim($lines[$i]) !== ''
            && !preg_match('/^(#{1,6}\s|```|\s*>\s?|\s*[-*+]\s+|\s*\d+[.)]\s+)/', $lines[$i])
            && !($i + 1 < $n && strpos($lines[$i], '|') !== false && md_is_table_separator($lines[$i + 1]))) {
            $buf[] = $lines[$i];
            $i++;
        }
        $html[] = '<p>' . md_inline(md_escape(implode("\n", $buf))) . '</p>';
    }

    return implode("\n", $html);
}
