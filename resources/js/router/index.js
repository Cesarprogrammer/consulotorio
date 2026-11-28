import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from '@/stores/auth';

const routes = [
    { path: '/login', name: 'login', component: () => import('@/views/auth/Login.vue'), meta: { guest: true } },
    // Agenda en línea para pacientes (sin sesión)
    { path: '/agendar', name: 'book', component: () => import('@/views/public/Book.vue'), meta: { title: 'Agendar cita' } },
    { path: '/cita/:token', name: 'my-booking', component: () => import('@/views/public/ManageBooking.vue'), meta: { title: 'Mi cita' } },
    // Receta para imprimir: sin menú
    { path: '/receta/:id', name: 'prescription', component: () => import('@/views/PrescriptionPrint.vue'), meta: { auth: true, doctor: true, title: 'Receta' } },
    {
        path: '/',
        component: () => import('@/layouts/MainLayout.vue'),
        meta: { auth: true },
        children: [
            { path: '', name: 'dashboard', component: () => import('@/views/Dashboard.vue'), meta: { title: 'Hoy' } },
            { path: 'agenda', name: 'agenda', component: () => import('@/views/Agenda.vue'), meta: { title: 'Agenda' } },
            { path: 'pacientes', name: 'patients', component: () => import('@/views/Patients.vue'), meta: { title: 'Pacientes' } },
            { path: 'pacientes/:id', name: 'patient', component: () => import('@/views/PatientDetail.vue'), meta: { title: 'Expediente' } },
            { path: 'consultas/:id', name: 'consultation', component: () => import('@/views/Consultation.vue'), meta: { title: 'Consulta', doctor: true } },
            { path: 'lista-espera', name: 'waitlist', component: () => import('@/views/Waitlist.vue'), meta: { title: 'Lista de espera' } },
            { path: 'cobros', name: 'payments', component: () => import('@/views/Payments.vue'), meta: { title: 'Cobros' } },
            { path: 'servicios', name: 'services', component: () => import('@/views/Services.vue'), meta: { title: 'Servicios', doctor: true } },
            { path: 'horario', name: 'schedule', component: () => import('@/views/Schedule.vue'), meta: { title: 'Horario', doctor: true } },
            { path: 'usuarios', name: 'users', component: () => import('@/views/Users.vue'), meta: { title: 'Usuarios', doctor: true } },
            { path: 'configuracion', name: 'settings', component: () => import('@/views/Settings.vue'), meta: { title: 'Configuración', doctor: true } },
            { path: 'perfil', name: 'profile', component: () => import('@/views/Profile.vue'), meta: { title: 'Mi perfil' } },
        ],
    },
    { path: '/:pathMatch(.*)*', redirect: '/' },
];

const router = createRouter({ history: createWebHistory(), routes });

router.beforeEach(async (to) => {
    const auth = useAuthStore();
    if (to.matched.some((r) => r.meta.auth) && !auth.isAuthenticated) return { name: 'login' };
    if (to.meta.guest && auth.isAuthenticated) return { name: 'dashboard' };
    if (to.matched.some((r) => r.meta.doctor)) {
        if (!auth.user) { try { await auth.fetchUser(); } catch { return { name: 'login' }; } }
        if (!auth.isDoctor) return { name: 'dashboard' };
    }
});

router.afterEach((to) => {
    document.title = to.meta.title ? `${to.meta.title} · Consultorio` : 'Consultorio';
});

/**
 * Si la página quedó abierta con una versión anterior (después de `npm run build` cambian los nombres de los archivos),
 * cargar una pantalla falla. En ese caso se recarga una sola vez la ruta destino con la versión nueva.
 */
const RELOAD_KEY = 'chunk-reload';
router.onError((err, to) => {
    if (!/dynamically imported module|Importing a module script|module script|Failed to fetch|Loading chunk/i.test(err?.message || '')) return;
    try {
        if (sessionStorage.getItem(RELOAD_KEY)) return;
        sessionStorage.setItem(RELOAD_KEY, '1');
    } catch { /* sin almacenamiento: recargar igual */ }
    window.location.assign(to?.fullPath || window.location.href);
});
router.isReady().then(() => { try { sessionStorage.removeItem(RELOAD_KEY); } catch { /* nada */ } });

export default router;
