import { createApp } from 'vue';
import { createPinia } from 'pinia';
import App from './App.vue';
import { router } from './router';
import { i18n } from './i18n';
import { registerServiceWorker } from './composables/pwa';
import { useThemeStore } from './stores/theme';

const app = createApp(App);
app.use(createPinia());
app.use(router);
app.use(i18n);
useThemeStore().init();
app.mount('#app');
if (import.meta.env.PROD) void registerServiceWorker();
