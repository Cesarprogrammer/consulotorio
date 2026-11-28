<template>
  <v-dialog v-model="ui.apptDialog" max-width="640" :fullscreen="mobile" scrollable>
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        {{ form.id ? 'Editar cita' : 'Nueva cita' }}
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="ui.apptDialog = false" />
      </v-card-title>

      <v-card-text class="px-6">
        <PatientPicker v-model="form.patient" :error-messages="errors.patient_id" />
        <v-select v-model="form.service_id" :items="catalogs.activeServices" item-title="name" item-value="id" label="Servicio" clearable
          :error-messages="errors.service_id">
          <template #item="{ props, item }">
            <v-list-item v-bind="props" :subtitle="`${item.raw.duration_minutes} min · ${money(item.raw.price)}`">
              <template #prepend><v-icon icon="mdi-circle" :color="item.raw.color" size="12" class="mr-2" /></template>
            </v-list-item>
          </template>
        </v-select>

        <v-select v-if="catalogs.doctors.length > 1" v-model="form.user_id" :items="doctorItems" label="Médico" :error-messages="errors.user_id">
          <template #item="{ props, item }">
            <v-list-item v-bind="props" :subtitle="item.raw.specialty">
              <template #prepend><v-icon :icon="item.raw.value ? 'mdi-circle' : 'mdi-account-multiple'" :color="item.raw.color" size="14" class="mr-2" /></template>
            </v-list-item>
          </template>
        </v-select>
        <v-row dense>
          <v-col cols="6"><v-text-field v-model="form.date" label="Fecha" type="date" :min="form.id ? undefined : today()" /></v-col>
          <v-col cols="3"><v-text-field v-model.number="form.duration" label="Duración" type="number" suffix="min" min="5" /></v-col>
          <v-col cols="3"><v-text-field v-model.number="form.price" label="Precio" type="number" prefix="$" min="0" /></v-col>
        </v-row>

        <div class="d-flex align-center mb-2">
          <div class="stat-label">Horario</div>
          <v-spacer />
          <v-text-field v-model="form.time" type="time" density="compact" hide-details style="max-width: 140px" label="Hora" />
        </div>
        <v-alert v-if="avail?.closed" type="info" variant="tonal" density="compact" class="mb-3">{{ avail.reason }} Puedes escribir una hora y agendar de todos modos.</v-alert>
        <div v-else-if="loadingSlots" class="py-3 text-center"><v-progress-circular indeterminate size="22" /></div>
        <template v-else-if="avail">
          <div v-for="g in slotGroups" :key="g.label" class="mb-2">
            <div class="text-caption text-medium-emphasis mb-1">{{ g.label }}</div>
            <div class="d-flex flex-wrap" style="gap: 6px">
              <v-chip v-for="s in g.slots" :key="s.time" :color="form.time === s.time ? 'primary' : undefined"
                :variant="form.time === s.time ? 'flat' : s.available ? 'outlined' : 'text'" :disabled="!s.available && form.time !== s.time"
                :title="slotTitle(s)" size="default" label @click="form.time = s.time">
                {{ s.time }}
                <span v-if="!form.user_id && catalogs.doctors.length > 1 && s.available" class="ml-1 d-inline-flex" style="gap: 2px">
                  <span v-for="id in s.doctors" :key="id" class="doc-dot" :style="{ background: catalogs.doctorById(id)?.color }" />
                </span>
              </v-chip>
            </div>
          </div>
          <div v-if="!avail.slots.some((s) => s.available)" class="text-body-2 text-medium-emphasis mb-2">No quedan horarios libres este día.</div>
        </template>
        <v-alert v-if="form.waitlist_id" type="info" variant="tonal" density="compact" class="mb-2" icon="mdi-account-clock">
          Paciente de la lista de espera: al agendar sale de la lista.
        </v-alert>
        <v-btn v-else-if="!form.id" variant="text" size="small" class="px-1" prepend-icon="mdi-account-clock" @click="toWaitlist">
          ¿Ningún horario le acomoda? Agregar a lista de espera
        </v-btn>

        <v-text-field v-model="form.reason" label="Motivo de la cita" class="mt-3" placeholder="Ej. Dolor de garganta, control de presión" />
        <v-textarea v-model="form.notes" label="Notas (opcional)" />
        <v-select v-if="form.id" v-model="form.status" :items="statusItems" label="Estado" />
      </v-card-text>

      <v-card-actions class="px-6 pb-4">
        <v-btn v-if="form.id" color="error" variant="text" prepend-icon="mdi-delete" @click="remove">Eliminar</v-btn>
        <v-spacer />
        <v-btn variant="text" @click="ui.apptDialog = false">Cancelar</v-btn>
        <v-btn color="primary" variant="flat" :loading="saving" :disabled="!form.patient || !form.date || !form.time" @click="save()">
          {{ form.id ? 'Guardar' : 'Agendar' }}
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import PatientPicker from '@/components/PatientPicker.vue';
import { STATUS, hm, money, today } from '@/utils/format';

const ui = useUiStore();
const catalogs = useCatalogStore();
const { mobile } = useDisplay();

const form = ref({});
const errors = ref({});
const saving = ref(false);
const avail = ref(null);
const loadingSlots = ref(false);
const statusItems = Object.entries(STATUS).map(([value, s]) => ({ value, title: s.label }));

let initializing = false;
watch(() => ui.apptDialog, (open) => {
  if (!open) return;
  initializing = true;
  nextTick(() => { initializing = false; });
  errors.value = {};
  const a = ui.apptItem;
  if (a) {
    const minutes = Math.round((new Date(a.ends_at.replace(' ', 'T')) - new Date(a.starts_at.replace(' ', 'T'))) / 60000);
    form.value = {
      id: a.id, patient: a.patient, service_id: a.service_id, date: a.starts_at.slice(0, 10), time: hm(a.starts_at),
      duration: minutes, price: a.price, reason: a.reason, notes: a.notes, status: a.status, user_id: a.user_id ?? null,
    };
  } else {
    const d = ui.apptDefaults;
    const first = catalogs.services.find((s) => s.id === d.service_id) || catalogs.activeServices[0];
    form.value = {
      id: null, patient: d.patient || null, service_id: first?.id ?? null, date: d.date || today(), time: d.time || '',
      duration: first?.duration_minutes ?? 30, price: first?.price ?? null, reason: '', notes: '', status: 'programada',
      user_id: d.user_id ?? (catalogs.doctors.length === 1 ? catalogs.doctors[0].id : null), waitlist_id: d.waitlist_id ?? null,
    };
  }
  loadSlots();
});

// Al cambiar el servicio se toman su duración y precio
watch(() => form.value.service_id, (id, old) => {
  if (initializing || old === undefined || id === old) return;
  const s = catalogs.services.find((x) => x.id === id);
  if (s) Object.assign(form.value, { duration: s.duration_minutes, price: s.price });
});

watch(() => [form.value.date, form.value.duration, form.value.user_id], (now, before) => {
  if (ui.apptDialog && before && now.some((v, i) => v !== before[i])) loadSlots();
});

let reqId = 0;
async function loadSlots() {
  if (!form.value.date) return;
  const id = ++reqId;
  loadingSlots.value = true;
  try {
    const { data } = await api.get('/availability', { params: { date: form.value.date, duration: form.value.duration || undefined, ignore_id: form.value.id || undefined, doctor_id: form.value.user_id || undefined } });
    if (id === reqId) avail.value = data;
  } catch {
    if (id === reqId) avail.value = null;
  } finally {
    if (id === reqId) loadingSlots.value = false;
  }
}

const doctorItems = computed(() => [
  ...(ui.apptItem ? [] : [{ value: null, title: 'Primer médico disponible', color: undefined }]),
  ...catalogs.doctors.map((d) => ({ value: d.id, title: d.name, specialty: d.specialty, color: d.color })),
]);
const slotTitle = (s) => s.reason || (s.doctors?.length ? s.doctors.map((id) => catalogs.doctorById(id)?.name).join(', ') : '');

const slotGroups = computed(() => {
  const s = avail.value?.slots || [];
  return [
    { label: 'Mañana', slots: s.filter((x) => x.time < '12:00') },
    { label: 'Tarde', slots: s.filter((x) => x.time >= '12:00' && x.time < '19:00') },
    { label: 'Noche', slots: s.filter((x) => x.time >= '19:00') },
  ].filter((g) => g.slots.length);
});

async function save(force = false) {
  saving.value = true;
  errors.value = {};
  const f = form.value;
  const payload = {
    patient_id: f.patient?.id, service_id: f.service_id, user_id: f.user_id, starts_at: `${f.date} ${f.time}`, duration_minutes: f.duration,
    price: f.price, reason: f.reason, notes: f.notes, status: f.status, force, waitlist_id: f.waitlist_id || undefined,
  };
  try {
    if (f.id) await api.put(`/appointments/${f.id}`, payload);
    else await api.post('/appointments', payload);
    toast(f.id ? 'Cita actualizada' : `Cita agendada: ${f.patient.label || f.patient.full_name} · ${f.time}`);
    ui.apptDialog = false;
    ui.changed();
  } catch (e) {
    if (e.response?.status === 409 && e.response.data?.needs_confirmation) {
      saving.value = false;
      if (await ui.ask('¿Agendar de todos modos?', e.response.data.message, 'warning')) return save(true);
      return;
    }
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}

/** Pasa el paciente y el servicio ya capturados a la lista de espera. */
function toWaitlist() {
  const f = form.value;
  ui.apptDialog = false;
  ui.openWaitlist(null, { patient: f.patient, service_id: f.service_id, user_id: f.user_id, notes: f.reason || '' });
}

async function remove() {
  if (!(await ui.ask('¿Eliminar esta cita?', 'Si el paciente solo canceló, mejor cambia el estado a "Cancelada" para conservar el historial.'))) return;
  try {
    await api.delete(`/appointments/${form.value.id}`);
    toast('Cita eliminada');
    ui.apptDialog = false;
    ui.changed();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}
</script>

<style scoped>
.doc-dot { width: 7px; height: 7px; border-radius: 50%; display: inline-block; }
</style>
