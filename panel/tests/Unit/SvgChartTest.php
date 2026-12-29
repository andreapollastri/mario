<?php

namespace Tests\Unit;

use App\Support\SvgChart;
use DOMDocument;
use Tests\TestCase;

class SvgChartTest extends TestCase
{
    /** @param  list<?int>  $values @return list<array<string, ?int>> */
    private function points(array $values, string $key = 'cpu'): array
    {
        return array_map(fn (?int $value, int $i): array => ['t' => $i * 60, $key => $value], $values, array_keys($values));
    }

    public function test_lines_share_a_scale_and_every_moment_says_its_values(): void
    {
        $points = array_map(fn (array $point): array => $point + ['memory' => 80], $this->points([10, 20, 30]));
        $svg = SvgChart::lines($points, ['cpu' => 'processor', 'memory' => 'memory'], fn ($value) => $value.'%', fn (int $at): string => "at {$at}", 'In use', 100);

        $this->assertTrue((new DOMDocument)->loadXML($svg));
        $this->assertStringContainsString('chart-line-cpu', $svg);
        $this->assertStringContainsString('chart-line-memory', $svg);
        $this->assertStringContainsString('>100%<', $svg);
        $this->assertSame(3, substr_count($svg, '<g class="chart-moment"'));
        $this->assertStringContainsString('at 60', $svg);
        $this->assertStringContainsString('processor', $svg);
    }

    public function test_a_line_stops_where_nothing_was_measured(): void
    {
        $line = fn (array $values): string => SvgChart::area($this->points($values), 'cpu', strval(...), strval(...), 'x');

        $this->assertSame(1, substr_count($line([1, 2, 3, 4]), '<path class="chart-line'));
        $this->assertSame(2, substr_count($line([1, 2, null, 4, 5]), '<path class="chart-line'));
        $this->assertStringContainsString('Nothing measured yet', $line([null, null]));
    }

    public function test_sizes_have_round_numbers_beside_them(): void
    {
        $svg = SvgChart::size($this->points([8 * 1024 ** 2], 'bytes'), 'bytes', strval(...), 'Size');

        $this->assertStringContainsString('>10 MB<', $svg);
        $this->assertStringContainsString('>5 MB<', $svg);
    }
}
