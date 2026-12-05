<?php
// Pictures and files. Pictures go to public/media/<store>/ in WebP at three widths (480, 960, 1600)
// so phones load small ones; the web server sends them directly, without PHP. Files sold as
// digital products go to storage/private/files/ and are only sent through a buyer's download link.

declare(strict_types=1);

namespace Venturi;

final class Media
{
    public const WIDTHS = [480, 960, 1600];
    private const IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    private const FILE_TYPES = ['pdf', 'zip', 'epub', 'mobi', 'mp3', 'm4a', 'mp4', 'mov', 'docx', 'xlsx', 'pptx', 'txt', 'csv', 'png', 'jpg', 'jpeg', 'webp', 'psd', 'ai', 'svg', 'ttf', 'otf', 'woff2'];

    /** Store an uploaded picture ($_FILES entry). Returns the uploads row. Throws with a message for people. */
    public static function image(array $file, int $storeId): array
    {
        if (Demo::on()) {
            // The public demo: small pictures, and not too many of them.
            if ((int) ($file['size'] ?? 0) > 3 * 1024 * 1024) {
                throw new \RuntimeException('Pictures up to 3 MB in the public demo, please.');
            }
            if ((int) Db::value('SELECT COUNT(*) FROM uploads WHERE store_id = ?', [$storeId]) >= 40) {
                throw new \RuntimeException('That\'s 40 pictures, as many as a demo store takes.');
            }
        }
        self::checkUpload($file, 15 * 1024 * 1024);
        $info = @getimagesize($file['tmp_name']);
        // fileinfo reads the file's own bytes; some cPanel hosts leave it off, and then the picture
        // reader's answer (also from the bytes, never from the name) does the same job.
        $mime = class_exists(\finfo::class)
            ? ((new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '')
            : (string) ($info['mime'] ?? '');
        if (!isset(self::IMAGE_TYPES[$mime])) {
            throw new \RuntimeException('Use a JPG, PNG, WebP or GIF picture.');
        }
        if (!$info || $info[0] < 1 || $info[0] > 12000 || $info[1] > 12000) {
            throw new \RuntimeException('That picture could not be read.');
        }
        $dir = ROOT . '/public/media/' . $storeId;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new \RuntimeException('public/media is not writable on this server.');
        }
        $name = strtolower(token(9));
        [$w, $h] = [$info[0], $info[1]];
        $sizes = [];
        $gd = extension_loaded('gd') && function_exists('imagewebp') && $mime !== 'image/gif';
        if ($gd) {
            $src = match ($mime) {
                'image/jpeg' => @imagecreatefromjpeg($file['tmp_name']),
                'image/png' => @imagecreatefrompng($file['tmp_name']),
                'image/webp' => @imagecreatefromwebp($file['tmp_name']),
                default => false,
            };
            if ($src && $mime === 'image/jpeg' && function_exists('exif_read_data')) {
                $o = (int) (@exif_read_data($file['tmp_name'])['Orientation'] ?? 1);
                $src = match ($o) { 3 => imagerotate($src, 180, 0), 6 => imagerotate($src, -90, 0), 8 => imagerotate($src, 90, 0), default => $src };
                [$w, $h] = [imagesx($src), imagesy($src)];
            }
            if ($src) {
                foreach (self::WIDTHS as $target) {
                    if ($target > $w && $sizes) {
                        break;
                    }
                    $tw = min($target, $w);
                    $th = (int) round($h * $tw / $w);
                    $dst = imagecreatetruecolor($tw, $th);
                    imagealphablending($dst, false);
                    imagesavealpha($dst, true);
                    imagecopyresampled($dst, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
                    imagewebp($dst, "$dir/$name-$tw.webp", 82);
                    $sizes[] = $tw;
                }
            }
        }
        if ($sizes) {
            $path = "$storeId/$name-" . end($sizes) . '.webp';
            $mimeOut = 'image/webp';
        } else {
            $path = "$storeId/$name." . self::IMAGE_TYPES[$mime];
            if (!move_uploaded_file($file['tmp_name'], ROOT . '/public/media/' . $path) && !rename($file['tmp_name'], ROOT . '/public/media/' . $path)) {
                throw new \RuntimeException('The picture could not be saved.');
            }
            $mimeOut = $mime;
        }
        $id = Db::insert('uploads', ['store_id' => $storeId, 'path' => $path, 'mime' => $mimeOut, 'width' => $w, 'height' => $h,
            'bytes' => (int) @filesize(ROOT . '/public/media/' . $path), 'sizes' => $sizes ? implode(',', $sizes) : null,
            'alt' => mb_substr(pathinfo((string) $file['name'], PATHINFO_FILENAME), 0, 120), 'created_at' => now()]);
        return Db::one('SELECT * FROM uploads WHERE id = ?', [$id]);
    }

    /** Store a file sold as a digital product. Returns its private path. */
    public static function privateFile(array $file): string
    {
        if (Demo::on()) {
            throw new \RuntimeException('Files for download can\'t be uploaded in the public demo. On your own copy, sell any file here.');
        }
        self::checkUpload($file, 1024 * 1024 * 1024);
        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, self::FILE_TYPES, true)) {
            throw new \RuntimeException('That kind of file can\'t be sold here. Zip it first.');
        }
        $dir = STORAGE . '/private/files';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $base = slugify(pathinfo((string) $file['name'], PATHINFO_FILENAME), 60);
        $path = 'files/' . strtolower(token(8)) . '-' . $base . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], STORAGE . '/private/' . $path) && !rename($file['tmp_name'], STORAGE . '/private/' . $path)) {
            throw new \RuntimeException('The file could not be saved.');
        }
        return $path;
    }

    /** The public address of a picture at about $width pixels wide. */
    public static function url(?string $path, int $width = 960): string
    {
        if (!$path) {
            return '';
        }
        if (preg_match('#^https?://#', $path)) {
            return $path;
        }
        if (preg_match('#^(\d+/[a-z0-9_-]+)-(\d+)\.webp$#', $path, $m)) {
            $row = self::row($path);
            $sizes = $row && $row['sizes'] ? array_map('intval', explode(',', $row['sizes'])) : [(int) $m[2]];
            $pick = end($sizes);
            foreach ($sizes as $s) {
                if ($s >= $width) {
                    $pick = $s;
                    break;
                }
            }
            return base_path() . '/media/' . $m[1] . '-' . $pick . '.webp';
        }
        return base_path() . '/media/' . $path;
    }

    /** srcset for a picture with sizes, or ''. */
    public static function srcset(?string $path): string
    {
        if (!$path || !preg_match('#^(\d+/[a-z0-9_-]+)-\d+\.webp$#', $path, $m)) {
            return '';
        }
        $row = self::row($path);
        if (!$row || !$row['sizes']) {
            return '';
        }
        return implode(', ', array_map(fn($s) => base_path() . '/media/' . $m[1] . '-' . $s . '.webp ' . $s . 'w', explode(',', $row['sizes'])));
    }

    public static function row(string $path): ?array
    {
        static $cache = [];
        return $cache[$path] ??= Db::one('SELECT * FROM uploads WHERE path = ?', [$path]);
    }

    private static function checkUpload(array $file, int $max): void
    {
        $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || ($file['size'] ?? 0) > $max) {
            throw new \RuntimeException('That file is too big (this server takes up to ' . ini_get('upload_max_filesize') . ').');
        }
        if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($file['tmp_name'] ?? '')) && PHP_SAPI !== 'cli') {
            throw new \RuntimeException('Nothing was uploaded. Try again.');
        }
    }
}
