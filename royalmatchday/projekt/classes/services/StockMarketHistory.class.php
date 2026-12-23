<?php

final class StockMarketHistory {
    public static function change(?int $current, ?int $base): ?float {
        return $current > 0 && $base > 0 ? ($current - $base) * 100.0 / $base : null;
    }

    /** Input is ordered oldest first. IPO records have no pre-listing quote. */
    public static function baseline(array $history, int $cutoff): ?int {
        if ($cutoff <= 0) return null;
        $reference = null;
        foreach ($history as $row) {
            if ((int) $row['created_ts'] > $cutoff) break;
            if ((int) $row['price_new'] > 0) $reference = (int) $row['price_new'];
        }
        return $reference;
    }

    public static function statistics(array $history, int $from = 0, int $until = PHP_INT_MAX): array {
        $prices = [];
        $returns = [];
        $previous = self::baseline($history, $from - 1);
        $start = $previous;
        $daily = [];
        foreach ($history as $row) {
            $ts = (int) $row['created_ts'];
            $price = (int) $row['price_new'];
            if ($ts < $from || $ts >= $until || $price <= 0) continue;
            $prices[] = $price;
            $daily[date('Y-m-d', $ts)] = $price;
        }
        foreach ($daily as $close) {
            if ($previous > 0) $returns[] = self::change($close, $previous);
            $previous = $close;
        }
        $average = $returns ? array_sum($returns) / count($returns) : null;
        $variance = count($returns) > 1
            ? array_sum(array_map(static fn($change) => ($change - $average) ** 2, $returns)) / count($returns) : null;
        return [
            'start' => $start, 'last' => $prices ? $previous : null,
            'high' => $prices ? max($prices) : null, 'low' => $prices ? min($prices) : null,
            'average' => $prices ? array_sum($prices) / count($prices) : null,
            'volatility' => $variance === null ? null : sqrt($variance),
            'change' => self::change($prices ? $previous : null, $start),
        ];
    }

    public static function sparkline(array $history, int $start): array {
        $daily = [];
        foreach ($history as $row) {
            $ts = (int) $row['created_ts'];
            if ($ts >= $start && (int) $row['price_new'] > 0) $daily[date('Y-m-d', $ts)] = (int) $row['price_new'];
        }
        if (count($daily) < 2) return [];
        $min = min($daily);
        $max = max($daily);
        $points = [];
        foreach (array_values($daily) as $i => $price) {
            $points[] = round($i * 96 / (count($daily) - 1), 2) . ',' . ($max === $min ? 12 : round(22 - 20 * ($price - $min) / ($max - $min), 2));
        }
        return ['points'=>implode(' ', $points), 'change'=>end($daily) <=> reset($daily)];
    }
}
