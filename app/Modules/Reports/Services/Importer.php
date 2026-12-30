<?php

namespace App\Modules\Reports\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Services\Journal;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\CurrentBranch;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\ItemCategory;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\Stock;
use App\Modules\Inventory\Support\Barcode;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\ItemPrice;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** استيراد البيانات الافتتاحية من Excel. إما أن يُحفظ الملف كله، أو لا يُحفظ منه شيء. */
class Importer
{
    public const COLUMNS = [
        'items' => ['code' => 'الرمز', 'name' => 'اسم الصنف', 'unit' => 'الوحدة', 'category' => 'التصنيف', 'brand' => 'العلامة', 'barcode' => 'الباركود', 'make' => 'توليد باركود', 'numbers' => 'أرقام أخرى', 'reorder' => 'حد الطلب',
            'retail' => 'سعر التجزئة', 'wholesale' => 'سعر الجملة', 'quantity' => 'الكمية الافتتاحية', 'cost' => 'تكلفة الوحدة'],
        'customers' => ['name' => 'الاسم', 'phone' => 'الهاتف', 'tax_number' => 'الرقم الضريبي', 'address' => 'العنوان', 'days' => 'مهلة السداد بالأيام', 'balance' => 'الرصيد الافتتاحي'],
        'suppliers' => ['name' => 'الاسم', 'phone' => 'الهاتف', 'tax_number' => 'الرقم الضريبي', 'address' => 'العنوان', 'days' => 'مهلة السداد بالأيام', 'balance' => 'الرصيد الافتتاحي'],
    ];
    private const NUMERIC = ['reorder' => 3, 'retail' => 4, 'wholesale' => 4, 'quantity' => 3, 'cost' => 6, 'days' => 0, 'balance' => 2];
    public const MAX = 5000;

    private array $errors = [];

    public function __construct(private Stock $stock, private Journal $journal, private CurrentBranch $current) {}

    /** @param list<list<string>> $rows @return array{created: int, updated: int} */
    public function import(User $user, string $type, array $rows, Branch $branch, string $date): array
    {
        $this->errors = [];
        $records = $this->records($type, $rows);

        return $this->current->asSystem(fn () => DB::transaction(function () use ($user, $type, $records, $branch, $date) {
            $result = $type === 'items' ? $this->items($user, $records, $branch, $date) : $this->parties($user, $type, $records, $branch, $date);
            $this->stop();
            AuditLogger::log('imported', null, ['new' => ['type' => $type, 'count' => count($records)]], $branch->id);

            return $result;
        }));
    }

    private function records(string $type, array $rows): array
    {
        $names = self::COLUMNS[$type];
        $map = [];
        foreach ($rows[0] ?? [] as $i => $title) {
            $key = array_search($this->plain($title), array_map($this->plain(...), $names), true) ?: array_search($this->plain($title), array_map(fn ($n) => $this->plain(__($n)), $names), true);
            if ($key) {
                $map[$key] = $i;
            }
        }
        $required = array_slice(array_keys($names), 0, $type === 'items' ? 2 : 1);
        if ($missing = array_diff($required, array_keys($map))) {
            throw ValidationException::withMessages(['file' => __('الصف الأول يجب أن يحوي عناوين الأعمدة. الناقص: ').implode('، ', array_map(fn ($k) => __($names[$k]), $missing)).'.']);
        }
        $records = [];
        foreach (array_slice($rows, 1, null, true) as $n => $row) {
            $record = array_map(fn ($i) => trim($row[$i] ?? ''), $map) + array_fill_keys(array_keys($names), '');
            if (implode('', $record) === '') {
                continue;
            }
            foreach ($required as $k) {
                $record[$k] !== '' || $this->error($n, __('العمود «:v1» فارغ.', ['v1' => __($names[$k])]));
            }
            foreach (array_intersect_key(self::NUMERIC, $names) as $k => $scale) {
                $value = strtr(str_replace([',', '٬', ' ', "\u{A0}"], '', $record[$k]), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.']);
                if ($value !== '' && (! preg_match('/^-?\d{1,12}(\.\d+)?$/', $value) || ($k !== 'balance' && $value[0] === '-'))) {
                    $this->error($n, __('قيمة «:v1» ليست رقمًا صحيحًا: :v2', ['v1' => __($names[$k]), 'v2' => mb_substr($record[$k], 0, 30)]));
                    $value = '';
                }
                $record[$k] = $value === '' ? null : (string) BigDecimal::of($value)->toScale($scale, \Brick\Math\RoundingMode::HalfUp);
            }
            foreach (['code' => 40, 'name' => 150, 'brand' => 60, 'barcode' => 40, 'category' => 80, 'phone' => 30, 'tax_number' => 30, 'address' => 255] as $k => $length) {
                mb_strlen($record[$k] ?? '') <= $length || $this->error($n, __('النص في «:v1» أطول من :v2 حرفًا.', ['v1' => __($names[$k]), 'v2' => $length]));
            }
            $records[$n] = $record;
        }
        if (! $records || count($records) > self::MAX) {
            throw ValidationException::withMessages(['file' => $records ? __('الحد الأعلى :v1 صف في الملف الواحد. قسّمه إلى ملفات.', ['v1' => self::MAX]) : __('لا توجد بيانات تحت صف العناوين.')]);
        }

        return $records;
    }

    private function items(User $user, array $records, Branch $branch, string $date): array
    {
        $units = Unit::all()->flatMap(fn ($u) => [$this->plain($u->name) => $u->id, $this->plain(__($u->name)) => $u->id]);
        $existing = Item::all(['id', 'code', 'code_key', 'barcode'])->keyBy('code_key');
        $barcodes = $existing->whereNotNull('barcode')->pluck('code_key', 'barcode')->all();
        $categories = ItemCategory::pluck('id', 'name');
        $warehouse = Warehouse::where('branch_id', $branch->id)->where('is_active', true)->orderBy('id')->first();
        $moved = $warehouse ? DB::table('stock_movements')->where('warehouse_id', $warehouse->id)->distinct()->pluck('item_id')->flip() : collect();
        $seen = $stock = [];
        $count = ['created' => 0, 'updated' => 0];
        foreach ($records as $n => $r) {
            $key = Item::key($r['code']);
            if ($key === '') {
                $r['code'] === '' || $this->error($n, __('رمز الصنف يحتاج إلى حرف أو رقم.'));

                continue;
            }
            if (isset($seen[$key])) {
                $this->error($n, __('الرمز :v1 مكرر، وسبق في الصف :v2.', ['v1' => $r['code'], 'v2' => $seen[$key]]));

                continue;
            }
            $seen[$key] = $n + 1;
            $unit = $r['unit'] === '' ? $units->first() : $units->get($this->plain($r['unit']));
            $unit || $this->error($n, __('الوحدة «:v1» غير معروفة. الوحدات المتاحة: ', ['v1' => $r['unit']]).Unit::pluck('name')->map(fn ($u) => __($u))->join('، '));
            // من له باركود يبقى عليه. وما لم تحسبه الدالة في Excel يولّده النظام
            if (in_array($this->plain($r['make']), ['نعم', 'yes', '1', 'x'], true)) {
                $r['barcode'] = $existing[$key]->barcode ?? ($r['barcode'] !== '' ? $r['barcode'] : Barcode::reserve(1)[0]);
            }
            if ($r['barcode'] !== '' && ($barcodes[$r['barcode']] ?? $key) !== $key) {
                $this->error($n, __('الباركود :v1 مستخدم لصنف آخر.', ['v1' => $r['barcode']]));
            }
            if ($r['barcode'] !== '') {
                $barcodes[$r['barcode']] = $key;
            }
            if ($r['quantity'] !== null && ! BigDecimal::of($r['quantity'])->isZero() && $r['cost'] === null) {
                $this->error($n, __('أدخل تكلفة الوحدة مع الكمية الافتتاحية.'));
            }
            if ($this->errors) {
                continue;
            }
            $item = $existing[$key] ?? new Item(['code' => $r['code'], 'is_active' => true, 'is_taxable' => true, 'reorder_level' => 0]);
            $count[$item->exists ? 'updated' : 'created']++;
            if ($r['category'] !== '') {
                $categories[$r['category']] ??= ItemCategory::firstOrCreate(['name' => $r['category']])->id;
            }
            $new = ['name' => $r['name'], 'unit_id' => $r['unit'] === '' && $item->exists ? null : $unit, 'category_id' => $r['category'] === '' ? null : $categories[$r['category']], 'brand' => $r['brand'] ?: null, 'barcode' => $r['barcode'] ?: null, 'reorder_level' => $r['reorder']];
            // الخلايا الفارغة لا تمسح بيانات صنف موجود
            DB::table('items')->updateOrInsert(['code_key' => $key], array_filter($new, fn ($v) => $v !== null) + ['updated_at' => now()]
                + ($item->exists ? [] : ['code' => $r['code'], 'is_active' => true, 'is_taxable' => true, 'reorder_level' => 0, 'created_at' => now()]));
            $id = $item->exists ? $item->id : (int) DB::table('items')->where('code_key', $key)->value('id');
            foreach (array_filter(array_map('trim', preg_split('/[,،;\n]+/u', $r['numbers']))) as $number) {
                DB::table('item_numbers')->where('item_id', $id)->where('number_key', Item::key($number))->exists()
                    || DB::table('item_numbers')->insert(['item_id' => $id, 'number' => mb_substr($number, 0, 60), 'number_key' => Item::key(mb_substr($number, 0, 60))]);
            }
            if ($prices = array_filter(['retail' => $r['retail'], 'wholesale' => $r['wholesale']], fn ($v) => $v !== null && (float) $v > 0)) {
                ItemPrice::updateOrCreate(['branch_id' => $branch->id, 'item_id' => $id], $prices);
            }
            if ($r['quantity'] !== null && (float) $r['quantity'] > 0) {
                isset($moved[$id]) ? $this->error($n, __('للصنف :v1 حركة سابقة في هذا المستودع. عدّل رصيده بالجرد، لا بالاستيراد.', ['v1' => $r['code']]))
                    : $stock[] = ['item_id' => $id, 'quantity' => $r['quantity'], 'unit_cost' => $r['cost']];
            }
        }
        $this->stop();
        foreach (array_chunk($stock, 500) as $lines) {
            $warehouse || throw ValidationException::withMessages(['file' => __('لا يوجد مستودع نشط في الفرع.')]);
            $this->stock->adjust($user, $warehouse, 'in', $date, Account::system('opening_balance')->id, 'أرصدة افتتاحية مستوردة', $lines);
        }

        return $count;
    }

    private function parties(User $user, string $type, array $records, Branch $branch, string $date): array
    {
        [$model, $party, $account] = $type === 'customers' ? [Customer::class, 'customer', 'receivable'] : [Supplier::class, 'supplier', 'payable'];
        $existing = $model::all()->keyBy(fn ($m) => $this->plain($m->name));
        $opened = DB::table('journal_lines')->where('branch_id', $branch->id)->where('party_type', $party)->distinct()->pluck('party_id')->flip();
        $seen = $lines = [];
        $count = ['created' => 0, 'updated' => 0];
        foreach ($records as $n => $r) {
            $key = $this->plain($r['name']);
            if ($key === '' || isset($seen[$key])) {
                $key === '' || $this->error($n, __('الاسم «:v1» مكرر، وسبق في الصف :v2.', ['v1' => $r['name'], 'v2' => $seen[$key]]));

                continue;
            }
            $seen[$key] = $n + 1;
            if ($r['days'] !== null && (int) $r['days'] > 3650) {
                $this->error($n, __('مهلة السداد أكبر من 3650 يومًا.'));

                continue;
            }
            $m = $existing[$key] ?? new $model(['name' => $r['name'], 'is_active' => true, 'credit_days' => 0]);
            $count[$m->exists ? 'updated' : 'created']++;
            $m->fill(array_filter(['phone' => $r['phone'] ?: null, 'tax_number' => $r['tax_number'] ?: null, 'address' => $r['address'] ?: null, 'credit_days' => $r['days']], fn ($v) => $v !== null))->save();
            $balance = BigDecimal::of($r['balance'] ?? 0);
            if ($balance->isZero()) {
                continue;
            }
            if (isset($opened[$m->id])) {
                $this->error($n, __('لـ«:v1» قيود سابقة في هذا الفرع. سجّل رصيده الافتتاحي بقيد يدوي.', ['v1' => $r['name']]));

                continue;
            }
            // الموجب: على العميل، أو للمورد
            $debit = $balance->isPositive() === ($type === 'customers');
            $lines[] = ['account_id' => Account::system($account)->id, 'debit' => $debit ? (string) $balance->abs() : null, 'credit' => $debit ? null : (string) $balance->abs(), 'party_type' => $party, 'party_id' => $m->id];
        }
        $this->stop();
        foreach (array_chunk($lines, 500) as $chunk) {
            $net = BigDecimal::zero();
            foreach ($chunk as $l) {
                $net = $net->plus($l['debit'] ?? 0)->minus($l['credit'] ?? 0);
            }
            if (! $net->isZero()) {
                $chunk[] = ['account_id' => Account::system('opening_balance')->id, 'debit' => $net->isNegative() ? (string) $net->abs() : null, 'credit' => $net->isPositive() ? (string) $net : null];
            }
            $this->journal->record($user, $branch, ['date' => $date, 'description' => $type === 'customers' ? 'أرصدة العملاء الافتتاحية' : 'أرصدة الموردين الافتتاحية'], $chunk);
        }

        return $count;
    }

    private function plain(string $text): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim(strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه']))));
    }

    private function error(int $index, string $message): void
    {
        $this->errors[] = __('الصف :v1: ', ['v1' => $index + 1]).$message;
    }

    private function stop(): void
    {
        if ($this->errors) {
            $more = count($this->errors) - 20;
            throw ValidationException::withMessages(['file' => [...array_slice($this->errors, 0, 20), ...($more > 0 ? [__('و:v1 خطأ آخر.', ['v1' => $more])] : []), __('لم يُحفظ شيء من الملف. صححه ثم ارفعه مرة أخرى.')]]);
        }
    }
}
