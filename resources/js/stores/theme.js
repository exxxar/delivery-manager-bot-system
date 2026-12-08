import { defineStore } from 'pinia'

const STORAGE_KEY = 'app-theme'
const DEFAULT_THEME = 'light'

function readStoredTheme() {
    try {
        const value = localStorage.getItem(STORAGE_KEY)
        return value === 'dark' || value === 'light' ? value : DEFAULT_THEME
    } catch {
        return DEFAULT_THEME
    }
}

export function applyThemeToDocument(theme) {
    if (typeof document === 'undefined') return
    document.documentElement.dataset.theme = theme
    document.documentElement.style.colorScheme = theme
}

// Вызвать в app.js до createApp/createInertiaApp, чтобы избежать мигания темы.
export function initThemeBeforeMount() {
    const theme = readStoredTheme()
    applyThemeToDocument(theme)
    return theme
}

export const useThemeStore = defineStore('theme', {
    state: () => ({ theme: readStoredTheme() }),
    getters: {
        isDark: state => state.theme === 'dark',
    },
    actions: {
        initTheme() {
            this.theme = readStoredTheme()
            this.applyTheme()
        },
        setTheme(theme) {
            if (theme !== 'light' && theme !== 'dark') return
            this.theme = theme
            try {
                localStorage.setItem(STORAGE_KEY, theme)
            } catch (error) {
                console.warn('Не удалось сохранить тему:', error)
            }
            this.applyTheme()
        },
        toggleTheme() {
            this.setTheme(this.isDark ? 'light' : 'dark')
        },
        applyTheme() {
            applyThemeToDocument(this.theme)
        },
    },
})
