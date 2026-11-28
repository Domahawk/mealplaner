<?php

namespace App\Services;

use App\Models\Product;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

class NutritionCalculator
{
    /**
     * @param  iterable<array{product: Product, quantity_g: string}>  $ingredients
     * @return array{total: array<string, string>, per_serving: array<string, string>}
     */
    public function calculate(iterable $ingredients, int $servings = 1): array
    {
        if ($servings < 1) {
            throw new InvalidArgumentException('Servings must be positive.');
        }
        $totals = array_fill_keys(['calories', 'protein', 'carbohydrates', 'fat'], BigDecimal::zero());
        foreach ($ingredients as $ingredient) {
            $grams = BigDecimal::of($ingredient['quantity_g']);
            if (! $grams->isPositive()) {
                throw new InvalidArgumentException('Ingredient quantity must be positive.');
            }
            foreach ($totals as $nutrient => $total) {
                $per100g = (string) $ingredient['product']->getAttribute($nutrient.'_per_100g');
                $totals[$nutrient] = $total->plus(BigDecimal::of($per100g)->multipliedBy($grams)->dividedByExact(100));
            }
        }
        $result = ['total' => [], 'per_serving' => []];
        foreach ($totals as $nutrient => $total) {
            $result['total'][$nutrient] = (string) $total->toScale(2, RoundingMode::HalfUp);
            // Divide the exact sum, not its rounded display value.
            $result['per_serving'][$nutrient] = (string) $total->dividedBy($servings, 2, RoundingMode::HalfUp);
        }

        return $result;
    }
}
