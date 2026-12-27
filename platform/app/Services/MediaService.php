<?php

namespace App\Services;

use App\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;

/**
 * Stores originals and generates responsive variants (WebP always, AVIF when the server supports it).
 * Variants: 480, 768, 1024, 1600, 2400 px wide (never upscaled).
 */
class MediaService
{
    public const WIDTHS = [480, 768, 1024, 1600, 2400];

    public const ALLOWED_MIME = ['image/jpeg', 'image/png', 'image/webp', 'image/avif', 'image/gif', 'image/svg+xml',
        'application/pdf', 'video/mp4'];

    /** The extension a stored upload gets, from its detected content type: never the one the browser sent. */
    public const EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/avif' => 'avif', 'image/gif' => 'gif',
        'image/svg+xml' => 'svg', 'application/pdf' => 'pdf', 'video/mp4' => 'mp4'];

    /**
     * The file name for an upload to public/media: a slug of the original name, a random suffix and the extension of the
     * detected type. A file named "x.html" that looks like a picture is stored as ".jpg", so the web server never serves
     * it as a page (public/media/.htaccess also refuses every other extension).
     */
    public static function storedName(UploadedFile $file, int $slugLength = 80): string
    {
        $real = $file->getRealPath();
        $mime = $real && is_file($real) ? (new \finfo(FILEINFO_MIME_TYPE))->file($real) : $file->getMimeType();   // what the bytes are
        $ext = self::EXTENSIONS[strtolower((string) $mime)] ?? 'bin';

        return Str::limit(Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'fisier', $slugLength, '')
            .'-'.Str::lower(Str::random(6)).'.'.$ext;
    }

    protected ?ImageManager $images = null;

    public function images(): ImageManager
    {
        return $this->images ??= extension_loaded('imagick') ? new ImageManager(new ImagickDriver) : new ImageManager(new GdDriver);
    }

    public static function supportsAvif(): bool
    {
        if (extension_loaded('imagick')) {
            return in_array('AVIF', \Imagick::queryFormats('AVIF'), true);
        }

        return function_exists('imageavif') && (gd_info()['AVIF Support'] ?? false);
    }

    /** Import a file that is already on local disk (migration, installer). Dedupes by sha256. */
    public function importLocalFile(string $absolutePath, string $folder, array $attributes = []): Media
    {
        $sha = hash_file('sha256', $absolutePath);
        if ($existing = Media::where('sha256', $sha)->first()) {
            return $existing;
        }
        $mime = mime_content_type($absolutePath) ?: 'application/octet-stream';
        $name = $this->safeName(basename($absolutePath));
        $path = trim($folder, '/').'/'.$name;
        $disk = Storage::disk('media');
        $i = 1;
        while ($disk->exists($path)) {
            $path = trim($folder, '/').'/'.pathinfo($name, PATHINFO_FILENAME).'-'.$i++.'.'.pathinfo($name, PATHINFO_EXTENSION);
        }
        $disk->put($path, fopen($absolutePath, 'r'));

        return $this->register($path, $mime, $sha, basename($absolutePath), $folder, $attributes);
    }

    /** Store an admin upload (already validated by the form layer). */
    public function storeUpload(UploadedFile $file, string $folder, array $attributes = []): Media
    {
        return $this->importLocalFile($file->getRealPath(), $folder, $attributes + ['original_name' => $file->getClientOriginalName()]);
    }

    /** A file written to the media disk by a Filament FileUpload → Media row (deduplicated by sha256, variants generated). */
    public function fromDiskPath(string $path, array $attributes = ['rights' => 'own']): Media
    {
        if ($m = Media::where('disk', 'media')->where('path', $path)->first()) {
            return $m;
        }
        $disk = Storage::disk('media');
        $abs = $disk->path($path);
        $sha = hash_file('sha256', $abs);
        if ($dupe = Media::where('sha256', $sha)->first()) { // same file uploaded twice
            $disk->delete($path);

            return $dupe;
        }

        return $this->register($path, mime_content_type($abs) ?: 'image/jpeg', $sha, basename($path), dirname($path), $attributes);
    }

    /** Register a file that already exists on the media disk (e.g. written by a Filament FileUpload). */
    public function register(string $path, string $mime, ?string $sha, string $originalName, ?string $folder = null, array $attributes = []): Media
    {
        $disk = Storage::disk('media');
        $abs = $disk->path($path);
        $sha ??= hash_file('sha256', $abs);
        [$w, $h] = $this->dimensions($abs, $mime);
        $media = Media::create(array_merge([
            'disk' => 'media', 'path' => $path, 'folder' => $folder ?? dirname($path), 'original_name' => $originalName,
            'mime' => $mime, 'size' => filesize($abs), 'width' => $w, 'height' => $h, 'sha256' => $sha,
        ], $attributes));
        $this->generateVariants($media);

        return $media;
    }

    public function generateVariants(Media $media): void
    {
        if (! in_array($media->mime, ['image/jpeg', 'image/png', 'image/webp', 'image/avif'], true) || ! $media->width
            || ($media->mime === 'image/avif' && ! static::supportsAvif())) {
            return;
        }
        $disk = Storage::disk('media');
        $src = $disk->path($media->path);
        $base = 'variants/'.pathinfo($media->path, PATHINFO_DIRNAME).'/'.pathinfo($media->path, PATHINFO_FILENAME);
        $formats = ['webp'];
        if (static::supportsAvif()) {
            $formats[] = 'avif';
        }
        $variants = [];
        $widths = array_values(array_filter(self::WIDTHS, fn ($w) => $w < $media->width));
        $widths[] = min($media->width, 2400);
        foreach (array_unique($widths) as $w) {
            foreach ($formats as $fmt) {
                $rel = "{$base}-{$w}.{$fmt}";
                if (! $disk->exists($rel)) {
                    try {
                        $img = $this->images()->read($src)->scaleDown(width: $w);
                        $encoded = $fmt === 'avif' ? $img->toAvif(quality: 55) : $img->toWebp(quality: 78);
                        $disk->put($rel, (string) $encoded);
                    } catch (\Throwable $e) {
                        report($e);

                        continue;
                    }
                }
                $variants[$fmt][$w] = $rel;
            }
        }
        $media->forceFill(['variants' => $variants])->saveQuietly();
    }

    protected function dimensions(string $abs, string $mime): array
    {
        if (! str_starts_with($mime, 'image/') || $mime === 'image/svg+xml') {
            return [null, null];
        }
        try {
            $img = $this->images()->read($abs);

            return [$img->width(), $img->height()];
        } catch (\Throwable) {
            $s = @getimagesize($abs);

            return $s ? [$s[0], $s[1]] : [null, null];
        }
    }

    protected function safeName(string $name): string
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $base = Str::slug(pathinfo($name, PATHINFO_FILENAME)) ?: 'file';

        return Str::limit($base, 80, '').'.'.$ext;
    }
}
