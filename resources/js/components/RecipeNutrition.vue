<script setup lang="ts">
import { nutrients, type RecipeNutrition } from '../lib/recipes';
defineProps<{ nutrition: RecipeNutrition }>();
</script>

<template>
    <div class="recipe-nutrition">
        <div v-for="group in ['total', 'per_serving'] as const" :key="group">
            <h3 class="nutrition-label">
                {{ group === 'total' ? 'Total recipe' : 'Per serving' }}
            </h3>
            <dl class="product-nutrition">
                <div v-for="nutrient in nutrients" :key="nutrient.key">
                    <dt>{{ nutrient.label }}</dt>
                    <dd>{{ nutrition[group][nutrient.key] }} {{ nutrient.unit }}</dd>
                </div>
            </dl>
        </div>
    </div>
</template>
