<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ExchangeRate;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** أدوات ترحيل المستندات المشتركة بين الشراء والبيع. تحتاج إلى $journal و $current و ERROR_KEY. */
trait PostsDocuments
{
    private function rate(Branch $branch, string $currency, string $date, ?string $rate): string
    {
        if ($currency === $branch->currency_code) {
            return '1';
        }
        $rate = $rate ?: ExchangeRate::rateOn($branch->id, $currency, $date);
        $this->ensure($rate !== null, __('أدخل سعر صرف العملة :v1.', ['v1' => $currency]));

        return (string) $rate;
    }

    /** موجب = مدين، سالب = دائن. */
    private function side(string $account, BigDecimal $amount): array
    {
        return ['account_id' => Account::system($account)->id, 'amount' => $amount];
    }

    private function record(User $user, Branch $branch, string $date, string $description, Model $doc, array $sides): ?int
    {
        $lines = [];
        foreach ($sides as $s) {
            if (! $s['amount']->isZero()) {
                $lines[] = ['debit' => $s['amount']->isPositive() ? (string) $s['amount'] : null, 'credit' => $s['amount']->isNegative() ? (string) $s['amount']->abs() : null] + $s;
            }
        }

        return $lines === [] ? null : $this->journal->record($user, $branch, ['date' => $date, 'description' => $description, 'source_type' => class_basename($doc), 'source_id' => $doc->id], $lines)->id;
    }

    /**
     * أول قفل في كل مستند: صف الفرع. مستندات الفرع الواحد تُسجَّل واحدًا بعد الآخر،
     * فلا يتعارض مستندان في ترتيب الأرقام والأرصدة. الفروع لا ينتظر بعضها بعضًا.
     */
    private function begin(int $branchId): void
    {
        Branch::query()->whereKey($branchId)->lockForUpdate()->firstOrFail();
    }

    private function run(callable $work): mixed
    {
        return $this->current->asSystem(fn () => DB::transaction($work, 3));
    }

    private function ensure(bool $ok, string $message): void
    {
        $ok || throw ValidationException::withMessages([self::ERROR_KEY => $message]);
    }
}
