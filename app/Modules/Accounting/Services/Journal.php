<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ExchangeRate;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Core\Support\CurrentBranch;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** المدخل الوحيد لإنشاء القيود وترحيلها، من الشاشة ومن مستندات البيع والشراء والمخزون لاحقًا. */
class Journal
{
    public function __construct(private DocumentNumber $numbers, private CurrentBranch $current) {}

    /** @param list<array{account_id:int, debit:string, credit:string, currency_code?:?string, exchange_rate?:?string, description?:?string}> $lines */
    public function saveDraft(User $user, Branch $branch, array $header, array $lines, ?JournalEntry $entry = null): JournalEntry
    {
        return $this->run(function () use ($user, $branch, $header, $lines, $entry) {
            if ($entry) {
                $entry = JournalEntry::query()->lockForUpdate()->findOrFail($entry->id);
                $this->ensure(! $entry->isPosted(), __('القيد مرحّل، ولا يمكن تعديله.'));
            }
            $isNew = ! $entry;
            $entry ??= new JournalEntry(['branch_id' => $branch->id, 'created_by' => $user->id]);
            $entry->fill($header)->save();
            if (! $isNew) {
                $entry->lines()->delete();
            }
            $entry->lines()->createMany(array_map(fn ($line) => $this->line($branch, $header['date'], $line), $lines));
            AuditLogger::log($isNew ? 'created' : 'updated', $entry, [], $branch->id);

            return $entry->load('lines');
        });
    }

    /** قيد مرحّل مباشرة من مستند آخر، مثل فاتورة أو حركة مخزون. */
    public function record(User $user, Branch $branch, array $header, array $lines): JournalEntry
    {
        return $this->run(fn () => $this->post($this->saveDraft($user, $branch, $header, $lines), $user));
    }

    public function post(JournalEntry $entry, User $user): JournalEntry
    {
        return $this->run(function () use ($entry, $user) {
            // قفل الفرع يمنع الترحيل أثناء إقفال الفترة، والعكس.
            $branch = Branch::query()->sharedLock()->findOrFail($entry->branch_id);
            $entry = JournalEntry::query()->lockForUpdate()->findOrFail($entry->id);
            $this->ensure(! $entry->isPosted(), __('القيد مرحّل من قبل.'));
            $this->ensure($branch->is_active, __('الفرع موقوف.'));
            $this->ensureOpen($branch, $entry->date->format('Y-m-d'));

            $lines = $entry->lines()->with('account')->get();
            $this->ensure($lines->count() >= 2, __('القيد يحتاج إلى سطرين على الأقل.'));
            $debit = $credit = BigDecimal::zero();
            foreach ($lines as $line) {
                $this->ensure(! $line->account->is_group && $line->account->is_active, __('الحساب :v1 لا يقبل القيود.', ['v1' => $line->account->code]));
                $d = BigDecimal::of($line->debit);
                $c = BigDecimal::of($line->credit);
                $this->ensure($d->isZero() !== $c->isZero(), __('كل سطر يحمل مبلغًا في جانب واحد: مدين أو دائن.'));
                $debit = $debit->plus($d);
                $credit = $credit->plus($c);
            }
            $this->ensure($debit->isEqualTo($credit), __('القيد غير متوازن. الفرق: ').$debit->minus($credit)->abs()->toScale(2));

            $entry->forceFill([
                'number' => $this->numbers->next($branch, 'journal', $entry->date->year),
                'status' => 'posted', 'posted_by' => $user->id, 'posted_at' => now(),
            ])->save();
            AuditLogger::log('posted', $entry, [], $branch->id);

            return $entry;
        });
    }

    public function reverse(JournalEntry $entry, User $user, string $date): JournalEntry
    {
        return $this->run(function () use ($entry, $user, $date) {
            $entry = JournalEntry::query()->lockForUpdate()->findOrFail($entry->id);
            $this->ensure($entry->isPosted(), __('لا يُعكس إلا قيد مرحّل.'));
            $this->ensure($entry->reversal_of_id === null, __('هذا القيد عكسي، ولا يُعكس.'));
            $this->ensure(! $entry->reversedBy()->exists(), __('عُكس هذا القيد من قبل.'));
            $this->ensure($date >= $entry->date->format('Y-m-d'), __('تاريخ العكس يجب ألا يسبق تاريخ القيد.'));

            $reversal = new JournalEntry(['branch_id' => $entry->branch_id, 'date' => $date, 'description' => "عكس القيد {$entry->number}", 'created_by' => $user->id]);
            $reversal->forceFill(['reversal_of_id' => $entry->id])->save();
            // القيم نفسها بالسعر الأصلي، فيكون أثر القيدين صفرًا تمامًا.
            $reversal->lines()->createMany($entry->lines()->get()->map(fn ($l) => [
                'branch_id' => $l->branch_id, 'account_id' => $l->account_id, 'description' => $l->description,
                'currency_code' => $l->currency_code, 'exchange_rate' => $l->exchange_rate,
                'foreign_debit' => $l->foreign_credit, 'foreign_credit' => $l->foreign_debit, 'debit' => $l->credit, 'credit' => $l->debit, 'party_type' => $l->party_type, 'party_id' => $l->party_id,
            ])->all());
            $reversal = $this->post($reversal, $user);
            AuditLogger::log('reversed', $entry, ['new' => ['reversal' => $reversal->number]], $entry->branch_id);

            return $reversal;
        });
    }

    public function deleteDraft(JournalEntry $entry): void
    {
        $this->run(function () use ($entry) {
            $entry = JournalEntry::query()->lockForUpdate()->findOrFail($entry->id);
            $this->ensure(! $entry->isPosted(), __('القيد المرحّل لا يُحذف. اعكسه بقيد جديد.'));
            AuditLogger::log('deleted', $entry, [], $entry->branch_id);
            $entry->delete();
        });
    }

    private function line(Branch $branch, string $date, array $line): array
    {
        $currency = ($line['currency_code'] ?? null) ?: $branch->currency_code;
        $rate = '1';
        if ($currency !== $branch->currency_code) {
            $rate = ($line['exchange_rate'] ?? null) ?: ExchangeRate::rateOn($branch->id, $currency, $date);
            $this->ensure($rate !== null && BigDecimal::of($rate)->isPositive(), __('لا يوجد سعر صرف للعملة :v1 في هذا التاريخ. أدخله في السطر أو في شاشة أسعار الصرف.', ['v1' => $currency]));
        }
        $debit = BigDecimal::of(($line['debit'] ?? null) ?: 0);
        $credit = BigDecimal::of(($line['credit'] ?? null) ?: 0);
        $base = fn (BigDecimal $v) => (string) $v->multipliedBy($rate)->toScale(2, RoundingMode::HalfUp);

        return [
            'branch_id' => $branch->id, 'account_id' => Account::postable()->findOrFail($line['account_id'])->id, 'description' => $line['description'] ?? null,
            'currency_code' => $currency, 'exchange_rate' => (string) $rate,
            'foreign_debit' => (string) $debit, 'foreign_credit' => (string) $credit, 'debit' => $base($debit), 'credit' => $base($credit),
            'party_type' => $line['party_type'] ?? null, 'party_id' => $line['party_id'] ?? null,
        ];
    }

    public function ensureOpen(Branch $branch, string $date): void
    {
        $closed = $branch->closed_through?->format('Y-m-d');
        $this->ensure($closed === null || $date > $closed, __('الفترة مقفلة حتى :v1. اختر تاريخًا بعدها.', ['v1' => $closed]));
    }

    private function run(callable $work): mixed
    {
        return $this->current->asSystem(fn () => DB::transaction($work, 3));
    }

    private function ensure(bool $ok, string $message): void
    {
        $ok || throw ValidationException::withMessages(['entry' => $message]);
    }
}
