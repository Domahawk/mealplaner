<?php

namespace App\Http\Resources;

use App\Models\Recipe;
use App\Services\NutritionCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use LogicException;

/** @mixin Recipe */
class RecipeResource extends JsonResource
{
    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->header('Cache-Control', 'no-store, private');
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $ingredients = [];
        $quantities = [];
        foreach ($this->ingredients->sortBy('product_id') as $ingredient) {
            $product = $ingredient->product ?? throw new LogicException('A recipe ingredient has no product.');
            $grams = (string) $ingredient->getAttribute('quantity_g');
            $quantities[] = ['product' => $product, 'quantity_g' => $grams];
            $ingredients[] = [
                'product_id' => $ingredient->product_id,
                'quantity_g' => $grams,
                'product' => new ProductResource($product),
            ];
        }

        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'servings' => $this->servings,
            'ingredients' => $ingredients,
            'nutrition' => app(NutritionCalculator::class)->calculate($quantities, $this->servings),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
