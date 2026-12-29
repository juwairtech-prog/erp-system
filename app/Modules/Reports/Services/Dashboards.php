<?php

namespace App\Modules\Reports\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Core\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * أرقام لوحات المتابعة لفروع عملة واحدة. الصلاحية تُفحص مرتين: للوحة، ثم لكل رقم حساس فيها.
 * كل لوحة: stats بطاقات، وcolumns أعمدة عبر الزمن، وlists قوائم مرتبة.
 */
class Dashboards
{
    /** اللوحة: [الصلاحية، الاسم] */
    public const ALL = ['sales' => ['sales.view', 'المبيعات'], 'purchases' => ['purchases.view', 'المشتريات'], 'inventory' => ['inventory.view', 'المخزون'], 'people' => ['hr.view', 'الموارد البشرية'], 'finance' => ['reports.financial', 'المالية']];

    /** @var list<int> */
    private array $branches;
    private string $from;
    private string $to;
    private string $today;
    private User $user;

    /** @param Collection $branches فروع بعملة واحدة */
    public function build(string $section, User $user, Collection $branches, string $from, string $to): array
    {
        [$this->branches, $this->user, $this->from, $this->to, $this->today] = [$branches->modelKeys(), $user, $from, $to, now()->format('Y-m-d')];

        return $this->$section() + ['stats' => [], 'columns' => [], 'lists' => []];
    }

    private function sales(): array
    {
        $profit = $this->user->can('sales.profit');
        [$pf, $pt] = $this->before();
        $now = $this->soldLines($this->from, $this->to)->selectRaw('SUM(x.net) as net, SUM(x.cost) as cost')->first();
        $old = $this->soldLines($pf, $pt)->selectRaw('SUM(x.net) as net, SUM(x.cost) as cost')->first();
        $count = $this->docs('sales_invoices')->count();
        $due = $this->open('sales_invoices');
        $rank = fn (string $key, string $label, string $table) => $this->soldLines($this->from, $this->to)->join("$table as t", 't.id', '=', "x.$key")->groupBy("x.$key")->selectRaw("MAX($label) as label, SUM(x.net) as value")->orderByDesc('value')->limit(8)->get();

        return [
            'stats' => array_filter([
                $this->stat('صافي المبيعات', $now->net, 'money', $old->net),
                $profit ? $this->stat('ربح المبيعات', $now->net - $now->cost, 'money', $old->net - $old->cost) : null,
                $profit && $now->net > 0 ? $this->stat('نسبة الربح من البيع', ($now->net - $now->cost) / $now->net * 100, 'percent') : null,
                $this->stat('عدد الفواتير', $count, 'count'),
                $count ? $this->stat('متوسط الفاتورة', $this->docs('sales_invoices')->selectRaw('AVG((total - tax) * exchange_rate) as v')->value('v'), 'money') : null,
                $this->stat('المقبوض من العملاء', $this->docs('customer_receipts')->where('status', 'posted')->selectRaw('SUM(ROUND(amount * exchange_rate, 2)) as v')->value('v'), 'money'),
                $this->stat('على العملاء اليوم', $due->total, 'money'),
                $this->stat('منها متأخر السداد', $due->late, 'money', url: route('sales-invoices.index', ['show' => 'overdue']), bad: $due->late > 0),
            ]),
            'columns' => [$this->columns('المبيعات', [['صافي المبيعات', $this->soldLines($this->from, $this->to)->groupByRaw($this->bucket('x.date'))->selectRaw($this->bucket('x.date').' as k, SUM(x.net) as v')->pluck('v', 'k')]])],
            'lists' => array_filter([
                $this->list('أكثر الأصناف مبيعًا', $rank('item_id', 't.name', 'items')), $this->list('أكبر العملاء', $rank('customer_id', 't.name', 'customers')), $this->list('مبيعات كل بائع', $rank('user_id', 't.name', 'users')),
                count($this->branches) > 1 ? $this->list('مبيعات كل فرع', $rank('branch_id', 't.name', 'branches')) : null,
            ]),
        ];
    }

    private function purchases(): array
    {
        [$pf, $pt] = $this->before();
        $net = fn ($f, $t) => (float) $this->docs('purchase_invoices', $f, $t)->selectRaw('SUM(ROUND((total - tax) * exchange_rate, 2)) as v')->value('v') - (float) $this->docs('purchase_returns', $f, $t)->selectRaw('SUM(ROUND(net * exchange_rate, 2)) as v')->value('v');
        $due = $this->open('purchase_invoices');
        $late = DB::table('purchase_orders')->whereIn('branch_id', $this->branches)->where('status', 'approved')->where('expected_date', '<', $this->today)->count();
        $k = $this->bucket('date');

        return [
            'stats' => [
                $this->stat('صافي المشتريات', $net($this->from, $this->to), 'money', $net($pf, $pt)),
                $this->stat('المدفوع للموردين', $this->docs('supplier_payments')->where('status', 'posted')->selectRaw('SUM(ROUND(amount * exchange_rate, 2)) as v')->value('v'), 'money'),
                $this->stat('للموردين علينا اليوم', $due->total, 'money'),
                $this->stat('منها متأخر السداد', $due->late, 'money', url: route('purchase-invoices.index', ['show' => 'overdue']), bad: $due->late > 0),
                $this->stat('أوامر شراء تأخر وصولها', $late, 'count', url: route('purchase-orders.index', ['status' => 'approved']), bad: $late > 0),
            ],
            'columns' => [$this->columns('المشتريات قبل المرتجعات', [['المشتريات', $this->docs('purchase_invoices')->groupByRaw($k)->selectRaw("$k as k, SUM(ROUND((total - tax) * exchange_rate, 2)) as v")->pluck('v', 'k')]])],
            'lists' => [
                $this->list('أكبر الموردين', $this->docs('purchase_invoices', table: 'h')->join('suppliers as s', 's.id', '=', 'h.supplier_id')->groupBy('h.supplier_id')->selectRaw('MAX(s.name) as label, SUM(ROUND((h.total - h.tax) * h.exchange_rate, 2)) as value')->orderByDesc('value')->limit(8)->get()),
                $this->list('أكثر الأصناف شراءً', $this->docs('purchase_invoices', table: 'h')->join('purchase_invoice_lines as l', 'l.purchase_invoice_id', '=', 'h.id')->join('items as i', 'i.id', '=', 'l.item_id')->groupBy('l.item_id')->selectRaw('MAX(i.name) as label, SUM(ROUND(l.net * h.exchange_rate, 2)) as value')->orderByDesc('value')->limit(8)->get()),
            ],
        ];
    }

    private function inventory(): array
    {
        $cost = $this->user->can('inventory.cost');
        $stock = fn () => DB::table('stock_balances as s')->whereIn('s.branch_id', $this->branches)->where('s.quantity', '>', 0);
        // موجود اليوم ولم يخرج منه شيء ببيع منذ 90 يومًا، وقد مضى على دخوله أكثر من ذلك
        $since = now()->subDays(90)->format('Y-m-d');
        $moved = fn ($q, $op, $sign) => $q->select(DB::raw(1))->from('stock_movements as m')->whereColumn('m.item_id', 's.item_id')->whereColumn('m.branch_id', 's.branch_id')->where('m.date', $op, $since)->where('m.quantity', $sign, 0);
        $still = fn () => $stock()->whereNotExists(fn ($q) => $moved($q, '>=', '<'))->whereExists(fn ($q) => $moved($q, '<', '>'));
        $low = DB::table('items as i')->where('i.is_active', true)->where('i.reorder_level', '>', 0)->whereRaw('i.reorder_level >= (SELECT COALESCE(SUM(b.quantity), 0) FROM stock_balances b WHERE b.item_id = i.id AND b.branch_id IN ('.implode(',', $this->branches ?: [0]).'))');
        $value = $cost ? 's.value' : 's.quantity';
        $format = $cost ? 'money' : 'quantity';

        return [
            'stats' => array_filter([
                $cost ? $this->stat('قيمة المخزون بالتكلفة', $stock()->sum('s.value'), 'money') : null,
                $this->stat('أصناف موجودة', $stock()->distinct()->count('s.item_id'), 'count'),
                $this->stat('وصلت إلى حد الطلب', $n = (clone $low)->count(), 'count', url: route('items.index', ['low' => 1]), bad: $n > 0),
                $this->stat('أصناف راكدة أكثر من 90 يومًا', $still()->distinct()->count('s.item_id'), 'count'),
                $cost ? $this->stat('قيمة الراكد', $still()->sum('s.value'), 'money') : null,
            ]),
            'lists' => [
                $this->list($cost ? 'أعلى الأصناف قيمة' : 'أكثر الأصناف كمية', $stock()->join('items as i', 'i.id', '=', 's.item_id')->groupBy('s.item_id')->selectRaw("MAX(i.name) as label, SUM($value) as value")->orderByDesc('value')->limit(8)->get(), $format),
                $this->list('المخزون في كل مستودع', $stock()->join('warehouses as w', 'w.id', '=', 's.warehouse_id')->join('branches as b', 'b.id', '=', 's.branch_id')->groupBy('s.warehouse_id')->selectRaw("CONCAT(MAX(b.name), '، ', MAX(w.name)) as label, SUM($value) as value")->orderByDesc('value')->limit(12)->get(), $format),
                $this->list('أصناف راكدة', $still()->join('items as i', 'i.id', '=', 's.item_id')->groupBy('s.item_id')->selectRaw("MAX(i.name) as label, SUM($value) as value")->orderByDesc('value')->limit(8)->get(), $format),
                $this->list('الأقرب إلى النفاد', $low->selectRaw('i.name as label, (SELECT COALESCE(SUM(b.quantity), 0) FROM stock_balances b WHERE b.item_id = i.id AND b.branch_id IN ('.implode(',', $this->branches ?: [0]).')) as value')->orderBy('value')->limit(8)->get(), 'quantity'),
            ],
        ];
    }

    private function people(): array
    {
        $working = fn () => DB::table('employees as e')->whereIn('e.branch_id', $this->branches)->where('e.hired_on', '<=', $this->today)->where(fn ($q) => $q->whereNull('e.left_on')->orWhere('e.left_on', '>=', $this->today));
        $days = DB::table('attendance_records')->whereIn('branch_id', $this->branches)->whereBetween('date', [$this->from, $this->to])->selectRaw('SUM(absent) as absent, SUM(CASE WHEN absent = 1 AND excused = 0 THEN 1 ELSE 0 END) as unexcused, SUM(late_minutes) as late, SUM(overtime_hours) as overtime')->first();
        $away = DB::table('leaves')->whereIn('branch_id', $this->branches)->where('status', 'approved')->where('from_date', '<=', $this->today)->where('to_date', '>=', $this->today)->count();
        $pending = $this->user->can('hr.requests') ? DB::table('employee_requests')->whereIn('branch_id', $this->branches)->where('status', 'pending')->count() : null;
        $pay = $this->user->can('hr.payroll');
        $month = "DATE_FORMAT(month, '%Y-%m')";
        $year = CarbonImmutable::parse($this->to)->startOfMonth()->subMonths(11);

        return [
            'stats' => array_filter([
                $this->stat('الموظفون اليوم', $working()->count(), 'count', url: route('employees.index')),
                $this->stat('في إجازة اليوم', $away, 'count'),
                $this->stat('انضموا خلال المدة', DB::table('employees')->whereIn('branch_id', $this->branches)->whereBetween('hired_on', [$this->from, $this->to])->count(), 'count'),
                $this->stat('انتهت خدمتهم خلال المدة', DB::table('employees')->whereIn('branch_id', $this->branches)->whereBetween('left_on', [$this->from, $this->to])->count(), 'count'),
                $this->stat('أيام الغياب بلا عذر', $days->unexcused, 'count', bad: $days->unexcused > 0), $this->stat('كل أيام الغياب', $days->absent, 'count'),
                $this->stat('ساعات التأخير', $days->late / 60, 'quantity'), $this->stat('ساعات العمل الإضافي', $days->overtime, 'quantity'),
                $pending !== null ? $this->stat('طلبات تنتظر الرد', $pending, 'count', url: route('requests.review', ['status' => 'pending']), bad: $pending > 0) : null,
            ]),
            'columns' => $pay ? [$this->columns('صافي الرواتب المرحّلة في آخر 12 شهرًا', [['صافي الرواتب', DB::table('payrolls')->whereIn('branch_id', $this->branches)->where('status', '!=', 'draft')->where('month', '>=', $year->format('Y-m-d'))->groupByRaw($month)->selectRaw("$month as k, SUM(net) as v")->pluck('v', 'k')]], $year->format('Y-m-d'), true)] : [],
            'lists' => array_filter([
                $this->list('الموظفون حسب القسم', $working()->groupBy('e.department')->selectRaw('e.department as label, COUNT(*) as value')->orderByDesc('value')->limit(10)->get()->each(fn ($r) => $r->label ??= __('بلا قسم')), 'count'),
                $this->list('أكثر الموظفين غيابًا', DB::table('attendance_records as a')->join('employees as e', 'e.id', '=', 'a.employee_id')->whereIn('a.branch_id', $this->branches)->whereBetween('a.date', [$this->from, $this->to])->where('a.absent', true)->groupBy('a.employee_id')->selectRaw('MAX(e.name) as label, COUNT(*) as value')->orderByDesc('value')->limit(8)->get(), 'count'),
            ]),
        ];
    }

    private function finance(): array
    {
        [$pf, $pt] = $this->before();
        $ledger = fn () => DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('e.status', 'posted')->whereIn('l.branch_id', $this->branches);
        $balance = fn (array $ids) => (float) $ledger()->whereIn('l.account_id', $ids)->where('e.date', '<=', $this->today)->sum(DB::raw('l.debit - l.credit'));
        $sum = fn ($type, $f, $t) => (float) $ledger()->where('a.type', $type)->whereBetween('e.date', [$f, $t])->sum(DB::raw($type === 'revenue' ? 'l.credit - l.debit' : 'l.debit - l.credit'));
        [$in, $out] = [$sum('revenue', $this->from, $this->to), $sum('expense', $this->from, $this->to)];
        $cash = Account::whereIn('id', $this->cashAccounts())->pluck('id')->all();
        $k = $this->bucket('e.date');
        $series = fn ($type, $expr) => $ledger()->where('a.type', $type)->whereBetween('e.date', [$this->from, $this->to])->groupByRaw($k)->selectRaw("$k as k, SUM($expr) as v")->pluck('v', 'k');

        return [
            'stats' => [
                $this->stat('النقد والبنوك اليوم', $c = $balance($cash), 'money', bad: $c < 0),
                $this->stat('لنا عند العملاء', $balance([Account::system('receivable')->id]), 'money', url: route('reports.aging', 'customers')),
                $this->stat('علينا للموردين', -$balance([Account::system('payable')->id]), 'money', url: route('reports.aging', 'suppliers')),
                $this->stat('إيرادات المدة', $in, 'money', $sum('revenue', $pf, $pt)),
                $this->stat('تكاليف ومصروفات المدة', $out, 'money'),
                $this->stat('صافي ربح المدة', $in - $out, 'money', $sum('revenue', $pf, $pt) - $sum('expense', $pf, $pt), bad: $in < $out),
            ],
            'columns' => [$this->columns('الإيرادات مقابل التكاليف والمصروفات', [['الإيرادات', $series('revenue', 'l.credit - l.debit')], ['التكاليف والمصروفات', $series('expense', 'l.debit - l.credit')]])],
            'lists' => [
                $this->list('رصيد كل صندوق وبنك', $ledger()->whereIn('l.account_id', $cash)->where('e.date', '<=', $this->today)->groupBy('l.account_id')->selectRaw('MAX(a.name) as label, SUM(l.debit - l.credit) as value')->havingRaw('ABS(SUM(l.debit - l.credit)) >= 0.005')->orderByDesc('value')->get()->each(fn ($r) => $r->label = __($r->label))),
                $this->list('أكبر المصروفات', $ledger()->where('a.type', 'expense')->where('a.code', 'not like', '51%')->whereBetween('e.date', [$this->from, $this->to])->groupBy('l.account_id')->selectRaw('MAX(a.name) as label, SUM(l.debit - l.credit) as value')->having('value', '>', 0)->orderByDesc('value')->limit(8)->get()->each(fn ($r) => $r->label = __($r->label))),
            ],
        ];
    }

    /** الصندوق والبنك وما أضافته الشركة تحت «الأصول المتداولة» بجانبهما من صناديق وبنوك. @return list<int> */
    private function cashAccounts(): array
    {
        return DB::table('accounts')->whereIn('system_key', ['cash', 'bank'])->orWhere(fn ($q) => $q->whereNull('system_key')->where('type', 'asset')->where('is_group', false)
            ->where(fn ($w) => $w->where('name', 'like', '%صندوق%')->orWhere('name', 'like', '%بنك%')->orWhere('name', 'like', '%مصرف%')->orWhere('name', 'like', '%cash%')->orWhere('name', 'like', '%bank%')))->pluck('id')->all();
    }

    /** سطور البيع ناقصًا المرتجعات، بعملة الفرع. البائع هو صاحب الفاتورة الأصلية. */
    private function soldLines(string $from, string $to): Builder
    {
        $lines = DB::table('sales_invoice_lines as l')->join('sales_invoices as h', 'h.id', '=', 'l.sales_invoice_id')->selectRaw('h.branch_id, h.customer_id, h.user_id, h.date, l.item_id, l.base_net as net, l.cost')
            ->unionAll(DB::table('sales_return_lines as l')->join('sales_returns as h', 'h.id', '=', 'l.sales_return_id')->join('sales_invoices as i', 'i.id', '=', 'h.sales_invoice_id')->selectRaw('h.branch_id, h.customer_id, i.user_id, h.date, l.item_id, -l.base_net, -l.cost'));

        return DB::query()->fromSub($lines, 'x')->whereIn('x.branch_id', $this->branches)->whereBetween('x.date', [$from, $to]);
    }

    private function docs(string $name, ?string $from = null, ?string $to = null, ?string $table = null): Builder
    {
        $t = $table ?? $name;

        return DB::table($table ? "$name as $table" : $name)->whereIn("$t.branch_id", $this->branches)->whereBetween("$t.date", [$from ?? $this->from, $to ?? $this->to]);
    }

    private function open(string $table): object
    {
        $due = 'ROUND((total - returned - paid) * exchange_rate, 2)';

        return DB::table($table)->whereIn('branch_id', $this->branches)->whereRaw('total - returned - paid > 0')->selectRaw("SUM($due) as total, SUM(CASE WHEN due_date < ? THEN $due ELSE 0 END) as late", [$this->today])->first();
    }

    /** المدة السابقة بالطول نفسه، للمقارنة. */
    private function before(): array
    {
        [$f, $t] = [CarbonImmutable::parse($this->from), CarbonImmutable::parse($this->to)];
        $days = (int) $f->diffInDays($t) + 1;

        return [$f->subDays($days)->format('Y-m-d'), $f->subDay()->format('Y-m-d')];
    }

    private function daily(): bool
    {
        return CarbonImmutable::parse($this->from)->diffInDays($this->to) <= 31;
    }

    private function bucket(string $column): string
    {
        return $this->daily() ? "DATE_FORMAT($column, '%Y-%m-%d')" : "DATE_FORMAT($column, '%Y-%m')";
    }

    private function stat(string $label, $value, string $format, $old = null, ?string $url = null, bool $bad = false): array
    {
        $value = round((float) $value, 2);
        // نسبة التغير بلا معنى إن كانت المدة السابقة صفرًا أو خسارة
        $change = $old !== null && (float) $old > 0 ? ($value - $old) / $old * 100 : null;

        return compact('label', 'value', 'format', 'change', 'url', 'bad');
    }

    /** @param list<array{string, Collection}> $series */
    private function columns(string $title, array $series, ?string $from = null, bool $monthly = false): array
    {
        $daily = ! $monthly && $this->daily();
        $keys = [];
        for ($d = CarbonImmutable::parse($from ?? $this->from), $end = CarbonImmutable::parse($this->to); $d <= $end; $d = $daily ? $d->addDay() : $d->startOfMonth()->addMonth()) {
            $keys[] = $d->format($daily ? 'Y-m-d' : 'Y-m');
        }

        return ['title' => $title, 'keys' => $keys, 'series' => array_map(fn ($s) => ['name' => $s[0], 'values' => array_map(fn ($k) => round((float) ($s[1][$k] ?? 0), 2), $keys)], $series)];
    }

    private function list(string $title, Collection $rows, string $format = 'money'): array
    {
        return ['title' => $title, 'format' => $format, 'rows' => $rows->map(fn ($r) => ['label' => (string) $r->label, 'value' => (float) $r->value])->all()];
    }
}
