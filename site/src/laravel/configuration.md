# Configuration

The package works without any configuration. When you want to change a default, such as the paper size or the font, publish the config file:

```bash
php artisan vendor:publish --tag=quoin-config
```

That creates `config/quoin.php`. The tables below list every key in it.

## Documents

| Key | Default | Description |
|---|---|---|
| `prefix` | `'doc'` | The Blade tag prefix. Lowercase letters, digits and dashes only. Read when the app boots. |
| `paper` | `'a4'` | The page size when `<x-doc::page>` doesn't set one. A paper name, or a width and height like `'8.5in 11in'`. |
| `margin` | `'20mm'` | The page margin when `<x-doc::page>` doesn't set one. |
| `theme` | `[]` | The document defaults: font, size, color. See [Theme](#theme) below. |
| `styles` | `[]` | [Named styles](/guide/styles.md#named-styles), written with the same names as tag attributes. |
| `fonts` | `[]` | Extra font families. See [Fonts](/guide/fonts.md). |
| `fallback_fonts` | `[]` | Families to try, in order, for characters the main font doesn't have. |
| `math_font` | `null` | Path to the OpenType math font for [equations](/guide/equations.md#the-math-font). `null` is the bundled STIX Two Math. Relative paths start at `base_path()`. A CFF font is embedded whole, which can add a few hundred KB to each PDF. |
| `font_word_names` | `[]` | The name Word uses for a family, as `'Family' => 'Word name'`. The family must be bundled or listed in `fonts`. Cousine is `Courier New` unless set here. See [Word font names](/guide/fonts.md#word-font-names). |
| `bookmarks` | `true` | Builds the PDF's [bookmarks panel](/guide/pages.md#bookmarks) from headings. `false` leaves it empty. |
| `tagged` | `false` | Writes [accessible (tagged) PDFs](/guide/accessibility.md), which need a document title and language. `->tagged()` or `->tagged(false)` overrides it for one document. |
| `pdfa` | `null` | Writes [archival PDF/A files](/guide/pdfa.md) at a level: `'1b'`, `'2b'`, `'2u'` (the usual choice), `'2a'`, `'3b'`, `'3u'` or `'3a'`. `null` is a regular PDF. The "a" levels also tag the PDF. It can't be combined with `encrypt()`. `->pdfA()` overrides it for one document, and `->pdfA(null)` opts out. |
| `image_path` | `null` | The base directory for relative `<x-doc::image src>` paths. `null` means `public_path()`. |
| `cache_dir` | `null` | Where to cache parsed fonts. `null` uses `storage/framework/cache/quoin`, and `false` turns the disk cache off. |

### Theme

The theme is the set of defaults every document starts from. For example, this makes every document use 10 point Inter in a dark gray:

```php
'theme' => [
    'font_family' => 'Inter',
    'font_size' => 10,
    'color' => 'slate-800',
],
```

These are the keys you can set. If you use a key that isn't in this list, you get an error that names it.

| Key | What it sets |
|---|---|
| `font_family` | The font for body text. |
| `mono_family` | The font for code and for anything set in `monospace`. It must be bundled or listed in `fonts`. The default is `Cousine`. |
| `font_size` | The size of body text, in points. |
| `color` | The text color. |
| `line_height` | The line height. |
| `code_theme` | The color theme for code blocks. It takes the place of `code.theme`. |
| `styles` | Named styles, written as `name => attributes`. They're merged onto the built-in styles. If the top-level `styles` setting defines the same name, that one wins. |

You can also change the theme for a single document or page. See [Theme per document or page](./going-further.md#theme-per-document-or-page).

## Errors

| Key | Default | Description |
|---|---|---|
| `overflow` | `null` | `'throw'` or `'clip'`. `null` throws in `local` and `testing` and clips everywhere else. See [Content that doesn't fit](/guide/pages.md#content-that-doesn-t-fit). |
| `strict` | `false` | When `true`, an export throws instead of dropping content. Turn it on in tests. See [Strict mode](/guide/rich-text.md#strict-mode). |

## Word

| Key | Default | Description |
|---|---|---|
| `docx.toc_page_numbers` | `true` | Fills in the page numbers of a [table of contents](/guide/word-export.md#table-of-contents). That takes a layout pass, about the cost of a PDF export. With `false`, entries have no numbers until the reader updates the field in Word. |
| `docx.rsvg_convert` | `env('QUOIN_RSVG_CONVERT')` | Absolute path to `rsvg-convert`, which then draws [SVG in Word](/guide/word-export.md#svg-in-word) in place of Imagick. Set `QUOIN_RSVG_CONVERT=/usr/bin/rsvg-convert` in `.env`. |

## PowerPoint

| Key | Default | Description |
|---|---|---|
| `pptx.template` | `null` | Path of a PowerPoint file whose [look the slides use](/guide/powerpoint-export.md#your-own-template). `->pptx(template: $path)` sets it for one export. |
| `pptx.rsvg_convert` | `env('QUOIN_RSVG_CONVERT')` | Absolute path to `rsvg-convert`, which then draws the picture beside each [SVG in PowerPoint](/guide/powerpoint-export.md#pictures) in place of Imagick. |

## HTML

| Key | Default | Description |
|---|---|---|
| `html.fonts` | `'none'` | `'none'`, `'embed'`, `'link'` or `'sources'`. See [Fonts in HTML](/guide/web-fonts.md). |
| `html.font_url` | `null` | A `FontUrlResolver` class. Required when `fonts` is `'link'`. |
| `html.image_url` | `null` | An `ImageUrlResolver` class. `null` embeds images as data URIs. |
| `html.inline_svgs` | `false` | `true` writes SVGs into the page as markup so their text uses the page's fonts. Use only when you trust every SVG: inline SVG runs in the page. See [Inline SVGs](/guide/html-export.md#inline-svgs). |
| `html.font_sources` | `[GoogleFonts::class]` | The font sources to check, in order, when `fonts` is `'sources'`. |
| `html.google_fonts.host` | `'https://fonts.googleapis.com'` | Use `'https://fonts.bunny.net'` for Bunny Fonts. |
| `html.google_fonts.display` | `'swap'` | `font-display`: `auto`, `block`, `swap`, `fallback` or `optional`. |
| `html.google_fonts.families` | `null` | `null` for every family, or a list of the families to load. |
| `html.local_fonts.mode` | `'embed'` | `'embed'` or `'link'`. |
| `html.local_fonts.families` | `null` | `null` for every registered family, or a list. |

The resolver settings take a class name, not a closure. Laravel can't cache a config file that contains closures, so if you use one you get an error that names the key. Laravel's container creates the class, which means you can inject dependencies through its constructor. Here's a resolver that gives each image a URL under `img/`:

```php
namespace App\Pdf;

use Quoin\Image;
use Quoin\Laravel\Html\ImageUrlResolver;

final class CdnImageUrl implements ImageUrlResolver
{
    public function __invoke(Image $image): ?string
    {
        $path = $image->path();

        return $path !== null ? asset('img/' . basename($path)) : null; // null embeds
    }
}
```

## Markup

| Key | Default | Description |
|---|---|---|
| `markup.images` | `null` | An `ImageResolver` class. `null` treats every `<img>` as missing. |
| `markup.styles` | `'theme'` | `'theme'` or `'original'`. See [Rich text](/guide/rich-text.md#style-modes). |
| `markup.blank_paragraphs` | `'drop'` | What to do with a paragraph that holds only `&nbsp;` or `<br>`: `'drop'` it or `'keep'` it. |
| `markup.toc` | `true` | `false` keeps the headings markup converts out of tables of contents. See [Rich text](/guide/rich-text.md#headings-and-the-table-of-contents). |
| `markup.highlight` | `true` | `false` keeps `<pre><code class="language-x">` as plain `pre` blocks instead of [code blocks](/guide/text.md#code-blocks). |

### Markup images

A resolver for a rich text editor that stores uploads on the default disk and serves resized copies from `/public/images/{size}/files/uploaded/editor/…`:

```php
namespace App\Markup;

use Illuminate\Support\Facades\Storage;
use Quoin\Laravel\Markup\ImageResolver;

final class EditorImages implements ImageResolver
{
    public function __invoke(string $src): ?string
    {
        if (preg_match('#^/public/images/[^/]+/(files/uploaded/editor/.+)$#', $src, $m) !== 1) {
            return null;
        }
        // Reject NUL and any `..` segment: the disk would normalise `editor/../../private/x` to `private/x`.
        if (str_contains($m[1], "\0") || in_array('..', preg_split('#[/\\\\]#', $m[1]) ?: [], true)) {
            return null;
        }
        $disk = Storage::disk();

        return $disk->exists($m[1]) ? $disk->get($m[1]) : null;
    }
}
```

```php
'markup' => ['images' => \App\Markup\EditorImages::class],
```

One tag can use a different resolver through its `images` attribute, which takes another class that implements `ImageResolver`:

```blade
<x-doc::markup :html="$body" images="App\Markup\LegacyImages" />
```

`images="none"`, in lower case, turns images off for that tag. Each image then shows its alt text, as a missing image does.

Within one conversion the resolver is called once for each distinct `src`. Later images with the same `src` reuse the answer, a null included.

A resolver is built once per request, queue job or Octane request, and every markup tag in it shares the instance. A cache kept in a property lasts that long. For longer, use Laravel's cache.

## Code

Syntax highlighting for [code blocks](/guide/text.md#code-blocks) needs `phiki/phiki`.

| Key | Default | Description |
|---|---|---|
| `code.theme` | `null` | The default theme. `null` is `quoin-light`. A name from Phiki's bundled themes or `code.themes`. |
| `code.variant` | `null` | `null`, `'strip'` or `'caption'`: the look of blocks that don't set a `variant`. |
| `code.grammars` | `[]` | `'name' => path` to a TextMate grammar JSON file. |
| `code.themes` | `[]` | `'name' => path` to a TextMate theme JSON file. |
| `code.aliases` | `[]` | `'alias' => 'language'`. |
| `code.injections` | `[]` | VS Code style injection grammars, as a list of `['path' => …, 'into' => ['source.x', …]]`. Each is merged into the grammars with those scope names, which can include one from `code.grammars`. |

A path that can't be read, or a grammar or theme that isn't valid, throws an error that names the key, such as `quoin.code.grammars.demo`.

## Preview

| Key | Default | Description |
|---|---|---|
| `preview.enabled` | `env('QUOIN_PREVIEW', false)` | Turns on the [preview routes](./preview.md). |
| `preview.path` | `'_quoin'` | The URL prefix for the preview routes. |

Mistakes in the `html.*`, `markup.*` and `code.*` settings are reported the first time they're used, not when the app boots. For fonts in HTML, that means `html.font_sources` is only read when `html.fonts` is `'sources'`, and `html.google_fonts` and `html.local_fonts` are only read when their class is in that list. A closure in `html.font_sources` is rejected with an error that names the key and the position, such as `quoin.html.font_sources.1`.
