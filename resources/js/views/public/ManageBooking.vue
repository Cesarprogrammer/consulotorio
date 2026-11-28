<template>
  <PublicShell :clinic="b?.clinic">
    <div v-if="loading" class="d-flex justify-center pa-16"><v-progress-circular indeterminate color="primary" /></div>

    <v-card v-else-if="notFound" class="pa-8 text-center">
      <v-icon icon="mdi-link-off" size="48" class="mb-3 text-medium-emphasis" />
      <div class="text-h6 mb-2">No encontramos esta cita</div>
      <div class="text-medium-emphasis mb-4">Revisa que el enlace esté completo.</div>
      <v-btn color="primary" to="/agendar">Agendar una cita</v-btn>
    </v-card>

    <template v-else-if="b">
      <BookingDone v-if="justChanged" :booking="b" title="¡Tu cita se cambió!" class="mb-4" />

      <v-card v-else class="pa-6 mb-4">
        <div class="d-flex align-center mb-3">
          <div class="stat-label">Tu cita</div><v-spacer />
          <v-chip :color="STATUS[b.status]?.color" variant="flat">{{ statusLabel }}</v-chip>
        </div>
        <div class="text-h6" :class="{ 'text-decoration-line-through text-medium-emphasis': b.status === 'cancelada' }">{{ longDate(b.starts_at.slice(0, 10)) }}</div>
        <div class="text-h4 font-weight-bold mb-1" :class="{ 'text-decoration-line-through text-medium-emphasis': b.status === 'cancelada' }">{{ b.starts_at.slice(11) }}</div>
        <div class="text-medium-emphasis">{{ b.service?.name }}<span v-if="b.doctor"> · con {{ b.doctor.name }}</span> · a nombre de {{ b.patient_name }}</div>
        <div v-if="b.reason" class="text-body-2 mt-1">Motivo: {{ b.reason }}</div>

        <v-alert v-if="b.status === 'cancelada'" type="info" variant="tonal" density="compact" class="mt-4">
          Esta cita está cancelada. <router-link to="/agendar">Agendar otra</router-link>
        </v-alert>
        <v-alert v-else-if="!b.can_change" type="info" variant="tonal" density="compact" class="mt-4">
          Ya no es posible cambiarla en línea (se permite hasta {{ b.cancel_hours }} h antes).
          <span v-if="b.clinic.phone">Llama al <a :href="`tel:${b.clinic.phone}`">{{ b.clinic.phone }}</a>.</span>
        </v-alert>
        <div v-else class="d-flex flex-wrap mt-4" style="gap: 8px">
          <v-btn color="primary" variant="tonal" prepend-icon="mdi-calendar-edit" @click="changing = !changing">Cambiar fecha u hora</v-btn>
          <v-btn color="error" variant="text" prepend-icon="mdi-close-circle" :loading="cancelling" @click="cancel">Cancelar cita</v-btn>
        </div>
      </v-card>

      <v-card v-if="changing && b.can_change" class="pa-4">
        <PublicSlotPicker :service-id="b.service.id" :token="token" :reload-key="reloadKey" @select="(v) => (slot = v)" />
        <div class="d-flex mt-4">
          <v-spacer />
          <v-btn variant="text" @click="changing = false">Cancelar</v-btn>
          <v-btn color="primary" :disabled="!slot" :loading="saving" @click="reschedule">
            {{ slot ? `Cambiar al ${shortDate(slot.date)} ${slot.time}` : 'Elige un horario' }}
          </v-btn>
        </div>
      </v-card>
    </template>
  </PublicShell>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import axios from 'axios';
import { errorMessage, fieldErrors, toast } from '@/api';
import { useUiStore } from '@/stores/ui';
import PublicSlotPicker from '@/components/PublicSlotPicker.vue';
import PublicShell from './PublicShell.vue';
import BookingDone from './BookingDone.vue';
import { STATUS, longDate, shortDate } from '@/utils/format';

const http = axios.create({ baseURL: '/api/public', headers: { Accept: 'application/json' } });
const route = useRoute();
const ui = useUiStore();
const token = route.params.token;
const b = ref(null);
const loading = ref(true);
const notFound = ref(false);
const changing = ref(false);
const slot = ref(null);
const saving = ref(false);
const cancelling = ref(false);
const justChanged = ref(false);
const reloadKey = ref(0);

const statusLabel = computed(() => ({ programada: 'Agendada', confirmada: 'Confirmada', en_espera: 'En el consultorio', en_consulta: 'En consulta',
  atendida: 'Atendida', cancelada: 'Cancelada', no_asistio: 'No asistió' }[b.value.status]));

async function cancel() {
  if (!(await ui.ask('¿Cancelar tu cita?', `${longDate(b.value.starts_at.slice(0, 10))} a las ${b.value.starts_at.slice(11)}. El horario quedará libre para otra persona.`))) return;
  cancelling.value = true;
  try {
    b.value = (await http.post(`/appointments/${token}/cancel`)).data;
    justChanged.value = false;
    toast('Tu cita fue cancelada');
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    cancelling.value = false;
  }
}

async function reschedule() {
  saving.value = true;
  try {
    b.value = (await http.post(`/appointments/${token}/reschedule`, slot.value)).data;
    changing.value = false;
    justChanged.value = true;
    try { // actualizar el recordatorio guardado en este dispositivo
      const list = JSON.parse(localStorage.getItem('myBookings') || '[]').map((x) => (x.token === token ? { ...x, starts_at: b.value.starts_at, label: `${longDate(b.value.starts_at.slice(0, 10))} ${b.value.starts_at.slice(11)}` } : x));
      localStorage.setItem('myBookings', JSON.stringify(list));
    } catch { /* sin almacenamiento */ }
  } catch (e) {
    const errs = fieldErrors(e);
    if (errs.time) { reloadKey.value++; slot.value = null; }
    toast(errs.time || errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}

onMounted(async () => {
  document.title = 'Mi cita';
  try {
    b.value = (await http.get(`/appointments/${token}`)).data;
    document.title = `Mi cita · ${b.value.clinic.name}`;
  } catch {
    notFound.value = true;
  } finally {
    loading.value = false;
  }
});
</script>
