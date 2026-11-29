<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { emptyProductFilters, listProducts, type Product } from '../lib/products';

const props = defineProps<{ selectedIds: number[]; busy: boolean }>();
const emit = defineEmits<{ add: [product: Product]; failure: [error: unknown] }>();
const search = ref('');
const appliedSearch = ref('');
const products = ref<Product[]>([]);
const selected = ref('');
const page = ref(1);
const lastPage = ref(1);
const loading = ref(false);
const error = ref('');
let sequence = 0;
onBeforeUnmount(() => sequence++);
onMounted(() => void load(1));

async function load(target: number, term = appliedSearch.value): Promise<void> {
    const request = ++sequence;
    loading.value = true;
    error.value = '';
    selected.value = '';
    products.value = [];
    appliedSearch.value = term;
    try {
        const result = await listProducts(target, { ...emptyProductFilters(), search: term });
        if (request !== sequence) return;
        products.value = result.products;
        page.value = result.page;
        lastPage.value = result.lastPage;
    } catch (failure: unknown) {
        if (request !== sequence) return;
        error.value = 'Unable to load products. Try again.';
        emit('failure', failure);
    } finally {
        if (request === sequence) loading.value = false;
    }
}
function add(): void {
    const product = products.value.find((item) => item.id === Number(selected.value));
    if (
        !product ||
        props.busy ||
        props.selectedIds.includes(product.id) ||
        props.selectedIds.length >= 100
    )
        return;
    emit('add', product);
    selected.value = '';
}
</script>

<template>
    <div class="recipe-picker" :aria-busy="loading">
        <div class="form-field">
            <label for="ingredient-search">Search products by name or brand</label>
            <div class="product-actions">
                <input
                    id="ingredient-search"
                    v-model="search"
                    type="search"
                    :disabled="busy"
                    @keydown.enter.prevent="load(1, search.trim())"
                />
                <button
                    class="secondary-button"
                    type="button"
                    :disabled="busy"
                    @click="load(1, search.trim())"
                >
                    Search products
                </button>
            </div>
        </div>
        <p v-if="loading" role="status">Loading products…</p>
        <div v-else-if="error" role="alert">
            <p>{{ error }}</p>
            <button class="secondary-button" type="button" :disabled="busy" @click="load(page)">
                Retry loading products
            </button>
        </div>
        <template v-else>
            <p v-if="!products.length" role="status">
                No products found. Add products on the Products page or try another search.
            </p>
            <div v-else class="form-field">
                <label for="ingredient-product">Product to add</label>
                <select
                    id="ingredient-product"
                    v-model="selected"
                    :disabled="busy || selectedIds.length >= 100"
                >
                    <option value="">Select a product</option>
                    <option
                        v-for="product in products"
                        :key="product.id"
                        :value="String(product.id)"
                        :disabled="selectedIds.includes(product.id)"
                    >
                        {{ product.name }}{{ product.brand ? ` · ${product.brand}` : ''
                        }}{{ selectedIds.includes(product.id) ? ' (already added)' : '' }}
                    </option>
                </select>
                <button
                    class="secondary-button"
                    type="button"
                    :disabled="busy || !selected || selectedIds.length >= 100"
                    @click="add"
                >
                    Add ingredient
                </button>
            </div>
            <nav
                v-if="lastPage > 1"
                class="product-pagination product-actions"
                aria-label="Ingredient product pages"
            >
                <button
                    class="secondary-button"
                    type="button"
                    :disabled="busy || page <= 1"
                    @click="load(page - 1)"
                >
                    Previous products
                </button>
                <p role="status">Product page {{ page }} of {{ lastPage }}</p>
                <button
                    class="secondary-button"
                    type="button"
                    :disabled="busy || page >= lastPage"
                    @click="load(page + 1)"
                >
                    Next products
                </button>
            </nav>
        </template>
    </div>
</template>
