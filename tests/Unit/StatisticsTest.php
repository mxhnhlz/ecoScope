<?php

namespace Tests\Unit;

use App\Services\Analytics\Statistics;
use PHPUnit\Framework\TestCase;

class StatisticsTest extends TestCase
{
    public function test_quartiles_use_linear_interpolation(): void
    {
        $sorted = [1, 2, 3, 4, 5, 6, 7, 8];

        $this->assertSame(2.75, Statistics::quantile($sorted, 0.25));
        $this->assertSame(4.5, Statistics::quantile($sorted, 0.5));
        $this->assertSame(6.25, Statistics::quantile($sorted, 0.75));
    }

    public function test_iqr_finds_high_and_low_outliers(): void
    {
        $labels = ['2015', '2016', '2017', '2018', '2019', '2020', '2021', '2022'];
        $values = [10, 12, 11, 13, 12, 11, 60, 1];

        $result = Statistics::iqrOutliers($labels, $values);

        $this->assertTrue($result['enough']);
        $this->assertSame([
            ['label' => '2021', 'value' => 60, 'direction' => 'high'],
            ['label' => '2022', 'value' => 1, 'direction' => 'low'],
        ], $result['outliers']);
    }

    public function test_iqr_needs_enough_points(): void
    {
        $result = Statistics::iqrOutliers(['2023', '2024'], [1, 100]);

        $this->assertFalse($result['enough']);
        $this->assertSame([], $result['outliers']);
    }

    public function test_percent_change_and_extremes(): void
    {
        $this->assertSame(50.0, Statistics::percentChange(10, 15));
        $this->assertSame(-25.0, Statistics::percentChange(20, 15));
        $this->assertNull(Statistics::percentChange(0, 5));

        $this->assertSame(['max' => ['label' => 'b', 'value' => 9], 'min' => ['label' => 'c', 'value' => 1]],
            Statistics::extremes(['a', 'b', 'c'], [5, 9, 1]));
        $this->assertSame(['max' => null, 'min' => null], Statistics::extremes([], []));
    }

    public function test_standard_deviation_is_sample_based(): void
    {
        $this->assertEqualsWithDelta(2.138, Statistics::standardDeviation([2, 4, 4, 4, 5, 5, 7, 9]), 0.001);
        $this->assertSame(0.0, Statistics::standardDeviation([5]));
    }
}
