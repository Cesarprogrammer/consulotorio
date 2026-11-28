<template>
  <v-navigation-drawer v-model="drawer" :rail="rail && !mobile" :permanent="!mobile" width="250" class="no-print">
    <div class="d-flex align-center px-4 py-4" style="gap: 10px">
      <v-avatar color="primary" size="36" rounded="lg"><v-icon icon="mdi-stethoscope" /></v-avatar>
      <div v-if="!rail || mobile" class="overflow-hidden">
        <div class="font-weight-bold text-truncate">{{ catalogs.settings?.clinic_name || 'Consultorio' }}</div>
        <div class="text-caption text-medium-emphasis">{{ auth.isDoctor ? 'Médico' : 'Recepción' }}</div>
      </div>
    </div>
    <v-divider />
    <v-list nav density="comfortable" color="primary">
      <template v-for="item in menu" :key="item.title || item.header">
        <v-list-subheader v-if="item.header && (!rail || mobile)">{{ item.header }}</v-list-subheader>
        <v-list-item v-else-if="!item.header" :to="item.to" :prepend-icon="item.icon" :title="item.title" :exact="item.exact" rounded="lg">
          <template v-if="item.badge" #append>
            <v-badge :content="item.badge" :color="item.badgeColor || 'primary'" inline />
          </template>
        </v-list-item>
      </template>
    </v-list>
  </v-navigation-drawer>

  <v-app-bar flat border="b" density="comfortable" class="no-print">
    <v-app-bar-nav-icon @click="mobile ? (drawer = !drawer) : (rail = !rail)" />
    <v-app-bar-title class="text-body-1 font-weight-medium">{{ route.meta.title }}</v-app-bar-title>
    <v-btn color="primary" variant="flat" prepend-icon="mdi-calendar-plus" class="mr-2 d-none d-sm-flex" @click="ui.openAppointment()">Nueva cita</v-btn>
    <v-btn :icon="isDark ? 'mdi-weather-sunny' : 'mdi-weather-night'" variant="text" title="Cambiar tema" @click="toggleTheme" />
    <v-menu>
      <template #activator="{ props }">
        <v-btn v-bind="props" variant="text" class="mr-2">
          <v-avatar color="secondary" size="30" class="mr-sm-2"><span class="text-caption font-weight-bold">{{ initials }}</span></v-avatar>
          <span class="d-none d-sm-inline">{{ auth.user?.name }}</span>
        </v-btn>
      </template>
      <v-list density="compact">
        <v-list-item prepend-icon="mdi-account" title="Mi perfil" to="/perfil" />
        <v-divider />
        <v-list-item prepend-icon="mdi-logout" title="Cerrar sesión" @click="logout" />
      </v-list>
    </v-menu>
  </v-app-bar>

  <v-main>
    <v-container fluid class="pa-4 pa-md-6" style="max-width: 1440px">
      <router-view v-if="ready" :key="route.fullPath" />
      <div v-else class="d-flex justify-center pa-16"><v-progress-circular indeterminate color="primary" /></div>
    </v-container>
  </v-main>

  <v-btn class="d-sm-none no-print" color="primary" icon="mdi-calendar-plus" size="large" position="fixed" location="bottom right"
    style="margin: 16px; z-index: 1000" @click="ui.openAppointment()" />

  <template v-if="ready">
    <AppointmentDialog />
    <PaymentDialog />
    <SendDocumentDialog />
    <WaitlistDialog />
    <WaitlistOfferDialog />
  </template>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useDisplay, useTheme } from 'vuetify';
import { useAuthStore } from '@/stores/auth';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import AppointmentDialog from '@/components/AppointmentDialog.vue';
import PaymentDialog from '@/components/PaymentDialog.vue';
import SendDocumentDialog from '@/components/SendDocumentDialog.vue';
import WaitlistDialog from '@/components/WaitlistDialog.vue';
import WaitlistOfferDialog from '@/components/WaitlistOfferDialog.vue';
import api from '@/api';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const catalogs = useCatalogStore();
const ui = useUiStore();
const theme = useTheme();
const { mobile } = useDisplay();

const drawer = ref(!mobile.value);
const rail = ref(false);
const ready = ref(false);

const menu = computed(() => [
  { title: 'Hoy', icon: 'mdi-view-dashboard', to: '/', exact: true },
  { title: 'Agenda', icon: 'mdi-calendar-month', to: '/agenda' },
  { title: 'Pacientes', icon: 'mdi-account-group', to: '/pacientes' },
  { title: 'Lista de espera', icon: 'mdi-account-clock', to: '/lista-espera',
    // Verde si hay un horario liberado para ofrecer; si no, cuántos esperan
    badge: ui.waitSummary.openings || ui.waitSummary.active || null, badgeColor: ui.waitSummary.openings ? 'success' : 'primary' },
  { title: 'Cobros', icon: 'mdi-cash-register', to: '/cobros' },
  ...(auth.isDoctor ? [
    { header: 'Consultorio' },
    { title: 'Servicios', icon: 'mdi-tag-multiple', to: '/servicios' },
    { title: 'Horario', icon: 'mdi-clock-outline', to: '/horario' },
    { title: 'Usuarios', icon: 'mdi-account-key', to: '/usuarios' },
    { title: 'Configuración', icon: 'mdi-cog', to: '/configuracion' },
  ] : []),
]);

const isDark = computed(() => theme.global.current.value.dark);
const initials = computed(() => (auth.user?.name || '?').replace(/^(Dr|Dra)\.?\s+/i, '').split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase());

function toggleTheme() {
  theme.global.name.value = isDark.value ? 'light' : 'dark';
  try { localStorage.setItem('theme', theme.global.name.value); } catch { /* sin almacenamiento */ }
}

async function logout() {
  await auth.logout();
  router.push('/login');
}

async function loadWaitSummary() {
  try { ui.waitSummary = (await api.get('/waitlist/summary')).data; } catch { /* no es crítico */ }
}
watch(() => ui.version, loadWaitSummary);

onMounted(async () => {
  try {
    await Promise.all([auth.user ? null : auth.fetchUser(), catalogs.load()]);
  } finally {
    ready.value = true;
  }
  loadWaitSummary();
});
</script>
