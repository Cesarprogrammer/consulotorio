<template>
  <v-dialog :model-value="!!ui.offer" max-width="680" :fullscreen="mobile" scrollable @update:model-value="close">
    <v-card v-if="slot">
      <v-card-title class="d-flex align-center pt-4 px-6">
        <v-icon icon="mdi-calendar-star" color="success" class="mr-2" />Horario disponible
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="close" />
      </v-card-title>
      <v-card-text class="px-6">
        <v-card variant="tonal" color="success" class="pa-4 mb-4">
          <div class="text-h6">{{ longDate(slot.starts_at) }}</div>
          <div class="text-body-1">
            <strong>{{ hm(slot.starts_at) }} – {{ hm(slot.ends_at) }}</strong>
            <span v-if="doctor && catalogs.doctors.length > 1"> · <v-icon icon="mdi-circle" :color="doctor.color" size="10" /> {{ doctor.name }}</span>
          </div>
        </v-card>

        <v-alert v-if="taken" type="info" variant="tonal" density="compact" class="mb-4">Este horario ya se ocupó con otra cita.</v-alert>

        <div v-if="loading" class="d-flex justify-center pa-8"><v-progress-circular indeterminate color="primary" /></div>
        <template v-else-if="candidates.length">
          <div class="stat-label mb-2">{{ candidates.length }} paciente(s) en lista de espera a quienes les sirve · por orden de llegada</div>
          <v-card v-for="(c, i) in candidates" :key="c.id" variant="outlined" class="pa-3 mb-2">
            <div class="d-flex align-start" style="gap: 12px">
              <v-avatar color="primary" variant="tonal" size="32" class="mt-1"><strong>{{ i + 1 }}</strong></v-avatar>
              <div class="flex-grow-1" style="min-width: 0">
                <div class="d-flex flex-wrap align-center" style="gap: 6px">
                  <router-link :to="`/pacientes/${c.patient_id}`" class="font-weight-medium text-high-emphasis text-decoration-none" @click="close">{{ c.patient.full_name }}</router-link>
                  <span class="text-caption text-medium-emphasis">{{ c.patient.phone }}</span>
                  <v-chip v-if="c.offered_at" size="x-small" color="info" variant="tonal" prepend-icon="mdi-whatsapp">Ofrecido {{ daysAgo(c.offered_at) }} {{ hm(c.offered_at) }}</v-chip>
                </div>
                <div class="text-body-2">{{ waitPrefs(c) }}<span v-if="c.service"> · {{ c.service.name }}</span></div>
                <div class="text-caption text-medium-emphasis">En espera {{ daysAgo(c.created_at) }}<span v-if="c.notes"> · “{{ c.notes }}”</span></div>
                <v-chip v-if="c.next_appointment" size="small" variant="tonal" color="warning" prepend-icon="mdi-calendar-arrow-left" class="mt-1">
                  Ya tiene cita el {{ dateTime(c.next_appointment.starts_at) }}
                </v-chip>
              </div>
            </div>
            <div class="d-flex flex-wrap justify-end mt-2" style="gap: 6px">
              <v-btn size="small" variant="text" color="error" :loading="busy === `x${c.id}`" @click="discard(c)">Ya no le interesa</v-btn>
              <v-btn size="small" variant="tonal" color="success" prepend-icon="mdi-whatsapp" :disabled="!c.patient.phone" @click="offerWa(c)">Ofrecer</v-btn>
              <v-btn size="small" variant="flat" color="primary" :prepend-icon="c.next_appointment ? 'mdi-calendar-arrow-left' : 'mdi-calendar-check'"
                :loading="busy === `b${c.id}`" :disabled="taken" @click="book(c)">{{ c.next_appointment ? 'Adelantar su cita' : 'Agendar aquí' }}</v-btn>
            </div>
          </v-card>
        </template>
        <div v-else class="pa-6 text-center text-medium-emphasis">
          <v-icon icon="mdi-account-clock-outline" size="40" class="mb-2" /><br>
          Nadie en la lista de espera busca este horario.
          <div class="mt-3"><v-btn variant="tonal" size="small" to="/lista-espera" @click="close">Ver lista de espera</v-btn></div>
        </div>
      </v-card-text>
      <v-card-actions class="px-6 pb-4">
        <v-btn v-if="slot.appointment_id" variant="text" prepend-icon="mdi-eye-off" @click="closeOpening">No ofrecer este horario</v-btn>
        <v-spacer />
        <v-btn variant="text" @click="close">Cerrar</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import api, { errorMessage, toast } from '@/api';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import { dateTime, daysAgo, hm, longDate, parseDate, waLink, waitPrefs } from '@/utils/format';

const ui = useUiStore();
const catalogs = useCatalogStore();
const { mobile } = useDisplay();
const slot = computed(() => ui.offer);
const doctor = computed(() => catalogs.doctorById(slot.value?.user_id));
const candidates = ref([]);
const taken = ref(false);
const loading = ref(false);
const busy = ref('');

watch(slot, async (s) => {
  if (!s) return;
  loading.value = true;
  candidates.value = [];
  taken.value = false;
  try {
    const { data } = await api.get('/waitlist/matches', { params: { starts_at: s.starts_at, ends_at: s.ends_at, doctor_id: s.user_id || undefined, appointment_id: s.appointment_id || undefined } });
    candidates.value = data.candidates;
    taken.value = data.taken;
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    loading.value = false;
  }
});

function close() { ui.offer = null; }

const when = () => `el ${longDate(slot.value.starts_at).toLowerCase()} a las ${hm(slot.value.starts_at)}`;
const withDoctor = () => (doctor.value && catalogs.doctors.length > 1 ? ` con ${doctor.value.name}` : '');
const clinic = () => catalogs.settings?.clinic_name || 'el consultorio';

async function offerWa(c) {
  const text = `Hola ${c.patient.first_name}, le escribimos de ${clinic()}. Se liberó un espacio ${when()}${withDoctor()}. ¿Le gustaría tomarlo? Responda a este mensaje y se lo apartamos.`;
  window.open(waLink(c.patient.phone, text), '_blank');
  try {
    const { data } = await api.post(`/waitlist/${c.id}/offered`);
    c.offered_at = data.offered_at;
  } catch { /* no es crítico */ }
}

async function book(c, force = false) {
  const s = slot.value;
  if (!force && c.next_appointment && !(await ui.ask('¿Adelantar su cita?',
    `${c.patient.full_name} tiene cita el ${dateTime(c.next_appointment.starts_at)}. Se moverá al ${longDate(s.starts_at).toLowerCase()} a las ${hm(s.starts_at)} y saldrá de la lista de espera.`, 'primary'))) return;
  busy.value = `b${c.id}`;
  try {
    if (c.next_appointment) {
      await api.patch(`/appointments/${c.next_appointment.id}/move`, { starts_at: s.starts_at, user_id: s.user_id, waitlist_id: c.id, force });
    } else {
      const slotMinutes = (parseDate(s.ends_at) - parseDate(s.starts_at)) / 60000;
      await api.post('/appointments', {
        patient_id: c.patient_id, service_id: c.service_id ?? s.service_id ?? null, user_id: s.user_id, starts_at: s.starts_at,
        duration_minutes: c.service?.duration_minutes ?? slotMinutes, waitlist_id: c.id, force,
      });
    }
    const confirm = `Hola ${c.patient.first_name}, quedó confirmada su cita en ${clinic()} ${when()}${withDoctor()}. ¡Le esperamos!`;
    toast(`${c.patient.first_name} quedó agendada ${when()}`, 'success',
      c.patient.phone ? [{ label: 'Avisar por WhatsApp', icon: 'mdi-whatsapp', onClick: () => window.open(waLink(c.patient.phone, confirm), '_blank') }] : []);
    close();
    ui.changed();
  } catch (e) {
    if (e.response?.status === 409 && e.response.data?.needs_confirmation) {
      busy.value = '';
      if (await ui.ask('¿Agendar de todos modos?', e.response.data.message, 'warning')) return book(c, true);
      return;
    }
    toast(errorMessage(e), 'error');
  } finally {
    busy.value = '';
  }
}

async function discard(c) {
  busy.value = `x${c.id}`;
  try {
    await api.put(`/waitlist/${c.id}`, { status: 'descartada' });
    candidates.value = candidates.value.filter((x) => x.id !== c.id);
    toast(`${c.patient.first_name} salió de la lista de espera`);
    ui.changed();
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    busy.value = '';
  }
}

async function closeOpening() {
  await api.post(`/waitlist/openings/${slot.value.appointment_id}/close`);
  toast('Ya no se sugerirá este horario');
  close();
  ui.changed();
}
</script>
