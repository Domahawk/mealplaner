<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListRecipesRequest;
use App\Http\Requests\RecipeRequest;
use App\Http\Resources\RecipeResource;
use App\Models\Product;
use App\Models\Recipe;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RecipeController extends Controller
{
    public function index(ListRecipesRequest $request): AnonymousResourceCollection
    {
        $user = $request->user();
        abort_if($user === null, 401);
        $recipes = $user->recipes()->with('ingredients.product')->orderBy('id')
            ->paginate($request->integer('per_page', 20));
        $recipes->appends($request->safe()->only('per_page'));

        return RecipeResource::collection($recipes);
    }

    public function store(RecipeRequest $request): RecipeResource
    {
        $user = $request->user();
        abort_if($user === null, 401);
        $recipe = DB::transaction(function () use ($request, $user): Recipe {
            $recipe = $user->recipes()->create($request->safe()->only(['name', 'description', 'servings']));
            $this->syncIngredients($recipe, $request->validated('ingredients'));

            return $recipe->load('ingredients.product');
        });

        return new RecipeResource($recipe);
    }

    public function show(Recipe $recipe): RecipeResource
    {
        Gate::authorize('view', $recipe);

        return new RecipeResource($recipe->load('ingredients.product'));
    }

    public function update(RecipeRequest $request, Recipe $recipe): RecipeResource
    {
        $user = $request->user();
        abort_if($user === null, 401);
        $updated = DB::transaction(function () use ($request, $recipe, $user): Recipe {
            $locked = $user->recipes()->whereKey($recipe->id)->lockForUpdate()->firstOrFail();
            $locked->update($request->safe()->only(['name', 'description', 'servings']));
            if ($request->has('ingredients')) {
                $this->syncIngredients($locked, $request->validated('ingredients'));
                $locked->touch();
            }

            return $locked->load('ingredients.product');
        });

        return new RecipeResource($updated);
    }

    public function destroy(Request $request, Recipe $recipe): Response
    {
        Gate::authorize('delete', $recipe);
        $user = $request->user();
        abort_if($user === null, 401);
        DB::transaction(function () use ($recipe, $user): void {
            $user->recipes()->whereKey($recipe->id)->lockForUpdate()->firstOrFail()->delete();
        });

        return response()->noContent()->header('Cache-Control', 'no-store, private');
    }

    /** @param list<array{product_id: int|string, quantity_g: string|int|float}> $ingredients */
    private function syncIngredients(Recipe $recipe, array $ingredients): void
    {
        // Recheck and lock references inside the transaction to close validation/write races.
        $available = Product::query()->where('user_id', $recipe->user_id)
            ->whereIn('id', array_column($ingredients, 'product_id'))->orderBy('id')->sharedLock()->pluck('id')->all();
        $rows = [];
        foreach ($ingredients as $index => $ingredient) {
            if (! in_array($ingredient['product_id'], $available)) {
                throw ValidationException::withMessages(['ingredients.'.$index.'.product_id' => 'The selected product is unavailable.']);
            }
            $rows[(int) $ingredient['product_id']] = ['quantity_g' => $ingredient['quantity_g']];
        }
        $recipe->products()->sync($rows);
    }
}
