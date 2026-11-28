<template>
  <PublicShell :clinic="info?.clinic" :doctor="info?.doctor" :doctors="info?.doctors">
    <div v-if="!info" class="d-flex justify-center pa-16"><v-progress-circular indeterminate color="primary" /></div>

    <v-card v-else-if="!info.enabled || !info.services.length" class="pa-8 text-center">
      <v-icon icon="mdi-calendar-remove" size="48" class="mb-3 text-medium-emphasis" />
      <div class="text-h6 mb-2">La agenda en línea no está disponible</div>
      <div class="text-medium-emphasis">Para agendar tu cita comunícate al consultorio<span v-if="info.clinic.phone">: <a :href="`tel:${info.clinic.phone}`">{{ info.clinic.phone }}</a></span>.</div>
    </v-card>

    <template v-else>
      <v-alert v-if="myBookings.length && step < 4" type="info" variant="tonal" density="compact" class="mb-4">
        Ya tienes cita agendada desde este dispositivo.
        <router-link v-for="b in myBookings" :key="b.token" :to="`/cita/${b.token}`" class="ml-1">Ver {{ b.label }}</router-link>
      </v-alert>

      <!-- Pasos -->
      <div v-if="step < 4" class="steps mb-4">
        <div v-for="(s, i) in ['Servicio', 'Fecha y hora', 'Tus datos']" :key="s" class="st" :class="{ on: step === i + 1, done: step > i + 1 }"
          @click="step > i + 1 && (step = i + 1)">
          <span class="dot">{{ step > i + 1 ? '✓' : i + 1 }}</span><span class="d-none d-sm-inline">{{ s }}</span>
        </div>
      </div>

      <!-- 1. Servicio -->
      <template v-if="step === 1">
        <h2 class="text-h6 mb-3">¿Qué necesitas?</h2>
        <v-card v-for="s in info.services" :key="s.id" class="pa-4 mb-3 clickable service" :style="{ borderLeft: `5px solid ${s.color}` }" @click="pickService(s)">
          <div class="d-flex align-center">
            <div class="flex-grow-1">
              <div class="font-weight-medium">{{ s.name }}</div>
              <div v-if="s.description" class="text-body-2 text-medium-emphasis">{{ s.description }}</div>
              <div class="text-caption text-medium-emphasis mt-1"><v-icon icon="mdi-clock-outline" size="14" /> {{ s.duration_minutes }} min</div>
            </div>
            <div class="text-right">
              <div class="font-weight-bold money">{{ s.price > 0 ? money(s.price) : '' }}</div>
              <v-icon icon="mdi-chevron-right" />
            </div>
          </div>
        </v-card>
      </template>

      <!-- 2. Fecha y hora -->
      <template v-if="step === 2">
        <h2 class="text-h6 mb-1">{{ service.name }}</h2>
        <div class="text-body-2 text-medium-emphasis mb-4">Se agenda con al menos {{ info.rules.min_hours }} h de anticipación y hasta {{ info.rules.max_days }} días adelante.</div>
        <div v-if="info.doctors.length > 1" class="mb-4">
          <div class="stat-label mb-2">¿Con quién?</div>
          <div class="doctors">
            <button type="button" class="doc" :class="{ on: doctorId === null }" @click="doctorId = null">
              <v-icon icon="mdi-account-multiple" size="22" />
              <span class="font-weight-medium">Primer médico disponible</span>
              <span class="text-caption text-medium-emphasis">Más horarios</span>
            </button>
            <button v-for="d in info.doctors" :key="d.id" type="button" class="doc" :class="{ on: doctorId === d.id }" @click="doctorId = d.id">
              <v-avatar :color="d.color" size="30"><span class="text-caption font-weight-bold text-white">{{ initials(d.name) }}</span></v-avatar>
              <span class="font-weight-medium">{{ d.name }}</span>
              <span class="text-caption text-medium-emphasis">{{ d.specialty || ' ' }}</span>
            </button>
          </div>
        </div>
        <v-card class="pa-4">
          <PublicSlotPicker :service-id="service.id" :doctor-id="doctorId" :reload-key="reloadKey" @select="(v) => (slot = v)" />
        </v-card>
        <div class="d-flex mt-4">
          <v-btn variant="text" prepend-icon="mdi-arrow-left" @click="step = 1">Cambiar servicio</v-btn>
          <v-spacer />
          <v-btn color="primary" size="large" :disabled="!slot" append-icon="mdi-arrow-right" @click="step = 3">Continuar</v-btn>
        </div>
      </template>

      <!-- 3. Datos -->
      <template v-if="step === 3">
        <v-card class="pa-4 mb-4" variant="tonal" color="primary">
          <div class="font-weight-medium">{{ service.name }}</div>
          <div>{{ longDate(slot.date) }} a las <strong>{{ slot.time }}</strong></div>
          <div v-if="info.doctors.length > 1" class="text-body-2">{{ doctorId ? `Con ${info.doctors.find((d) => d.id === doctorId)?.name}` : 'Con el primer médico disponible' }}</div>
        </v-card>
        <v-form ref="formRef" @submit.prevent="submit">
          <v-row dense>
            <v-col cols="12" sm="5"><v-text-field v-model="form.first_name" label="Nombre(s)" :rules="req" :error-messages="errors.first_name" autocomplete="given-name" /></v-col>
            <v-col cols="12" sm="7"><v-text-field v-model="form.last_name" label="Apellidos" :rules="req" :error-messages="errors.last_name" autocomplete="family-name" /></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.phone" label="Teléfono celular (10 dígitos)" type="tel" :rules="phoneRules" :error-messages="errors.phone"
              autocomplete="tel" prepend-inner-icon="mdi-whatsapp" /></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.email" label="Correo (opcional)" type="email" :error-messages="errors.email" autocomplete="email" /></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.birth_date" label="Fecha de nacimiento (opcional)" type="date" :max="today()" :error-messages="errors.birth_date" /></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.reason" label="Motivo de la consulta (opcional)" placeholder="Ej. dolor de garganta" /></v-col>
          </v-row>
          <!-- Campo trampa para bots: invisible para personas -->
          <input v-model="form.website" class="hp" type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
          <v-checkbox v-model="form.privacy" :rules="[(v) => !!v || 'Requerido']" :error-messages="errors.privacy" density="compact" color="primary" hide-details="auto">
            <template #label><span class="text-body-2">Acepto que {{ info.clinic.name }} use mis datos para agendar y dar seguimiento a mi cita.</span></template>
          </v-checkbox>
          <v-alert v-if="errors.time || errors.date" type="warning" variant="tonal" density="compact" class="my-3">{{ errors.time || errors.date }}</v-alert>
          <div class="d-flex mt-4">
            <v-btn variant="text" prepend-icon="mdi-arrow-left" @click="step = 2">Cambiar horario</v-btn>
            <v-spacer />
            <v-btn type="submit" color="primary" size="large" :loading="saving" prepend-icon="mdi-calendar-check">Confirmar cita</v-btn>
          </div>
        </v-form>
      </template>

      <!-- 4. Listo -->
      <BookingDone v-if="step === 4" :booking="booking" :message="info.message" />
    </template>
  </PublicShell>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import axios from 'axios';
import { errorMessage, fieldErrors, toast } from '@/api';
import PublicSlotPicker from '@/components/PublicSlotPicker.vue';
import PublicShell from './PublicShell.vue';
import BookingDone from './BookingDone.vue';
import { longDate, money, parseDate, today } from '@/utils/format';

const http = axios.create({ baseURL: '/api/public', headers: { Accept: 'application/json' } });
const info = ref(null);
const step = ref(1);
const service = ref(null);
const slot = ref(null);
const doctorId = ref(null);
const initials = (n) => n.replace(/^(Dra?|Lic)\.?\s+/i, '').split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase();
const reloadKey = ref(0);
const formRef = ref();
const form = ref({ first_name: '', last_name: '', phone: '', email: '', birth_date: '', reason: '', privacy: false, website: '' });
const errors = ref({});
const saving = ref(false);
const booking = ref(null);
const myBookings = ref([]);

const req = [(v) => !!v?.trim() || 'Requerido'];
const phoneRules = [(v) => (v || '').replace(/\D/g, '').length >= 10 || 'Escribe 10 dígitos'];

const STORE = 'myBookings';
function loadMine() {
  try {
    const now = new Date();
    myBookings.value = (JSON.parse(localStorage.getItem(STORE) || '[]')).filter((b) => parseDate(b.starts_at) > now);
  } catch { myBookings.value = []; }
}
function rememberMine(b) {
  try {
    const list = (JSON.parse(localStorage.getItem(STORE) || '[]')).filter((x) => x.token !== b.token);
    list.push({ token: b.token, starts_at: b.starts_at, label: `${longDate(b.starts_at.slice(0, 10))} ${b.starts_at.slice(11)}` });
    localStorage.setItem(STORE, JSON.stringify(list.slice(-5)));
  } catch { /* sin almacenamiento */ }
}

function pickService(s) { service.value = s; slot.value = null; step.value = 2; }

async function submit() {
  const { valid } = await formRef.value.validate();
  if (!valid) return;
  saving.value = true;
  errors.value = {};
  try {
    const { data } = await http.post('/appointments', { ...form.value, service_id: service.value.id, doctor_id: doctorId.value, date: slot.value.date, time: slot.value.time });
    booking.value = data;
    rememberMine(data);
    step.value = 4;
    window.scrollTo({ top: 0, behavior: 'smooth' });
  } catch (e) {
    errors.value = fieldErrors(e);
    if (e.response?.status === 429) toast('Demasiados intentos. Espera un minuto e intenta de nuevo.', 'error');
    else if (errors.value.time || errors.value.date) { reloadKey.value++; toast(errors.value.time || errors.value.date, 'warning'); step.value = 2; slot.value = null; }
    else toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}

onMounted(async () => {
  document.title = 'Agendar cita';
  loadMine();
  try {
    info.value = (await http.get('/booking')).data;
    document.title = `Agendar cita · ${info.value.clinic.name}`;
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
});
</script>

<style scoped>
.steps { display: flex; gap: 8px; }
.st { flex: 1; display: flex; align-items: center; gap: 8px; padding: 8px 10px; border-radius: 10px; font-size: 14px; opacity: .55; background: rgba(var(--v-border-color), .06); }
.st.on { opacity: 1; background: rgba(var(--v-theme-primary), .12); color: rgb(var(--v-theme-primary)); font-weight: 500; }
.st.done { opacity: .9; cursor: pointer; }
.dot { width: 24px; height: 24px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 600; background: rgba(var(--v-border-color), .15); flex-shrink: 0; }
.st.on .dot { background: rgb(var(--v-theme-primary)); color: rgb(var(--v-theme-on-primary)); }
.st.done .dot { background: rgb(var(--v-theme-success)); color: #fff; }
.service:hover { border-color: rgb(var(--v-theme-primary)); }
.doctors { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 8px; }
.doc {
  display: flex; flex-direction: column; align-items: center; gap: 4px; padding: 12px 8px; border-radius: 12px; text-align: center; cursor: pointer;
  border: 1px solid rgba(var(--v-border-color), .25); background: rgb(var(--v-theme-surface)); color: inherit;
}
.doc.on { border-color: rgb(var(--v-theme-primary)); box-shadow: 0 0 0 2px rgba(var(--v-theme-primary), .35); }
.hp { position: absolute; left: -10000px; width: 1px; height: 1px; opacity: 0; }
</style>
