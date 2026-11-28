<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Cloud, Folder, LayoutGrid, Search, Trash2 } from '@lucide/vue';
import AppLogo from '@/components/AppLogo.vue';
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
import { index as accounts } from '@/routes/accounts';
import { index as files } from '@/routes/files';
import { index as search } from '@/routes/search';
import { index as trash } from '@/routes/trash';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    { title: 'Painel', href: dashboard(), icon: LayoutGrid },
    { title: 'Arquivos', href: files(), icon: Folder },
    { title: 'Buscar', href: search(), icon: Search },
    { title: 'Contas Google', href: accounts(), icon: Cloud },
    { title: 'Lixeira', href: trash(), icon: Trash2 },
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
            <p
                class="px-2 text-[11px] leading-snug text-muted-foreground group-data-[collapsible=icon]:hidden"
            >
                Drive Central v{{ $page.props.version }} · somente em 127.0.0.1
            </p>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
