# Contributing to Quoin

This is a monorepo with these Composer packages:

- `packages/core` (`quoin/core`): the layout engine and plain-PHP API.
- `packages/docx` (`quoin/docx`): Word export. It requires core through a path repository (`../core`, symlinked).
- `packages/pptx` (`quoin/pptx`): PowerPoint export. It requires core the same way. Code it shares with the Word package
  (`Quoin\Office\*`) lives in core and is internal.
- `packages/laravel` (`quoin/laravel`): Blade components on top of core. It requires core through a path
  repository (`../core`, symlinked), so a change in core is visible in the Laravel package immediately.

## Development setup

You need PHP 8.4+ with `mbstring`, `zlib` and `dom`; Composer 2; and two command-line tools the tests use to
validate and inspect PDFs: **qpdf** (structure checks) and **poppler** (`pdftotext`, `pdfinfo`, `pdftoppm`).
The `gd` extension is used by a few image tests (dev only).

```
# macOS
brew install qpdf poppler

# Debian / Ubuntu
sudo apt-get update && sudo apt-get install -y qpdf poppler-utils
```

Install the packages:

```
composer --working-dir=packages/core install
composer --working-dir=packages/laravel install
composer --working-dir=packages/docx install
composer --working-dir=packages/pptx install
```

The Laravel, DOCX and PPTX packages' path repositories pin core (and, in Laravel, DOCX and PPTX) to the current minor's `x-dev` version (`options.versions` in its `composer.json`), so it
resolves on any branch or detached checkout. Bump that pin together with core's `branch-alias` and the `quoin/*`
requirements when the minor version changes.

## Running the tests

Run each package's suite and static analysis from its own directory (PHPStan runs at level 8 and must be clean):

```
cd packages/core
vendor/bin/phpunit
vendor/bin/phpstan analyse --memory-limit=1G

cd ../laravel
vendor/bin/phpunit
vendor/bin/phpstan analyse --memory-limit=1G
```

If Xdebug is loaded, prefix with `php -d xdebug.mode=off` for speed. CI runs the same commands on PHP 8.4 and 8.5
(`.github/workflows`).

The fuzz tests for the TeX and chemistry readers live in the Phactorial repository (`One-Learning-Community/phactorial`).
Run them there after changing those readers.

Tests come first: write the failing test, watch it fail, then implement. `packages/core/README.md` is tested too:
`tests/Feature/ReadmeTest.php` executes every fenced `php` block in it (each block must leave a `$document`, and
optionally `$options`), so a README example that stops working fails the build.

## Golden files

Several tests compare output with approved copies kept in the repository:

| What | Where | Refresh (from the package directory) |
|---|---|---|
| Rendered pages as PNG (`pdftoppm -r 72`) | `packages/core/tests/Visual/snapshots` | `UPDATE_SNAPSHOTS=1 vendor/bin/phpunit tests/Visual` |
| PDF bytes, as sha256 hashes | `packages/core/tests/Feature/golden/pdf.json`, `packages/laravel/tests/Feature/golden/pdf.json` | `UPDATE_GOLDEN=1 vendor/bin/phpunit --filter GoldenBytesTest` |
| HTML, canonicalized | `packages/core/tests/Html/golden` | `UPDATE_HTML_GOLDEN=1 vendor/bin/phpunit tests/Html` |
| Word XML parts, canonicalized | `packages/docx/tests/golden` | `UPDATE_DOCX_GOLDEN=1 vendor/bin/phpunit --filter GoldenDocxTest` |
| Slides of a few documents, canonicalized | `packages/pptx/tests/golden` | `UPDATE_PPTX_GOLDEN=1 vendor/bin/phpunit --filter GoldenSlidesTest` |

They catch changes nobody meant to make. They are not a promise to users: the output of a document can change in
any release (see the compatibility page, `site/src/guide/compatibility.md`). So expect them to change, and refresh
them freely when a change is meant to alter output:

- **Output was meant to change.** Refresh the goldens in the same commit as the change, look at what moved, and name
  the goldens that changed and why in the commit message. Open every changed PNG. HTML and Word goldens are text, so
  read their diff. A PDF hash says only that the bytes differ, so let the PNG snapshots (or a look at the file) tell
  you whether the drawing changed. If the change moves layout, add a line to the changelog.
- **Output wasn't meant to change**, as in a refactor, a performance change or a docs change. A golden that changes
  anyway is a bug until you know why. Find the cause before refreshing anything.
- **A dependency changed the bytes**, such as a php-pdf release that writes font objects differently. If the PNG
  snapshots still match, the drawing is the same; refresh the hashes and say so in the commit.

A failing visual test writes the actual and diff images to `packages/core/tests/Visual/output/` (git-ignored).

## Benchmark

Two benchmarks render fixed documents and report the median of 5 timed renders after one warm-up, in one process,
along with peak memory:

- `packages/core/bench`: a 10-page transcript table as PDF and as HTML, and a 20-page prose article as PDF.
- `packages/docx/bench`: Word export of the article with table of contents page numbers (which lays the document
  out to find them), the same with `tocPageNumbers: false`, and the transcript.

Run them on PHP 8.4 with Xdebug off and OPcache on. The figures are warm and in-process: a cold process (the first
render after start, with autoload and font loading) takes longer.

```
cd packages/core
php -d xdebug.mode=off -d opcache.enable_cli=1 bench/run.php | php bench/check.php

cd ../docx
php -d xdebug.mode=off -d opcache.enable_cli=1 bench/run.php | QUOIN_BASELINE=bench/baseline.json php ../core/bench/check.php
```

`check.php` compares every timing and memory peak with the package's `bench/baseline.json` entry for the machine
class in `QUOIN_BENCH_MACHINE` (default `local`) and fails above 1.2x, or when a benchmark document's page count
changes. CI runs as `ci-ubuntu-latest` with `QUOIN_BENCH_TIMINGS=warn`: shared runners vary in speed from run to run,
so there a slow timing is a warning and only memory and page counts fail.

Re-record a baseline when a change makes the benchmarks faster or slower on purpose, or before a release when the
figures have drifted well below it (a loose baseline catches nothing). For `local`, take the median of three runs.
For `ci-ubuntu-latest`, take the median timings and the highest memory peaks of the last three CI runs on `main`
(each uploads its `bench-result.json` as the `bench` or `bench-docx` artifact). Update `recorded` and `php`, and say
in the commit why the baseline moved.

## Examples

```
php examples/core/invoice.php        # also transcript.php, report.php, hello.php (internal backend demo)
php examples/laravel/render.php      # needs `composer install` in packages/laravel
```

They write PDFs next to the scripts (git-ignored). `tests/Feature/ExamplesTest.php` runs the core examples.

The docs gallery's images come from the small documents in `site/gallery/sources/`, listed in `site/gallery/gallery.json`. After changing how a component looks, rebuild them with `php site/gallery/render.php` (or `php site/gallery/render.php card.flat` for one) and look at every changed PNG before committing. `tests/Feature/GalleryTest.php` checks that every source renders and that the manifest, sources and images match.

## Style

- `declare(strict_types=1)` everywhere; types on every signature; components are immutable (methods return copies).
- Only `Quoin\Backend\PhpPdf\*` may import `Dskripchenko\*` (enforced by `tests/ArchitectureTest.php`).
- No new runtime dependencies without discussion.
- Error messages say what is wrong, where, and what to do about it.

## Working on Phactorial alongside Quoin

Quoin installs `phactorial/phactorial` from Packagist. To test a Phactorial change without releasing it, point a
package at the sibling checkout. From `packages/core` (and likewise `packages/laravel`, `packages/docx` or `packages/pptx`):

```bash
composer config repositories.phactorial '{"type":"path","url":"../../../phactorial/packages/core","options":{"symlink":true,"versions":{"phactorial/phactorial":"0.18.x-dev"}}}'
composer update phactorial/phactorial
```

Remove it when you are done:

```bash
composer config --unset repositories.phactorial
composer update phactorial/phactorial
```

Never commit this entry.

## Releasing

Releases are tag-driven. Packagist reads one `composer.json` per repository, so each package is mirrored into its own
read-only split repository: `quoin-core`, `quoin-laravel`, `quoin-docx` and `quoin-pptx`, all under `One-Learning-Community`.
Never commit to the split repos directly; they are overwritten on every split.

| Workflow | Trigger | Does |
|---|---|---|
| `core.yml`, `laravel.yml`, `docx.yml`, `pptx.yml` | push to `main`, pull requests | tests, PHPStan, benchmark gate (core), OOXML schema check and LibreOffice renders (docx, pptx) |
| `split.yml` | push to `main` | mirrors `packages/*` to the split repos (their `dev-main`) |
| `release.yml` | tag `vX.Y.Z` | every suite, CHANGELOG check, split + tag every package, GitHub release |

### One-time setup

1. Create a fine-grained personal access token (resource owner `One-Learning-Community`) with
   **Contents: read and write** on `quoin-core`, `quoin-laravel`, `quoin-docx` and `quoin-pptx` only, and save it as the
   `SPLIT_TOKEN` Actions secret on `One-Learning-Community/quoin`. Without it `split.yml` skips with a notice
   and `release.yml` fails at the split step.
2. Each split repo must exist with at least one commit (a README is enough) before the first split: the split
   action can't push to an empty repository.
3. Once the split repos have content, submit them at https://packagist.org/packages/submit (`quoin-core`
   first, since the others require it, then `quoin-docx`, `quoin-pptx` and `quoin-laravel`). Packagist's GitHub integration keeps them updated on new pushes and tags.

### Each release

1. Make sure `main` is green.
2. In `CHANGELOG.md` rename `## [Unreleased]` to `## [X.Y.Z] - YYYY-MM-DD` (`release.yml` refuses a missing or
   still-unreleased section), and add a fresh `## [Unreleased]` above it.
3. If the minor version changed, bump the `extra.branch-alias` of core, the `versions` pin in the path repos
   (everyone's for core, and Laravel's for `quoin/docx` and `quoin/pptx`), and the requirements: every package's
   `quoin/core`, and Laravel's `quoin/docx` and `quoin/pptx`, each as `~X.Y.0`. Only core carries a branch-alias.
   Internals one package uses from another change only in a minor release. If a patch must change one, raise
   the floor in every package (`~X.Y.Z`). All the packages require `phactorial/phactorial` at `^1.0`, which
   needs no bump per minor; it changes only if the packages adopt a new Phactorial major.
4. Commit, then tag from `main`: `git tag -s vX.Y.Z -m "Quoin X.Y.Z" && git push origin main vX.Y.Z`.
5. Verify in a scratch project: `composer require quoin/core quoin/laravel quoin/docx quoin/pptx`, then render one
   document with each.

The Laravel package's `repositories` and `minimum-stability` entries exist for monorepo development. Composer
ignores both in non-root packages, so they do not affect consumers of the split repo.
