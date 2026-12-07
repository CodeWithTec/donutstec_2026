<?php
/**
 * QR code generator using endroid/qr-code (Composer).
 * Falls back to inline SVG if library not available.
 */

function qr_img(string $data, int $size = 220): string
{
    /* Try endroid/qr-code (recommended) */
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if (file_exists($autoload)) {
        require_once $autoload;
    }

    if (class_exists('Endroid\\QrCode\\Builder\\Builder')) {
        try {
            $builder = new \Endroid\QrCode\Builder\Builder(
                data: $data,
                size: $size,
                margin: 10,
                writer: new \Endroid\QrCode\Writer\PngWriter()
            );
            $result = $builder->build();
            $base64 = base64_encode($result->getString());
            return '<img src="data:image/png;base64,' . $base64 . '" alt="QR Code" width="' . $size . '" height="' . $size . '">';
        } catch (Throwable $e) {
            /* fall through */
        }
    }

    /* Fallback: return SVG placeholder with warning */
    return '<div style="padding:20px;border:2px dashed #dc3545;color:#dc3545;border-radius:8px;text-align:center;font-size:13px;">'
         . '<strong>QR generator not installed.</strong><br>'
         . 'Run: <code>composer require endroid/qr-code</code><br>'
         . 'Or copy the secret below into your authenticator app manually.'
         . '</div>';
}