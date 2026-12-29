<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/** الفرع الذي يعمل عليه المستخدم في الطلب الحالي. null تعني «كل الفروع» لمن يملك ذلك. */
class CurrentBranch
{
    private bool $system = false;
    private bool $resolved = false;
    private bool $restricted = false;
    private ?Branch $branch = null;
    private Collection $available;

    public function __construct()
    {
        $this->available = collect();
    }

    public function resolve(User $user, ?int $chosenId): void
    {
        $this->resolved = true;
        $this->restricted = ! $user->all_branches;
        $this->available = $user->accessibleBranches()->get();
        $this->branch = $this->available->firstWhere('id', $chosenId)
            ?? ($this->restricted ? $this->available->first() : null);
    }

    /** للخدمات الداخلية التي تلمس فرعين، مثل التحويل. صلاحية المستخدم تُفحص قبلها. */
    public function asSystem(callable $work): mixed
    {
        $before = $this->system;
        $this->system = true;
        try {
            return $work();
        } finally {
            $this->system = $before;
        }
    }

    public function branch(): ?Branch
    {
        return $this->branch;
    }

    public function id(): ?int
    {
        return $this->branch?->id;
    }

    public function available(): Collection
    {
        return $this->available;
    }

    /** @return list<int>|null الفروع المسموح قراءة بياناتها الآن، أو null بلا قيد. */
    public function visibleIds(): ?array
    {
        if ($this->system) {
            return null;
        }
        // قبل تحديد الفرع لا يقرأ مستخدم مسجل أي بيانات فروع.
        if (! $this->resolved) {
            return Auth::hasUser() ? [] : null;
        }

        if ($this->branch) {
            return [$this->branch->id];
        }

        return $this->restricted ? [] : null;
    }
}
