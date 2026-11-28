<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RecipeApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        config(['hashing.bcrypt.rounds' => 4]);
    }

    public function test_owner_crud_and_complete_ingredient_replacement_preserve_products(): void
    {
        $product = Product::factory()->create();
        $other = Product::factory()->for($product->user)->create();
        $this->actingAs($product->user);
        $created = $this->postJson('/api/recipes', $this->payload($product))->assertCreated()
            ->assertHeader('Content-Type', 'application/json')->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.description', null)->assertJsonPath('data.servings', 2)
            ->assertJsonPath('data.ingredients.0.quantity_g', '100.000')
            ->assertJsonPath('data.ingredients.0.product.id', $product->id)
            ->assertJsonMissingPath('data.user_id')->assertJsonMissingPath('data.ingredients.0.user_id');
        $id = $created->json('data.id');
        $url = '/api/recipes/'.$id;
        $this->assertDatabaseHas('recipes', ['id' => $id, 'user_id' => $product->user_id]);
        $this->getJson($url)->assertOk()->assertExactJson($created->json());
        $this->putJson($url, array_replace($this->payload($product), [
            'name' => 'Updated recipe', 'description' => 'Example preparation', 'servings' => 4,
            'ingredients' => [['product_id' => $product->id, 'quantity_g' => '50.125'], ['product_id' => $other->id, 'quantity_g' => '20.000']],
        ]))->assertOk()->assertJsonCount(2, 'data.ingredients')->assertJsonPath('data.name', 'Updated recipe');
        $this->patchJson($url, ['ingredients' => [['product_id' => $other->id, 'quantity_g' => '30.250']]])
            ->assertOk()->assertJsonCount(1, 'data.ingredients')->assertJsonPath('data.ingredients.0.product_id', $other->id)
            ->assertJsonPath('data.ingredients.0.quantity_g', '30.250')->assertJsonPath('data.servings', 4);
        $this->assertDatabaseMissing('recipe_product', ['recipe_id' => $id, 'product_id' => $product->id]);
        $this->patchJson($url, ['description' => null])->assertOk()->assertJsonPath('data.description', null)
            ->assertJsonCount(1, 'data.ingredients');
        $this->deleteJson($url)->assertNoContent()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseCount('recipe_product', 0);
        $this->assertDatabaseCount('products', 2);
        $this->getJson($url)->assertNotFound();
    }

    public function test_known_nutrition_and_product_changes_are_calculated_on_every_response(): void
    {
        $oats = Product::factory()->create(['calories_per_100g' => '367.10', 'protein_per_100g' => '13.20', 'carbohydrates_per_100g' => '60.00', 'fat_per_100g' => '6.50']);
        $milk = Product::factory()->for($oats->user)->create(['calories_per_100g' => '64.00', 'protein_per_100g' => '3.40', 'carbohydrates_per_100g' => '4.80', 'fat_per_100g' => '3.50']);
        $this->actingAs($oats->user);
        $created = $this->postJson('/api/recipes', array_replace($this->payload($oats), [
            'ingredients' => [['product_id' => $oats->id, 'quantity_g' => '100.000'], ['product_id' => $milk->id, 'quantity_g' => '250.000']],
        ]))->assertCreated()->assertJsonPath('data.nutrition.total', ['calories' => '527.10', 'protein' => '21.70', 'carbohydrates' => '72.00', 'fat' => '15.25'])
            ->assertJsonPath('data.nutrition.per_serving', ['calories' => '263.55', 'protein' => '10.85', 'carbohydrates' => '36.00', 'fat' => '7.63']);
        $url = '/api/recipes/'.$created->json('data.id');
        $this->patchJson($url, ['servings' => 3])->assertOk()->assertJsonPath('data.nutrition.per_serving.calories', '175.70');
        $this->patchJson($url, ['ingredients' => [['product_id' => $milk->id, 'quantity_g' => '125.000']]])
            ->assertOk()->assertJsonPath('data.nutrition.total.calories', '80.00')->assertJsonPath('data.nutrition.per_serving.calories', '26.67');
        $this->patchJson('/api/products/'.$milk->id, ['calories_per_100g' => '80.00', 'protein_per_100g' => '4.00'])->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('data.nutrition.total.calories', '100.00')
            ->assertJsonPath('data.nutrition.per_serving.calories', '33.33')->assertJsonPath('data.nutrition.total.protein', '5.00')
            ->assertJsonPath('data.ingredients.0.product.calories_per_100g', '80.00');
        $this->getJson('/api/recipes')->assertOk()->assertJsonPath('data.0.nutrition.total.calories', '100.00');
    }

    public function test_fractional_quantities_round_consistently_in_http_resources(): void
    {
        $first = Product::factory()->create(['calories_per_100g' => '100.00', 'protein_per_100g' => '10.00', 'carbohydrates_per_100g' => '20.00', 'fat_per_100g' => '3.00']);
        $second = Product::factory()->for($first->user)->create(['calories_per_100g' => '250.00', 'protein_per_100g' => '5.00', 'carbohydrates_per_100g' => '30.00', 'fat_per_100g' => '10.00']);
        $this->actingAs($first->user);
        $this->postJson('/api/recipes', array_replace($this->payload($first), ['servings' => 3, 'ingredients' => [
            ['product_id' => $first->id, 'quantity_g' => '12.345'], ['product_id' => $second->id, 'quantity_g' => '23.456'],
        ]]))->assertCreated()->assertJsonPath('data.nutrition.total.calories', '70.99')->assertJsonPath('data.nutrition.total.fat', '2.72')
            ->assertJsonPath('data.nutrition.per_serving.carbohydrates', '3.17')->assertJsonPath('data.nutrition.per_serving.protein', '0.80');
    }

    public function test_listing_is_owned_paginated_ordered_and_eager_loads_product_data(): void
    {
        $product = Product::factory()->create();
        $owned = Recipe::factory()->for($product->user)->count(3)->create(['name' => 'Same name']);
        foreach ($owned as $recipe) {
            $recipe->products()->attach($product, ['quantity_g' => '100.000']);
        }
        RecipeIngredient::factory()->create();
        $this->actingAs($product->user);
        DB::enableQueryLog();
        $first = $this->getJson('/api/recipes?per_page=2')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)->assertJsonPath('meta.last_page', 2)->assertJsonPath('data.0.id', $owned[0]->id)
            ->assertJsonPath('data.0.nutrition.total.calories', '122.50')->assertHeader('Cache-Control', 'no-store, private');
        $productQueries = array_filter(DB::getQueryLog(), fn (array $entry): bool => str_contains($entry['query'], 'from "products"'));
        DB::disableQueryLog();
        $this->assertCount(1, $productQueries);
        $this->assertStringContainsString('per_page=2', $first->json('links.next'));
        $this->getJson('/api/recipes?per_page=2&page=2')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $owned[2]->id);
        $this->getJson('/api/recipes?per_page=2&page=99')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 3);
        $this->actingAs(User::factory()->create());
        $this->getJson('/api/recipes')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
    }

    #[DataProvider('endpoints')]
    public function test_every_operation_rejects_guests_and_invokes_its_policy(string $method, bool $item): void
    {
        $ingredient = RecipeIngredient::factory()->create();
        $url = '/api/recipes'.($item ? '/'.$ingredient->recipe_id : '');
        $this->json($method, $url, $this->payload($ingredient->product))->assertUnauthorized();
        $this->actingAs($ingredient->recipe->user);
        Gate::before(fn (): Response => Response::deny('Fixture policy denial.'));
        $this->json($method, $url, $this->payload($ingredient->product))->assertForbidden();
        $this->assertDatabaseCount('recipes', 1);
        $this->assertDatabaseCount('recipe_product', 1);
    }

    /** @return array<string, array{string, bool}> */
    public static function endpoints(): array
    {
        return ['list' => ['GET', false], 'create' => ['POST', false], 'show' => ['GET', true], 'put' => ['PUT', true], 'patch' => ['PATCH', true], 'delete' => ['DELETE', true]];
    }

    #[DataProvider('itemMethods')]
    public function test_missing_and_foreign_recipes_are_hidden_before_payload_validation(string $method): void
    {
        $ingredient = RecipeIngredient::factory()->create();
        $this->actingAs(User::factory()->create());
        foreach ([$ingredient->recipe_id, 999999] as $id) {
            $this->json($method, '/api/recipes/'.$id, [])->assertNotFound();
            $this->json($method, '/api/recipes/'.$id, $this->payload($ingredient->product))->assertNotFound();
        }
        $this->assertDatabaseHas('recipe_product', ['id' => $ingredient->id]);
        $this->assertDatabaseCount('recipes', 1);
    }

    /** @return array<string, array{string}> */
    public static function itemMethods(): array
    {
        return ['show' => ['GET'], 'replace' => ['PUT'], 'patch' => ['PATCH'], 'delete' => ['DELETE']];
    }

    public function test_deleted_and_foreign_products_receive_the_same_validation_error(): void
    {
        $owned = Product::factory()->create();
        $foreign = Product::factory()->create();
        $deleted = Product::factory()->for($owned->user)->create();
        $deleted->delete();
        $this->actingAs($owned->user);
        $messages = [];
        foreach ([$foreign, $deleted] as $product) {
            $response = $this->postJson('/api/recipes', $this->payload($product))->assertUnprocessable()
                ->assertJsonValidationErrors('ingredients.0.product_id');
            $messages[] = $response->json('errors')['ingredients.0.product_id'];
        }
        $this->assertSame($messages[0], $messages[1]);
        $this->assertDatabaseCount('recipes', 0);
    }

    public function test_duplicate_product_ids_including_mixed_numeric_types_are_rejected(): void
    {
        $product = Product::factory()->create();
        $this->actingAs($product->user);
        $this->postJson('/api/recipes', array_replace($this->payload($product), ['ingredients' => [
            ['product_id' => $product->id, 'quantity_g' => '10.000'], ['product_id' => (string) $product->id, 'quantity_g' => '5.000'],
        ]]))->assertUnprocessable()->assertJsonValidationErrors(['ingredients.0.product_id', 'ingredients.1.product_id']);
        $this->assertDatabaseCount('recipes', 0);
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_create_and_update_requests_cannot_change_existing_data(string $path, mixed $value, string $error): void
    {
        $ingredient = RecipeIngredient::factory()->create();
        $before = $ingredient->recipe->fresh()->getAttributes();
        $payload = $this->payload($ingredient->product);
        Arr::set($payload, $path, $value);
        $this->actingAs($ingredient->recipe->user);
        $this->postJson('/api/recipes', $payload)->assertUnprocessable()->assertJsonValidationErrors($error)->assertJsonStructure(['message', 'errors']);
        $this->patchJson('/api/recipes/'.$ingredient->recipe_id, $payload)->assertUnprocessable()->assertJsonValidationErrors($error);
        $this->assertSame($before, $ingredient->recipe->fresh()->getAttributes());
        $this->assertDatabaseCount('recipes', 1);
        $this->assertSame('100.000', $ingredient->fresh()->quantity_g);
    }

    /** @return array<string, array{string, mixed, string}> */
    public static function invalidInputs(): array
    {
        $cases = [
            'blank name' => ['name', ' ', 'name'], 'null name' => ['name', null, 'name'],
            'long name' => ['name', str_repeat('a', 256), 'name'], 'name null byte' => ['name', "a\0b", 'name'],
            'description array' => ['description', [], 'description'], 'description null byte' => ['description', "a\0b", 'description'],
            'empty ingredients' => ['ingredients', [], 'ingredients'], 'null ingredients' => ['ingredients', null, 'ingredients'],
            'ingredients not array' => ['ingredients', 'invalid', 'ingredients'],
            'ingredients not list' => ['ingredients', ['invalid' => []], 'ingredients'],
            'too many ingredients' => ['ingredients', array_fill(0, 101, []), 'ingredients'],
            'unknown ingredient key' => ['ingredients.0.user_id', 7, 'ingredients.0'],
        ];
        foreach ([0, -1, null, '1.5', true, [], '2147483648'] as $index => $value) {
            $cases['servings '.$index] = ['servings', $value, 'servings'];
        }
        foreach (['0', '-0.001', null, '1.0001', 'NaN', 'Infinity', '1e2', [], true, '10000000'] as $index => $value) {
            $cases['quantity '.$index] = ['ingredients.0.quantity_g', $value, 'ingredients.0.quantity_g'];
        }
        foreach ([null, -1, true, [], '1.5', '999999999999999999999999'] as $index => $value) {
            $cases['product id '.$index] = ['ingredients.0.product_id', $value, 'ingredients.0.product_id'];
        }
        foreach (['user_id', 'owner_id', 'id', 'created_at', 'updated_at', 'nutrition'] as $field) {
            $cases[$field.' forbidden'] = [$field, null, $field];
        }

        return $cases;
    }

    public function test_post_and_put_require_all_core_fields_while_patch_preserves_omitted_ingredients(): void
    {
        $ingredient = RecipeIngredient::factory()->create();
        $this->actingAs($ingredient->recipe->user);
        foreach (['POST' => '/api/recipes', 'PUT' => '/api/recipes/'.$ingredient->recipe_id] as $method => $url) {
            $this->json($method, $url, [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'servings', 'ingredients']);
        }
        $this->patchJson('/api/recipes/'.$ingredient->recipe_id, ['name' => 'Metadata only'])
            ->assertOk()->assertJsonCount(1, 'data.ingredients')->assertJsonPath('data.name', 'Metadata only');
        $this->patchJson('/api/recipes/'.$ingredient->recipe_id, ['ingredients' => []])->assertUnprocessable();
    }

    public function test_existing_empty_foundation_recipes_render_zero_totals_without_division_errors(): void
    {
        $recipe = Recipe::factory()->create();
        $this->actingAs($recipe->user);
        $this->getJson('/api/recipes/'.$recipe->id)->assertOk()->assertJsonCount(0, 'data.ingredients')
            ->assertJsonPath('data.nutrition.total.calories', '0.00')->assertJsonPath('data.nutrition.per_serving.fat', '0.00');
    }

    public function test_bad_route_ids_and_pagination_are_safe_json_errors(): void
    {
        $this->get('/api/recipes', ['Accept' => 'text/html'])->assertUnauthorized()->assertHeader('Content-Type', 'application/json');
        $this->actingAs(User::factory()->create());
        foreach (['invalid', '-1', '0', '9999999999999999999999999'] as $id) {
            $this->getJson('/api/recipes/'.$id)->assertNotFound()->assertHeader('Content-Type', 'application/json');
        }
        foreach (['page=0' => 'page', 'page=1.5' => 'page', 'per_page=101' => 'per_page', 'per_page=invalid' => 'per_page'] as $query => $field) {
            $this->getJson('/api/recipes?'.$query)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->post('/api/recipes', [], ['Accept' => 'text/html'])->assertUnprocessable()->assertJsonValidationErrors('ingredients');
    }

    public function test_create_rolls_back_if_a_product_disappears_after_validation(): void
    {
        $product = Product::factory()->create();
        $this->actingAs($product->user);
        Recipe::creating(fn () => Product::query()->whereKey($product->id)->delete());
        try {
            $this->postJson('/api/recipes', $this->payload($product))->assertUnprocessable()->assertJsonValidationErrors('ingredients.0.product_id');
        } finally {
            Event::forget('eloquent.creating: '.Recipe::class);
        }
        $this->assertDatabaseCount('recipes', 0);
        $this->assertDatabaseCount('recipe_product', 0);
        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    #[DataProvider('writeModes')]
    public function test_persistence_failure_rolls_back_recipe_and_all_ingredient_changes(bool $updating): void
    {
        $product = Product::factory()->create();
        $second = Product::factory()->for($product->user)->create();
        $last = Product::factory()->for($product->user)->create();
        $foreign = User::factory()->create();
        $this->actingAs($product->user);
        $recipe = $updating ? Recipe::factory()->for($product->user)->create() : null;
        if ($recipe) {
            $recipe->products()->attach($product, ['quantity_g' => '10.000']);
        }
        $before = $recipe?->fresh()->getAttributes();
        // A real FK failure on the second ingredient proves the first write rolls back.
        RecipeIngredient::creating(function (RecipeIngredient $ingredient) use ($last, $foreign): void {
            if ($ingredient->product_id === $last->id) {
                $ingredient->user_id = $foreign->id;
            }
        });
        $this->withoutExceptionHandling();
        try {
            $payload = array_replace($this->payload($second), ['name' => 'Must roll back', 'ingredients' => [
                ['product_id' => $second->id, 'quantity_g' => '20.000'], ['product_id' => $last->id, 'quantity_g' => '30.000'],
            ]]);
            $this->json($updating ? 'PATCH' : 'POST', '/api/recipes'.($recipe ? '/'.$recipe->id : ''), $payload);
            $this->fail('The database constraint should reject the second ingredient.');
        } catch (QueryException $exception) {
            $this->assertSame(DB::getDriverName() === 'pgsql' ? '23503' : '23000', $exception->errorInfo[0]);
        } finally {
            Event::forget('eloquent.creating: '.RecipeIngredient::class);
        }
        $this->assertDatabaseCount('recipes', $updating ? 1 : 0);
        $this->assertDatabaseCount('recipe_product', $updating ? 1 : 0);
        if ($recipe) {
            $this->assertSame($before, $recipe->fresh()->getAttributes());
            $this->assertDatabaseHas('recipe_product', ['recipe_id' => $recipe->id, 'product_id' => $product->id, 'quantity_g' => '10.000']);
        }
        $this->assertDatabaseCount('products', 3);
    }

    /** @return array<string, array{bool}> */
    public static function writeModes(): array
    {
        return ['create' => [false], 'update' => [true]];
    }

    #[DataProvider('mutationMethods')]
    public function test_recipe_mutations_preserve_real_csrf_checks(string $method): void
    {
        $ingredient = RecipeIngredient::factory()->create();
        $this->actingAs($ingredient->recipe->user);
        $this->app->instance(PreventRequestForgery::class, new class($this->app, $this->app->make(Encrypter::class)) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $url = '/api/recipes'.($method === 'POST' ? '' : '/'.$ingredient->recipe_id);
        $payload = $this->payload($ingredient->product);
        $this->json($method, $url, $payload)->assertStatus(419);
        $this->withSession(['_token' => 'recipe-csrf-fixture']);
        $this->json($method, $url, $payload, ['X-CSRF-TOKEN' => 'recipe-csrf-fixture'])
            ->assertStatus(match ($method) {
                'POST' => 201, 'DELETE' => 204, default => 200
            });
    }

    /** @return array<string, array{string}> */
    public static function mutationMethods(): array
    {
        return ['create' => ['POST'], 'replace' => ['PUT'], 'patch' => ['PATCH'], 'delete' => ['DELETE']];
    }

    /** @return array<string, mixed> */
    private function payload(Product $product): array
    {
        return ['name' => 'Recipe API fixture', 'servings' => 2, 'ingredients' => [['product_id' => $product->id, 'quantity_g' => '100.000']]];
    }
}
