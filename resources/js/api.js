import axios from 'axios';
import { reactive } from 'vue';

const api = axios.create({
    baseURL: '/api',
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
});

export function getToken() {
    try { return localStorage.getItem('token'); } catch { return null; }
}

export function setToken(token) {
    try {
        if (token) localStorage.setItem('token', token);
        else localStorage.removeItem('token');
    } catch { /* almacenamiento no disponible */ }
}

api.interceptors.request.use((config) => {
    const token = getToken();
    if (token) config.headers.Authorization = `Bearer ${token}`;
    return config;
});

api.interceptors.response.use(
    (r) => r,
    (error) => {
        if (error.response?.status === 401 && !error.config.url.includes('/login')) {
            setToken(null);
            if (!location.pathname.startsWith('/login')) location.href = '/login';
        }
        return Promise.reject(error);
    },
);

/** Notificación global (snackbar). */
export const notify = reactive({ show: false, text: '', color: 'success', actions: [], timeout: 3500 });

/**
 * `toast('Guardado')` o con botones: `toast('Cita movida', 'success', [{ label: 'Deshacer', onClick: fn }])`.
 * Con botones dura más en pantalla para dar tiempo de usarlos.
 */
export function toast(text, color = 'success', actions = []) {
    Object.assign(notify, { show: false });
    // Reabrir en el siguiente ciclo reinicia el temporizador si ya había un aviso visible
    setTimeout(() => Object.assign(notify, { show: true, text, color, actions, timeout: actions.length ? 9000 : 3500 }), 0);
}

/** Extrae un mensaje legible de un error de Axios. */
export function errorMessage(e) {
    const d = e?.response?.data;
    if (d?.errors) return Object.values(d.errors).flat()[0];
    return d?.message || e?.message || 'Ocurrió un error';
}

/** Errores de validación por campo para mostrar en los formularios. */
export function fieldErrors(e) {
    const errs = e?.response?.data?.errors || {};
    return Object.fromEntries(Object.entries(errs).map(([k, v]) => [k, v[0]]));
}

export default api;
