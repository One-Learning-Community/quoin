# Passwords, signatures and merging

## Password protection

You can encrypt a PDF so it opens only with a password. The encryption is AES-256, the strongest that PDF readers support.

::: code-tabs#style
@tab Laravel
```php
return Quoin::view('pdf.statement', $data)
    ->encrypt('open-sesame')
    ->pdf()
    ->download('statement.pdf');
```
@tab PHP
```php
use Quoin\{Document, Page, Text};
use Quoin\Export\{Encryption, PdfOptions};

$document = Document::make(Page::a4()->body(Text::p('Account balance: 42.00')));

$document->toPdf(new PdfOptions(encryption: Encryption::password('open-sesame')))->save('statement.pdf');
```
:::

If you set only a password, readers can still print the document and copy text from it, but they can't edit it.

### Permissions

To change what readers can do, build an `Encryption` yourself:

```php
use Quoin\Export\Encryption;

new Encryption(
    userPassword: 'open-sesame',   // needed to open the document; '' lets anyone open it
    ownerPassword: 'admin-only',   // lifts the restrictions; leave it out to generate a random one
    print: true,
    copy: false,
    modify: false,
    annotate: false,
    assemble: false,               // insert, delete or rotate pages
);
```

In Laravel, pass it to `encrypt()` in place of the password string.

If you leave out the user password, anyone can open the document, but the restrictions still apply, so nobody can copy from it, for example. If you don't set an owner password, a random one is generated. That means the restrictions can't be lifted at all.

The encryption itself doesn't enforce permissions. Well-behaved PDF readers honor them, so treat them as a deterrent. The password needed to open the document is real protection. Screen readers can always read the text, whatever the permissions are.

Only PDFs are encrypted. Calling `encrypt()` doesn't affect `->html()`, `->docx()`, or `->pptx()`.

## Digital signatures

A signature proves who issued a document and that nobody has changed it since. Signing isn't built in, but [php-pdf](https://github.com/dskripchenko/php-pdf), the library that writes the PDFs, can do it. It handles certificates, timestamp servers and long-term validation. You sign the PDF once it's rendered:

```php
use Dskripchenko\PhpPdf\Pdf\Signature\PdfSigner;
use Dskripchenko\PhpPdf\Pdf\SignatureConfig;

$pdf = Quoin::view('pdf.contract', $data)->pdf()->toString();

$signed = PdfSigner::fromBytes($pdf)->sign(new SignatureConfig(
    certPem: file_get_contents(storage_path('certs/signing.pem')),
    privateKeyPem: file_get_contents(storage_path('certs/signing.key')),
    reason: 'Approved',
));
```

In a Laravel app, [laravel-php-pdf](https://github.com/dskripchenko/laravel-php-pdf) wraps this for you. It adds keys set in config, timestamp servers, hardware security modules and cloud key stores. See php-pdf's [signing guide](https://github.com/dskripchenko/php-pdf/blob/main/docs/en/SIGNING.md) for everything it supports.

## Merging and stamping

php-pdf can also combine a PDF you've generated with ones you already have. For example, you can append your standard terms to an invoice, or print a letterhead behind every page.

```php
use Dskripchenko\PhpPdf\Pdf\Merge\{PdfMerger, PdfSource, Placement};

$invoice = Quoin::view('pdf.invoice', $data)->pdf()->toString();

$pdf = PdfMerger::create()
    ->append(PdfSource::fromBytes($invoice))
    ->append(PdfSource::fromFile(resource_path('pdf/terms.pdf')))
    ->stamp(PdfSource::fromFile(resource_path('pdf/letterhead.pdf')), placement: Placement::fit())
    ->toBytes();
```

Links and bookmarks from each document are carried into the merged file.
