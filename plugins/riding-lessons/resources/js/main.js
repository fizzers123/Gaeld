import { createApp } from 'vue';
import App from './App.vue';
import './app.css';

const bootstrapEl = document.getElementById('rl-bootstrap');
const bootstrap = bootstrapEl ? JSON.parse(bootstrapEl.textContent) : {};

if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/lessons/sw.js', { scope: '/lessons/' }).catch(() => {
        // PWA features degrade gracefully without a SW (e.g. http on LAN).
    });
}

const app = createApp(App);
app.provide('bootstrap', bootstrap);
app.mount('#app');
