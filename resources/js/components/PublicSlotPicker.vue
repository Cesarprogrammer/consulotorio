<template>
  <div>
    <div class="d-flex align-center mb-2">
      <div class="stat-label">Elige el día</div>
      <v-spacer />
      <v-btn icon="mdi-chevron-left" size="small" variant="text" :disabled="page === 0" @click="page--" />
      <v-btn icon="mdi-chevron-right" size="small" variant="text" :disabled="(page + 1) * PER_PAGE >= days.length" @click="page++" />
    </div>
    <div v-if="loadingDays" class="text-center py-6"><v-progress-circular indeterminate color="primary" /></div>
    <div v-else class="days">
      <button v-for="d in pageDays" :key="d.date" type="button" class="day" :class="{ selected: d.date === date, full: !d.free }" :disabled="!d.free" @click="selectDay(d.date)">
        <span class="dow">{{ d.dow }}</span>
        <span class="num">{{ d.num }}</span>
        <span class="mon">{{ d.mon }}</span>
        <span class="free">{{ d.free ? `${d.free} lugar${d.free > 1 ? 'es' : ''}` : d.closed ? 'Cerrado' : 'Lleno' }}</span>
      </button>
    </div>
    <div v-if="!loadingDays && !days.some((d) => d.free)" class="text-body-2 text-medium-emphasis mt-2">No hay horarios disponibles en los próximos días. Llama al consultorio.</div>

    <template v-if="date">
      <div class="stat-label mt-5 mb-2">Elige la hora · {{ longDate(date) }}</div>
      <div v-if="loadingTimes" class="text-center py-4"><v-progress-circular indeterminate color="primary" size="24" /></div>
      <template v-else>
        <div v-for="g in groups" :key="g.label" class="mb-3">
          <div class="text-caption text-medium-emphasis mb-1"><v-icon :icon="g.icon" size="14" /> {{ g.label }}</div>
          <div class="times">
            <v-btn v-for="t in g.times" :key="t" :variant="t === time ? 'flat' : 'outlined'" :color="t === time ? 'primary' : undefined"
              class="time" @click="pickTime(t)">{{ t }}</v-btn>
          </div>
        </div>
        <div v-if="!times.length" class="text-body-2 text-medium-emphasis">Ya no quedan horarios este día.</div>
      </template>
    </template>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import axios from 'axios';
import { longDate, parseDate } from '@/utils/format';

const props = defineProps({ serviceId: { type: Number, required: true }, doctorId: Number, token: String, reloadKey: Number });
const emit = defineEmits(['select']);
const http = axios.create({ baseURL: '/api/public', headers: { Accept: 'application/json' } });

const PER_PAGE = 7;
const days = ref([]);
const page = ref(0);
const date = ref(null);
const time = ref(null);
const times = ref([]);
const loadingDays = ref(false);
const loadingTimes = ref(false);
const openDays = ref(null);

const pageDays = computed(() => days.value.slice(page.value * PER_PAGE, (page.value + 1) * PER_PAGE));
const groups = computed(() => [
  { label: 'Mañana', icon: 'mdi-weather-sunset-up', times: times.value.filter((t) => t < '12:00') },
  { label: 'Tarde', icon: 'mdi-weather-sunny', times: times.value.filter((t) => t >= '12:00' && t < '19:00') },
  { label: 'Noche', icon: 'mdi-weather-night', times: times.value.filter((t) => t >= '19:00') },
].filter((g) => g.times.length));

async function loadDays() {
  loadingDays.value = true;
  try {
    const { data } = await http.get('/availability', { params: { service_id: props.serviceId, doctor_id: props.doctorId || undefined, token: props.token } });
    days.value = data.days.map((d) => {
      const dt = parseDate(d.date);
      return {
        ...d, closed: openDays.value && !openDays.value.includes(dt.getDay()),
        dow: dt.toLocaleDateString('es-MX', { weekday: 'short' }).replace('.', ''),
        num: dt.getDate(), mon: dt.toLocaleDateString('es-MX', { month: 'short' }).replace('.', ''),
      };
    });
    // Ir al primer día con lugar
    if (!date.value || !days.value.find((d) => d.date === date.value)?.free) {
      const first = days.value.findIndex((d) => d.free);
      if (first >= 0) { page.value = Math.floor(first / PER_PAGE); selectDay(days.value[first].date); }
    }
  } finally {
    loadingDays.value = false;
  }
}

async function selectDay(d) {
  date.value = d;
  time.value = null;
  emit('select', null);
  loadingTimes.value = true;
  try {
    times.value = (await http.get('/availability', { params: { service_id: props.serviceId, doctor_id: props.doctorId || undefined, date: d, token: props.token } })).data.times;
  } finally {
    loadingTimes.value = false;
  }
}

function pickTime(t) {
  time.value = t;
  emit('select', { date: date.value, time: t });
}

onMounted(async () => {
  try { openDays.value = (await http.get('/booking')).data.open_days; } catch { /* opcional */ }
  loadDays();
});
watch(() => [props.serviceId, props.doctorId, props.reloadKey], () => { date.value = null; time.value = null; emit('select', null); loadDays(); });
</script>

<style scoped>
.days { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; }
.day {
  display: flex; flex-direction: column; align-items: center; padding: 8px 2px; border-radius: 10px; cursor: pointer;
  border: 1px solid rgba(var(--v-border-color), .25); background: rgb(var(--v-theme-surface)); color: inherit; transition: all .15s;
}
.day:hover:not(:disabled) { border-color: rgb(var(--v-theme-primary)); }
.day.selected { background: rgb(var(--v-theme-primary)); color: rgb(var(--v-theme-on-primary)); border-color: rgb(var(--v-theme-primary)); }
.day.full { opacity: .45; cursor: not-allowed; }
.dow { font-size: 11px; text-transform: uppercase; }
.num { font-size: 20px; font-weight: 600; line-height: 1.2; }
.mon { font-size: 11px; }
.free { font-size: 10px; margin-top: 2px; opacity: .85; white-space: nowrap; }
.times { display: grid; grid-template-columns: repeat(auto-fill, minmax(76px, 1fr)); gap: 8px; }
.time { text-transform: none; letter-spacing: 0; }
@media (max-width: 420px) { .free { display: none; } .num { font-size: 17px; } }
</style>
