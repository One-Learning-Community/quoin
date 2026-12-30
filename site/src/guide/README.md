# Introduction

Quoin (pronounced "coin") is a document library for PHP 8.4+. The name comes from printing: a quoin is the wedge a printer drove in to lock type into the page.

You describe a document as a tree of components: pages, rows, columns, text and tables. The library lays the document out, splits it into pages, and writes it as a PDF, a Word file, a PowerPoint file, or HTML.

It comes as four packages. It also uses [Phactorial](https://one-learning-community.github.io/phactorial/) for equations, which [Equations](./equations.md) covers.

- **`quoin/core`** is the layout engine and a fluent PHP API. It doesn't need a framework.
- **`quoin/laravel`** adds Blade components on top. Every `<x-doc::*>` tag builds a core component, so a Blade view and the PHP API describe exactly the same document.
- **`quoin/docx`** writes Word (`.docx`) files. It needs `ext-zip`. See [Word export](./word-export.md).
- **`quoin/pptx`** writes PowerPoint (`.pptx`) files. It needs `ext-zip`. See [PowerPoint export](./powerpoint-export.md).

## Why another PDF library?

Most PHP PDF libraries fall into one of two camps.

Low-level libraries give you a cursor and coordinates. You place each string yourself. That's precise, but you also have to work out every line break and page break.

HTML-to-PDF tools let you write HTML and CSS instead. That's comfortable until you need something only print has. Repeating a table's header on each page is one example. Keeping a heading with its paragraph is another, and so is "page 3 of 12". Support for those is patchy, and it varies from one renderer to the next.

This library sits in between. Its layout model is a small subset of flexbox, and it was designed around pages from the start. It's also strict. When a document won't come out right, you get a clear warning or error that says so.

## How it works

1. You build a tree of components, in PHP or with Blade tags.
2. The engine measures each component against the available width and places it. Rows and columns divide up the space using gaps, grow factors and alignment, much like flexbox does.
3. When a page fills up, the engine splits whatever can be split. Paragraphs split between lines, tables between rows, and boxes between their children. It respects keep-together and keep-with-next as it goes.
4. The result is a list of shapes, text and links. A thin adapter writes that list out as a PDF using [`dskripchenko/php-pdf`](https://github.com/dskripchenko/php-pdf).

The HTML and Word exporters work from the same tree, not from the page layout. PowerPoint export uses both: the layout says where things go on a slide, and the tree says what they are. So one document produces all four formats.

## Built on php-pdf

This package does the layout, and [php-pdf](https://github.com/dskripchenko/php-pdf), by Denis Skripchenko, writes the PDF. That covers a lot of work:

- It parses, subsets and embeds the fonts, and applies their kerning.
- It embeds the images, draws SVG and encodes QR codes.
- It encrypts the file.
- It reads existing PDFs for page templates.

Its sibling [php-docx](https://github.com/dskripchenko/php-docx) writes the Word files. When more was needed from php-pdf, such as even-odd fills in SVG and faster font loading, the maintainer added it upstream.

## Current limitations

A few things aren't supported yet:

- Complex text shaping (HarfBuzz). Kerning and ligatures do work.
- Right-to-left paragraphs. A right-to-left name inside a left-to-right document works.
- Hyphenation.
- Fillable form fields (AcroForms). Filling in an existing PDF does work: [PDF templates](./pages.md#filling-in-an-existing-pdf) place your content on a page of another PDF.
- Animations and transitions in PowerPoint files.

Signing and merging aren't built in, but php-pdf can do both to a PDF you've generated. See [Passwords, signatures and merging](./passwords-and-signatures.md).

## Next steps

- [Installation](./installation.md) gets the packages into your project.
- [Your first document](./first-document.md) builds and saves a PDF, in Blade and in PHP.
- [Decorators](./decorators.md) covers the ready-made cards, callouts and form fields.
- [Layout](./layout.md#column-flow) covers rows, columns and text set in several columns.
- [Equations](./equations.md) covers formulas, on their own line and inside text.
- [Word export](./word-export.md) turns the same document into an editable Word file.
- [PowerPoint export](./powerpoint-export.md) turns each page into a slide.
