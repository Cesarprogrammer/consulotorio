<template>
  <div>
    <div class="page-header">
      <h1>Horario de atención</h1>
      <v-btn color="primary" variant="flat" prepend-icon="mdi-content-save" :loading="saving" :disabled="!dirty" @click="save">Guardar horario</v-btn>
    </div>

    <v-alert v-if="!doctors.length" type="warning" variant="tonal" class="mb-4">
      No hay médicos activos. Crea uno en <router-link to="/usuarios">Usuarios</router-link> para asignarle turnos.
    </v-alert>

    <v-row v-else>
      <v-col cols="12" lg="7">
        <v-card>
          <v-tabs v-model="doctorId" color="primary" show-arrows>
            <v-tab v-for="d in doctors" :key="d.id" :value="d.id">
              <v-icon icon="mdi-circle" :color="d.color" size="12" class="mr-2" />{{ d.name }}
              <v-chip size="x-small" class="ml-2" variant="tonal">{{ hoursOf(d.id) }} h/sem</v-chip>
            </v-tab>
          </v-tabs>
          <v-divider />
          <div class="pa-5">
            <div v-for="d in ORDER" :key="d" class="day-row">
              <div class="d-flex align-center">
                <v-switch :model-value="rangesOf(d).length > 0" color="primary" hide-details density="compact" class="flex-grow-0 mr-3"
                  @update:model-value="(on) => toggleDay(d, on)" />
                <div class="font-weight-medium" style="width: 100px">{{ DAYS[d] }}</div>
                <div class="flex-grow-1">
                  <div v-if="!rangesOf(d).length" class="text-medium-emphasis text-body-2">
                    No atiende<span v-if="othersOn(d).length" class="text-caption"> · atiende {{ othersOn(d).join(', ') }}</span>
                  </div>
                  <div v-for="r in rangesOf(d)" :key="r._k" class="d-flex align-center mb-1" style="gap: 8px">
                    <v-text-field v-model="r.start_time" type="time" density="compact" hide-details style="max-width: 130px" />
                    <span>a</span>
                    <v-text-field v-model="r.end_time" type="time" density="compact" hide-details style="max-width: 130px" />
                    <v-btn icon="mdi-close" size="x-small" variant="text" @click="rows.splice(rows.indexOf(r), 1)" />
                  </div>
                </div>
                <v-btn v-if="rangesOf(d).length" size="small" variant="text" icon="mdi-plus" title="Agregar turno" @click="addRange(d)" />
                <v-btn v-if="rangesOf(d).length" size="small" variant="text" icon="mdi-content-copy" title="Copiar a lunes–viernes" @click="copyToWeekdays(d)" />
              </div>
            </div>
          </div>
        </v-card>

        <!-- Vista de la semana de todos los médicos -->
        <v-card v-if="doctors.length > 1" class="pa-5 mt-4">
          <div class="stat-label mb-3">Resumen de turnos</div>
          <div v-for="d in ORDER" :key="'s' + d" class="d-flex align-center mb-1" style="gap: 8px">
            <div style="width: 90px" class="text-body-2">{{ DAYS[d] }}</div>
            <div class="timeline flex-grow-1">
              <div v-for="r in rows.filter((x) => x.day_of_week === d)" :key="r._k" class="seg" :style="segStyle(r)"
                :title="`${doctorName(r.user_id)} ${r.start_time}–${r.end_time}`" />
            </div>
          </div>
          <div class="d-flex text-caption text-medium-emphasis mt-1" style="padding-left: 98px"><span>7:00</span><v-spacer /><span>14:00</span><v-spacer /><span>21:00</span></div>
        </v-card>
      </v-col>

      <v-col cols="12" lg="5">
        <v-card class="pa-5">
          <div class="stat-label mb-1">Días sin atención</div>
          <div class="text-body-2 text-medium-emphasis mb-3">Vacaciones, congresos o días festivos. Esos horarios no se ofrecen al agendar.</div>
          <v-row dense>
            <v-col cols="12"><v-select v-model="block.user_id" :items="blockTargets" label="¿Quién no atiende?" density="compact" /></v-col>
            <v-col cols="6"><v-text-field v-model="block.from" label="Desde" type="date" density="compact" /></v-col>
            <v-col cols="6"><v-text-field v-model="block.to" label="Hasta" type="date" density="compact" :min="block.from" /></v-col>
            <v-col cols="12"><v-switch v-model="block.partial" label="Solo unas horas" color="primary" hide-details density="compact" /></v-col>
            <template v-if="block.partial">
              <v-col cols="6"><v-text-field v-model="block.fromTime" label="De" type="time" density="compact" /></v-col>
              <v-col cols="6"><v-text-field v-model="block.toTime" label="A" type="time" density="compact" /></v-col>
            </template>
            <v-col cols="12"><v-text-field v-model="block.reason" label="Motivo" placeholder="Ej. Vacaciones" density="compact" /></v-col>
          </v-row>
          <v-btn block variant="tonal" prepend-icon="mdi-calendar-remove" :disabled="!block.from" @click="addBlock">Bloquear</v-btn>

          <v-list v-if="blocks.length" density="compact" class="mt-3">
            <v-list-item v-for="b in blocks" :key="b.id" :subtitle="blockLabel(b)">
              <template #prepend><v-icon icon="mdi-calendar-remove" :color="b.user_id ? doctorColor(b.user_id) : undefined" /></template>
              <v-list-item-title>{{ b.reason || 'Sin atención' }} · <span class="text-medium-emphasis">{{ b.user_id ? doctorName(b.user_id) : 'Todo el consultorio' }}</span></v-list-item-title>
              <template #append><v-btn icon="mdi-delete" size="small" variant="text" @click="removeBlock(b)" /></template>
            </v-list-item>
          </v-list>
        </v-card>
      </v-col>
    </v-row>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { onBeforeRouteLeave } from 'vue-router';
import api, { errorMessage, toast } from '@/api';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import { DAYS, dateTime, today } from '@/utils/format';

const ui = useUiStore();
const catalogs = useCatalogStore();
const ORDER = [1, 2, 3, 4, 5, 6, 0];
const doctors = ref([]);
const doctorId = ref(null);
const rows = ref([]);
const snapshot = ref('');
const blocks = ref([]);
const saving = ref(false);
const block = ref({ user_id: null, from: today(), to: today(), partial: false, fromTime: '09:00', toTime: '14:00', reason: '' });
let k = 0;

const clean = () => JSON.stringify(rows.value.map(({ user_id, day_of_week, start_time, end_time }) => ({ user_id, day_of_week, start_time, end_time }))
  .sort((a, b) => `${a.user_id}${a.day_of_week}${a.start_time}`.localeCompare(`${b.user_id}${b.day_of_week}${b.start_time}`)));
const dirty = computed(() => snapshot.value !== clean());
const doctorName = (id) => doctors.value.find((d) => d.id === id)?.name || 'Médico';
const doctorColor = (id) => doctors.value.find((d) => d.id === id)?.color || '#0E7490';
const blockTargets = computed(() => [{ value: null, title: 'Todo el consultorio' }, ...doctors.value.map((d) => ({ value: d.id, title: d.name }))]);

const rangesOf = (d) => rows.value.filter((r) => r.user_id === doctorId.value && r.day_of_week === d).sort((a, b) => a.start_time.localeCompare(b.start_time));
const othersOn = (d) => [...new Set(rows.value.filter((r) => r.user_id !== doctorId.value && r.day_of_week === d).map((r) => doctorName(r.user_id)))];
const mins = (t) => +t.slice(0, 2) * 60 + +t.slice(3, 5);
const hoursOf = (id) => Math.round(rows.value.filter((r) => r.user_id === id && r.end_time > r.start_time).reduce((s, r) => s + mins(r.end_time) - mins(r.start_time), 0) / 60);

function addRange(d) {
  const last = rangesOf(d).at(-1);
  rows.value.push({ _k: ++k, user_id: doctorId.value, day_of_week: d, start_time: last ? '16:00' : '09:00', end_time: last ? '19:00' : '14:00' });
}
function toggleDay(d, on) {
  if (on) addRange(d);
  else rows.value = rows.value.filter((r) => !(r.user_id === doctorId.value && r.day_of_week === d));
}
function copyToWeekdays(d) {
  const src = rangesOf(d);
  [1, 2, 3, 4, 5].filter((x) => x !== d).forEach((x) => {
    rows.value = rows.value.filter((r) => !(r.user_id === doctorId.value && r.day_of_week === x));
    src.forEach((r) => rows.value.push({ _k: ++k, user_id: doctorId.value, day_of_week: x, start_time: r.start_time, end_time: r.end_time }));
  });
  toast(`Turnos de ${DAYS[d]} copiados de lunes a viernes`);
}

/** Barra de 7:00 a 21:00 */
function segStyle(r) {
  const from = 7 * 60; const span = 14 * 60;
  const left = Math.max(0, (mins(r.start_time) - from) / span * 100);
  const width = Math.max(1, (Math.min(mins(r.end_time), from + span) - Math.max(mins(r.start_time), from)) / span * 100);
  const lane = doctors.value.findIndex((d) => d.id === r.user_id);
  const h = 100 / doctors.value.length;
  return { left: left + '%', width: width + '%', top: lane * h + '%', height: h + '%', background: doctorColor(r.user_id) };
}

const blockLabel = (b) => (b.starts_at.slice(0, 10) === b.ends_at.slice(0, 10) ? `${dateTime(b.starts_at)} – ${b.ends_at.slice(11, 16)}` : `${dateTime(b.starts_at)} → ${dateTime(b.ends_at)}`);

async function load() {
  const { data } = await api.get('/schedules');
  doctors.value = data.doctors;
  rows.value = data.schedules.filter((s) => data.doctors.some((d) => d.id === s.user_id)).map((s) => ({ ...s, _k: ++k }));
  blocks.value = data.blocks;
  snapshot.value = clean();
  if (!doctors.value.some((d) => d.id === doctorId.value)) doctorId.value = doctors.value[0]?.id ?? null;
}

async function save() {
  saving.value = true;
  try {
    await api.put('/schedules', { schedules: JSON.parse(clean()) });
    toast('Horario guardado');
    await load();
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}

async function addBlock() {
  const b = block.value;
  const payload = {
    user_id: b.user_id,
    starts_at: `${b.from} ${b.partial ? b.fromTime : '00:00'}`,
    ends_at: `${b.to || b.from} ${b.partial ? b.toTime : '23:59'}`,
    reason: b.reason,
  };
  try {
    const { data } = await api.post('/schedule-blocks', payload);
    toast(data.affected_appointments ? `Bloqueado. Ojo: hay ${data.affected_appointments} cita(s) en ese periodo; reagéndalas.` : 'Periodo bloqueado',
      data.affected_appointments ? 'warning' : 'success');
    block.value.reason = '';
    load();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

async function removeBlock(b) {
  if (!(await ui.ask('¿Quitar este bloqueo?', 'Esos horarios volverán a estar disponibles.', 'warning'))) return;
  await api.delete(`/schedule-blocks/${b.id}`);
  load();
}

onBeforeRouteLeave(async () => (dirty.value ? ui.ask('¿Salir sin guardar el horario?', 'Hay cambios en los turnos que no se han guardado.', 'warning') : true));
onMounted(() => { load(); catalogs.refresh(); });
</script>

<style scoped>
.day-row { padding: 10px 0; border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity)); }
.day-row:last-child { border-bottom: 0; }
.timeline { position: relative; height: 18px; border-radius: 4px; background: rgba(var(--v-border-color), .08); overflow: hidden; }
.seg { position: absolute; border-radius: 3px; opacity: .85; }
</style>
