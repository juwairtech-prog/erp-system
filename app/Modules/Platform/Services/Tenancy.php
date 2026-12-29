<?php

namespace App\Modules\Platform\Services;

use App\Modules\Core\Support\CurrentBranch;
use App\Modules\Platform\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** يوجّه الطلب إلى قاعدة بيانات شركته. كل شركة في قاعدة مستقلة، فلا يصل استعلام إلى بيانات غيرها. */
class Tenancy
{
    private ?Company $company = null;
    private int $visiting = 0;

    public function company(): ?Company
    {
        return $this->company;
    }

    public function use(Company $company): void
    {
        $this->company = $company;
        if ($company->isOwner()) {
            DB::setDefaultConnection('mysql');

            return;
        }
        if (config('database.connections.tenant.database') !== $company->database) {
            DB::purge('tenant');
            config(['database.connections.tenant' => ['database' => $company->database] + config('database.connections.mysql')]);
        }
        DB::setDefaultConnection('tenant');
    }

    /** عمل من لوحة المزود داخل شركة: لا مستخدم من الشركة وراءه، فلا يُنسب إلى أحد. */
    public function isVisiting(): bool
    {
        return $this->visiting > 0;
    }

    /** يمنع تجاوز عدد المستخدمين أو الفروع النشطة في الباقة. */
    public function ensureRoom(string $limit, int $active): void
    {
        $max = $this->company?->$limit;
        if ($max !== null && $active > $max) {
            throw ValidationException::withMessages(['is_active' => $limit === 'max_users' ? __('باقتكم تسمح بعدد :v1 من المستخدمين النشطين. أوقف حسابًا آخر أو اطلب ترقية الباقة.', ['v1' => $max]) : __('باقتكم تسمح بعدد :v1 من الفروع النشطة. أوقف فرعًا آخر أو اطلب ترقية الباقة.', ['v1' => $max])]);
        }
    }

    /** عمل قصير داخل شركة أخرى، ثم العودة إلى ما كان. */
    public function run(Company $company, callable $work): mixed
    {
        [$before, $connection] = [$this->company, DB::getDefaultConnection()];
        try {
            $this->visiting++;
            $this->use($company);

            return app(CurrentBranch::class)->asSystem($work);
        } finally {
            $this->visiting--;
            $before ? $this->use($before) : DB::setDefaultConnection($connection);
            $this->company = $before;
        }
    }
}
