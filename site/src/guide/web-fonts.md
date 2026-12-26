# Fonts in HTML

A PDF carries its fonts inside the file. An HTML export doesn't. It relies on the browser to find them, and you choose how. You can leave it to the browser, embed the fonts in the page, link to font files you host, or load them from a service such as Google Fonts.

::: tip Google Fonts in PDFs
This page is about HTML exports. To use a Google font in your PDFs, download it with [`quoin:fonts:install`](./fonts.md#fonts-from-google-fonts).
:::

## Choosing a mode

There are four modes. In PHP you pass one as `fontMode` in `HtmlOptions`, and in Laravel you set `html.fonts` in the config.

| Mode | Laravel `html.fonts` | What the browser gets |
|---|---|---|
| `FontMode::None` | `'none'` | It gets a `font-family` list only, so it uses whatever fonts it has. This is the default, and it gives the smallest pages. The list ends in `monospace`, `serif` or `system-ui, sans-serif`, depending on the font's class. A family that isn't registered (say, one that only a web font source serves) gets the sans fallback. |
| `FontMode::Embed` | `'embed'` | It gets your registered font files, embedded in the page as `data:` URIs. The page is self-contained, but large. |
| `FontMode::Link` | `'link'` | It gets `@font-face` rules that point at font files you host. |
| `FontMode::Sources` | `'sources'` | It gets each font family from the first source that has it, such as Google Fonts, Bunny Fonts or your own files. |

## Google Fonts

The browser can load fonts from Google Fonts. You don't write the stylesheet URL yourself. The export works out which families, weights and styles the document uses, and builds the URL from them.

::: code-tabs#style
@tab Laravel config
```php
// config/quoin.php
'html' => [
    'fonts' => 'sources',
    'font_sources' => [\Quoin\Html\GoogleFonts::class],
],
```
@tab PHP
```php
use Quoin\{Document, Page, Text};
use Quoin\Export\{FontMode, HtmlOptions};
use Quoin\Html\GoogleFonts;

$document = Document::make(Page::a4()->body(Text::make('Hello')));

$html = $document->toHtml(new HtmlOptions(
    fullPage: true,
    fontMode: FontMode::Sources,
    fontSources: [new GoogleFonts()],
))->bytes();
```
:::

`GoogleFonts` sets `font-display: swap` by default, so text shows straight away in a fallback font and switches once the web font arrives. You can change it with the `display` argument (`auto`, `block`, `swap`, `fallback` or `optional`), or with `html.google_fonts.display` in Laravel.

The export never fetches the stylesheet, so it can't tell whether Google has a family. If Google doesn't offer a family or a weight, the browser falls back to the next font in the `font-family` list.

## Bunny Fonts

[Bunny Fonts](https://fonts.bunny.net) serves the same fonts with the same API, and says it doesn't log visitors' IP addresses. To use it, you only change the host:

::: code-tabs#style
@tab Laravel config
```php
'html' => [
    'fonts' => 'sources',
    'google_fonts' => ['host' => 'https://fonts.bunny.net'],
],
```
@tab PHP
```php
use Quoin\Export\{FontMode, HtmlOptions};
use Quoin\Html\GoogleFonts;

$options = new HtmlOptions(
    fullPage: true,
    fontMode: FontMode::Sources,
    fontSources: [new GoogleFonts(host: 'https://fonts.bunny.net')],
);
```
:::

## Your own fonts

`LocalFonts` serves the font files you've [registered](./fonts.md#adding-a-font-family). It can embed them in the page, or link to copies you host:

```php
use Quoin\Html\LocalFonts;
use Quoin\Text\FontFace;

LocalFonts::embed();                                  // embed every registered family
LocalFonts::embed(['Acme']);                          // embed only Acme
LocalFonts::link(fn (FontFace $face) => '/fonts/' . basename($face->path));
```

In Laravel, add `LocalFonts` to `font_sources` and set `html.local_fonts.mode` to `'embed'` or `'link'`. Linking uses the `html.font_url` resolver described below.

## Mixing sources

You can list more than one source. For each family, the sources are asked in order, and the first one that has it wins. A common setup is to serve your brand font yourself and load everything else from Google:

::: code-tabs#style
@tab Laravel config
```php
'html' => [
    'fonts' => 'sources',
    'font_sources' => [\Quoin\Html\LocalFonts::class, \Quoin\Html\GoogleFonts::class],
    'local_fonts' => ['mode' => 'embed', 'families' => ['Acme']],
],
```
@tab PHP
```php
use Quoin\Export\{FontMode, HtmlOptions};
use Quoin\Html\{GoogleFonts, LocalFonts};

$options = new HtmlOptions(
    fullPage: true,
    fontMode: FontMode::Sources,
    fontSources: [LocalFonts::embed(['Acme']), new GoogleFonts()],
);
```
:::

`GoogleFonts` accepts every family unless you limit it, so put it last. If you put it first, it would claim your own fonts too. To limit it, pass a list of families:

```php
new GoogleFonts(families: ['Inter', 'Merriweather']);
```

In Laravel, that's `html.google_fonts.families`.

If no source has a family, you get a warning and the browser uses the `font-family` fallbacks. If a source returns an unsafe URL, that source is skipped with a warning and the next one is asked.

## Linking to fonts you host

`FontMode::Link` links every registered font to a URL. You provide a function that takes a font face and returns its URL. Return `null` to leave a font out.

::: code-tabs#style
@tab Laravel
```php
// app/Pdf/FontUrls.php
namespace App\Pdf;

use Quoin\Laravel\Html\FontUrlResolver;
use Quoin\Text\FontFace;

final class FontUrls implements FontUrlResolver
{
    public function __invoke(FontFace $face): ?string
    {
        return asset('fonts/' . basename($face->path));
    }
}
```

```php
// config/quoin.php
'html' => [
    'fonts' => 'link',
    'font_url' => \App\Pdf\FontUrls::class,
],
```
@tab PHP
```php
use Quoin\Export\{FontMode, HtmlOptions};
use Quoin\Text\FontFace;

$options = new HtmlOptions(
    fullPage: true,
    fontMode: FontMode::Link,
    fontUrl: fn (FontFace $face) => 'https://cdn.example.com/fonts/' . basename($face->path),
);
```
:::

## Writing your own source

Any other font service can be a source. A source is a function. It receives a `FontRequest`, which has the family name (`$request->family`) and the weights and styles the document uses (`$request->variants`). It returns a stylesheet URL or a list of font files. It can also return `null`, which passes the family on to the next source.

```php
use Quoin\Export\{FontMode, HtmlOptions};
use Quoin\Html\{FontAnswer, FontRequest, GoogleFonts};

$adobe = fn (FontRequest $request): ?FontAnswer => $request->family === 'Acme Sans'
    ? FontAnswer::stylesheet('https://use.typekit.net/abc1234.css')
    : null;

$options = new HtmlOptions(fullPage: true, fontMode: FontMode::Sources, fontSources: [$adobe, new GoogleFonts()]);
```

To return font files instead of a stylesheet, use `FontAnswer::faces()` with a `FontFaceSrc` for each weight and style.

In Laravel, a source must be a class, because closures can't survive `php artisan config:cache`. Implement `Quoin\Html\FontSource` and add the class name to `font_sources`. The container builds each class, so you can inject dependencies.

```php
use Quoin\Html\{FontAnswer, FontRequest, FontSource};

final class BrandFonts implements FontSource
{
    public function __invoke(FontRequest $request): ?FontAnswer
    {
        return $request->family === 'Acme'
            ? FontAnswer::stylesheet('https://brand.example/fonts.css')
            : null; // null passes the family to the next source
    }
}
```

```php
'font_sources' => [\App\Pdf\BrandFonts::class, \Quoin\Html\GoogleFonts::class],
```

## Privacy

With Google Fonts or Bunny Fonts, every visitor's browser connects to that host, and the host sees their IP address. A German court has ruled that doing this without consent can breach data protection law (LG München I, 3 O 17493/20). Bunny says it doesn't log IP addresses, but the request still goes to a third party.

If that's a concern, serve the fonts yourself. `LocalFonts`, `FontMode::Embed` and `FontMode::Link` all keep every request on your own server.

## Content Security Policy

If your site sends a Content-Security-Policy header, it has to allow the font hosts. This table shows what to add to each directive:

| Source | `style-src` | `font-src` |
|---|---|---|
| Google Fonts | `fonts.googleapis.com` | `fonts.gstatic.com` |
| Bunny Fonts | `fonts.bunny.net` | `fonts.bunny.net` |
| Embedded fonts | | `data:` |
