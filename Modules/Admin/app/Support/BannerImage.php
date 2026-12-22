<?php

namespace Modules\Admin\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Turns any uploaded banner into a JPEG that fits the app's 16:9 frame (1600 x 900 at most).
 *  - already about 16:9  -> shrunk to fit, nothing lost
 *  - any other shape     -> kept whole, centred on a blurred copy of itself (no cropping, so
 *                           words inside the artwork are never cut off)
 * Photos smaller than 1600 px are never enlarged in the 16:9 case.
 */
class BannerImage
{
    public const W = 1600;
    public const H = 900;

    /** Saves to the public disk and returns the path, e.g. "banners/5f2c....jpg". */
    public static function store(UploadedFile $file, string $dir = 'banners'): string
    {
        $path = trim($dir, '/') . '/' . Str::uuid() . '.jpg';
        Storage::disk('public')->put($path, self::render($file));

        return $path;
    }

    /**
     * The resized picture as a fresh upload, for code that saves an UploadedFile itself
     * (for example $banner->replaceImage()). Delete it afterwards with @unlink($out->getRealPath()).
     */
    public static function fit(UploadedFile $file): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'bnr');
        file_put_contents($tmp, self::render($file));

        return new UploadedFile($tmp, 'banner.jpg', 'image/jpeg', null, true);
    }

    /** The finished JPEG bytes. */
    private static function render(UploadedFile $file): string
    {
        $raw = @file_get_contents($file->getRealPath());
        $src = $raw === false ? false : @imagecreatefromstring($raw);
        if (! $src) {
            throw ValidationException::withMessages(['image' => 'That image could not be read. Try a JPG or PNG.']);
        }
        $src = self::upright($src, $file);

        $sw = imagesx($src);
        $sh = imagesy($src);
        $ratio = ($sw / $sh) / (self::W / self::H);

        if (abs($ratio - 1) <= 0.03) {
            // Close enough to 16:9: just shrink it.
            $f = min(1, self::W / $sw);
            $dw = max(1, (int) round($sw * $f));
            $dh = max(1, (int) round($sh * $f));
            $dst = self::canvas($dw, $dh);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $dw, $dh, $sw, $sh);
        } else {
            $dst = self::canvas(self::W, self::H);

            // Background: a small cover-crop of the photo, blurred, stretched to the frame.
            $bw = 160;
            $bh = 90;
            $bg = self::canvas($bw, $bh);
            $s = max($bw / $sw, $bh / $sh);
            $cw = $bw / $s;
            $ch = $bh / $s;
            imagecopyresampled($bg, $src, 0, 0, (int) (($sw - $cw) / 2), (int) (($sh - $ch) / 2), $bw, $bh, (int) $cw, (int) $ch);
            for ($i = 0; $i < 8; $i++) {
                imagefilter($bg, IMG_FILTER_GAUSSIAN_BLUR);
            }
            imagecopyresampled($dst, $bg, 0, 0, 0, 0, self::W, self::H, $bw, $bh);

            // Foreground: the whole photo, centred.
            $f = min(self::W / $sw, self::H / $sh);
            $fw = max(1, (int) round($sw * $f));
            $fh = max(1, (int) round($sh * $f));
            imagecopyresampled($dst, $src, (int) ((self::W - $fw) / 2), (int) ((self::H - $fh) / 2), 0, 0, $fw, $fh, $sw, $sh);
        }

        ob_start();
        imagejpeg($dst, null, 85);

        return (string) ob_get_clean();
    }

    /** A white true-colour canvas (so transparent PNGs do not turn black). */
    private static function canvas(int $w, int $h): \GdImage
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));

        return $im;
    }

    /** Phone photos carry a rotation flag; apply it so they are not sideways. */
    private static function upright(\GdImage $im, UploadedFile $file): \GdImage
    {
        if (! function_exists('exif_read_data') || ! in_array(strtolower($file->getClientOriginalExtension()), ['jpg', 'jpeg'], true)) {
            return $im;
        }
        $o = (int) (@exif_read_data($file->getRealPath())['Orientation'] ?? 1);
        $angle = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;

        return $angle ? (imagerotate($im, $angle, 0) ?: $im) : $im;
    }
}