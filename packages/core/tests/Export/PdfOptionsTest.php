<?php

declare(strict_types=1);

namespace Quoin\Tests\Export;

use PHPUnit\Framework\TestCase;
use Quoin\Exception\InvalidArgument;
use Quoin\Export\{Encryption, PdfA, PdfOptions};

final class PdfOptionsTest extends TestCase
{
    public function test_pdfa_with_encryption_rejected_when_built(): void
    {
        $this->expectException(InvalidArgument::class);
        $this->expectExceptionMessageMatches('/pdfA.*encryption/');
        new PdfOptions(encryption: Encryption::password('x'), pdfA: PdfA::A2u);
    }

    public function test_with_encryption_rejected_on_a_pdfa_options(): void
    {
        $this->expectException(InvalidArgument::class);
        (new PdfOptions(pdfA: PdfA::A2u))->withEncryption(Encryption::password('x'));
    }

    public function test_with_pdfa_rejected_on_encrypted_options(): void
    {
        $this->expectException(InvalidArgument::class);
        (new PdfOptions(encryption: Encryption::password('x')))->withPdfA(PdfA::A2u);
    }

    public function test_clearing_one_side_is_allowed(): void
    {
        $o = (new PdfOptions(pdfA: PdfA::A2u))->withEncryption(null);
        self::assertNull($o->encryption());
        $o = (new PdfOptions(encryption: Encryption::password('x')))->withPdfA(null);
        self::assertNull($o->pdfA());
    }
}
