<script setup lang="ts">
import { ref } from 'vue';

defineOptions({ inheritAttrs: false });
defineProps<{ src: string | null }>();

const failedSource = ref<string | null>(null);
</script>

<template>
    <img
        v-if="src && failedSource !== src"
        :key="src"
        v-bind="$attrs"
        :src="src"
        @error="failedSource = src"
    />
    <slot v-else>
        <span>暫無商品圖片</span>
    </slot>
</template>
