# Untrusted input

Most documents carry something a user typed, such as a name, a comment or a pasted answer. This page tells you which inputs are safe to fill from user content, and which must only come from you.

## Safe for user content

- **Text.** Text in `Text`, `Span`, table cells, code blocks and Blade tags is written as text in every format. It's escaped in HTML, Word, and PowerPoint, so markup in it shows as characters. Invalid UTF-8 is replaced with U+FFFD and reported.
- **Rich text.** `Markup::html()` and `<x-doc::markup>` are made for pasted and stored HTML. Here's what they do with it:
  - `script`, `style`, `template`, `head`, `noscript`, `object` and `embed` are removed with their content.
  - `iframe`, `video` and `audio` become a link to their source.
  - Classes, ids and `data-*` attributes don't style anything. The only ones read are a code block's language class and the formula data of a Wiris image.
  - A link keeps its text but loses its link, and this is reported, unless its scheme is `http`, `https`, `mailto` or `tel`, or it's a `#fragment`.
  - Pasted CSS can only set colors, sizes, weight, style, decoration, alignment, spacing and columns. It can never set a URL, and its lengths are clamped to what a page can hold.
  - The conversion never downloads an image itself. It asks your [image resolver](./rich-text.md#images), and only the resolver decides what a `src` may load.
  - The conversion never throws for its content.
- **Links.** `Link::to()` and `Span::link()` accept the same links and throw `InvalidValue` for any other, so a `javascript:` link from a user can't reach the document.
- **Equations.** TeX and MathML input have limits on size, nesting and macro expansion. They're listed under [MathML input](./equations.md#mathml-input) and [TeX input](./equations.md#tex-input). A formula that goes past a limit is drawn as far as it got, with a note. It never throws.
- **SVG in PDF, Word, and PowerPoint.** The SVG reader never loads external files or DTDs. It refuses a document that declares entities, one over 10 MB, and one that would take too long to draw. Scripts and event handlers are removed. The same holds in HTML export while `inlineSvgs` is off, which is the default, because each SVG is then written as an image.
- **QR codes.** A code holds any string. Text longer than a code can hold throws `InvalidValue`.
- **Setter values.** A value out of range, such as a negative width or a size that isn't a finite number, throws `InvalidValue` when the setter is called. So a number taken from a request fails early and doesn't break the layout.

## From you only

- **File paths.** `Image::file()`, `PdfPage::file()`, font paths and the math font path read whatever file they're given. Don't build one from user input. For uploads, read the bytes yourself and pass them with `Image::bytes()`.
- **Paths in Blade.** The `src` of `<x-doc::image>`, `<x-doc::svg>` and `<x-doc::pdf-page>`, and a page's `template`, are paths. A relative path stays inside `quoin.image_path` (`public_path()` when it isn't set). An absolute path, or a stream wrapper such as `file://` or `phar://`, is read as given. Blade attributes reach the tags unescaped, so never bind user input to one of these.
- **Inline SVG in HTML.** With `inlineSvgs` on, each SVG becomes part of the page. Its links, including `javascript:` links, are kept, and it can make the browser fetch external resources. See [Inline SVGs](./html-export.md#inline-svgs). Leave the option off for SVGs that users upload.
- **PDF templates.** The PDF library reads a page template and draws it as it is. Use templates you made or chose.
- **PowerPoint templates.** The masters, layouts, and theme of a [template](./powerpoint-export.md#your-own-template) are copied into the file. Use templates you made or chose, never an upload.
- **Fonts.** Font files are parsed and embedded. Use fonts you chose.

## Image size

An image that isn't readable, such as a truncated or corrupt upload, throws `ImageUnreadable` when the document is rendered. The picture's pixel size isn't limited, though. A small file can decode to a very large picture and use a lot of memory. Check an uploaded image's dimensions first, for example with `getimagesizefromstring()`, and refuse any that are larger than you need.

## Time and memory

The limits above stop input that would take unbounded time or memory. They don't stop input that's simply large. A long document takes longer to make, and a document over 10,000 pages throws `LayoutOverflow`.

Code blocks in rich text are highlighted by default, and highlighting very long code takes time. Turn it off with `code: false` in the markup options when you don't need it.

Keep PHP's `memory_limit` and `max_execution_time` set for requests and jobs that render user content. Render large documents in a queued job, not in a web request.

## Reporting a vulnerability

If you find a way around any of this, please report it privately, as the [security policy](https://github.com/One-Learning-Community/quoin/blob/main/SECURITY.md) describes. Please don't open a public issue for it.
