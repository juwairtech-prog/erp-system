<?php

namespace App\Modules\Core\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** تُعاد كتابة كل صورة مرفوعة، فلا يبقى فيها موقع التصوير ولا بيانات الهاتف ولا محتوى غير الصورة. */
class Picture
{
    public const RULES = ['file', 'mimes:png,jpg,jpeg,webp', 'max:6000', 'dimensions:min_width=100,min_height=100,max_width=5000,max_height=5000'];

    /** صورة كاملة بلا قص، لا يزيد أطول أضلاعها على الحد. */
    public static function fit(UploadedFile $upload, int $max): string
    {
        $src = self::read($upload);
        [$w, $h] = [imagesx($src), imagesy($src)];
        $scale = min(1, $max / max($w, $h));
        [$nw, $nh] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];

        return self::draw($src, $nw, $nh, 0, 0, $w, $h);
    }

    /** قص من الوسط إلى مقاس ثابت. */
    public static function crop(UploadedFile $upload, int $width, int $height): string
    {
        $src = self::read($upload);
        [$w, $h] = [imagesx($src), imagesy($src)];
        $scale = min($w / $width, $h / $height);
        [$cw, $ch] = [(int) floor($width * $scale), (int) floor($height * $scale)];

        return self::draw($src, $width, $height, intdiv($w - $cw, 2), intdiv($h - $ch, 2), $cw, $ch);
    }

    private static function read(UploadedFile $upload): \GdImage
    {
        $src = @imagecreatefromstring($upload->getContent()) ?: throw ValidationException::withMessages(['photo' => __('تعذرت قراءة الصورة. اختر صورة JPG أو PNG.')]);
        $turn = function_exists('exif_read_data') && $upload->getMimeType() === 'image/jpeg' ? [3 => 180, 6 => -90, 8 => 90][(@exif_read_data($upload->getRealPath()) ?: [])['Orientation'] ?? 0] ?? 0 : 0;

        return $turn ? imagerotate($src, $turn, 0) : $src;
    }

    private static function draw(\GdImage $src, int $width, int $height, int $x, int $y, int $w, int $h): string
    {
        $out = imagecreatetruecolor($width, $height);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $src, 0, 0, $x, $y, $width, $height, $w, $h);
        ob_start();
        imagejpeg($out, null, 88);

        return ob_get_clean();
    }
}
