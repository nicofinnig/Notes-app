// Theme store. Light or dark, persisted to localStorage. The actual switch
// is just a `data-theme` attribute on <html>; the CSS in style.css reacts
// to that via attribute selectors and CSS variables.

import { defineStore } from 'pinia'
import { ref } from 'vue'

const KEY = 'notes_theme'

export const useThemeStore = defineStore('theme', () => {
  const theme = ref('light')

  function apply() {
    document.documentElement.setAttribute('data-theme', theme.value)
  }

  // Called once on app boot. Priority: explicit user choice > OS preference.
  function init() {
    const saved = localStorage.getItem(KEY)
    if (saved === 'light' || saved === 'dark') {
      theme.value = saved
    } else if (window.matchMedia?.('(prefers-color-scheme: dark)').matches) {
      theme.value = 'dark'
    }
    apply()
  }

  function toggle() {
    theme.value = theme.value === 'light' ? 'dark' : 'light'
    localStorage.setItem(KEY, theme.value)
    apply()
  }

  return { theme, init, toggle }
})
