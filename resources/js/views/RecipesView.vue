<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import DeleteResourceDialog from '../components/DeleteResourceDialog.vue';
import RecipeForm from '../components/RecipeForm.vue';
import RecipeNutrition from '../components/RecipeNutrition.vue';
import { ApiError } from '../lib/api';
import {
    deleteRecipe,
    getRecipe,
    listRecipes,
    saveRecipe,
    type Recipe,
    type RecipeInput,
} from '../lib/recipes';
import { useAuthStore } from '../stores/auth';

const router = useRouter();
const auth = useAuthStore();
const recipes = ref<Recipe[]>([]);
const page = ref(1);
const lastPage = ref(1);
const total = ref(0);
const loading = ref(false);
const pending = ref(false);
const loadError = ref('');
const actionError = ref('');
const success = ref('');
const formOpen = ref(false);
const editing = ref<Recipe | null>(null);
const viewing = ref<Recipe | null>(null);
const formErrors = ref<Record<string, string[]>>({});
const formMessage = ref('');
const deleting = ref<Recipe | null>(null);
const deleteError = ref('');
const heading = ref<HTMLElement>();
const detailHeading = ref<HTMLElement>();
let active = true;
let generation = 0;
const current = (request: number): boolean => active && request === generation;
onMounted(() => void loadPage());
onBeforeUnmount(() => {
    active = false;
    generation++;
});
watch(
    () => auth.user?.id,
    (id, previous) => {
        if (id === previous) return;
        generation++;
        recipes.value = [];
        total.value = 0;
        formOpen.value = false;
        editing.value = null;
        viewing.value = null;
        deleting.value = null;
        void router.replace({ name: id ? 'account' : 'login' });
    },
);
async function errorMessage(error: unknown): Promise<string> {
    if (!(error instanceof ApiError))
        return 'Unable to reach the server or read its response. Refresh recipes before retrying a change.';
    if (error.status === 401) {
        auth.user = null;
        auth.initialized = false;
        await router.replace({ name: 'login' });
    } else if (error.status === 419) {
        await auth.loadSession(true).catch(() => undefined);
    }
    return error.message;
}
async function pickerFailure(error: unknown): Promise<void> {
    if (error instanceof ApiError && [401, 419].includes(error.status))
        formMessage.value = await errorMessage(error);
}
async function loadPage(target = page.value): Promise<boolean> {
    const request = ++generation;
    loading.value = true;
    loadError.value = '';
    recipes.value = [];
    try {
        const result = await listRecipes(target);
        if (!current(request)) return false;
        if (result.page > result.lastPage) return await loadPage(result.lastPage);
        recipes.value = result.recipes;
        page.value = result.page;
        lastPage.value = result.lastPage;
        total.value = result.total;
        return true;
    } catch (error: unknown) {
        if (current(request)) loadError.value = await errorMessage(error);
        return false;
    } finally {
        if (current(request)) loading.value = false;
    }
}
function openCreate(): void {
    editing.value = null;
    viewing.value = null;
    formErrors.value = {};
    formMessage.value = '';
    actionError.value = '';
    success.value = '';
    formOpen.value = true;
}
async function openRecipe(recipe: Recipe, edit = false): Promise<void> {
    if (pending.value || loading.value || formOpen.value) return;
    const request = generation;
    pending.value = true;
    actionError.value = '';
    success.value = '';
    try {
        const fresh = await getRecipe(recipe.id);
        if (!current(request)) return;
        if (edit) {
            editing.value = fresh;
            viewing.value = null;
            formErrors.value = {};
            formMessage.value = '';
            formOpen.value = true;
        } else {
            viewing.value = fresh;
            await nextTick();
            detailHeading.value?.focus();
        }
    } catch (error: unknown) {
        if (current(request)) actionError.value = await errorMessage(error);
    } finally {
        pending.value = false;
    }
}
async function focusHeading(): Promise<void> {
    await nextTick();
    heading.value?.focus();
}
async function closeEditor(): Promise<void> {
    formOpen.value = false;
    editing.value = null;
    await focusHeading();
}
async function closeDetails(): Promise<void> {
    viewing.value = null;
    await focusHeading();
}
async function submit(input: RecipeInput): Promise<void> {
    if (pending.value) return;
    const request = generation;
    pending.value = true;
    formErrors.value = {};
    formMessage.value = '';
    const creating = editing.value === null;
    try {
        const saved = await saveRecipe(input, editing.value?.id);
        if (!current(request)) return;
        await closeEditor();
        viewing.value = saved;
        success.value = creating ? 'Recipe created.' : 'Recipe updated.';
        const refreshed = await loadPage(creating ? 1 : page.value);
        if (creating && refreshed && lastPage.value > 1) await loadPage(lastPage.value);
        await nextTick();
        detailHeading.value?.focus();
    } catch (error: unknown) {
        if (!current(request)) return;
        formErrors.value = error instanceof ApiError ? error.errors : {};
        formMessage.value = await errorMessage(error);
    } finally {
        pending.value = false;
    }
}
function openDelete(recipe: Recipe): void {
    success.value = '';
    actionError.value = '';
    deleteError.value = '';
    deleting.value = recipe;
}
async function confirmDelete(): Promise<void> {
    if (pending.value || !deleting.value) return;
    const request = generation;
    pending.value = true;
    deleteError.value = '';
    try {
        await deleteRecipe(deleting.value.id);
        if (!current(request)) return;
        if (viewing.value?.id === deleting.value.id) viewing.value = null;
        deleting.value = null;
        success.value = 'Recipe deleted.';
        await loadPage();
        await focusHeading();
    } catch (error: unknown) {
        if (current(request)) deleteError.value = await errorMessage(error);
    } finally {
        pending.value = false;
    }
}
</script>

<template>
    <section class="products-view" aria-labelledby="recipes-heading">
        <div class="products-header">
            <div>
                <h1 id="recipes-heading" ref="heading" tabindex="-1">Recipes</h1>
                <p>Combine your products into recipes and see nutrition for every serving.</p>
            </div>
            <button
                class="primary-button"
                type="button"
                :disabled="loading || pending || formOpen"
                @click="openCreate"
            >
                Add recipe
            </button>
        </div>
        <p v-if="success" class="notice" role="status">{{ success }}</p>
        <p v-if="actionError" class="notice" role="alert">{{ actionError }}</p>
        <p v-if="pending && !formOpen && !deleting" class="notice" role="status">Loading recipe…</p>
        <RecipeForm
            v-if="formOpen"
            :key="editing?.id ?? 'new'"
            :recipe="editing"
            :busy="pending"
            :errors="formErrors"
            :message="formMessage"
            @save="submit"
            @cancel="closeEditor"
            @failure="pickerFailure"
        />
        <section v-if="viewing" class="product-editor" aria-labelledby="recipe-detail-heading">
            <h2 id="recipe-detail-heading" ref="detailHeading" tabindex="-1">{{ viewing.name }}</h2>
            <p class="recipe-description">{{ viewing.description }}</p>
            <p>{{ viewing.servings }} {{ viewing.servings === 1 ? 'serving' : 'servings' }}</p>
            <h3 class="nutrition-label">Ingredients</h3>
            <ul>
                <li v-for="line in viewing.ingredients" :key="line.product_id">
                    {{ line.product.name
                    }}{{ line.product.brand ? ` · ${line.product.brand}` : '' }} —
                    {{ line.quantity_g }} g
                </li>
            </ul>
            <p v-if="!viewing.ingredients.length" class="field-help">
                No ingredients. Edit this recipe to add products.
            </p>
            <RecipeNutrition :nutrition="viewing.nutrition" />
            <div class="product-actions">
                <button
                    class="secondary-button"
                    type="button"
                    :disabled="pending || loading"
                    @click="openRecipe(viewing, true)"
                >
                    Edit recipe
                </button>
                <button
                    class="secondary-button"
                    type="button"
                    :disabled="pending || loading"
                    @click="closeDetails"
                >
                    Close details
                </button>
            </div>
        </section>
        <div :aria-busy="loading">
            <p v-if="loading" class="notice" role="status">Loading recipes…</p>
            <div v-else-if="loadError" class="notice" role="alert">
                <p>{{ loadError }}</p>
                <button
                    class="secondary-button"
                    type="button"
                    :disabled="pending || formOpen"
                    @click="loadPage()"
                >
                    Retry loading recipes
                </button>
            </div>
            <p v-else-if="!recipes.length" class="empty-products">
                No recipes yet. Add your first recipe to get started.
            </p>
            <ul v-else class="product-list" aria-label="Your recipes">
                <li v-for="recipe in recipes" :key="recipe.id" class="product-card">
                    <h2>{{ recipe.name }}</h2>
                    <p>
                        {{ recipe.servings }} {{ recipe.servings === 1 ? 'serving' : 'servings' }}
                    </p>
                    <RecipeNutrition :nutrition="recipe.nutrition" />
                    <div class="product-actions">
                        <button
                            class="secondary-button"
                            type="button"
                            :aria-label="`View ${recipe.name}`"
                            :disabled="pending || loading || formOpen"
                            @click="openRecipe(recipe)"
                        >
                            View
                        </button>
                        <button
                            class="secondary-button"
                            type="button"
                            :aria-label="`Edit ${recipe.name}`"
                            :disabled="pending || loading || formOpen"
                            @click="openRecipe(recipe, true)"
                        >
                            Edit
                        </button>
                        <button
                            class="secondary-button"
                            type="button"
                            :aria-label="`Delete ${recipe.name}`"
                            :disabled="pending || loading || formOpen"
                            @click="openDelete(recipe)"
                        >
                            Delete
                        </button>
                    </div>
                </li>
            </ul>
        </div>
        <nav
            v-if="!loadError && total > 0"
            class="product-pagination product-actions"
            aria-label="Recipe pagination"
        >
            <button
                class="secondary-button"
                type="button"
                :disabled="page <= 1 || loading || pending || formOpen"
                @click="loadPage(page - 1)"
            >
                Previous
            </button>
            <p role="status">Page {{ page }} of {{ lastPage }} · {{ total }} recipes</p>
            <button
                class="secondary-button"
                type="button"
                :disabled="page >= lastPage || loading || pending || formOpen"
                @click="loadPage(page + 1)"
            >
                Next
            </button>
        </nav>
        <DeleteResourceDialog
            v-if="deleting"
            :name="deleting.name"
            resource="recipe"
            :busy="pending"
            :error="deleteError"
            @confirm="confirmDelete"
            @cancel="deleting = null"
        />
    </section>
</template>
