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
        $result = [];
        $tax = $total = BigDecimal::zero();
        foreach ($nets as $i => $net) {
            $net = $net->minus($shares[$i]);
            $lineTax = $net->multipliedBy(($lines[$i]['tax_rate'] ?? null) ?: 0)->dividedBy(100, 2, RoundingMode::HalfUp);
            $result[] = ['net' => $net, 'tax' => $lineTax];
            $tax = $tax->plus($lineTax);
            $total = $total->plus($net)->plus($lineTax);
        }

        return ['lines' => $result, 'subtotal' => $subtotal, 'tax' => $tax, 'total' => $total];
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
