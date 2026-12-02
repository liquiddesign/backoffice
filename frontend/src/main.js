// Vue aplikace administrace. Stránku s daty dává server (BackofficePresenter::sendPage) do
// <script id="bo-page">; další přechody řeší router.js.
import { createApp } from 'vue';
import App from './App.vue';
import { app } from './router.js';

app.page = JSON.parse(document.getElementById('bo-page').textContent);
app.bootVersion = app.page.version;
window.history.replaceState({ bo: true }, '', window.location.href);
createApp(App).mount('#bo-app');
