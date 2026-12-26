<?php
declare(strict_types=1);

namespace ManasFresh\Services;

use ManasFresh\Core\ApiException;
use ManasFresh\Core\Config;
use ManasFresh\Core\Logger;

/**
 * Upload validation and storage.
 *  - Public images (products, categories, blog, slides): JPEG/PNG/WebP <= 5 MB, <= 4000x4000 px,
 *    EXIF orientation applied, animated WebP rejected, re-encoded with GD (metadata removed), random name.
 *  - Private proofs (payment proofs, top-up screenshots): the same images, or PDF (<= 5 MB, starts with
 *    %PDF-, stored as-is). Stored only in the private dir and downloaded only as attachments.
 */
final class Upload
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    public const MAX_DIMENSION = 4000;
    public const PUBLIC_TYPES = ['products', 'categories', 'blog', 'slides'];
    private const DANGEROUS_EXT = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps', 'cgi', 'pl', 'py', 'sh', 'exe', 'js', 'html', 'htm', 'shtml', 'svg', 'svgz', 'xml', 'htaccess', 'asp', 'aspx', 'jsp'];

    /** Normalise $_FILES[$field]; null when nothing was uploaded. */
    public static function fromRequest(string $field, bool $required = true): ?array
    {
        $f = $_FILES[$field] ?? null;
        if (!is_array($f) || !isset($f['error']) || is_array($f['error'])) {
            if ($required) {
                throw ApiException::validation([$field => 'Please choose a file to upload.']);
            }
            return null;
        }
        $err = (int) $f['error'];
        if ($err === UPLOAD_ERR_NO_FILE) {
            if ($required) {
                throw ApiException::validation([$field => 'Please choose a file to upload.']);
            }
            return null;
        }
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            throw new ApiException(413, 'FILE_TOO_LARGE', 'The file is larger than 5 MB.');
        }
        if ($err !== UPLOAD_ERR_OK) {
            throw ApiException::validation([$field => 'The upload failed. Please try again.']);
        }
        if (!is_uploaded_file((string) $f['tmp_name']) && !defined('MF_TESTING')) {
            throw ApiException::validation([$field => 'Invalid upload.']);
        }
        return ['name' => (string) $f['name'], 'tmp_name' => (string) $f['tmp_name'], 'size' => (int) $f['size'], 'field' => $field];
    }

    private static function checkName(string $original, string $field): void
    {
        $name = strtolower(basename(str_replace('\\', '/', $original)));
        $parts = explode('.', $name);
        array_shift($parts);
        foreach ($parts as $ext) {
            if (in_array($ext, self::DANGEROUS_EXT, true)) {
                throw ApiException::validation([$field => 'This file type is not allowed.']);
            }
        }
    }

    /** Detect by magic bytes AND finfo; returns jpeg|png|webp|pdf or throws 422. */
    public static function detect(string $path, bool $allowPdf, string $field = 'file'): string
    {
        $fh = @fopen($path, 'rb');
        $head = $fh ? (string) fread($fh, 64) : '';
        if ($fh) {
            fclose($fh);
        }
        $magic = match (true) {
            str_starts_with($head, "\xFF\xD8\xFF") => 'jpeg',
            str_starts_with($head, "\x89PNG\r\n\x1A\n") => 'png',
            str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP' => 'webp',
            str_starts_with($head, '%PDF-') => 'pdf',
            default => null,
        };
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: '';
        $expected = ['jpeg' => ['image/jpeg', 'image/pjpeg'], 'png' => ['image/png'], 'webp' => ['image/webp'], 'pdf' => ['application/pdf']];
        if ($magic === null || !in_array($mime, $expected[$magic], true)) {
            throw new ApiException(415, 'UNSUPPORTED_FILE_TYPE', $allowPdf ? 'Upload a JPEG, PNG, WebP image or a PDF.' : 'Upload a JPEG, PNG or WebP image.', [$field => 'Unsupported file type.']);
        }
        if ($magic === 'pdf' && !$allowPdf) {
            throw new ApiException(415, 'UNSUPPORTED_FILE_TYPE', 'Upload a JPEG, PNG or WebP image.', [$field => 'PDF is not allowed here.']);
        }
        return $magic;
    }

    public static function isAnimatedWebp(string $path): bool
    {
        $fh = @fopen($path, 'rb');
        if (!$fh) {
            return false;
        }
        $head = (string) fread($fh, 21);
        fclose($fh);
        return strlen($head) >= 21 && substr($head, 12, 4) === 'VP8X' && (ord($head[20]) & 0x02) === 0x02;
    }

    /** Validate + decode + re-encode an image. Returns binary bytes and extension. */
    private static function reencode(string $path, string $kind, string $field): array
    {
        $info = @getimagesize($path);
        if ($info === false) {
            throw ApiException::unprocessable('INVALID_IMAGE', 'The image could not be read.', [$field => 'Invalid image.']);
        }
        [$w, $h] = $info;
        if ($w < 1 || $h < 1 || $w > self::MAX_DIMENSION || $h > self::MAX_DIMENSION) {
            throw ApiException::unprocessable('IMAGE_TOO_LARGE', 'Images can be at most 4000 × 4000 pixels.', [$field => 'Image dimensions too large.']);
        }
        if ($kind === 'webp' && self::isAnimatedWebp($path)) {
            throw ApiException::unprocessable('ANIMATED_IMAGE', 'Animated WebP images are not supported.', [$field => 'Animated images are not allowed.']);
        }
        $fn = ['jpeg' => 'imagecreatefromjpeg', 'png' => 'imagecreatefrompng', 'webp' => 'imagecreatefromwebp'][$kind];
        $out = ['jpeg' => 'imagejpeg', 'png' => 'imagepng', 'webp' => 'imagewebp'][$kind];
        $gdInfo = function_exists('gd_info') ? gd_info() : [];
        $supported = ['jpeg' => !empty($gdInfo['JPEG Support']), 'png' => !empty($gdInfo['PNG Support']), 'webp' => !empty($gdInfo['WebP Support'])][$kind];
        if (!$supported || !function_exists($fn) || !function_exists($out)) {
            throw ApiException::unprocessable('IMAGE_TYPE_UNSUPPORTED', 'This server cannot process ' . strtoupper($kind) . ' images. Please upload a PNG.', [$field => 'Unsupported on this server.']);
        }
        $img = @$fn($path);
        if (!$img) {
            throw ApiException::unprocessable('INVALID_IMAGE', 'The image could not be read.', [$field => 'Invalid image.']);
        }
        if ($kind === 'jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($path);
            $o = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
            $rot = match ($o) {
                3, 4 => 180,
                5, 6 => -90,
                7, 8 => 90,
                default => 0,
            };
            if ($rot !== 0) {
                $r = imagerotate($img, $rot, 0);
                if ($r) {
                    imagedestroy($img);
                    $img = $r;
                }
            }
            if (in_array($o, [2, 4, 5, 7], true)) {
                imageflip($img, IMG_FLIP_HORIZONTAL);
            }
        }
        if ($kind !== 'jpeg') {
            imagealphablending($img, false);
            imagesavealpha($img, true);
        }
        ob_start();
        $ok = match ($kind) {
            'jpeg' => imagejpeg($img, null, 85),
            'png' => imagepng($img, null, 6),
            'webp' => imagewebp($img, null, 85),
        };
        $bytes = (string) ob_get_clean();
        imagedestroy($img);
        if (!$ok || $bytes === '') {
            throw ApiException::unprocessable('INVALID_IMAGE', 'The image could not be processed.', [$field => 'Invalid image.']);
        }
        return [$bytes, $kind === 'jpeg' ? 'jpg' : $kind];
    }

    private static function baseChecks(array $file, bool $allowPdf): string
    {
        $field = $file['field'] ?? 'file';
        self::checkName($file['name'] ?? '', $field);
        $size = (int) (@filesize($file['tmp_name']) ?: 0);
        if ($size <= 0) {
            throw ApiException::validation([$field => 'The file is empty.']);
        }
        if ($size > self::MAX_BYTES) {
            throw new ApiException(413, 'FILE_TOO_LARGE', 'The file is larger than 5 MB.');
        }
        return self::detect($file['tmp_name'], $allowPdf, $field);
    }

    private static function randomName(string $ext): string
    {
        return bin2hex(random_bytes(16)) . '.' . $ext;
    }

    private static function writeAtomic(string $dir, string $name, string $bytes, int $mode): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Upload directory is not writable.');
        }
        $tmpDir = Config::privateDir() . '/tmp';
        if (!is_dir($tmpDir)) {
            @mkdir($tmpDir, 0700, true);
        }
        $tmp = (is_dir($tmpDir) && is_writable($tmpDir) ? $tmpDir : $dir) . '/up-' . bin2hex(random_bytes(8)) . '.tmp';
        if (file_put_contents($tmp, $bytes, LOCK_EX) === false) {
            throw new \RuntimeException('Cannot write the uploaded file.');
        }
        @chmod($tmp, $mode);
        if (!@rename($tmp, $dir . '/' . $name)) {
            if (!@copy($tmp, $dir . '/' . $name)) {
                @unlink($tmp);
                throw new \RuntimeException('Cannot store the uploaded file.');
            }
            @unlink($tmp);
        }
    }

    /** Store a public image under uploads/images/{type}/ and return the file name. */
    public static function storeImage(array $file, string $type): string
    {
        if (!in_array($type, self::PUBLIC_TYPES, true)) {
            throw new \InvalidArgumentException('Unknown image type');
        }
        $kind = self::baseChecks($file, false);
        [$bytes, $ext] = self::reencode($file['tmp_name'], $kind, $file['field'] ?? 'image');
        $name = self::randomName($ext);
        self::writeAtomic(MF_ROOT . '/uploads/images/' . $type, $name, $bytes, 0644);
        return $name;
    }

    public static function privateDir(string $sub): string
    {
        return Config::privateDir() . '/' . $sub;
    }

    /** Store a private proof (image re-encoded, or PDF as-is). Returns "sub/name". */
    public static function storeProof(array $file, string $sub = 'proofs'): string
    {
        $kind = self::baseChecks($file, true);
        if ($kind === 'pdf') {
            $bytes = (string) file_get_contents($file['tmp_name']);
            $ext = 'pdf';
        } else {
            [$bytes, $ext] = self::reencode($file['tmp_name'], $kind, $file['field'] ?? 'file');
        }
        $name = self::randomName($ext);
        self::writeAtomic(self::privateDir($sub), $name, $bytes, 0600);
        return $sub . '/' . $name;
    }

    /** Absolute path of a stored private file, or null if the reference is unsafe/missing. */
    public static function privatePath(?string $ref): ?string
    {
        if ($ref === null || !preg_match('#^(proofs|topups)/[a-f0-9]{32}\.(jpg|png|webp|pdf)$#', $ref)) {
            return null;
        }
        $p = Config::privateDir() . '/' . $ref;
        return is_file($p) ? $p : null;
    }

    public static function deletePrivate(?string $ref): void
    {
        $p = self::privatePath($ref);
        if ($p !== null && !@unlink($p)) {
            Logger::warning('could not delete private file', ['ref' => $ref]);
        }
    }

    public static function deletePublic(string $type, ?string $name): void
    {
        if ($name && in_array($type, self::PUBLIC_TYPES, true) && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $name)) {
            @unlink(MF_ROOT . '/uploads/images/' . $type . '/' . $name);
        }
    }

    /**
     * Send a private file as an attachment (never inline). Exits.
     */
    public static function sendAttachment(string $path, string $downloadName): never
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$ext] ?? 'application/octet-stream';
        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $downloadName) ?: 'download';
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($path));
        header('Content-Disposition: attachment; filename="' . $safe . '.' . $ext . '"');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        header('Cache-Control: private, no-store');
        readfile($path);
        exit;
    }
}
