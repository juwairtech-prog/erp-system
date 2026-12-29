<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\CurrentBranch;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Sales\Models\Delivery;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HomeController
{
    public function __invoke(Request $request, CurrentBranch $current)
    {
        $user = $request->user();

        return view('home', [
            'branches' => $current->available()->load('country', 'currency'),
            'usersCount' => $user->can('users.view') ? User::visibleTo($user)->where('is_active', true)->count() : null,
            'logs' => $user->can('audit.view') ? AuditLog::with('user', 'branch')->latest('id')->limit(6)->get() : null,
            'tasks' => $this->tasks($user, $current), 'sales' => $user->can('sales.view') ? $this->sales() : null,
        ]);
    }

    /** ما ينتظر إجراء من هذا المستخدم. @return list<array{string, int, string}> */
    private function tasks(User $user, CurrentBranch $current): array
    {
        $today = now()->format('Y-m-d');
        $uninvoiced = fn ($q) => $q->whereColumn('invoiced_quantity', '<', 'quantity');
        $overdue = fn ($q) => $q->whereRaw('total - returned - paid > 0')->where('due_date', '<', $today);
        $tasks = [];
        $add = function (string $permission, string $label, callable $count, string $url) use ($user, &$tasks) {
            if ($user->can($permission) && ($n = $count()) > 0) {
                $tasks[] = [$label, $n, $url];
            }
        };
        $add('sales.view', __('فواتير بيع متأخرة السداد'), fn () => $overdue(SalesInvoice::query())->count(), route('sales-invoices.index', ['show' => 'overdue']));
        $add('purchases.view', __('فواتير موردين متأخرة السداد'), fn () => $overdue(PurchaseInvoice::query())->count(), route('purchase-invoices.index', ['show' => 'overdue']));
        $add('sales.approve', __('عروض أسعار بانتظار الاعتماد'), fn () => SalesOrder::where('status', 'quote')->count(), route('sales-orders.index', ['status' => 'quote']));
        $add('sales.deliver', __('طلبات بيع بانتظار التسليم'), fn () => SalesOrder::where('status', 'approved')->count(), route('deliveries.index'));
        $add('sales.invoice', __('تسليمات بلا فاتورة'), fn () => Delivery::whereHas('lines', $uninvoiced)->count(), route('deliveries.index', ['pending' => 1]));
        $add('purchases.approve', __('أوامر شراء بانتظار الاعتماد'), fn () => PurchaseOrder::where('status', 'draft')->count(), route('purchase-orders.index', ['status' => 'draft']));
        $add('purchases.receive', __('أوامر شراء بانتظار الاستلام'), fn () => PurchaseOrder::where('status', 'approved')->count(), route('receipts.index'));
        $add('purchases.invoice', __('استلامات بلا فاتورة'), fn () => GoodsReceipt::whereHas('lines', $uninvoiced)->count(), route('receipts.index', ['pending' => 1]));
        $add('stock.transfer', __('تحويلات بانتظار الاستلام'), fn () => DB::table('stock_transfers')->where('status', 'sent')->whereIn('to_branch_id', $current->branch() ? [$current->id()] : $current->available()->modelKeys())->count(), route('transfers.index'));
        $add('inventory.view', __('أصناف وصلت إلى حد الطلب'), fn () => Item::where('is_active', true)->where('reorder_level', '>', 0)
            ->where('reorder_level', '>=', StockBalance::query()->selectRaw('COALESCE(SUM(quantity), 0)')->whereColumn('item_id', 'items.id'))->count(), route('items.index', ['low' => 1]));
        $add('hr.requests', __('طلبات موظفين بانتظار الرد'), fn () => \App\Modules\Office\Models\EmployeeRequest::where('status', 'pending')->count(), route('requests.review', ['status' => 'pending']));
        $add('sales.approve', __('عمليات سُجلت دون اتصال وتحتاج إلى مراجعة'), fn () => \App\Modules\Sales\Models\OfflineEntry::where('status', 'review')->count(), route('offline.index'));
        $last = Setting::get('last_backup_at');
        $add('backup.manage', __('مر أسبوع أو أكثر دون نسخة احتياطية'), fn () => ! $last || $last < now()->subDays(7)->format('Y-m-d H:i') ? 1 : 0, route('backup.show'));

        return $tasks;
    }

    /** مبيعات اليوم والشهر بعد المرتجعات وقبل الضريبة، لكل عملة على حدة. */
    private function sales()
    {
        $month = now()->startOfMonth()->format('Y-m-d');
        $rows = [];
        foreach ([[SalesInvoice::class, 'sales_invoices', '(sales_invoices.total - sales_invoices.tax)', 1], [\App\Modules\Sales\Models\SalesReturn::class, 'sales_returns', 'sales_returns.net', -1]] as [$model, $table, $net, $sign]) {
            $model::query()->join('branches as b', 'b.id', '=', "$table.branch_id")->where("$table.date", '>=', $month)->groupBy('b.currency_code')
                ->selectRaw("b.currency_code, SUM(ROUND($net * $table.exchange_rate, 2)) as month, SUM(CASE WHEN $table.date = ? THEN ROUND($net * $table.exchange_rate, 2) ELSE 0 END) as today", [now()->format('Y-m-d')])
                ->toBase()->get()->each(function ($r) use (&$rows, $sign) {
                    $rows[$r->currency_code]['month'] = ($rows[$r->currency_code]['month'] ?? 0) + $sign * $r->month;
                    $rows[$r->currency_code]['today'] = ($rows[$r->currency_code]['today'] ?? 0) + $sign * $r->today;
                });
        }

        return $rows;
    }
}
