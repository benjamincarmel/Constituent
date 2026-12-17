<?php
/**
 * Upload — safe image uploads (logos, social images) into /uploads.
 * Only real PNG/JPEG/WebP/GIF images are accepted (checked by content, not
 * filename); files get random names; /uploads/.htaccess blocks script execution.
 */
namespace App;

class Upload
{
    private const TYPES = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];

    /**
     * @return string|null relative path inside /uploads, or null if no file was sent
     * @throws \RuntimeException on an invalid file
     */
    public static function image(string $field, string $folder, int $maxBytes = 2_000_000): ?string
    {
        $f = $_FILES[$field] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
        if ($f['error'] !== UPLOAD_ERR_OK) throw new \RuntimeException('Upload failed. Please try again.');
        if ($f['size'] > $maxBytes) throw new \RuntimeException('Image is too large (max ' . round($maxBytes / 1e6, 1) . ' MB).');
        $info = @getimagesize($f['tmp_name']);
        if (!$info || !isset(self::TYPES[$info[2]])) throw new \RuntimeException('Please upload a PNG, JPG, WebP or GIF image.');

        $dir = CN_ROOT . '/uploads/' . trim($folder, '/');
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new \RuntimeException('Uploads folder is not writable.');
        $name = bin2hex(random_bytes(10)) . '.' . self::TYPES[$info[2]];
        if (!move_uploaded_file($f['tmp_name'], "$dir/$name")) throw new \RuntimeException('Could not save the image.');
        return trim($folder, '/') . '/' . $name;
    }

    public static function delete(?string $path): void
    {
        if ($path && !str_contains($path, '..')) @unlink(CN_ROOT . '/uploads/' . $path);
    }
}
