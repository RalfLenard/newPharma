<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

const name = usePage().props.name;
</script>

<template>
    <div
        class="flex size-10 shrink-0 items-center justify-center group-data-[collapsible=icon]:size-8"
    >
        <AppLogoIcon class="size-full" />
    </div>
    <div class="ml-1 grid flex-1 text-left">
        <span class="truncate text-base leading-tight font-semibold">{{
            name
        }}</span>
    </div>
</template>