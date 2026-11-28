import '@mdi/font/css/materialdesignicons.css';
import 'vuetify/styles';
import { createVuetify } from 'vuetify';
import { es } from 'vuetify/locale';

const saved = (() => {
    try { return localStorage.getItem('theme'); } catch { return null; }
})();

export default createVuetify({
    locale: { locale: 'es', messages: { es } },
    theme: {
        defaultTheme: saved || (window.matchMedia?.('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'),
        themes: {
            light: {
                dark: false,
                colors: {
                    background: '#F4F6FA',
                    surface: '#FFFFFF',
                    primary: '#0E7490',
                    secondary: '#0F9D8A',
                    income: '#16A34A',
                    expense: '#DC2626',
                    error: '#DC2626',
                    warning: '#D97706',
                    info: '#2563EB',
                    success: '#16A34A',
                },
            },
            dark: {
                dark: true,
                colors: {
                    background: '#0F1420',
                    surface: '#171E2E',
                    primary: '#22B8CF',
                    secondary: '#2DD4BF',
                    income: '#4ADE80',
                    expense: '#F87171',
                    error: '#F87171',
                    warning: '#FBBF24',
                    info: '#60A5FA',
                    success: '#4ADE80',
                },
            },
        },
    },
    defaults: {
        VCard: { rounded: 'lg', elevation: 0, border: true },
        VBtn: { style: 'text-transform: none; letter-spacing: 0;' },
        VTextField: { variant: 'outlined', density: 'comfortable', color: 'primary' },
        VSelect: { variant: 'outlined', density: 'comfortable', color: 'primary' },
        VAutocomplete: { variant: 'outlined', density: 'comfortable', color: 'primary' },
        VTextarea: { variant: 'outlined', density: 'comfortable', color: 'primary', rows: 2, autoGrow: true },
        VChip: { size: 'small' },
        VDataTable: { density: 'comfortable', hover: true },
    },
});
