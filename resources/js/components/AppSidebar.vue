<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeftRight, BookOpen, FolderGit2, LayoutGrid, Package, Pill, PackageCheck, ShoppingBag, ReceiptText, ClipboardList, HandIcon, List } from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },

    {
        title: 'Item List',
        href: '/item-names',
        icon: List,
    },

    {
        title: 'Inventory',
        href: '/items',
        icon: Package,
    },

    {
        title: 'Transfer',
        href: '/transfers',
        icon: ArrowLeftRight,
    },

    {
        title: 'Dispense',
        href: '/dispenses',
        icon: HandIcon,
    },

    {
        title: 'Stock Card',
        href: '/stock-cards',
        icon: ClipboardList,
    },

    {
        title: 'Transaction',
        href: '/transactions',
        icon: ReceiptText,
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/laravel/vue-starter-kit',
        icon: FolderGit2,
    },
    {
        title: 'Documentation',
        href: 'https://laravel.com/docs/starter-kits#vue',
        icon: BookOpen,
    },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
