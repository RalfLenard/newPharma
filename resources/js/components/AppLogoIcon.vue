<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();

const logo = '/images/Picture2.png';
</script>

<template>
    <img
        :src="logo"
        alt="Logo"
        class="object-contain"
        :class="className"
        v-bind="$attrs"
    />
</template>