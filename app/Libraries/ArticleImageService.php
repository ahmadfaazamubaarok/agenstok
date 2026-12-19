<?php

namespace App\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;

class ArticleImageService
{
    public const MAX_BYTES   = 5 * 1024 * 1024; // 5 MB
    public const MAX_WIDTH   = 1600;
    public const WEBP_QUAL   = 82;
    public const UPLOAD_ROOT = 'uploads/articles';

    private const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];

    /**
     * Simpan gambar artikel ke disk (public/uploads/articles/YYYY/MM/<uuid>.<ext>).
     * Jika ekstensi GD + WebP tersedia, JPEG/PNG otomatis diperkecil (maks lebar 1600px)
     * dan dikonversi ke WebP agar ringan dimuat pengguna dan tidak membebani server/DB.
     *
     * @return array{ok: bool, url?: string, filename?: string, width?: int, height?: int, size?: int, compressed?: bool, error?: string}
     */
    public function store(UploadedFile $file): array
    {
        if (! $file->isValid()) {
            return ['ok' => false, 'error' => 'File gambar gagal diunggah: ' . $file->getErrorString()];
        }

        if ($file->hasMoved()) {
            return ['ok' => false, 'error' => 'File gambar sudah diproses sebelumnya.'];
        }

        if ($file->getSize() <= 0 || $file->getSize() > self::MAX_BYTES) {
            return ['ok' => false, 'error' => 'Ukuran gambar maksimal 5 MB.'];
        }

        $tmpPath = $file->getTempName();
        $imgInfo = @getimagesize($tmpPath);
        if ($imgInfo === false || empty($imgInfo['mime'])) {
            return ['ok' => false, 'error' => 'File yang diunggah bukan gambar yang valid.'];
        }

        $mime = strtolower((string) $imgInfo['mime']);
        if (! isset(self::ALLOWED_MIMES[$mime])) {
            return ['ok' => false, 'error' => 'Format gambar harus JPG, PNG, WebP, atau GIF.'];
        }

        $origWidth  = (int) ($imgInfo[0] ?? 0);
        $origHeight = (int) ($imgInfo[1] ?? 0);
        if ($origWidth <= 0 || $origHeight <= 0 || $origWidth > 8000 || $origHeight > 8000) {
            return ['ok' => false, 'error' => 'Dimensi gambar tidak valid (maksimal 8000×8000 px).'];
        }

        $subDir  = date('Y/m');
        $rootDir = rtrim(FCPATH, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, self::UPLOAD_ROOT);
        $absDir  = $rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $subDir);
        if (! is_dir($absDir) && ! @mkdir($absDir, 0775, true) && ! is_dir($absDir)) {
            $hint = is_dir($rootDir) && ! is_writable($rootDir)
                ? ' Folder public/uploads/articles belum writable oleh web server (jalankan: chown -R www-data:www-data public/uploads/articles).'
                : '';

            return ['ok' => false, 'error' => 'Folder penyimpanan gambar tidak dapat dibuat.' . $hint];
        }
        if (! is_writable($absDir)) {
            return ['ok' => false, 'error' => 'Folder penyimpanan gambar tidak dapat ditulis (periksa permission/chown www-data pada public/uploads/articles).'];
        }

        $baseName   = Uuid::v4();
        $ext        = self::ALLOWED_MIMES[$mime];
        $compressed = false;
        $outWidth   = $origWidth;
        $outHeight  = $origHeight;
        $targetPath = '';
        $finalName  = '';

        // Optimasi otomatis ke WebP jika GD + WebP tersedia (selain GIF animasi)
        if ($mime !== 'image/gif' && extension_loaded('gd') && function_exists('imagewebp')) {
            $optimized = $this->optimizeToWebp($tmpPath, $mime, $origWidth, $origHeight, $absDir, $baseName);
            if ($optimized !== null) {
                $targetPath = $optimized['path'];
                $finalName  = $optimized['filename'];
                $outWidth   = $optimized['width'];
                $outHeight  = $optimized['height'];
                $compressed = true;
            }
        }

        // Fallback: simpan file asli yang sudah tervalidasi
        if ($targetPath === '') {
            $finalName  = $baseName . '.' . $ext;
            $targetPath = $absDir . DIRECTORY_SEPARATOR . $finalName;
            if (! $file->move($absDir, $finalName, false)) {
                return ['ok' => false, 'error' => 'Gagal menyimpan gambar ke server.'];
            }
        }

        @chmod($targetPath, 0644);
        $url = '/' . self::UPLOAD_ROOT . '/' . $subDir . '/' . $finalName;

        return [
            'ok'         => true,
            'url'        => $url,
            'filename'   => $finalName,
            'width'      => $outWidth,
            'height'     => $outHeight,
            'size'       => (int) @filesize($targetPath),
            'compressed' => $compressed,
        ];
    }

    /**
     * @return array{path: string, filename: string, width: int, height: int}|null
     */
    private function optimizeToWebp(
        string $tmpPath,
        string $mime,
        int $origWidth,
        int $origHeight,
        string $absDir,
        string $baseName
    ): ?array {
        $src = match ($mime) {
            'image/jpeg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($tmpPath) : false,
            'image/png'  => function_exists('imagecreatefrompng') ? @imagecreatefrompng($tmpPath) : false,
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmpPath) : false,
            default      => false,
        };

        if ($src === false) {
            return null;
        }

        // Pertahankan transparansi PNG/WebP
        imagepalettetotruecolor($src);
        imagealphablending($src, true);
        imagesavealpha($src, true);

        $dstWidth  = $origWidth;
        $dstHeight = $origHeight;

        if ($origWidth > self::MAX_WIDTH) {
            $ratio     = self::MAX_WIDTH / $origWidth;
            $dstWidth  = self::MAX_WIDTH;
            $dstHeight = max(1, (int) round($origHeight * $ratio));
            $resized   = imagecreatetruecolor($dstWidth, $dstHeight);
            if ($resized !== false) {
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
                $transparent = imagecolorallocatealpha($resized, 0, 0, 0, 127);
                imagefilledrectangle($resized, 0, 0, $dstWidth, $dstHeight, $transparent);
                imagecopyresampled($resized, $src, 0, 0, 0, 0, $dstWidth, $dstHeight, $origWidth, $origHeight);
                imagedestroy($src);
                $src = $resized;
            }
        }

        $finalName  = $baseName . '.webp';
        $targetPath = $absDir . DIRECTORY_SEPARATOR . $finalName;
        $saved      = @imagewebp($src, $targetPath, self::WEBP_QUAL);
        imagedestroy($src);

        if (! $saved || ! is_file($targetPath)) {
            return null;
        }

        return [
            'path'     => $targetPath,
            'filename' => $finalName,
            'width'    => $dstWidth,
            'height'   => $dstHeight,
        ];
    }

    public static function hasInlineBase64(string $text): bool
    {
        return (bool) preg_match('/data:image\/[a-zA-Z0-9.+-]+;base64,/i', $text);
    }

    public static function isSafeImageUrl(?string $url): bool
    {
        if ($url === null || trim($url) === '') {
            return true;
        }

        $url = trim($url);
        if (str_starts_with($url, '/uploads/articles/') || str_starts_with($url, '/assets/')) {
            return ! str_contains($url, '..');
        }

        return (bool) preg_match('#^https?://#i', $url);
    }
}
