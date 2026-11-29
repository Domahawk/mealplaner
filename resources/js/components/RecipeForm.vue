<script setup lang="ts">
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue';
import type { Product } from '../lib/products';
import {
    previewNutrition,
    validQuantity,
    validServings,
    type Recipe,
    type RecipeInput,
} from '../lib/recipes';
import RecipeNutrition from './RecipeNutrition.vue';
import RecipeProductPicker from './RecipeProductPicker.vue';

const props = defineProps<{
    recipe: Recipe | null;
    busy: boolean;
    errors: Record<string, string[]>;
    message: string;
}>();
const emit = defineEmits<{ save: [input: RecipeInput]; cancel: []; failure: [error: unknown] }>();
const fields = reactive({
    name: props.recipe?.name ?? '',
    description: props.recipe?.description ?? '',
    servings: String(props.recipe?.servings ?? 1),
    ingredients: props.recipe?.ingredients.map((line) => ({ ...line })) ?? [],
});
const localErrors = ref<Record<string, string[]>>({});
const ignoreIngredientErrors = ref(false);
const errors = computed(() => ({
    ...Object.fromEntries(
        Object.entries(props.errors).filter(
            ([key]) => !ignoreIngredientErrors.value || !key.startsWith('ingredients'),
        ),
    ),
    ...localErrors.value,
}));
const nutrition = computed(() => previewNutrition(fields.ingredients, fields.servings));
const nameInput = ref<HTMLInputElement>();
const form = ref<HTMLFormElement>();
const summary = ref<HTMLElement>();
const ingredientStatus = ref('');
onMounted(() => nameInput.value?.focus());
watch(
    () => props.errors,
    () => {
        ignoreIngredientErrors.value = false;
    },
);
watch(
    () => props.message,
    async (value) => {
        if (value) {
            await nextTick();
            summary.value?.focus();
        }
    },
);
function clearIngredientErrors(): void {
    // Index-based server errors no longer identify the same rows after a removal.
    localErrors.value = Object.fromEntries(
        Object.entries(localErrors.value).filter(([key]) => !key.startsWith('ingredients')),
    );
    ignoreIngredientErrors.value = true;
}
async function addIngredient(product: Product): Promise<void> {
    if (
        props.busy ||
        fields.ingredients.length >= 100 ||
        fields.ingredients.some((line) => line.product_id === product.id)
    )
        return;
    clearIngredientErrors();
    fields.ingredients.push({ product_id: product.id, quantity_g: '100', product });
    ingredientStatus.value = `${product.name} added.`;
    await nextTick();
    form.value?.querySelector<HTMLInputElement>(`#ingredient-quantity-${product.id}`)?.focus();
}
async function removeIngredient(index: number): Promise<void> {
    if (props.busy) return;
    const line = fields.ingredients[index];
    if (!line) return;
    clearIngredientErrors();
    fields.ingredients.splice(index, 1);
    ingredientStatus.value = `${line.product.name} removed.`;
    await nextTick();
    const next = fields.ingredients[Math.min(index, fields.ingredients.length - 1)];
    const target = next ? `#ingredient-quantity-${next.product_id}` : '#ingredient-product';
    form.value?.querySelector<HTMLElement>(target)?.focus();
}
async function submit(): Promise<void> {
    if (props.busy) return;
    localErrors.value = {};
    if (!fields.name.trim() || [...fields.name.trim()].length > 255 || fields.name.includes('\0'))
        localErrors.value.name = ['Enter a recipe name of up to 255 characters.'];
    if (fields.description.includes('\0'))
        localErrors.value.description = ['Remove invalid characters from the description.'];
    if (!validServings(fields.servings.trim()))
        localErrors.value.servings = ['Enter a whole serving count from 1 to 2147483647.'];
    if (!fields.ingredients.length)
        localErrors.value.ingredients = ['Add at least one ingredient.'];
    fields.ingredients.forEach((line, index) => {
        if (!validQuantity(line.quantity_g.trim()))
            localErrors.value[`ingredients.${index}.quantity_g`] = [
                'Enter positive grams up to 9999999.999 with up to 3 decimal places.',
            ];
    });
    if (Object.keys(localErrors.value).length) {
        await nextTick();
        summary.value?.focus();
        return;
    }
    emit('save', {
        name: fields.name.trim(),
        description: fields.description.trim() || null,
        servings: Number(fields.servings),
        ingredients: fields.ingredients.map((line) => ({
            product_id: line.product_id,
            quantity_g: line.quantity_g.trim(),
        })),
    });
}
</script>

<template>
    <section class="product-editor" aria-labelledby="recipe-form-title">
        <h2 id="recipe-form-title">{{ recipe ? 'Edit recipe' : 'Add recipe' }}</h2>
        <form
            ref="form"
            class="product-form recipe-form"
            novalidate
            :aria-busy="busy"
            @submit.prevent="submit"
        >
            <div ref="summary" tabindex="-1" role="alert" class="form-error">
                <p v-if="message || Object.keys(localErrors).length">
                    {{ message || 'Please check the highlighted fields.' }}
                </p>
            </div>
            <fieldset :disabled="busy">
                <legend class="visually-hidden">Recipe details and ingredients</legend>
                <div class="form-field">
                    <label for="recipe-name">Name</label>
                    <input
                        id="recipe-name"
                        ref="nameInput"
                        v-model="fields.name"
                        name="name"
                        required
                        maxlength="255"
                        :aria-invalid="Boolean(errors.name?.length)"
                        aria-describedby="recipe-name-error"
                    />
                    <p id="recipe-name-error" class="field-error">{{ errors.name?.[0] }}</p>
                </div>
                <div class="form-field">
                    <label for="recipe-description">Description / instructions (optional)</label>
                    <textarea
                        id="recipe-description"
                        v-model="fields.description"
                        name="description"
                        rows="3"
                        :aria-invalid="Boolean(errors.description?.length)"
                        aria-describedby="recipe-description-error"
                    />
                    <p id="recipe-description-error" class="field-error">
                        {{ errors.description?.[0] }}
                    </p>
                </div>
                <div class="form-field">
                    <label for="recipe-servings">Servings</label>
                    <input
                        id="recipe-servings"
                        v-model="fields.servings"
                        name="servings"
                        inputmode="numeric"
                        required
                        :aria-invalid="Boolean(errors.servings?.length)"
                        aria-describedby="recipe-servings-error"
                    />
                    <p id="recipe-servings-error" class="field-error">{{ errors.servings?.[0] }}</p>
                </div>
                <h3>Ingredients</h3>
                <p id="ingredient-help" class="field-help">
                    Add 1–100 different products. Quantities are grams, with up to 3 decimal places.
                </p>
                <p id="ingredients-error" class="field-error">{{ errors.ingredients?.[0] }}</p>
                <ol
                    class="recipe-ingredients"
                    aria-label="Recipe ingredients"
                    aria-describedby="ingredient-help ingredients-error"
                >
                    <li
                        v-for="(line, index) in fields.ingredients"
                        :key="line.product_id"
                        class="recipe-ingredient"
                    >
                        <div class="form-field">
                            <label :for="`ingredient-quantity-${line.product_id}`"
                                >{{ line.product.name
                                }}{{ line.product.brand ? ` · ${line.product.brand}` : '' }} —
                                quantity (g)</label
                            >
                            <input
                                :id="`ingredient-quantity-${line.product_id}`"
                                v-model="line.quantity_g"
                                :name="`ingredients.${index}.quantity_g`"
                                inputmode="decimal"
                                required
                                :aria-invalid="
                                    Boolean(
                                        errors[`ingredients.${index}.quantity_g`]?.length ||
                                        errors[`ingredients.${index}.product_id`]?.length ||
                                        errors[`ingredients.${index}`]?.length,
                                    )
                                "
                                :aria-describedby="`ingredient-help ingredient-error-${line.product_id}`"
                            />
                            <div :id="`ingredient-error-${line.product_id}`" class="field-error">
                                <p
                                    v-for="key in [
                                        `ingredients.${index}`,
                                        `ingredients.${index}.product_id`,
                                        `ingredients.${index}.quantity_g`,
                                    ]"
                                    :key="key"
                                >
                                    {{ errors[key]?.[0] }}
                                </p>
                            </div>
                        </div>
                        <button
                            class="secondary-button"
                            type="button"
                            :aria-label="`Remove ${line.product.name}`"
                            @click="removeIngredient(index)"
                        >
                            Remove
                        </button>
                    </li>
                </ol>
                <p role="status" class="field-help">{{ ingredientStatus }}</p>
                <RecipeProductPicker
                    :selected-ids="fields.ingredients.map((line) => line.product_id)"
                    :busy="busy"
                    @add="addIngredient"
                    @failure="emit('failure', $event)"
                />
            </fieldset>
            <section aria-label="Nutrition preview" aria-live="polite" aria-atomic="true">
                <h3>Nutrition preview</h3>
                <p class="field-help">
                    Calculated from product nutrition. Saved values are calculated by the server.
                </p>
                <RecipeNutrition v-if="nutrition" :nutrition="nutrition" />
                <p v-else class="field-help">
                    Enter valid servings and ingredient quantities to preview nutrition.
                </p>
            </section>
            <div class="product-actions">
                <button class="primary-button" type="submit" :disabled="busy">
                    {{ busy ? 'Saving…' : recipe ? 'Save changes' : 'Create recipe' }}
                </button>
                <button
                    class="secondary-button"
                    type="button"
                    :disabled="busy"
                    @click="emit('cancel')"
                >
                    Cancel
                </button>
            </div>
        </form>
    </section>
</template>
