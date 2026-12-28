<?php

/**
 * Builds mario.web.ap.it into docs/ (what Netlify publishes): the pages of pages/*.php in the layout, the search
 * index, the sitemap, robots.txt, llms.txt and llms-full.txt, the web manifest, and the assets with a version in
 * their address.
 *
 *   php tools/docs-site/build.php
 *
 * No dependency: PHP 8.1 and this folder. The pictures (media.mjs) and the social cards (og.mjs) are made by the
 * Node scripts beside it, and only when they change.
 */

declare(strict_types=1);

const SITE = 'https://mario.web.ap.it';
const REPO = 'https://github.com/andreapollastri/mario';

$src = __DIR__;
$root = dirname(__DIR__, 2);
$out = $root.'/docs';
define('VERSION', trim((string) file_get_contents($root.'/VERSION')) ?: '0.0.0');

require $src.'/helpers.php';

// ------------------------------------------------------------------ assets

$assets = [];
@mkdir($out.'/assets/fonts', 0755, true);
foreach (['site.css', 'site.js'] as $file) {
    $body = (string) file_get_contents($src.'/assets/'.$file);
    file_put_contents($out.'/assets/'.$file, $body);
    $assets[$file] = '/assets/'.$file.'?v='.substr(sha1($body), 0, 10);
}
foreach (glob($src.'/assets/fonts/*') ?: [] as $font) {
    copy($font, $out.'/assets/fonts/'.basename($font));
}
$GLOBALS['assets'] = $assets;

// ------------------------------------------------------------------ pages

$pages = [];
foreach (glob($src.'/pages/*.php') ?: [] as $file) {
    $page = require $file;
    $page['file'] = 'tools/docs-site/pages/'.basename($file);
    $pages[$page['path']] = $page;
}

$GLOBALS['docsNav'] = docs_nav($pages);
$GLOBALS['pages'] = $pages;
$search = [];
$full = [];
$modified = [];

foreach ($pages as $path => $page) {
    $GLOBALS['page'] = $page;
    ob_start();
    ($page['body'])();
    $content = (string) ob_get_clean();
    [$content, $toc] = anchor_headings($content, ($page['layout'] ?? 'docs') === 'docs');
    $page['toc'] = $toc;
    $GLOBALS['page'] = $page;

    ob_start();
    require $src.'/partials/layout.php';
    $html = (string) ob_get_clean();
    // Blank lines out, except inside <pre>, where they are content.
    $html = implode('', array_map(
        static fn (string $part): string => str_starts_with($part, '<pre') ? $part : (preg_replace("/\n\s*\n+/", "\n", $part) ?? $part),
        preg_split('/(<pre\b.*?<\/pre>)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html]
    ));

    $target = $path === '/404.html' ? $out.'/404.html' : $out.rtrim($path, '/').'/index.html';
    @mkdir(dirname($target), 0755, true);
    // A page has the date of its last change, not of its last build: the same sources give the same files.
    $before = is_file($target) ? (string) file_get_contents($target) : '';
    $changed = preg_match('/"dateModified":"([\d-]{10})"/', $before, $m) === 1 && str_replace('%%MODIFIED%%', $m[1], $html) === $before ? $m[1] : date('Y-m-d');
    $modified[$path] = $changed;
    file_put_contents($target, str_replace('%%MODIFIED%%', $changed, $html));

    if (($page['index'] ?? true) === true) {
        foreach (sections($content, $page) as $entry) {
            $search[] = $entry;
        }
        $full[] = '# '.html_entity_decode(strip_tags($page['h1'] ?? $page['title']), ENT_QUOTES | ENT_HTML5, 'UTF-8')."\n\nURL: ".SITE.$path."\n\n".($page['description'] ?? '')."\n\n".text_of($content, true);
    }
    echo str_pad($path, 34).' '.number_format(strlen($html) / 1024, 1)." KB\n";
}

// Every link inside the site leads to a page that exists, and every #anchor to an id on it.
$ids = [];
foreach (glob($out.'/{,*/,*/*/}index.html', GLOB_BRACE) ?: [] as $f) {
    $p = '/'.trim(substr(dirname($f), strlen($out)), '/').'/';
    $p = $p === '//' ? '/' : $p;
    preg_match_all('/\sid="([^"]+)"/', (string) file_get_contents($f), $m);
    $ids[$p] = array_flip($m[1]);
}
$broken = 0;
foreach ($ids as $p => $_) {
    $f = $out.rtrim($p, '/').'/index.html';
    preg_match_all('/href="(\/[^"#?]*)?(?:#([^"]+))?"/', (string) file_get_contents($f), $m, PREG_SET_ORDER);
    foreach ($m as $link) {
        $to = ($link[1] ?? '') === '' ? $p : $link[1];
        if (preg_match('~\.(svg|png|ico|webp|mp4|woff2|txt|xml|json|webmanifest|css|js)$~', $to) || str_starts_with($to, '/img/') || str_starts_with($to, '/og/')) {
            continue;
        }
        if (! isset($ids[$to]) || (isset($link[2]) && $link[2] !== '' && ! isset($ids[$to][$link[2]]))) {
            fwrite(STDERR, "! broken link on {$p}: {$link[0]}\n");
            $broken++;
        }
    }
}

file_put_contents($out.'/search.json', json_encode($search, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

// ------------------------------------------------------------------ sitemap, robots, llms, manifest

$urls = '';
foreach ($pages as $path => $page) {
    if (($page['index'] ?? true) !== true) {
        continue;
    }
    $priority = $path === '/' ? '1.0' : ($path === '/docs/' || $path === '/docs/quickstart/' ? '0.9' : '0.8');
    $urls .= '  <url><loc>'.SITE.$path."</loc><lastmod>{$modified[$path]}</lastmod><priority>{$priority}</priority></url>\n";
}
file_put_contents($out.'/sitemap.xml', "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n{$urls}</urlset>\n");
file_put_contents($out.'/robots.txt', "User-agent: *\nAllow: /\n\nSitemap: ".SITE."/sitemap.xml\n");

$llms = "# Mario\n\n> Mario is an open-source (MIT), self-hosted MariaDB server with a web panel and a JSON API, for one Ubuntu 26.04 machine (andreapollastri/mario). MariaDB comes from Ubuntu’s archive; Caddy gets the certificates, for the panel and for MariaDB; a Laravel panel and an API (Sanctum tokens, OpenAPI spec) manage databases, their users with one scope per database, and the addresses each database accepts. Scheduled copies with restore tests, here and on S3 or SFTP; read-only mirrors that freeze when the source loses data; imports from and exports to other MariaDB and MySQL servers; anonymized copies; a data browser with structure editor, diagram and SQL console; a monitor that finds N+1 queries, missing indexes and SQL injection in what applications really send; limits, alerts, an audit log; automatic tuning with swap that grows and shrinks; nightly updates of Mario, MariaDB and the server, with a rollback. A `mario` CLI runs on the server. Version ".VERSION.".\n\n"
    .'Install: `'.INSTALL.'` on a fresh Ubuntu 26.04 server, with DNS pointing at it. The whole documentation as one text file: '.SITE."/llms-full.txt\n";
foreach (nav_sections() as $section => $paths) {
    $llms .= "\n## {$section}\n\n";
    foreach ($paths as $p) {
        if (isset($pages[$p])) {
            $llms .= '- ['.$pages[$p]['title'].']('.SITE.$p.'): '.($pages[$p]['description'] ?? '')."\n";
        }
    }
}
$llms .= "\n## Elsewhere\n\n- [Source and README](".REPO."): Mario on GitHub\n- [Changelog](".REPO."/blob/main/CHANGELOG.md)\n- [Johnny](https://johnny.web.ap.it/): the same idea for S3 storage\n- [MariaDB](https://mariadb.org/): the database underneath\n";
file_put_contents($out.'/llms.txt', $llms);
file_put_contents($out.'/llms-full.txt', preg_replace('/[ \t]+$/m', '', '# Mario '.VERSION." — the documentation\n\nSource: ".SITE."/\n\n".implode("\n\n---\n\n", $full)."\n"));

file_put_contents($out.'/site.webmanifest', json_encode([
    'name' => 'Mario',
    'short_name' => 'Mario',
    'description' => 'Your own MariaDB server: one command to install, a clean panel and an API to run it.',
    'start_url' => '/',
    'display' => 'standalone',
    'background_color' => '#faf8f7',
    'theme_color' => '#1a1012',
    'icons' => [
        ['src' => '/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
        ['src' => '/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
        ['src' => '/icon-maskable.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");

// The social cards og.mjs draws: one per page.
$cards = [];
foreach ($pages as $path => $page) {
    $cards[] = ['slug' => og_slug($path), 'title' => $page['og']['title'] ?? $page['title'], 'kicker' => $page['og']['kicker'] ?? 'Mario', 'path' => $path];
}
@mkdir($out.'/og', 0755, true);
file_put_contents($src.'/og-cards.json', json_encode($cards, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");

echo "\n".count($pages).' pages, '.count($search).' search entries'.($broken ? ", {$broken} broken links" : '')." → docs/\n";
exit($broken ? 1 : 0);
