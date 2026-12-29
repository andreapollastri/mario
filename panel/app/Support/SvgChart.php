<?php

namespace App\Support;

/**
 * Small charts drawn on the server as SVG: no script, no library, and the colours of the theme
 * through CSS classes. Each moment is a column as tall as the chart: under the pointer it shows where it
 * is, and carries a <title>, the browser's own tooltip, with the values of every series.
 */
class SvgChart
{
    private const W = 720;

    private const H = 180;

    private const PAD_LEFT = 56;

    private const PAD_BOTTOM = 22;

    private const PAD_TOP = 8;

    /**
     * A line with its area: one thing over time.
     *
     * @param  list<array<string, mixed>>  $points  each with 't' and the key
     * @param  callable(int|float): string  $format
     * @param  callable(int): string  $time
     * @param  float|null  $most  the top of the chart; null: a little over the largest value
     */
    public static function area(array $points, string $key, callable $format, callable $time, string $label, ?float $most = null): string
    {
        return self::plot($points, [$key => null], $format, $time, $label, $most);
    }

    /**
     * A size over time, with round numbers of KB, MB or GB beside it.
     *
     * @param  list<array<string, mixed>>  $points
     * @param  callable(int): string  $time
     */
    public static function size(array $points, string $key, callable $time, string $label): string
    {
        $largest = max([0, ...array_filter(array_column($points, $key))]);
        $unit = $largest > 0 ? 1024 ** (int) floor(log($largest, 1024)) : 1;

        return self::area($points, $key, fn ($value) => Format::bytes((int) $value), $time, $label, self::niceMax($largest / $unit) * $unit);
    }

    /**
     * Lines on the same scale: they need a legend beside them.
     *
     * @param  list<array<string, mixed>>  $points
     * @param  array<string, string>  $series  key => label
     * @param  callable(int|float): string  $format
     * @param  callable(int): string  $time
     */
    public static function lines(array $points, array $series, callable $format, callable $time, string $label, ?float $most = null): string
    {
        return self::plot($points, $series, $format, $time, $label, $most);
    }

    /** @param  array<string, ?string>  $series  one without a name is drawn in ink, with its area */
    private static function plot(array $points, array $series, callable $format, callable $time, string $label, ?float $most): string
    {
        $known = array_filter(array_merge(...array_map(fn (string $key): array => array_column($points, $key), array_keys($series))), fn ($v) => $v !== null);
        if ($known === []) {
            return self::empty('Nothing measured yet: it is done every five minutes.');
        }

        $max = $most ?? self::niceMax(max($known));
        $n = count($points);
        $slot = (self::W - self::PAD_LEFT) / max(1, $n - 1);
        $x = fn (int $i) => self::PAD_LEFT + ($n <= 1 ? 0 : $i * $slot);
        $plot = self::H - self::PAD_TOP - self::PAD_BOTTOM;
        $y = fn ($v) => self::PAD_TOP + $plot * (1 - ($max > 0 ? min($v, $max) / $max : 0));
        $base = self::PAD_TOP + $plot;

        $lines = $areas = '';
        foreach ($series as $key => $name) {
            foreach (self::segments($points, $key) as $segment) {
                // A moment on its own is a dot: a line that goes nowhere, with round ends.
                $path = 'M'.implode(' L', array_map(fn (int $i): string => round($x($i), 1).' '.round($y($points[$i][$key]), 1), $segment)).(count($segment) === 1 ? ' h0' : '');
                $lines .= '<path class="chart-line'.($name === null ? '' : ' chart-line-'.$key).'" d="'.$path.'"/>';
                if ($name === null && count($segment) > 1) {
                    $areas .= '<path class="chart-area" d="'.$path.' L'.round($x(end($segment)), 1).' '.$base.' L'.round($x($segment[0]), 1).' '.$base.' Z"/>';
                }
            }
        }

        $columns = '';
        foreach ($points as $i => $point) {
            $tip = $dots = [];
            foreach ($series as $key => $name) {
                if ($point[$key] !== null) {
                    $tip[] = $format($point[$key]).($name === null ? '' : ' '.$name);
                    $dots[] = '<circle class="chart-dot'.($name === null ? '' : ' chart-'.$key).'" cx="'.round($x($i), 1).'" cy="'.round($y($point[$key]), 1).'" r="4"/>';
                }
            }
            if ($tip === []) {
                continue;
            }
            $left = max(self::PAD_LEFT, $x($i) - $slot / 2);
            $columns .= '<g class="chart-moment"><rect class="chart-column" x="'.round($left, 1).'" y="'.self::PAD_TOP.'" width="'.round(min(self::W, $x($i) + $slot / 2) - $left, 1).'" height="'.$plot.'"/>'
                .'<line class="chart-cross" x1="'.round($x($i), 1).'" x2="'.round($x($i), 1).'" y1="'.self::PAD_TOP.'" y2="'.$base.'"/>'.implode('', $dots)
                .'<title>'.e($time($point['t']).($series === [array_key_first($series) => null] ? ' — ' : "\n").implode("\n", $tip)).'</title></g>';
        }

        return self::frame($label, self::grid($max, $format).$areas.$lines.$columns.self::xLabels($points, $time, $x));
    }

    /**
     * The runs of moments with a value: where there is none, the line stops.
     *
     * @return list<non-empty-list<int>> places in $points
     */
    private static function segments(array $points, string $key): array
    {
        $segments = [];
        $open = false;
        foreach ($points as $i => $point) {
            if ($point[$key] === null) {
                $open = false;

                continue;
            }
            if (! $open) {
                $segments[] = [];
                $open = true;
            }
            $segments[array_key_last($segments)][] = $i;
        }

        return $segments;
    }

    /**
     * Stacked bars: the calls of each step, by kind.
     *
     * @param  list<array<string, mixed>>  $points
     * @param  array<string, string>  $series  key => label, bottom first
     * @param  callable(int): string  $time
     */
    public static function bars(array $points, array $series, callable $time, string $label): string
    {
        $totals = array_map(fn ($p) => array_sum(array_map(fn ($k) => (int) $p[$k], array_keys($series))), $points);
        if (array_sum($totals) === 0) {
            return self::empty('Nothing in this period.');
        }

        $max = self::niceMax(max($totals));
        $n = count($points);
        $slot = (self::W - self::PAD_LEFT) / max(1, $n);
        $width = max(1.0, $slot * 0.72);
        $plot = self::H - self::PAD_TOP - self::PAD_BOTTOM;
        $bars = '';

        foreach ($points as $i => $p) {
            $x = self::PAD_LEFT + $i * $slot + ($slot - $width) / 2;
            $bottom = self::PAD_TOP + $plot;
            $tip = [$time($p['t'])];
            $gap = 0;
            foreach ($series as $key => $name) {
                $value = (int) $p[$key];
                if ($value === 0) {
                    continue;
                }
                $h = $plot * $value / $max;
                $bottom -= $h;
                // A little air tells one part from the one it stands on.
                $bars .= '<rect class="chart-bar chart-'.$key.'" x="'.round($x, 1).'" y="'.round($bottom, 1).'" width="'.round($width, 1).'" height="'.round($h - min($gap, $h / 2), 1).'"/>';
                $gap = 2;
                $tip[] = number_format($value).' '.$name;
            }
            if ($totals[$i] > 0) {
                $bars .= '<rect class="chart-hit" x="'.round(self::PAD_LEFT + $i * $slot, 1).'" y="'.self::PAD_TOP.'" width="'.round($slot, 1).'" height="'.$plot.'"><title>'.e(implode("\n", $tip)).'</title></rect>';
            }
        }

        $x = fn (int $i) => self::PAD_LEFT + $i * $slot + $slot / 2;

        return self::frame($label, self::grid($max, fn ($v) => Format::count((int) round($v))).$bars.self::xLabels($points, $time, $x));
    }

    private static function frame(string $label, string $body): string
    {
        return '<svg class="chart" viewBox="0 0 '.self::W.' '.self::H.'" role="img" aria-label="'.e($label).'">'.$body.'</svg>';
    }

    private static function grid(float $max, callable $format): string
    {
        $out = '';
        foreach ([0, 0.5, 1] as $f) {
            $y = round(self::PAD_TOP + (self::H - self::PAD_TOP - self::PAD_BOTTOM) * (1 - $f), 1);
            $out .= '<line class="chart-grid" x1="'.self::PAD_LEFT.'" x2="'.self::W.'" y1="'.$y.'" y2="'.$y.'"/>';
            $out .= '<text class="chart-axis" x="'.(self::PAD_LEFT - 6).'" y="'.($y + 4).'" text-anchor="end">'.e(str_replace('.00 ', ' ', $format($max * $f))).'</text>';
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $points
     */
    private static function xLabels(array $points, callable $time, callable $x): string
    {
        $n = count($points);
        $out = '';
        foreach (array_unique([0, intdiv($n - 1, 2), $n - 1]) as $i) {
            $anchor = $i === 0 ? 'start' : ($i === $n - 1 ? 'end' : 'middle');
            $out .= '<text class="chart-axis" x="'.round($x($i), 1).'" y="'.(self::H - 4).'" text-anchor="'.$anchor.'">'.e($time($points[$i]['t'])).'</text>';
        }

        return $out;
    }

    private static function empty(string $message): string
    {
        return '<div class="chart-empty">'.e($message).'</div>';
    }

    /** 1, 2, 2.5 or 5 times a power of ten, at or above the value. */
    public static function niceMax(float $value): float
    {
        if ($value <= 0) {
            return 1;
        }
        $power = 10 ** floor(log10($value));
        foreach ([1, 2, 2.5, 5, 10] as $step) {
            if ($value <= $step * $power) {
                return $step * $power;
            }
        }

        return 10 * $power;
    }
}
