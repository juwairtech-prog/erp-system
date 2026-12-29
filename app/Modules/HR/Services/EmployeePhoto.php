<?php

namespace App\Modules\HR\Services;

use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Services\Storage;
use App\Modules\HR\Models\Employee;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** صورة الموظف: تُعاد كتابتها بمقاس ثابت، فلا يبقى في الملف موقع التصوير ولا بيانات الهاتف. */
class EmployeePhoto
{
    public const RULES = ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:6000', 'dimensions:min_width=200,min_height=200,max_width=5000,max_height=5000'];

    private const WIDTH = 600;
    private const HEIGHT = 800;

    public function __construct(private Storage $storage) {}

    public function set(Employee $employee, UploadedFile $upload, ?int $userId): void
    {
        $file = $this->storage->save('photo-'.$employee->id.'.jpg', 'image/jpeg', $this->portrait($upload), $userId);
        $this->replace($employee, $file->id);
    }

    public function remove(Employee $employee): void
    {
        $this->replace($employee, null);
    }

    private function replace(Employee $employee, ?int $fileId): void
    {
        $old = $employee->photo_id;
        $employee->update(['photo_id' => $fileId]);
        $old && ($file = StoredFile::find($old)) && $this->storage->forget($file);
    }

    /** قص من الوسط بنسبة 3 إلى 4. المتصفح يرسلها مقصوصة كما اختارها المستخدم، فلا يتغير فيها شيء. */
    private function portrait(UploadedFile $upload): string
    {
        $src = @imagecreatefromstring($upload->getContent());
        if (! $src) {
            throw ValidationException::withMessages(['photo' => __('تعذرت قراءة الصورة. اختر صورة JPG أو PNG.')]);
        }
        $turn = function_exists('exif_read_data') && $upload->getMimeType() === 'image/jpeg' ? [3 => 180, 6 => -90, 8 => 90][(@exif_read_data($upload->getRealPath()) ?: [])['Orientation'] ?? 0] ?? 0 : 0;
        $src = $turn ? imagerotate($src, $turn, 0) : $src;
        [$w, $h] = [imagesx($src), imagesy($src)];
        $scale = min($w / self::WIDTH, $h / self::HEIGHT);
        [$cw, $ch] = [(int) floor(self::WIDTH * $scale), (int) floor(self::HEIGHT * $scale)];
        $out = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $src, 0, 0, intdiv($w - $cw, 2), intdiv($h - $ch, 2), self::WIDTH, self::HEIGHT, $cw, $ch);
        ob_start();
        imagejpeg($out, null, 88);

        return ob_get_clean();
    }
}
