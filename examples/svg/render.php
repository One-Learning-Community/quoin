<?php

declare(strict_types=1);

// Renders the core example documents as SVG, one file per page. Run: php examples/svg/render.php [output directory]
require __DIR__ . '/../../packages/core/vendor/autoload.php';

use Quoin\Document;

$dir = $argv[1] ?? sys_get_temp_dir() . '/quoin-svg';
if (!is_dir($dir)) {
    mkdir($dir, 0777, true);
}

// The document files assign their own variables, so each is loaded inside a function scope.
$load = static function (string $name): Document {
    return require __DIR__ . '/../core/documents/' . $name . '.php';
};

// The certificate is left out: it fills in a PDF template, which this export drops.
foreach (['invoice', 'transcript', 'report', 'responses', 'guide', 'article', 'paper'] as $name) {
    foreach ($load($name)->toSvg() as $i => $svg) {
        $file = sprintf('%s/%s-%d.svg', $dir, $name, $i + 1);
        $svg->save($file);
        echo "Wrote $file\n";
    }
}
