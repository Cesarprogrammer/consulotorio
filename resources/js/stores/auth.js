import { defineStore } from 'pinia';
import api, { getToken, setToken } from '@/api';

export const useAuthStore = defineStore('auth', {
    state: () => ({ user: null, token: getToken() }),
    getters: {
        isAuthenticated: (s) => !!s.token,
        isDoctor: (s) => s.user?.role === 'medico',
    },
    actions: {
        async login(credentials) {
            const { data } = await api.post('/login', credentials);
            this.user = data.user;
            this.token = data.token;
            setToken(data.token);
        },
        async fetchUser() {
            if (!this.token) return;
            const { data } = await api.get('/me');
            this.user = data;
        },
        async logout() {
            try { await api.post('/logout'); } catch { /* sesión ya inválida */ }
            this.token = null;
            this.user = null;
            setToken(null);
        },
    },
});
