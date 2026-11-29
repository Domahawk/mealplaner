<script setup lang="ts">
import type { Product } from '../lib/products';
import DeleteResourceDialog from './DeleteResourceDialog.vue';
defineProps<{ product: Product; busy: boolean; error: string }>();
const emit = defineEmits<{ confirm: []; cancel: [] }>();
</script>

<template>
    <DeleteResourceDialog
        :name="product.name"
        resource="product"
        :busy="busy"
        :error="error"
        @confirm="emit('confirm')"
        @cancel="emit('cancel')"
    />
</template>
