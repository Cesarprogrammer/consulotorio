import { defineStore } from 'pinia';
import api from '@/api';

/** Catálogos compartidos: servicios y datos del consultorio. */
export const useCatalogStore = defineStore('catalogs', {
    state: () => ({ services: [], settings: null, loaded: false }),
    getters: {
        activeServices: (s) => s.services.filter((x) => x.is_active),
        doctor: (s) => s.settings?.doctors?.[0] ?? null,
        doctors: (s) => s.settings?.doctors ?? [],
        doctorById: (s) => (id) => s.settings?.doctors?.find((d) => d.id === id) ?? null,
    },
    actions: {
        async load(force = false) {
            if (this.loaded && !force) return;
            const [sv, st] = await Promise.all([api.get('/services'), api.get('/settings')]);
            this.services = sv.data;
            this.settings = st.data;
            this.loaded = true;
        },
        refresh() {
            return this.load(true);
        },
    },
});
