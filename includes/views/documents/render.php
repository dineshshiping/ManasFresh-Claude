<?php
declare(strict_types=1);

/**
 * Render a document view into the printable layout.
 * @param string $view invoice|credit-note|receipt|packing-slip
 */
function mf_render_document(string $view, array $data, string $back): never
{
    $format = (($_GET['format'] ?? '') === 'thermal') ? 'thermal' : 'a4';
    $body = (static function (string $__f, array $__d): string {
        extract($__d, EXTR_SKIP);
        ob_start();
        require $__f;
        return (string) ob_get_clean();
    })(__DIR__ . '/' . $view . '.php', $data);
    $title = $data['title'] ?? 'Document';
    header('Cache-Control: private, no-store');
    header('X-Robots-Tag: noindex');
    require __DIR__ . '/layout.php';
    exit;
}
