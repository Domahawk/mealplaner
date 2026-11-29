import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { createMemoryHistory, createRouter } from 'vue-router';
import App from '../../resources/js/App.vue';
import RecipeForm from '../../resources/js/components/RecipeForm.vue';
import RecipeNutrition from '../../resources/js/components/RecipeNutrition.vue';
import { installAuthenticationGuard, routes } from '../../resources/js/router';
import { isRecord, type AuthUser } from '../../resources/js/lib/api';
import type { Product } from '../../resources/js/lib/products';
import {
    deleteRecipe,
    getRecipe,
    listRecipes,
    previewNutrition,
    saveRecipe,
    type Recipe,
    type RecipeInput,
} from '../../resources/js/lib/recipes';

const user: AuthUser = { id: 7, name: 'Recipe Planner', email: 'recipes@example.test' };
const oats: Product = {
    id: 1,
    name: 'Oats',
    brand: null,
    package_weight_g: null,
    calories_per_100g: '367.10',
    protein_per_100g: '13.20',
    carbohydrates_per_100g: '60.00',
    fat_per_100g: '6.50',
    created_at: null,
    updated_at: null,
};
const milk: Product = {
    ...oats,
    id: 2,
    name: 'Milk',
    calories_per_100g: '64.00',
    protein_per_100g: '3.40',
    carbohydrates_per_100g: '4.80',
    fat_per_100g: '3.50',
};
const input: RecipeInput = {
    name: 'Oat bowl',
    description: 'Mix well.',
    servings: 2,
    ingredients: [
        { product_id: 1, quantity_g: '100.000' },
        { product_id: 2, quantity_g: '250.000' },
    ],
};
function recipe(id = 1, values = input): Recipe {
    const ingredients = values.ingredients.map((line) => ({
        ...line,
        product: line.product_id === 1 ? oats : milk,
        quantity_g: Number(line.quantity_g).toFixed(3),
    }));
    const nutrition = previewNutrition(ingredients, String(values.servings));
    if (!nutrition) throw new Error('Invalid fixture');
    return { ...values, id, ingredients, nutrition, created_at: null, updated_at: null };
}
function json(body: unknown, status = 200): Response {
    return new Response(JSON.stringify(body), { status });
}
let wrapper: VueWrapper | undefined;
let signedIn: AuthUser | null;
let recipes: Recipe[];
let failure: { method: string; status: number; body: unknown } | undefined;
let hold: { method: string; response: Promise<Response> } | undefined;

async function mountApp() {
    const pinia = createPinia();
    const router = createRouter({ history: createMemoryHistory(), routes });
    installAuthenticationGuard(router, pinia);
    await router.push('/recipes');
    wrapper = mount(App, { attachTo: document.body, global: { plugins: [pinia, router] } });
    await flushPromises();
    return { wrapper, router };
}
function button(page: VueWrapper, label: string) {
    const found = page.findAll('button').find((item) => item.text() === label);
    if (!found) throw new Error(`Missing button ${label}`);
    return found;
}
async function click(page: VueWrapper, label: string) {
    await button(page, label).trigger('click');
    await flushPromises();
}
async function add(page: VueWrapper, id: number) {
    await page.get('#ingredient-product').setValue(String(id));
    await click(page, 'Add ingredient');
}
function mutations(method: string) {
    return vi
        .mocked(fetch)
        .mock.calls.filter(
            ([url, options]) =>
                String(url).startsWith('/api/recipes') && options?.method === method,
        );
}
const originalShowModal = Object.getOwnPropertyDescriptor(HTMLDialogElement.prototype, 'showModal');
const originalClose = Object.getOwnPropertyDescriptor(HTMLDialogElement.prototype, 'close');
beforeAll(() => {
    Object.defineProperties(HTMLDialogElement.prototype, {
        showModal: {
            configurable: true,
            value(this: HTMLDialogElement) {
                this.setAttribute('open', '');
            },
        },
        close: {
            configurable: true,
            value(this: HTMLDialogElement) {
                this.removeAttribute('open');
            },
        },
    });
});
afterAll(() => {
    if (originalShowModal)
        Object.defineProperty(HTMLDialogElement.prototype, 'showModal', originalShowModal);
    else Reflect.deleteProperty(HTMLDialogElement.prototype, 'showModal');
    if (originalClose) Object.defineProperty(HTMLDialogElement.prototype, 'close', originalClose);
    else Reflect.deleteProperty(HTMLDialogElement.prototype, 'close');
});
beforeEach(() => {
    signedIn = user;
    recipes = [recipe()];
    failure = undefined;
    hold = undefined;
    localStorage.clear();
    document.cookie = 'XSRF-TOKEN=recipe%2Bcsrf; path=/';
    vi.stubGlobal(
        'fetch',
        vi.fn(async (path: string, options?: RequestInit) => {
            const method = options?.method ?? 'GET';
            if (path === '/api/auth/session') return json({ user: signedIn });
            if (path.startsWith('/api/products')) {
                const params = new URL(path, 'http://localhost').searchParams;
                const page = Number(params.get('page'));
                const term = params.get('search')?.toLowerCase() ?? '';
                const products = [oats, milk].filter((p) => p.name.toLowerCase().includes(term));
                return json({
                    data: products.slice(page - 1, page),
                    meta: {
                        current_page: page,
                        last_page: Math.max(1, products.length),
                        total: products.length,
                    },
                });
            }
            if (!path.startsWith('/api/recipes')) throw new Error('Unexpected request');
            if (hold?.method === method) return hold.response;
            if (failure?.method === method) {
                if (failure.status === 401) signedIn = null;
                return failure.body === null
                    ? new Response('', { status: failure.status })
                    : json(failure.body, failure.status);
            }
            const id = Number(path.split('/').at(-1));
            if (method === 'GET' && path.includes('?')) {
                const page = Number(new URL(path, 'http://localhost').searchParams.get('page'));
                return json({
                    data: recipes.slice(page - 1, page),
                    meta: {
                        current_page: page,
                        last_page: Math.max(1, recipes.length),
                        total: recipes.length,
                    },
                });
            }
            if (method === 'GET') return json({ data: recipes.find((r) => r.id === id) });
            if (method === 'DELETE') {
                recipes = recipes.filter((r) => r.id !== id);
                return new Response(null, { status: 204 });
            }
            const body: unknown = JSON.parse(String(options?.body));
            // The request contract is asserted separately; the fixture returns a fresh resource.
            if (!isRecord(body)) throw new Error('Missing recipe body');
            const saved = recipe(method === 'POST' ? recipes.length + 1 : id);
            saved.name = String(body.name);
            if (method === 'POST') recipes.push(saved);
            else recipes = recipes.map((r) => (r.id === id ? saved : r));
            return json({ data: saved }, method === 'POST' ? 201 : 200);
        }),
    );
});
afterEach(() => {
    wrapper?.unmount();
    wrapper = undefined;
    vi.unstubAllGlobals();
    document.cookie = 'XSRF-TOKEN=; Max-Age=0; path=/';
});

describe('Recipe management', () => {
    it('lists server nutrition, servings and authenticated navigation and refreshes details from the API', async () => {
        const { wrapper } = await mountApp();
        expect(document.title).toBe('Recipes | Mealplaner');
        expect(wrapper.get('nav[aria-label="Main navigation"]').text()).toContain('Recipes');
        expect(wrapper.text()).toContain('2 servings');
        for (const value of [
            '527.10 kcal',
            '21.70 g',
            '72.00 g',
            '15.25 g',
            '263.55 kcal',
            '10.85 g',
            '36.00 g',
            '7.63 g',
        ])
            expect(wrapper.text()).toContain(value);
        recipes[0] = {
            ...recipe(),
            description: 'Fresh instructions',
            nutrition: {
                ...recipe().nutrition,
                total: { calories: '999.00', protein: '1.00', carbohydrates: '2.00', fat: '3.00' },
            },
        };
        await click(wrapper, 'View');
        const detail = wrapper.get('[aria-labelledby="recipe-detail-heading"]');
        expect(detail.text()).toContain('Fresh instructions');
        expect(detail.text()).toContain('999.00 kcal');
        expect(detail.text()).toContain('Milk — 250.000 g');
        expect(document.activeElement?.id).toBe('recipe-detail-heading');
        expect(fetch).toHaveBeenCalledWith(
            '/api/recipes/1',
            expect.objectContaining({
                method: 'GET',
                cache: 'no-store',
                credentials: 'same-origin',
            }),
        );
        await click(wrapper, 'Close details');
        expect(document.activeElement?.id).toBe('recipes-heading');
    });
    it('redirects guests without requesting recipes', async () => {
        signedIn = null;
        const { router } = await mountApp();
        expect(router.currentRoute.value.name).toBe('login');
        expect(mutations('GET')).toHaveLength(0);
    });
    it('shows loading, empty and recoverable list failure states', async () => {
        let resolve: ((response: Response) => void) | undefined;
        hold = {
            method: 'GET',
            response: new Promise((done) => {
                resolve = done;
            }),
        };
        const { wrapper } = await mountApp();
        expect(wrapper.text()).toContain('Loading recipes…');
        resolve?.(json({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } }));
        await flushPromises();
        expect(wrapper.text()).toContain('No recipes yet');
        hold = undefined;
        await click(wrapper, 'Add recipe');
        await click(wrapper, 'Cancel');
        wrapper.unmount();
        failure = { method: 'GET', status: 500, body: {} };
        const next = await mountApp();
        expect(next.wrapper.text()).toContain('Unable to complete');
        failure = undefined;
        await click(next.wrapper, 'Retry loading recipes');
        expect(next.wrapper.text()).toContain('Oat bowl');
    });
    it('creates with multiple ingredients, paginates and searches products, and updates previews without reloading', async () => {
        const { wrapper } = await mountApp();
        await click(wrapper, 'Add recipe');
        expect(document.activeElement?.id).toBe('recipe-name');
        await wrapper.get('#recipe-name').setValue('Breakfast');
        await wrapper.get('#recipe-description').setValue(' Stir. ');
        await wrapper.get('#recipe-servings').setValue('2');
        await add(wrapper, 1);
        expect(wrapper.get('[aria-label="Nutrition preview"]').text()).toContain('183.55 kcal');
        expect(wrapper.get('option[value="1"]').attributes('disabled')).toBeDefined();
        await click(wrapper, 'Next products');
        await add(wrapper, 2);
        await wrapper.get('#ingredient-quantity-2').setValue('250');
        const preview = () => wrapper.get('[aria-label="Nutrition preview"]').text();
        expect(preview()).toContain('527.10 kcal');
        expect(preview()).toContain('7.63 g');
        await wrapper.get('#recipe-servings').setValue('1');
        expect(preview().match(/527.10 kcal/g)).toHaveLength(2);
        await wrapper.get('#recipe-servings').setValue('2');
        await wrapper.get('#ingredient-quantity-1').setValue('50');
        expect(preview()).toContain('343.55 kcal');
        await wrapper.get('[aria-label="Remove Oats"]').trigger('click');
        expect(wrapper.find('#ingredient-quantity-1').exists()).toBe(false);
        expect(preview()).toContain('160.00 kcal');
        await wrapper.get('#ingredient-search').setValue('Oats');
        await click(wrapper, 'Search products');
        await add(wrapper, 1);
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        const mutation = mutations('POST')[0];
        expect(mutation?.[1]).toMatchObject({
            credentials: 'same-origin',
            headers: { 'X-XSRF-TOKEN': 'recipe+csrf' },
        });
        expect(JSON.parse(String(mutation?.[1]?.body))).toEqual({
            name: 'Breakfast',
            description: 'Stir.',
            servings: 2,
            ingredients: [
                { product_id: 2, quantity_g: '250' },
                { product_id: 1, quantity_g: '100' },
            ],
        });
        expect(wrapper.text()).toContain('Recipe created.');
        expect(wrapper.text()).toContain('Page 2 of 2');
        expect(wrapper.findComponent(RecipeForm).exists()).toBe(false);
    });
    it('edits a freshly loaded recipe and displays authoritative saved nutrition', async () => {
        const { wrapper } = await mountApp();
        await click(wrapper, 'Edit');
        expect(wrapper.get<HTMLInputElement>('#recipe-name').element.value).toBe('Oat bowl');
        expect(wrapper.get<HTMLInputElement>('#ingredient-quantity-2').element.value).toBe(
            '250.000',
        );
        await wrapper.get('#recipe-name').setValue('Updated');
        await wrapper.get('#recipe-servings').setValue('3');
        await wrapper.get('#ingredient-quantity-1').setValue('125.125');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(mutations('PATCH')[0]?.[0]).toBe('/api/recipes/1');
        expect(JSON.parse(String(mutations('PATCH')[0]?.[1]?.body))).toMatchObject({
            servings: 3,
            ingredients: [
                { product_id: 1, quantity_g: '125.125' },
                { product_id: 2, quantity_g: '250.000' },
            ],
        });
        expect(wrapper.text()).toContain('Recipe updated.');
        expect(wrapper.get('[aria-labelledby="recipe-detail-heading"]').text()).toContain(
            '263.55 kcal',
        );
    });
    it('validates required and decimal inputs locally and associates Laravel nested errors with fields', async () => {
        const { wrapper } = await mountApp();
        await click(wrapper, 'Add recipe');
        await wrapper.get('form').trigger('submit');
        expect(wrapper.get('#recipe-name-error').text()).toContain('Enter a recipe name');
        expect(wrapper.get('#ingredients-error').text()).toContain('Add at least one');
        expect(mutations('POST')).toHaveLength(0);
        await wrapper.get('#recipe-name').setValue('Soup');
        await add(wrapper, 1);
        for (const invalid of ['0', '-1', '1e2', '1.0001', '10000000']) {
            await wrapper.get('#ingredient-quantity-1').setValue(invalid);
            await wrapper.get('#recipe-servings').setValue('0');
            await wrapper.get('form').trigger('submit');
            expect(wrapper.get('#ingredient-quantity-1').attributes('aria-invalid')).toBe('true');
            expect(wrapper.get('#recipe-servings-error').text()).toContain('whole serving count');
            expect(wrapper.get('[aria-label="Nutrition preview"]').text()).toContain('Enter valid');
        }
        await wrapper.get('#ingredient-quantity-1').setValue('1.125');
        await wrapper.get('#recipe-servings').setValue('2');
        failure = {
            method: 'POST',
            status: 422,
            body: {
                errors: {
                    name: ['Name rejected.'],
                    description: ['Description rejected.'],
                    servings: ['Servings rejected.'],
                    ingredients: ['Ingredients rejected.'],
                    'ingredients.0.product_id': ['Product unavailable.'],
                    'ingredients.0.quantity_g': ['Quantity rejected.'],
                },
            },
        };
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        for (const error of [
            'Name rejected.',
            'Description rejected.',
            'Servings rejected.',
            'Ingredients rejected.',
            'Product unavailable.',
            'Quantity rejected.',
        ])
            expect(wrapper.text()).toContain(error);
        expect(document.activeElement?.getAttribute('role')).toBe('alert');
        await wrapper.get('[aria-label="Remove Oats"]').trigger('click');
        expect(wrapper.text()).not.toContain('Quantity rejected.');
        expect(wrapper.text()).not.toContain('Product unavailable.');
        expect(wrapper.text()).toContain('Name rejected.');
    });
    it('prevents duplicate saves and preserves the editor after a network error', async () => {
        const { wrapper } = await mountApp();
        await click(wrapper, 'Edit');
        let resolve: ((r: Response) => void) | undefined;
        hold = {
            method: 'PATCH',
            response: new Promise((done) => {
                resolve = done;
            }),
        };
        await wrapper.get('form').trigger('submit');
        await wrapper.get('form').trigger('submit');
        expect(mutations('PATCH')).toHaveLength(1);
        expect(wrapper.get('fieldset').attributes('disabled')).toBeDefined();
        resolve?.(json({}, 500));
        await flushPromises();
        expect(wrapper.findComponent(RecipeForm).exists()).toBe(true);
        expect(wrapper.text()).toContain('Unable to complete');
        hold = undefined;
        vi.mocked(fetch).mockRejectedValueOnce(new Error('Offline'));
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(wrapper.text()).toContain('Unable to reach the server');
    });
    it('requires deletion confirmation, supports cancellation and errors, and repairs the final empty page', async () => {
        recipes.push(recipe(2, { ...input, name: 'Second recipe' }));
        const { wrapper } = await mountApp();
        await click(wrapper, 'Next');
        expect(wrapper.text()).toContain('Page 2 of 2');
        await click(wrapper, 'Delete');
        expect(wrapper.get('dialog').attributes('open')).toBeDefined();
        expect(document.activeElement?.textContent?.trim()).toBe('Keep recipe');
        expect(mutations('DELETE')).toHaveLength(0);
        await click(wrapper, 'Keep recipe');
        expect(wrapper.find('dialog').exists()).toBe(false);
        await click(wrapper, 'Delete');
        failure = { method: 'DELETE', status: 403, body: {} };
        await click(wrapper, 'Delete recipe');
        expect(wrapper.get('dialog').text()).toContain('permission');
        failure = undefined;
        let resolve: ((r: Response) => void) | undefined;
        hold = {
            method: 'DELETE',
            response: new Promise((done) => {
                resolve = done;
            }),
        };
        const confirmButton = button(wrapper, 'Delete recipe');
        await confirmButton.trigger('click');
        await confirmButton.trigger('click');
        expect(mutations('DELETE')).toHaveLength(2);
        await wrapper.get('dialog').trigger('cancel');
        expect(wrapper.find('dialog').exists()).toBe(true);
        recipes = recipes.slice(0, 1);
        hold = undefined;
        resolve?.(new Response(null, { status: 204 }));
        await flushPromises();
        expect(wrapper.text()).toContain('Recipe deleted.');
        expect(wrapper.text()).toContain('Page 1 of 1');
        expect(document.activeElement?.id).toBe('recipes-heading');
    });
    it('handles expired sessions without replaying a mutation and redirects on unauthenticated responses', async () => {
        const { wrapper, router } = await mountApp();
        await click(wrapper, 'Edit');
        failure = { method: 'PATCH', status: 419, body: null };
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(wrapper.text()).toContain('Your session changed');
        expect(mutations('PATCH')).toHaveLength(1);
        expect(wrapper.findComponent(RecipeForm).exists()).toBe(true);
        failure = { method: 'PATCH', status: 401, body: null };
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(router.currentRoute.value.name).toBe('login');
        expect(wrapper.text()).not.toContain('Oat bowl');
    });
    it('shows recoverable product loading and empty-search states', async () => {
        const { wrapper } = await mountApp();
        vi.mocked(fetch).mockRejectedValueOnce(new Error('Offline'));
        await click(wrapper, 'Add recipe');
        expect(wrapper.text()).toContain('Unable to load products');
        await click(wrapper, 'Retry loading products');
        expect(wrapper.get('#ingredient-product').text()).toContain('Oats');
        await wrapper.get('#ingredient-search').setValue('Missing product');
        await wrapper.get('#ingredient-search').trigger('keydown', { key: 'Enter' });
        await flushPromises();
        expect(wrapper.text()).toContain('No products found');
        expect(mutations('POST')).toHaveLength(0);
    });
    it('ignores stale product search results and recipe responses after navigation', async () => {
        const { wrapper, router } = await mountApp();
        let resolve: ((response: Response) => void) | undefined;
        vi.mocked(fetch).mockImplementationOnce(
            () =>
                new Promise((done) => {
                    resolve = done;
                }),
        );
        await click(wrapper, 'Add recipe');
        expect(wrapper.text()).toContain('Loading products…');
        await wrapper.get('#ingredient-search').setValue('Milk');
        await click(wrapper, 'Search products');
        expect(wrapper.get('#ingredient-product').text()).toContain('Milk');
        resolve?.(json({ data: [oats], meta: { current_page: 1, last_page: 1, total: 1 } }));
        await flushPromises();
        expect(wrapper.get('#ingredient-product').text()).not.toContain('Oats');
        await click(wrapper, 'Cancel');
        hold = {
            method: 'GET',
            response: new Promise((done) => {
                resolve = done;
            }),
        };
        await click(wrapper, 'View');
        await router.push('/about');
        resolve?.(json({ data: recipe() }));
        await flushPromises();
        expect(wrapper.text()).not.toContain('Oat bowl');
        expect(wrapper.text()).toContain('About Mealplaner');
    });
    it('limits ingredients to 100 and keeps removal possible at the limit', async () => {
        const full = recipe();
        full.ingredients = Array.from({ length: 100 }, (_, index) => ({
            product_id: index + 1,
            quantity_g: '100.000',
            product: { ...oats, id: index + 1, name: `Ingredient ${index + 1}` },
        }));
        wrapper = mount(RecipeForm, {
            props: { recipe: full, busy: false, errors: {}, message: '' },
        });
        await flushPromises();
        expect(wrapper.get('#ingredient-product').attributes('disabled')).toBeDefined();
        await wrapper.get('[aria-label="Remove Ingredient 100"]').trigger('click');
        expect(wrapper.findAll('.recipe-ingredient')).toHaveLength(99);
        expect(wrapper.get('#ingredient-product').attributes('disabled')).toBeUndefined();
    });
    it('handles a missing detail without opening a stale editor', async () => {
        const { wrapper } = await mountApp();
        failure = { method: 'GET', status: 404, body: {} };
        await click(wrapper, 'Edit');
        expect(wrapper.text()).toContain('no longer available');
        expect(wrapper.findComponent(RecipeForm).exists()).toBe(false);
    });
});

describe('Recipe nutrition and response contracts', () => {
    it('rounds only final totals and divides the unrounded sum with half-up decimal rounding', () => {
        const fractional = {
            product_id: 1,
            quantity_g: '0.029',
            product: { ...oats, calories_per_100g: '100.00' },
        };
        expect(previewNutrition([fractional], '6')).toMatchObject({
            total: { calories: '0.03' },
            per_serving: { calories: '0.00' },
        });
        expect(
            previewNutrition([{ ...fractional, quantity_g: '0.005' }], '1')?.total.calories,
        ).toBe('0.01');
        expect(previewNutrition([fractional, fractional], '1')?.total.calories).toBe('0.06');
        const large = {
            ...fractional,
            quantity_g: '9999999.999',
            product: { ...oats, calories_per_100g: '999999.99' },
        };
        expect(
            previewNutrition(
                Array.from({ length: 100 }, () => large),
                '1',
            )?.total.calories,
        ).toBe('9999999899000.00');
        expect(previewNutrition([], '1')?.total.calories).toBe('0.00');
        expect(previewNutrition([], '1.5')).toBeNull();
    });
    it('labels every nutrient and unit in total and per-serving groups', () => {
        wrapper = mount(RecipeNutrition, { props: { nutrition: recipe().nutrition } });
        expect(wrapper.findAll('h3').map((node) => node.text())).toEqual([
            'Total recipe',
            'Per serving',
        ]);
        expect(wrapper.findAll('dt').map((node) => node.text())).toEqual([
            'Calories',
            'Protein',
            'Carbohydrates',
            'Fat',
            'Calories',
            'Protein',
            'Carbohydrates',
            'Fat',
        ]);
        expect(wrapper.text()).toContain('7.63 g');
    });
    it('rejects malformed list, detail and mutation responses rather than showing false success', async () => {
        vi.mocked(fetch).mockResolvedValue(
            json({ data: [], meta: { current_page: 1, last_page: 0, total: 0 } }),
        );
        await expect(listRecipes()).rejects.toThrow('Unexpected recipe list');
        vi.mocked(fetch).mockResolvedValue(
            json({ data: { ...recipe(), nutrition: { total: {} } } }),
        );
        await expect(getRecipe(1)).rejects.toThrow('Unexpected recipe response');
        await expect(saveRecipe(input)).rejects.toThrow('Unexpected recipe response');
        vi.mocked(fetch).mockResolvedValue(new Response('', { status: 423 }));
        await expect(deleteRecipe(1)).rejects.toMatchObject({ status: 423 });
    });
});
