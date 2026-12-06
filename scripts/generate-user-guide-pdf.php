<?php

declare(strict_types=1);

/**
 * Regenerate the printable user guide:
 *   php scripts/generate-user-guide-pdf.php
 *
 * Output: Elkris-DFAS-User-Guide.pdf at the project root.
 */

use Dompdf\Dompdf;
use Dompdf\Options;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;

require __DIR__.'/../vendor/autoload.php';

ini_set('memory_limit', '1024M');
set_time_limit(300);

$projectRoot = dirname(__DIR__);
$guideRoot = $projectRoot.'/docs/user-guide';
$outputPath = $projectRoot.DIRECTORY_SEPARATOR.'Elkris-DFAS-User-Guide.pdf';

/**
 * The order of this array controls the chapter order and the table of contents.
 *
 * @var array<string, list<string>> $guideGroups
 */
$guideGroups = [
    'Introduction' => [
        'README.md',
    ],
    'Foundation' => [
        'getting-started.md',
        'roles-and-permissions.md',
        'settings-and-admin.md',
        'sample-data.md',
    ],
    'Role guides' => [
        'roles/leadership.md',
        'roles/sales-field.md',
        'roles/sales-management.md',
        'roles/operations.md',
        'roles/finance-hr.md',
    ],
    'Module guides' => [
        'modules/customers-and-follow-ups.md',
        'modules/orders-and-sales.md',
        'modules/agents-and-distributors.md',
        'modules/inventory-and-warehouse.md',
        'modules/procurement.md',
        'modules/production.md',
        'modules/logistics-and-delivery.md',
        'modules/finance-and-accounting.md',
        'modules/payroll-and-hr.md',
        'modules/reporting-and-exports.md',
    ],
    'Workflows' => [
        'workflows/customer-onboarding.md',
        'workflows/order-to-delivery.md',
        'workflows/stock-request-to-count.md',
        'workflows/procure-to-pay.md',
        'workflows/production-cycle.md',
        'workflows/delivery-run.md',
        'workflows/credit-sale-to-collection.md',
        'workflows/payroll-cycle.md',
        'workflows/fixed-asset-cycle.md',
        'workflows/month-end-close.md',
        'workflows/admin-delete-and-upload-audit.md',
    ],
    'Training' => [
        'training/facilitator-guide.md',
        'training/exercises.md',
        'training/quick-reference-cards.md',
        'training/sign-off-checklist.md',
    ],
    'Reference' => [
        'reference/status-codes.md',
        'reference/troubleshooting-faq.md',
        'reference/glossary.md',
    ],
];

$chapterPaths = [];

foreach ($guideGroups as $paths) {
    foreach ($paths as $path) {
        $chapterPaths[] = $path;
    }
}

/**
 * @param  list<string>  $chapterPaths
 * @return array<string, string>
 */
function buildAnchors(array $chapterPaths): array
{
    $anchors = [];

    foreach ($chapterPaths as $path) {
        $slug = preg_replace('/\.md$/', '', $path);
        $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $slug));

        $anchors[$path] = 'doc-'.trim((string) $slug, '-');
    }

    return $anchors;
}

/**
 * @return array<string, string>
 */
function buildAnchorMapByRealPath(array $chapterPaths, string $guideRoot): array
{
    $map = [];

    foreach ($chapterPaths as $path) {
        $realPath = realpath($guideRoot.'/'.$path);

        if ($realPath === false) {
            throw new RuntimeException(sprintf('User guide chapter not found: %s', $path));
        }

        $map[$realPath] = 'doc-'.trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) preg_replace('/\.md$/', '', $path))), '-');
    }

    return $map;
}

function chapterTitle(string $markdown, string $fallback): string
{
    if (preg_match('/^#\s+(.+)$/m', $markdown, $matches) === 1) {
        return trim($matches[1]);
    }

    return $fallback;
}

function unwrapLink(DOMElement $link): void
{
    $parent = $link->parentNode;

    if ($parent === null) {
        return;
    }

    while ($link->firstChild !== null) {
        $parent->insertBefore($link->firstChild, $link);
    }

    $parent->removeChild($link);
}

/**
 * Point relative Markdown links at the matching PDF chapter. Links to files
 * outside the guide are unwrapped so they read as plain text in the PDF.
 *
 * @param  array<string, string>  $anchorsByRealPath
 */
function rewriteLinks(string $html, string $baseDir, array $anchorsByRealPath, string $selfAnchor): string
{
    $document = new DOMDocument;
    $previousErrorMode = libxml_use_internal_errors(true);

    $document->loadHTML(
        '<html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>'
        .$html
        .'</body></html>',
        LIBXML_HTML_NODEFDTD | LIBXML_NONET
    );

    libxml_clear_errors();
    libxml_use_internal_errors($previousErrorMode);

    $body = $document->getElementsByTagName('body')->item(0);

    if ($body === null) {
        return $html;
    }

    /** @var list<DOMElement> $links */
    $links = iterator_to_array($body->getElementsByTagName('a'));

    foreach ($links as $link) {
        $href = trim($link->getAttribute('href'));

        if ($href === '') {
            continue;
        }

        if (preg_match('#^(https?:|mailto:|tel:)#i', $href) === 1) {
            continue;
        }

        if (str_starts_with($href, '#')) {
            $link->setAttribute('href', '#'.$selfAnchor);

            continue;
        }

        $pathPart = explode('#', $href, 2)[0];
        $pathPart = rawurldecode($pathPart);

        if ($pathPart === '' || str_ends_with(strtolower($pathPart), '.md') === false) {
            unwrapLink($link);

            continue;
        }

        $resolved = realpath($baseDir.'/'.$pathPart);

        if ($resolved !== false && isset($anchorsByRealPath[$resolved])) {
            $link->setAttribute('href', '#'.$anchorsByRealPath[$resolved]);

            continue;
        }

        unwrapLink($link);
    }

    foreach ($body->getElementsByTagName('table') as $table) {
        $maxCells = 0;

        foreach ($table->getElementsByTagName('tr') as $row) {
            $cellCount = 0;

            foreach ($row->childNodes as $cell) {
                if ($cell instanceof DOMElement && in_array($cell->tagName, ['th', 'td'], true)) {
                    $cellCount++;
                }
            }

            $maxCells = max($maxCells, $cellCount);
        }

        $classes = [];

        if ($maxCells >= 7) {
            $classes[] = 'wide-table';
        }

        if ($maxCells >= 7 && $table->getElementsByTagName('tr')->length <= 8) {
            $classes[] = 'keep-together';
        }

        if ($classes !== []) {
            $table->setAttribute('class', trim($table->getAttribute('class').' '.implode(' ', $classes)));
        }
    }

    $output = '';

    foreach ($body->childNodes as $child) {
        $output .= $document->saveHTML($child);
    }

    return $output;
}

$environment = new Environment([
    'html_input' => 'strip',
    'allow_unsafe_links' => false,
    'max_nesting_level' => 30,
]);

$environment->addExtension(new CommonMarkCoreExtension);
$environment->addExtension(new TableExtension);
$environment->addExtension(new AutolinkExtension);

$converter = new MarkdownConverter($environment);
$anchors = buildAnchors($chapterPaths);
$anchorsByRealPath = buildAnchorMapByRealPath($chapterPaths, $guideRoot);

$chapters = [];
$titles = [];

foreach ($chapterPaths as $path) {
    $file = $guideRoot.'/'.$path;
    $markdown = file_get_contents($file);

    if ($markdown === false) {
        throw new RuntimeException(sprintf('Unable to read user guide chapter: %s', $path));
    }

    $markdown = str_replace(["\r\n", "\r"], "\n", $markdown);
    $markdown = strtr($markdown, ['👁' => '◉', '✅' => '☑', '✔' => '✓']);

    $titles[$path] = chapterTitle($markdown, basename($path, '.md'));

    $html = (string) $converter->convert($markdown);
    $html = rewriteLinks($html, dirname($file), $anchorsByRealPath, $anchors[$path]);

    $chapters[] = sprintf(
        '<section class="chapter" id="%s">%s</section>',
        htmlspecialchars($anchors[$path], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        $html
    );
}

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

$tableOfContents = '';

foreach ($guideGroups as $group => $paths) {
    $tableOfContents .= '<h2>'.$escape($group).'</h2><ul>';

    foreach ($paths as $path) {
        $tableOfContents .= sprintf(
            '<li><a href="#%s">%s</a></li>',
            $escape($anchors[$path]),
            $escape($titles[$path])
        );
    }

    $tableOfContents .= '</ul>';
}

$generatedOn = date('j F Y');

$css = <<<'CSS'
@page {
    size: A4;
    margin: 20mm 16mm 20mm 16mm;
}

* {
    box-sizing: border-box;
}

body {
    font-family: "DejaVu Sans", sans-serif;
    font-size: 9.8pt;
    line-height: 1.45;
    color: #1f2937;
}

h1, h2, h3, h4, h5, h6 {
    color: #0f3d2e;
    page-break-after: avoid;
}

h1 {
    font-size: 20pt;
    line-height: 1.2;
    margin: 0 0 14pt;
    padding-bottom: 6pt;
    border-bottom: 2px solid #1f6f4a;
}

h2 {
    font-size: 13.5pt;
    line-height: 1.25;
    margin: 18pt 0 7pt;
}

h3 {
    font-size: 11.5pt;
    margin: 14pt 0 5pt;
}

h4 {
    font-size: 10.5pt;
    margin: 12pt 0 4pt;
}

p {
    margin: 0 0 8pt;
}

ul, ol {
    margin: 0 0 9pt 16pt;
    padding: 0;
}

li {
    margin-bottom: 3pt;
}

a {
    color: #1f6f4a;
    text-decoration: none;
}

strong {
    color: #111827;
}

code {
    font-family: "DejaVu Sans Mono", monospace;
    font-size: 8.3pt;
    background-color: #f1f5f3;
    padding: 1pt 3pt;
}

pre {
    font-family: "DejaVu Sans Mono", monospace;
    font-size: 7.6pt;
    line-height: 1.35;
    background-color: #f6f8f7;
    border: 1px solid #dbe4df;
    padding: 7pt;
    margin: 7pt 0 10pt;
    white-space: pre-wrap;
    word-wrap: break-word;
    page-break-inside: avoid;
}

pre code {
    background: none;
    padding: 0;
    font-size: 7.6pt;
}

blockquote {
    margin: 8pt 0 10pt;
    padding: 6pt 10pt;
    background-color: #eef6f1;
    border-left: 4px solid #1f6f4a;
    color: #374151;
}

blockquote p:last-child {
    margin-bottom: 0;
}

table {
    width: 100%;
    border-collapse: collapse;
    margin: 8pt 0 12pt;
    font-size: 7.9pt;
}

thead {
    display: table-header-group;
}

tr {
    page-break-inside: avoid;
}

th {
    background-color: #1f6f4a;
    color: #ffffff;
    text-align: left;
    padding: 4pt 5pt;
    border: 1px solid #1f6f4a;
    font-size: 7.9pt;
}

td {
    padding: 4pt 5pt;
    border: 1px solid #cfdcd5;
    vertical-align: top;
}

.wide-table {
    table-layout: fixed;
    font-size: 6pt;
}

.wide-table th {
    padding: 2pt 1.5pt;
    font-size: 5.5pt;
    overflow-wrap: normal;
}

.wide-table td {
    padding: 2.2pt 1.5pt;
    word-wrap: break-word;
    overflow-wrap: anywhere;
}

.wide-table th:first-child,
.wide-table td:first-child {
    width: 13%;
}

.keep-together {
    page-break-inside: avoid;
}

hr {
    border: 0;
    border-top: 1px solid #d1d5db;
    margin: 13pt 0;
}

.chapter {
    page-break-before: always;
}

.chapter > h1:first-child {
    margin-top: 0;
}

.cover {
    text-align: center;
    padding-top: 52mm;
}

.cover-brand {
    font-size: 12pt;
    font-weight: bold;
    letter-spacing: 3pt;
    color: #1f6f4a;
}

.cover-title {
    font-size: 30pt;
    line-height: 1.15;
    color: #0f3d2e;
    border: 0;
    margin: 16mm 0 6pt;
    padding: 0;
}

.cover-subtitle {
    font-size: 18pt;
    color: #374151;
    margin-bottom: 4pt;
}

.cover-meta {
    font-size: 10pt;
    color: #4b5563;
    margin-top: 8mm;
}

.cover-rule {
    width: 55mm;
    height: 3pt;
    background-color: #1f6f4a;
    margin: 10mm auto;
}

.cover-note {
    font-size: 8.5pt;
    color: #6b7280;
    margin-top: 52mm;
}

.toc {
    page-break-before: always;
}

.toc h1 {
    margin-bottom: 10pt;
}

.toc h2 {
    font-size: 10.5pt;
    color: #1f6f4a;
    margin: 13pt 0 4pt;
    text-transform: uppercase;
    letter-spacing: 0.6pt;
}

.toc ul {
    list-style: none;
    margin: 0 0 6pt;
    padding: 0;
}

.toc li {
    margin: 0 0 3pt;
    font-size: 10pt;
}

.toc a {
    color: #1f2937;
}
CSS;

$html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
    .'<title>Elkris Foods DFAS — User Guide &amp; Training Manual</title>'
    .'<style>'.$css.'</style></head><body>'
    .'<section class="cover">'
    .'<div class="cover-brand">ELKRIS FOODS</div>'
    .'<h1 class="cover-title">Digital Food Administration System</h1>'
    .'<p class="cover-subtitle">User Guide &amp; Training Manual</p>'
    .'<div class="cover-rule"></div>'
    .'<p class="cover-meta">Version 1.0</p>'
    .'<p class="cover-meta">Generated '.$escape($generatedOn).'</p>'
    .'<p class="cover-note">Compiled from the Markdown user guide in docs/user-guide.</p>'
    .'</section>'
    .'<section class="toc"><h1>Contents</h1>'.$tableOfContents.'</section>'
    .implode("\n", $chapters)
    .'</body></html>';

$options = new Options;
$options->set('isRemoteEnabled', false);
$options->set('isHtml5ParserEnabled', true);
$options->set('defaultFont', 'DejaVu Sans');
$options->set('defaultMediaType', 'print');
$options->set('chroot', $projectRoot);

$dompdf = new Dompdf($options);
$dompdf->add_info('Title', 'Elkris Foods DFAS — User Guide & Training Manual');
$dompdf->add_info('Author', 'Elkris Foods');
$dompdf->add_info('Subject', 'User guide and training manual for the Digital Food Administration System');
$dompdf->add_info('Keywords', 'Elkris Foods, DFAS, user guide, training, workflows');
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

$canvas = $dompdf->getCanvas();
$font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');

if ($font !== null) {
    $canvas->page_text(
        45,
        $canvas->get_height() - 28,
        'Elkris Foods DFAS — User Guide & Training Manual',
        $font,
        7.5,
        [0.42, 0.45, 0.42]
    );

    $canvas->page_text(
        $canvas->get_width() - 92,
        $canvas->get_height() - 28,
        'Page {PAGE_NUM} of {PAGE_COUNT}',
        $font,
        7.5,
        [0.42, 0.45, 0.42]
    );
}

$pdf = $dompdf->output();
$written = file_put_contents($outputPath, $pdf);

if ($written === false) {
    fwrite(STDERR, sprintf("Unable to write %s\n", $outputPath));
    exit(1);
}

printf(
    "Generated %s (%d chapters, %d pages, %.1f MB)\n",
    $outputPath,
    count($chapterPaths),
    $canvas->get_page_count(),
    $written / 1024 / 1024
);
