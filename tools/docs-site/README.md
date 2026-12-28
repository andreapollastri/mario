# mario.web.ap.it — the docs site

The site Netlify publishes from `docs/` is **built**, not written by hand: change the sources here, run the build, and commit both.

| Source | What it is |
| --- | --- |
| `pages/*.php` | One file per page: its address, title, description, lead, social card, and body (HTML with the helpers below) |
| `partials/layout.php` | The shell of every page: head and SEO, header, sidebar, table of contents, footer, search |
| `helpers.php` | `shot()`, `clips()`, `term()`, `install_player()`, `code()`, `tree()`, `callout()`, `table()`, `cards()`, `install()`, `icon()`, `logo()`, and the order of the docs (`nav_sections()`) |
| `family.php` | The carousel of the sibling projects, the same on each of their sites |
| `clips.php` | The clips: short scenes over the screenshots — a camera, a cursor, a caption |
| `install-steps.php` | The installation as `scripts/autoinstall.sh` prints it, step by step |
| `assets/` | `site.css`, `site.js` (search, theme, clips, terminal), and the fonts — Geist, Geist Mono, Caveat (OFL) |
| `media.mjs` | The screenshots as WebP in `docs/img/shots/`, and the icons from `docs/favicon.svg` |
| `og.mjs` | One social card per page in `docs/og/` |

## Build

```bash
php tools/docs-site/build.php
```

It needs only PHP 8.1. It writes the pages, the search index, `sitemap.xml`, `robots.txt`, `llms.txt` and `llms-full.txt`, and fails when a link or an anchor leads nowhere. CI builds the site again and fails when `docs/` is not what comes out.

The pictures need Node and, once, `npm install` in this directory. With the [demo](../../demo/README.md) running:

```bash
node demo/screenshots.mjs                 # all of them, or only the names you give
node tools/docs-site/media.mjs            # when a screenshot or the icon changed
node tools/docs-site/og.mjs               # when a title changed
```

Preview with `php -S 127.0.0.1:8090 -t docs`, in light and dark, on a laptop and on a phone.

## Writing a page

```php
<?php

return [
    'path' => '/docs/my-page/',               // the address; add it to nav_sections() in helpers.php
    'title' => 'My page',                     // the <title> and the search
    'nav' => 'My page',                       // the sidebar, if it is not the title
    'description' => 'One sentence for search engines and the social card.',
    'lead' => 'The paragraph under the title.',
    'og' => ['title' => 'My {page}', 'kicker' => 'Docs · Run it'],   // {…} is highlighted
    'body' => function () { ?>
<h2 id="a-section">A section</h2>
<p>Text, with <code>code</code>.</p>
<?= code('sudo mario status', 'bash') ?>
<?= shot('databases', 'What the picture shows, for a screen reader') ?>
<?php },
];
```

- Every `<h2>` and `<h3>` gets an entry in the table of contents and in the search.
- A shot of a clip has `cam` `[scale, focus x, focus y]` and `cur` `[x, y]`, fractions of the screenshot: when a page of the panel changes and its picture is taken again, check the clips that use it.
