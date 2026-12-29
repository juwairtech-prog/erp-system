<?php

namespace App\Modules\HR\Http\Controllers;

use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Services\Storage;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Services\EmployeePhoto;
use Illuminate\Http\Request;

class PhotoController
{
    public function __construct(private EmployeePhoto $photos) {}

    /** من له حساب تظهر صورته لزملائه في الرسائل. ومن ليس له حساب لا يراها إلا الموارد البشرية في فرعه. */
    public function show(Request $request, Storage $storage, int $employee)
    {
        $e = Employee::withoutGlobalScopes()->findOrFail($employee);
        $user = $request->user();
        abort_unless($e->photo_id && ($e->user_id || (($user->can('hr.view') || $user->can('hr.manage')) && $user->accessibleBranches()->whereKey($e->branch_id)->exists())), 404);

        return $storage->response(StoredFile::findOrFail($e->photo_id), true);
    }

    public function update(Request $request, Employee $employee)
    {
        $request->validate(['photo' => EmployeePhoto::RULES]);
        $this->photos->set($employee, $request->file('photo'), $request->user()->id);

        return back()->with('ok', __('حُفظت الصورة.'));
    }

    public function destroy(Employee $employee)
    {
        $this->photos->remove($employee);

        return back()->with('ok', __('أُزيلت الصورة.'));
    }

    /** الموظف يضع صورته بنفسه حتى تصدر بطاقته. بعدها تغيرها الموارد البشرية، لتبقى الصورة مطابقة للبطاقة. */
    public function mine(Request $request)
    {
        $e = $request->user()->employee ?? abort(404);
        abort_if($e->card_token !== null, 403, __('صدرت بطاقتك بهذه الصورة. اطلب تغييرها من الموارد البشرية.'));
        $request->validate(['photo' => EmployeePhoto::RULES]);
        $this->photos->set($e, $request->file('photo'), $request->user()->id);

        return back()->with('ok', __('حُفظت الصورة.'));
    }
}
