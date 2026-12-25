import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router';
import DashboardPage from '../pages/DashboardPage.vue';

const routes: RouteRecordRaw[] = [{ path: '/', name: 'dashboard', component: DashboardPage }];

// Showcase nur im Entwicklungsmodus
if (import.meta.env.DEV) {
    routes.push({ path: '/_design', name: 'design', component: () => import('../pages/DesignPage.vue') });
}

export const router = createRouter({ history: createWebHistory(), routes });
