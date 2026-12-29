<?php

namespace App\Modules\Accounting\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** حسابات الفاتورة المشتركة: الخصم والضريبة والتوزيع، بلا ضياع هللة. */
class Amounts
{
    /**
     * @param list<array{quantity:string, unit_price:string, discount_percent?:?string, tax_rate?:?string}> $lines
     * @return array{lines: list<array{net: BigDecimal, tax: BigDecimal}>, subtotal: BigDecimal, tax: BigDecimal, total: BigDecimal}
     */
    public static function invoice(array $lines, BigDecimal $discount): array
    {
        $nets = array_map(fn ($l) => self::net($l), $lines);
        $subtotal = self::sum($nets);
        $shares = self::allocate($discount, $nets);
        $nets = array_map(fn ($net, $share) => $net->minus($share), $nets, $shares);
        // الضريبة على مجموع كل نسبة ثم توزع على سطورها، فيطابق الإجمالي ما تشترطه الفاتورة الضريبية
        $groups = $taxes = [];
        foreach ($lines as $i => $line) {
            $groups[(string) BigDecimal::of(($line['tax_rate'] ?? null) ?: 0)->toScale(2)][] = $i;
        }
        $tax = BigDecimal::zero();
        foreach ($groups as $rate => $members) {
            $groupNets = array_map(fn ($i) => $nets[$i], $members);
            $groupTax = self::sum($groupNets)->multipliedBy($rate)->dividedBy(100, 2, RoundingMode::HalfUp);
            foreach (self::allocate($groupTax, $groupNets) as $k => $part) {
                $taxes[$members[$k]] = $part;
            }
            $tax = $tax->plus($groupTax);
        }
        $result = array_map(fn ($i) => ['net' => $nets[$i], 'tax' => $taxes[$i]], array_keys($lines));

        return ['lines' => $result, 'subtotal' => $subtotal, 'tax' => $tax, 'total' => self::sum($nets)->plus($tax)];
    }

    /** الكمية × السعر بعد خصم السطر. */
    public static function net(array $line): BigDecimal
    {
        return BigDecimal::of($line['quantity'])->multipliedBy($line['unit_price'])
            ->multipliedBy(BigDecimal::of(100)->minus(($line['discount_percent'] ?? null) ?: 0))->dividedBy(100, 2, RoundingMode::HalfUp);
    }

    /** يوزع مبلغًا حسب الأوزان، ومجموع الأجزاء يساوي المبلغ تمامًا. @param list<BigDecimal> $weights @return list<BigDecimal> */
    public static function allocate(BigDecimal $amount, array $weights): array
    {
        $sum = self::sum($weights);
        if ($sum->isZero()) {
            $weights = array_fill(0, count($weights), BigDecimal::one());
            $sum = self::sum($weights);
        }
        $parts = [];
        $given = $running = BigDecimal::zero();
        foreach ($weights as $weight) {
            $running = $running->plus($weight);
            $upTo = $amount->multipliedBy($running)->dividedBy($sum, 2, RoundingMode::HalfUp);
            $parts[] = $upTo->minus($given);
            $given = $upTo;
        }

        return $parts;
    }

    public static function base(BigDecimal|string $amount, string $rate): BigDecimal
    {
        return BigDecimal::of($amount)->multipliedBy($rate)->toScale(2, RoundingMode::HalfUp);
    }

    /** @param iterable<BigDecimal> $values */
    public static function sum(iterable $values): BigDecimal
    {
        $sum = BigDecimal::zero();
        foreach ($values as $v) {
            $sum = $sum->plus($v);
        }

        return $sum;
    }
}
