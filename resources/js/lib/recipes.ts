import { ApiError, isRecord, jsonRequest, validationErrors } from './api';
import { isProduct, type Product } from './products';

export const nutrients = [
    { key: 'calories', label: 'Calories', unit: 'kcal' },
    { key: 'protein', label: 'Protein', unit: 'g' },
    { key: 'carbohydrates', label: 'Carbohydrates', unit: 'g' },
    { key: 'fat', label: 'Fat', unit: 'g' },
] as const;
export type NutritionValues = Record<(typeof nutrients)[number]['key'], string>;
export interface RecipeNutrition {
    total: NutritionValues;
    per_serving: NutritionValues;
}
export interface IngredientInput {
    product_id: number;
    quantity_g: string;
}
export interface RecipeInput {
    name: string;
    description: string | null;
    servings: number;
    ingredients: IngredientInput[];
}
export interface RecipeIngredient extends IngredientInput {
    product: Product;
}
export interface Recipe extends RecipeInput {
    id: number;
    ingredients: RecipeIngredient[];
    nutrition: RecipeNutrition;
    created_at: string | null;
    updated_at: string | null;
}
export interface RecipePage {
    recipes: Recipe[];
    page: number;
    lastPage: number;
    total: number;
}

function isNutrition(value: unknown): value is NutritionValues {
    return (
        isRecord(value) &&
        nutrients.every(
            ({ key }) => typeof value[key] === 'string' && /^\d+\.\d{2}$/.test(value[key]),
        )
    );
}
function isRecipe(value: unknown): value is Recipe {
    return (
        isRecord(value) &&
        Number.isSafeInteger(value.id) &&
        Number(value.id) > 0 &&
        typeof value.name === 'string' &&
        (value.description === null || typeof value.description === 'string') &&
        Number.isSafeInteger(value.servings) &&
        Number(value.servings) > 0 &&
        Array.isArray(value.ingredients) &&
        value.ingredients.every(
            (line: unknown) =>
                isRecord(line) &&
                Number.isSafeInteger(line.product_id) &&
                typeof line.quantity_g === 'string' &&
                /^\d+\.\d{3}$/.test(line.quantity_g) &&
                isProduct(line.product) &&
                line.product_id === line.product.id,
        ) &&
        isRecord(value.nutrition) &&
        isNutrition(value.nutrition.total) &&
        isNutrition(value.nutrition.per_serving) &&
        ['created_at', 'updated_at'].every(
            (key) => value[key] === null || typeof value[key] === 'string',
        )
    );
}

async function request(
    path: string,
    method: 'GET' | 'POST' | 'PATCH' | 'DELETE',
    input?: RecipeInput,
): Promise<unknown> {
    const response = await jsonRequest(path, method, input);
    const body: unknown = response.status === 204 ? null : await response.json().catch(() => null);
    if (!response.ok) {
        const messages: Record<number, string> = {
            401: 'Please log in to manage your recipes.',
            403: 'You do not have permission to change this recipe.',
            404: 'This recipe is no longer available. Refresh your recipes.',
            419: 'Your session changed. Review your changes and try again.',
            422: 'Please check the highlighted fields.',
            423: 'Another request is still running. Please try again shortly.',
        };
        throw new ApiError(
            messages[response.status] ?? 'Unable to complete the request. Please try again.',
            response.status,
            validationErrors(body),
        );
    }
    return body;
}
export async function listRecipes(page = 1): Promise<RecipePage> {
    const body = await request(`/api/recipes?page=${page}`, 'GET');
    if (
        isRecord(body) &&
        Array.isArray(body.data) &&
        body.data.every(isRecipe) &&
        isRecord(body.meta)
    ) {
        const { current_page: currentPage, last_page: lastPage, total } = body.meta;
        if (
            typeof currentPage === 'number' &&
            Number.isSafeInteger(currentPage) &&
            currentPage > 0 &&
            typeof lastPage === 'number' &&
            Number.isSafeInteger(lastPage) &&
            lastPage > 0 &&
            typeof total === 'number' &&
            Number.isSafeInteger(total) &&
            total >= 0
        )
            return { recipes: body.data, page: currentPage, lastPage, total };
    }
    throw new Error('Unexpected recipe list response.');
}
export async function getRecipe(id: number): Promise<Recipe> {
    const body = await request(`/api/recipes/${id}`, 'GET');
    if (isRecord(body) && isRecipe(body.data)) return body.data;
    throw new Error('Unexpected recipe response.');
}
export async function saveRecipe(input: RecipeInput, id?: number): Promise<Recipe> {
    const body = await request(
        id === undefined ? '/api/recipes' : `/api/recipes/${id}`,
        id === undefined ? 'POST' : 'PATCH',
        input,
    );
    if (isRecord(body) && isRecipe(body.data)) return body.data;
    throw new Error('Unexpected recipe response.');
}
export async function deleteRecipe(id: number): Promise<void> {
    await request(`/api/recipes/${id}`, 'DELETE');
}

export function validQuantity(value: string): boolean {
    return /^\d+(?:\.\d{1,3})?$/.test(value) && Number(value) > 0 && Number(value) <= 9999999.999;
}
export function validServings(value: string): boolean {
    return /^\d+$/.test(value) && Number(value) > 0 && Number(value) <= 2147483647;
}
function scaled(value: string, places: number): bigint {
    const [whole = '0', fraction = ''] = value.split('.');
    return BigInt(whole + fraction.padEnd(places, '0'));
}
function rounded(raw: bigint, divisor: bigint): string {
    const cents = (raw + divisor / 2n) / divisor;
    return `${cents / 100n}.${String(cents % 100n).padStart(2, '0')}`;
}
export function previewNutrition(
    ingredients: RecipeIngredient[],
    servings: string,
): RecipeNutrition | null {
    if (!validServings(servings) || ingredients.some((line) => !validQuantity(line.quantity_g)))
        return null;
    const total: NutritionValues = { calories: '', protein: '', carbohydrates: '', fat: '' };
    const perServing = { ...total };
    for (const { key } of nutrients) {
        // Cents per 100 g × milligrams keeps the sum exact. Round only final outputs,
        // dividing the unrounded sum for per-serving values, just like the backend.
        const sum = ingredients.reduce(
            (value, line) =>
                value + scaled(line.product[`${key}_per_100g`], 2) * scaled(line.quantity_g, 3),
            0n,
        );
        total[key] = rounded(sum, 100000n);
        perServing[key] = rounded(sum, 100000n * BigInt(servings));
    }
    return { total, per_serving: perServing };
}
