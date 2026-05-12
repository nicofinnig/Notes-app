// App entry point. Order matters: pinia must be installed before any store
// is used (theme.init() touches one), and we want the theme applied before
// mount so there's no light->dark flash on first paint.

import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import router from './router'
import { useThemeStore } from './stores/theme'
import './style.css'

const app = createApp(App)
app.use(createPinia())
app.use(router)

useThemeStore().init()

app.mount('#app')
