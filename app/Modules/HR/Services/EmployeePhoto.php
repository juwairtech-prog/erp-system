<?php

namespace App\Modules\HR\Services;

use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Services\Storage;
use App\Modules\Core\Support\Picture;
use App\Modules\HR\Models\Employee;
use Illuminate\Http\UploadedFile;

/** صورة الموظف: تُعاد كتابتها بمقاس ثابت، فلا يبقى في الملف موقع التصوير ولا بيانات الهاتف. */
class EmployeePhoto
{
    public const RULES = ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:6000', 'dimensions:min_width=200,min_height=200,max_width=5000,max_height=5000'];

    private const WIDTH = 600;
    private const HEIGHT = 800;

    public function __construct(private Storage $storage) {}

    public function set(Employee $employee, UploadedFile $upload, ?int $userId): void
    {
        $file = $this->storage->save('photo-'.$employee->id.'.jpg', 'image/jpeg', Picture::crop($upload, self::WIDTH, self::HEIGHT), $userId);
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
}
