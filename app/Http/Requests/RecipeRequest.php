<?php

namespace App\Http\Requests;

use App\Models\Recipe;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RecipeRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize($this->isMethod('POST') ? 'create' : 'update', $this->isMethod('POST') ? Recipe::class : $this->route('recipe'));

        return true;
    }

    /** @return array<string, array<mixed>> */
    public function rules(): array
    {
        $required = $this->isMethod('PATCH') ? ['sometimes', 'required'] : ['required'];

        return [
            'name' => ['bail', ...$required, 'string', 'max:255', 'regex:/\S/u', 'not_regex:/\x00/'],
            'description' => ['bail', 'sometimes', 'nullable', 'string', 'not_regex:/\x00/'],
            'servings' => ['bail', ...$required, 'integer', 'regex:/^\d+$/D', 'min:1', 'max:2147483647'],
            'ingredients' => ['bail', ...$required, 'array', 'list', 'min:1', 'max:100'],
            'ingredients.*' => ['required', 'array:product_id,quantity_g'],
            'ingredients.*.product_id' => [
                'bail', 'required', 'integer', 'regex:/^\d+$/D', 'min:1', 'distinct',
                Rule::exists('products', 'id')->where('user_id', $this->user()?->getAuthIdentifier()),
            ],
            'ingredients.*.quantity_g' => ['bail', 'required', 'numeric', 'decimal:0,3', 'gt:0', 'max:9999999.999'],
            'user_id' => ['missing'],
            'owner_id' => ['missing'],
            'id' => ['missing'],
            'created_at' => ['missing'],
            'updated_at' => ['missing'],
            'nutrition' => ['missing'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['ingredients.*.product_id.exists' => 'The selected product is unavailable.'];
    }
}
