<?php

namespace App\Modules\Sales\Services;

use App\Modules\Accounting\Services\Amounts;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Inventory\Models\Item;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\ItemPrice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/** يفحص سعر البيع الفعلي بعد كل الخصومات: حد الخصم للدور، ثم البيع تحت التكلفة. */
class PriceGuard
{
    /**
     * @param list<array{item_id:int, quantity:string, net:BigDecimal, cost:?BigDecimal, approved:?BigDecimal}> $lines
     *        net بعملة المستند بعد الخصم وقبل الضريبة، cost بعملة الفرع، approved صافي السعر الذي اعتمده المدير في الطلب
     */
    public function check(User $user, Branch $branch, Customer $customer, string $rate, array $lines): void
    {
        $ids = array_column($lines, 'item_id');
        $prices = ItemPrice::query()->where('branch_id', $branch->id)->whereIn('item_id', $ids)->get()->keyBy('item_id');
        $items = Item::whereIn('id', $ids)->get()->keyBy('id');
        $max = $user->role->is_system ? '100' : $user->role->max_discount;
        $errors = [];
        foreach ($lines as $line) {
            $name = $items[$line['item_id']]->code.' - '.$items[$line['item_id']]->name;
            // سعر اعتمده المدير في الطلب، أو أعلى منه
            if ($line['approved'] !== null && $line['net']->isGreaterThanOrEqualTo($line['approved'])) {
                continue;
            }
            $list = $prices->get($line['item_id'])?->for($customer->price_type);
            if ($list === null) {
                if (! $user->can('prices.manage')) {
                    $errors[] = __('لا يوجد سعر بيع مسجل للصنف :v1 في هذا الفرع.', ['v1' => $name]);
                }
            } else {
                $least = BigDecimal::of($list)->multipliedBy($line['quantity'])->multipliedBy(BigDecimal::of(100)->minus($max))->dividedBy(BigDecimal::of($rate)->multipliedBy(100), 2, RoundingMode::Down);
                // سماح هللة واحدة لفروق التقريب
                if ($line['net']->plus('0.01')->isLessThan($least)) {
                    $errors[] = __('خصم الصنف :v1 أعلى من الحد المسموح لك، وهو :v2%. اطلب من المدير اعتماد طلب بيع بهذا السعر.', ['v1' => $name, 'v2' => (string) (float) $max]);

                    continue;
                }
            }
            if ($line['cost'] !== null && Amounts::base($line['net'], $rate)->isLessThan($line['cost']) && ! $user->can('sales.below_cost')) {
                $errors[] = __('سعر الصنف :v1 أقل من تكلفته. البيع تحت التكلفة يحتاج إلى صلاحية.', ['v1' => $name]);
            }
        }
        if ($errors) {
            throw ValidationException::withMessages(['price' => $errors]);
        }
    }
}
