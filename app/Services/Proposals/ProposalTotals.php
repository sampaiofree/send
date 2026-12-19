<?php

namespace App\Services\Proposals;

final class ProposalTotals
{
    public const MAX_MONEY = '999999999999.99';

    public const QUANTITY_PATTERN = '/^[0-9]{1,9}(\.[0-9]{1,3})?$/D';

    public const MONEY_PATTERN = '/^[0-9]{1,12}(\.[0-9]{1,2})?$/D';

    public static function line(string $quantity, string $unitPrice, string $discount): array
    {
        $gross = bcround(bcmul($quantity, $unitPrice, 5), 2, \RoundingMode::HalfAwayFromZero);

        return ['gross' => $gross, 'discount' => bcadd($discount, '0', 2), 'line_total' => bcsub($gross, $discount, 2)];
    }

    public static function sum(array $lines): array
    {
        $subtotal = '0.00';
        $discount = '0.00';
        foreach ($lines as $line) {
            $subtotal = bcadd($subtotal, $line['gross'], 2);
            $discount = bcadd($discount, $line['discount'], 2);
        }

        return ['subtotal' => $subtotal, 'discount_total' => $discount, 'grand_total' => bcsub($subtotal, $discount, 2)];
    }

    /** A preview is available only for complete and valid quantities and prices. */
    public static function previewLine(array $item): ?array
    {
        $quantity = str_replace(',', '.', (string) ($item['quantity'] ?? ''));
        $price = str_replace(',', '.', (string) ($item['unit_price'] ?? ''));
        $discount = str_replace(',', '.', (filled($item['discount'] ?? null) ? (string) $item['discount'] : '0'));
        if (! preg_match(self::QUANTITY_PATTERN, $quantity) || ! preg_match(self::MONEY_PATTERN, $price) || ! preg_match(self::MONEY_PATTERN, $discount)
            || bccomp($quantity, '0', 3) <= 0) {
            return null;
        }
        $line = self::line($quantity, $price, $discount);

        return bccomp($line['line_total'], '0', 2) >= 0 && bccomp($line['gross'], self::MAX_MONEY, 2) <= 0 ? $line : null;
    }

    public static function preview(array $items): ?array
    {
        $lines = [];
        foreach ($items as $item) {
            $line = self::previewLine($item);
            if (! $line) {
                return null;
            }
            $lines[] = $line;
        }
        $totals = self::sum($lines);

        return bccomp($totals['subtotal'], self::MAX_MONEY, 2) <= 0 ? $totals : null;
    }

    public static function format(string $amount): string
    {
        [$whole, $cents] = explode('.', bcadd($amount, '0', 2));

        return 'R$ '.number_format((int) $whole, 0, ',', '.').','.$cents;
    }
}
