<?php

namespace Tests\Unit;

use App\Support\Retention;
use App\Support\RuleSchedule;
use Tests\TestCase;

class RetentionTest extends TestCase
{
    public function test_a_time_to_keep_is_said_in_the_unit_that_suits_the_frequency(): void
    {
        $this->assertSame([14, 'days'], Retention::split(14 * 24));
        $this->assertSame([24, 'hours'], Retention::split(24, 'hourly'));
        $this->assertSame([1, 'days'], Retention::split(24, 'daily'));
        $this->assertSame([7, 'days'], Retention::split(168, 'hourly'));
        $this->assertSame([4, 'weeks'], Retention::split(28 * 24, 'weekly'));
        $this->assertSame([2, 'months'], Retention::split(60 * 24, 'weekly'));
        $this->assertSame([36, 'hours'], Retention::split(36, 'weekly'));
        $this->assertSame('1 day', Retention::words(24));
        $this->assertSame('3 months', Retention::words(90 * 24));
    }

    public function test_a_number_and_a_unit_make_hours_up_to_ten_years(): void
    {
        $this->assertSame(12, Retention::hours('12', 'hours'));
        $this->assertSame(48, Retention::hours(2, null));
        $this->assertSame(1440, Retention::hours('2', 'months'));
        foreach ([[0, 'days'], ['', 'days'], [1, 'years'], [3651, 'days'], [122, 'months']] as [$number, $unit]) {
            $this->assertNull(Retention::hours($number, $unit));
        }
    }

    public function test_what_is_suggested_keeps_a_few_copies_of_every_frequency(): void
    {
        $this->assertSame(array_keys(RuleSchedule::EVERY), array_keys(RuleSchedule::SUGGESTED));
        $between = ['hourly' => 1, '6h' => 6, '12h' => 12, 'daily' => 24, 'weekly' => 168];
        foreach (RuleSchedule::SUGGESTED as $every => $hours) {
            $this->assertGreaterThanOrEqual(8, intdiv($hours, $between[$every]));
            $this->assertLessThanOrEqual(24, intdiv($hours, $between[$every]));
        }
    }
}
