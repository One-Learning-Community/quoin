<?php

declare(strict_types=1);

namespace Quoin\Laravel\Tests\Feature;

use Orchestra\Testbench\Attributes\DefineEnvironment;
use Quoin\{Document, Page, Text};
use Quoin\Exception\MissingExporter;
use Quoin\Laravel\Facades\Quoin;
use Quoin\Laravel\QuoinManager;
use Quoin\Laravel\Preview\PreviewRegistry;
use Quoin\Laravel\Rendering\NodeRegistry;
use Quoin\Laravel\Tests\TestCase;
use Quoin\Pptx\PptxOptions;

final class PptxTest extends TestCase
{
    private const string MIME = 'application/vnd.openxmlformats-officedocument.presentationml.presentation';

    public function testDownloadsAPowerPointFile(): void
    {
        $response = Quoin::view('pdf.hello', ['name' => 'World'])->pptx()->download();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(self::MIME, $response->headers->get('Content-Type'));
        $this->assertSame('attachment; filename=document.pptx', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('PK', (string) $response->getContent());
    }

    public function testMissingPackageSaysHowToInstallIt(): void
    {
        $this->expectException(MissingExporter::class);
        $this->expectExceptionMessage('PPTX export needs quoin/pptx: run "composer require quoin/pptx".');
        self::withoutThePackage()->make(Document::make(Page::a4()->body(Text::make('x'))))->pptx()->toString();
    }

    public function testRsvgConvertConfigReachesTheOptions(): void
    {
        foreach (['/usr/local/bin/rsvg-convert' => '/usr/local/bin/rsvg-convert', '' => null] as $set => $expected) {
            config(['quoin.pptx.rsvg_convert' => $set]);
            app()->forgetInstance(QuoinManager::class);
            $options = app(QuoinManager::class)->pptxOptions();
            $this->assertInstanceOf(PptxOptions::class, $options);
            $this->assertSame($expected, $options->rsvgConvert());
        }
    }

    public function testBadRsvgConvertConfig(): void
    {
        config(['quoin.pptx.rsvg_convert' => true]);
        app()->forgetInstance(QuoinManager::class);
        $this->expectExceptionMessage('Invalid quoin.pptx.rsvg_convert: true; expected null or the path to rsvg-convert');
        app(QuoinManager::class)->pptxOptions();
    }

    /** @param \Illuminate\Foundation\Application $app */
    protected function previewLocal($app): void
    {
        $app['config']->set('quoin.preview.enabled', true);
        $app['env'] = 'local';
    }

    #[DefineEnvironment('previewLocal')]
    public function testPreviewsAsPptx(): void
    {
        Quoin::preview('pdf.hello', ['name' => 'World']);

        $this->get('/_quoin/pdf.hello?format=pptx')->assertOk()->assertHeader('Content-Type', self::MIME);
    }

    #[DefineEnvironment('previewLocal')]
    public function testPreviewWithoutThePackageIsNotFound(): void
    {
        app()->instance(QuoinManager::class, self::withoutThePackage());
        Quoin::preview('pdf.hello', ['name' => 'World']);

        $this->get('/_quoin/pdf.hello?format=pptx')->assertNotFound()->assertSee('composer require quoin/pptx');
    }

    private static function withoutThePackage(): QuoinManager
    {
        return new QuoinManager(app(NodeRegistry::class), app(PreviewRegistry::class), pptxExporterClass: 'Missing\\Exporter');
    }
}
