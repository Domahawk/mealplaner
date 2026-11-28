<?php

namespace Tests\Unit;

use App\Models\Product;
use App\Services\NutritionCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class NutritionCalculatorTest extends TestCase
{
    public function test_fractional_quantities_and_multiple_servings_use_exact_arithmetic(): void
    {
        $first = new Product(['calories_per_100g' => '100.00', 'protein_per_100g' => '10.00', 'carbohydrates_per_100g' => '20.00', 'fat_per_100g' => '3.00']);
        $second = new Product(['calories_per_100g' => '250.00', 'protein_per_100g' => '5.00', 'carbohydrates_per_100g' => '30.00', 'fat_per_100g' => '10.00']);
        $result = (new NutritionCalculator)->calculate([
            ['product' => $first, 'quantity_g' => '12.345'],
            ['product' => $second, 'quantity_g' => '23.456'],
        ], 3);
        $this->assertSame(['calories' => '70.99', 'protein' => '2.41', 'carbohydrates' => '9.51', 'fat' => '2.72'], $result['total']);
        $this->assertSame(['calories' => '23.66', 'protein' => '0.80', 'carbohydrates' => '3.17', 'fat' => '0.91'], $result['per_serving']);
    }

    public function test_ingredients_are_summed_before_half_up_rounding(): void
    {
        $product = new Product(['calories_per_100g' => '1.00', 'protein_per_100g' => '1.00', 'carbohydrates_per_100g' => '1.00', 'fat_per_100g' => '1.00']);
        $calculator = new NutritionCalculator;
        $single = $calculator->calculate([['product' => $product, 'quantity_g' => '0.500']]);
        $this->assertSame('0.01', $single['total']['calories']);
        $sum = $calculator->calculate(array_fill(0, 2, ['product' => $product, 'quantity_g' => '0.500']));
        $this->assertSame('0.01', $sum['total']['calories']);
        $this->assertSame('0.01', $sum['per_serving']['calories']);
    }

    public function test_per_serving_values_do_not_divide_already_rounded_totals(): void
    {
        $product = new Product(['calories_per_100g' => '1.00', 'protein_per_100g' => '1.00', 'carbohydrates_per_100g' => '1.00', 'fat_per_100g' => '1.00']);
        $result = (new NutritionCalculator)->calculate([['product' => $product, 'quantity_g' => '2.900']], 6);
        $this->assertSame('0.03', $result['total']['calories']);
        $this->assertSame('0.00', $result['per_serving']['calories']);
    }

    public function test_large_aggregate_values_are_not_limited_to_machine_integer_precision(): void
    {
        $product = new Product(['calories_per_100g' => '999999.99', 'protein_per_100g' => '100.00', 'carbohydrates_per_100g' => '100.00', 'fat_per_100g' => '100.00']);
        $result = (new NutritionCalculator)->calculate(array_fill(0, 100, ['product' => $product, 'quantity_g' => '9999999.999']), 3);
        $this->assertSame('9999999899000.00', $result['total']['calories']);
        $this->assertSame('3333333299666.67', $result['per_serving']['calories']);
    }

    public function test_an_empty_input_returns_exact_zero_strings(): void
    {
        $result = (new NutritionCalculator)->calculate([], 3);
        $this->assertSame(array_fill_keys(['calories', 'protein', 'carbohydrates', 'fat'], '0.00'), $result['total']);
        $this->assertSame($result['total'], $result['per_serving']);
    }

    public function test_nonpositive_servings_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new NutritionCalculator)->calculate([], 0);
    }

    public function test_nonpositive_quantities_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new NutritionCalculator)->calculate([['product' => new Product, 'quantity_g' => '0']]);
    }
}
