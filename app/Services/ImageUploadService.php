<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use SplFileInfo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;

class ImageUploadService
{
    /**
     * Validation rule for uploaded photos: the usual web formats plus HEIC / HEIF,
     * the default on iPhones. Use it instead of Laravel's "image" rule, which
     * rejects HEIC.
     */
    public const PHOTO_RULE = 'mimes:jpg,jpeg,png,gif,webp,bmp,heic,heif';

    /**
     * Largest photo accepted, in kilobytes (Laravel's "max" unit). Photos are scaled
     * to 2400px WebP, so the original size only matters while uploading; Nginx and
     * PHP accept 64 MB.
     */
    public const PHOTO_MAX_KB = 51200;

    /**
     * Store an uploaded image as WebP on the public disk and return its stored name.
     */
    public function upload($file, bool $trim = false): string
    {
        $manager = new ImageManager(new Driver());

        $path = $file instanceof SplFileInfo ? $file->getRealPath() : (string) $file;
        $image = $this->isHeic($path)
            ? $manager->decodeBinary($this->heicToJpeg($path))
            : ($file instanceof SplFileInfo ? $manager->decodeSplFileInfo($file) : $manager->decodePath($path));
        if ($trim) {
            // Logos often arrive with wide transparent margins that make them render tiny.
            $this->cropToVisible($image);
        }
        $image->scaleDown(width: 2400);

        $filename = $this->seoName($file, 'webp');
        Storage::disk('public')->put($filename, (string) $image->encode(new WebpEncoder(quality: 70)));

        return $filename;
    }

    private function isHeic(string $path): bool
    {
        return in_array(@mime_content_type($path), ['image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence'], true);
    }

    /** GD cannot read HEIC: turn the primary image into an upright JPEG with Imagick (libheif) first. */
    private function heicToJpeg(string $path): string
    {
        $image = new \Imagick($path.'[0]');
        $image->autoOrient();
        $image->setImageFormat('jpeg');
        $image->setImageCompressionQuality(92);
        $jpeg = $image->getImageBlob();
        $image->clear();

        return $jpeg;
    }

    /** Crop away the (near-)transparent border around an image's visible pixels. */
    private function cropToVisible(\Intervention\Image\Interfaces\ImageInterface $image): void
    {
        $gd = $image->core()->native();
        $w = imagesx($gd);
        $h = imagesy($gd);
        [$minX, $minY, $maxX, $maxY] = [$w, $h, -1, -1];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                // GD alpha runs 0 (opaque) to 127 (transparent); ignore faint anti-aliasing haze.
                if (((imagecolorat($gd, $x, $y) >> 24) & 0x7F) < 115) {
                    $minX = min($minX, $x); $maxX = max($maxX, $x);
                    $minY = min($minY, $y); $maxY = max($maxY, $y);
                }
            }
        }
        if ($maxX >= 0) {
            $image->crop($maxX - $minX + 1, $maxY - $minY + 1, $minX, $minY);
        }
    }

    /**
     * Store a file that is not an image (video, document) as-is on the public disk.
     */
    public function uploadFile(UploadedFile $file): string
    {
        $name = $this->seoName($file, strtolower($file->getClientOriginalExtension() ?: ($file->extension() ?: 'bin')));
        $file->storePubliclyAs('', $name, 'public');

        return $name;
    }

    /**
     * Sprint note 4: keep the descriptive name the file was uploaded with ("elora-christmas-village.jpg" →
     * "elora-christmas-village.webp"), so the public URL and a downloaded copy carry it. A name already taken
     * gets "-2", "-3"…; a file without a usable name falls back to a random one.
     */
    private function seoName($file, string $extension): string
    {
        $original = $file instanceof UploadedFile ? $file->getClientOriginalName() : ($file instanceof SplFileInfo ? $file->getFilename() : basename((string) $file));
        $base = Str::limit(Str::slug(pathinfo((string) $original, PATHINFO_FILENAME)), 80, '');
        if ($base === '' || preg_match('/^(php[a-z0-9]{3,}|tmp.*|image|img|photo|untitled)$/i', $base)) {
            $base = (string) Str::uuid();
        }
        $disk = Storage::disk('public');
        $name = "$base.$extension";
        for ($n = 2; $disk->exists($name); $n++) {
            $name = "$base-$n.$extension";
        }

        return $name;
    }

    /**
     * Turn a stored media value into a value usable as an `src`. External URLs and
     * absolute paths are left untouched; bare stored names resolve to /storage/…
     */
    public function url(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (Str::startsWith($value, ['http://', 'https://', '//', '/', 'data:'])) {
            return $value;
        }

        return Storage::disk('public')->url($value);
    }

    /**
     * Delete a stored file. External URLs and absolute paths are ignored.
     */
    public function delete(?string $value): void
    {
        $value = trim((string) $value);

        if ($value === '' || Str::startsWith($value, ['http://', 'https://', '//', '/', 'data:'])) {
            return;
        }

        Storage::disk('public')->delete($value);
    }
}
