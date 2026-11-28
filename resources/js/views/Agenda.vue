<template>
  <div>
    <div class="page-header">
      <h1>Agenda</h1>
      <v-btn-toggle v-model="view" mandatory density="compact" variant="outlined" divided color="primary">
        <v-btn value="week" prepend-icon="mdi-calendar-week">Semana</v-btn>
        <v-btn value="day" prepend-icon="mdi-calendar-today">Día</v-btn>
      </v-btn-toggle>
      <div class="d-flex align-center" style="gap: 4px">
        <v-btn icon="mdi-chevron-left" variant="text" @click="move(-1)" />
        <v-btn variant="tonal" @click="current = today()">Hoy</v-btn>
        <v-btn icon="mdi-chevron-right" variant="text" @click="move(1)" />
        <v-text-field v-model="current" type="date" density="compact" hide-details style="width: 160px" class="ml-2" />
      </div>
    </div>
    <div class="d-flex align-center flex-wrap mb-3" style="gap: 8px">
      <div class="text-subtitle-1 font-weight-medium mr-auto">{{ rangeLabel }}</div>
      <v-chip-group v-if="catalogs.doctors.length > 1" v-model="doctorFilter" selected-class="text-primary">
        <v-chip :value="null" filter variant="outlined">Todos</v-chip>
        <v-chip v-for="d in catalogs.doctors" :key="d.id" :value="d.id" filter variant="outlined">
          <v-icon icon="mdi-circle" :color="d.color" size="10" class="mr-1" />{{ d.name }}{{ d.id === auth.user?.id ? ' (yo)' : '' }}
        </v-chip>
      </v-chip-group>
    </div>

    <!-- ===== Semana ===== -->
    <v-card v-if="view === 'week'" class="overflow-x-auto">
      <div class="week" :class="{ 'is-dragging': drag?.active }" :style="{ gridTemplateColumns: `56px repeat(${days.length}, minmax(130px, 1fr))` }">
        <div class="head" />
        <div v-for="dd in days" :key="dd.date" class="head clickable" :class="{ today: dd.date === today() }" @click="openDay(dd.date)">
          <div class="text-caption text-uppercase">{{ dd.short }}</div>
          <div class="text-h6">{{ dd.num }}</div>
        </div>

        <div class="hours">
          <div v-for="h in hours" :key="h" class="hour-label" :style="{ height: HOUR + 'px' }">{{ String(h).padStart(2, '0') }}:00</div>
        </div>
        <div v-for="dd in days" :key="'c' + dd.date" class="day-col" :data-date="dd.date" :style="{ height: hours.length * HOUR + 'px' }" @click="clickCell($event, dd.date)">
          <div v-for="(b, i) in openRanges(dd)" :key="i" class="open-range" :style="b" />
          <div v-if="dd.date === today() && nowTop !== null" class="now-line" :style="{ top: nowTop + 'px' }" />
          <div v-for="a in byDay[dd.date] || []" :key="a.id" class="appt" :class="['st-' + a.status, { movable: canMove(a), 'drag-source': drag?.active && drag.id === a.id }]"
            :style="apptStyle(a, dd.date)" :title="apptTitle(a)" @click.stop="openAppt(a)" @pointerdown="startDrag($event, a, 'move')">
            <div class="font-weight-medium text-truncate"><v-icon v-if="a.source === 'en_linea'" icon="mdi-web" size="12" title="Agendada en línea" /> {{ hm(a.starts_at) }} {{ a.patient.full_name }}</div>
            <div class="text-truncate opacity-80">{{ a.service?.name }}</div>
            <div v-if="canMove(a)" class="resize" title="Arrastra para cambiar la duración" @pointerdown.stop="startDrag($event, a, 'resize')" />
          </div>
          <!-- Vista previa mientras se arrastra -->
          <div v-if="drag?.active && drag.date === dd.date" class="appt ghost" :class="{ conflict: drag.conflict }"
            :style="{ top: topOfMin(drag.start) + 'px', height: Math.max(22, drag.duration / 60 * HOUR - 2) + 'px', borderLeftColor: doctorColor(drag.appt.user_id) }">
            <div class="font-weight-bold">{{ minToTime(drag.start) }}–{{ minToTime(drag.start + drag.duration) }}</div>
            <div class="text-truncate">{{ drag.appt.patient.full_name }}</div>
            <div v-if="drag.conflict" class="text-caption">Choca con otra cita</div>
          </div>
        </div>
      </div>
    </v-card>

    <!-- ===== Día ===== -->
    <v-card v-else>
      <v-list v-if="(byDay[current] || []).length" lines="two" class="py-0">
        <template v-for="(a, i) in byDay[current]" :key="a.id">
          <v-divider v-if="i" />
          <v-list-item class="py-3" :class="{ 'text-disabled': ['cancelada', 'no_asistio'].includes(a.status) }">
            <template #prepend>
              <div class="text-center mr-4" style="width: 52px">
                <div class="text-subtitle-1 font-weight-bold">{{ hm(a.starts_at) }}</div>
                <div class="text-caption text-medium-emphasis">{{ hm(a.ends_at) }}</div>
              </div>
            </template>
            <v-list-item-title class="font-weight-medium">{{ a.patient.full_name }} <span class="text-caption text-medium-emphasis">{{ a.patient.phone }}</span></v-list-item-title>
            <v-list-item-subtitle>
              <v-chip :color="STATUS[a.status].color" size="x-small" variant="flat" class="mr-1">{{ STATUS[a.status].label }}</v-chip>
              <v-chip v-if="a.source === 'en_linea'" size="x-small" variant="outlined" prepend-icon="mdi-web" class="mr-1">En línea</v-chip>
              <span v-if="a.doctor && catalogs.doctors.length > 1" class="mr-1"><v-icon icon="mdi-circle" :color="a.doctor.color" size="10" /> {{ a.doctor.name }} ·</span>
              {{ a.service?.name }}<span v-if="a.reason"> · {{ a.reason }}</span>
            </v-list-item-subtitle>
            <div class="mt-2"><AppointmentActions :appt="a" /></div>
          </v-list-item>
        </template>
      </v-list>
      <div v-else class="pa-8 text-center text-medium-emphasis">
        Sin citas este día.
        <div class="mt-3"><v-btn color="primary" variant="tonal" prepend-icon="mdi-calendar-plus" @click="ui.openAppointment(null, { date: current })">Agendar</v-btn></div>
      </div>
    </v-card>

    <div class="d-flex flex-wrap mt-3 text-caption" style="gap: 12px">
      <span v-for="(s, k) in STATUS" :key="k" class="d-flex align-center"><span class="legend" :class="'st-' + k" />{{ s.label }}</span>
      <span v-if="view === 'week'" class="d-none d-md-flex align-center text-medium-emphasis ml-auto">
        <v-icon icon="mdi-cursor-move" size="14" class="mr-1" />Arrastra una cita para cambiarla de hora o de día; jala su borde inferior para cambiar la duración.
      </span>
    </div>

    <!-- Detalle de cita -->
    <v-dialog :model-value="!!selected" max-width="520" @update:model-value="selected = null">
      <v-card v-if="selected" class="pa-2">
        <v-card-title class="d-flex align-center">
          {{ selected.patient.full_name }}
          <v-spacer /><v-chip v-if="selected.source === 'en_linea'" variant="outlined" prepend-icon="mdi-web" class="mr-2">En línea</v-chip><v-chip :color="STATUS[selected.status].color" variant="flat">{{ STATUS[selected.status].label }}</v-chip>
        </v-card-title>
        <v-card-text>
          <div class="mb-1"><v-icon icon="mdi-clock-outline" size="18" class="mr-1" />{{ longDate(selected.starts_at) }}, {{ hm(selected.starts_at) }}–{{ hm(selected.ends_at) }}</div>
          <div v-if="selected.doctor" class="mb-1"><v-icon icon="mdi-stethoscope" size="18" class="mr-1" :color="selected.doctor.color" />{{ selected.doctor.name }}</div>
          <div v-if="selected.service" class="mb-1"><v-icon icon="mdi-tag" size="18" class="mr-1" />{{ selected.service.name }} · {{ money(selected.price) }}</div>
          <div v-if="selected.patient.phone" class="mb-1"><v-icon icon="mdi-phone" size="18" class="mr-1" />{{ selected.patient.phone }}</div>
          <div v-if="selected.reason" class="mb-1"><v-icon icon="mdi-text" size="18" class="mr-1" />{{ selected.reason }}</div>
          <div v-if="selected.notes" class="text-medium-emphasis">{{ selected.notes }}</div>
          <div v-if="selected.cancel_reason" class="text-error">Motivo: {{ selected.cancel_reason }}</div>
          <v-divider class="my-3" />
          <AppointmentActions :appt="selected" />
        </v-card-text>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import api, { errorMessage, toast } from '@/api';
import { useAuthStore } from '@/stores/auth';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import AppointmentActions from '@/components/AppointmentActions.vue';
import { STATUS, addDays, dateTime, hm, longDate, money, parseDate, today, waLink, weekStart } from '@/utils/format';

const HOUR = 64; // px por hora
const ui = useUiStore();
const catalogs = useCatalogStore();
const { mobile } = useDisplay();

const view = ref(mobile.value ? 'day' : 'week');
const current = ref(today());
const appts = ref([]);
const schedules = ref([]);
const selected = ref(null);
const auth = useAuthStore();
// Cada médico ve primero su propia agenda; recepción ve a todos
const doctorFilter = ref(auth.isDoctor && catalogs.doctors.length > 1 && catalogs.doctors.some((d) => d.id === auth.user?.id) ? auth.user.id : null);
const doctorColor = (id) => catalogs.doctorById(id)?.color || '#0E7490';
const nowTick = ref(Date.now());

const start = computed(() => (view.value === 'week' ? weekStart(current.value) : current.value));
const end = computed(() => (view.value === 'week' ? addDays(start.value, 6) : current.value));

/** Domingo solo aparece si hay horario o citas ese día. */
const days = computed(() => Array.from({ length: 7 }, (_, i) => addDays(start.value, i))
  .filter((dt) => parseDate(dt).getDay() !== 0 || visibleSchedules.value.some((s) => s.day_of_week === 0) || byDay.value[dt]?.length)
  .map((dt) => { const d = parseDate(dt); return { date: dt, dow: d.getDay(), num: d.getDate(), short: d.toLocaleDateString('es-MX', { weekday: 'short' }) }; }));

const hours = computed(() => {
  const times = visibleSchedules.value.flatMap((s) => [s.start_time, s.end_time]);
  appts.value.forEach((a) => times.push(hm(a.starts_at), hm(a.ends_at)));
  const first = times.length ? Math.min(...times.map((t) => +t.slice(0, 2))) : 8;
  const last = times.length ? Math.max(...times.map((t) => +t.slice(0, 2) + (t.slice(3) > '00' ? 1 : 0))) : 20;
  return Array.from({ length: Math.max(1, last - first) }, (_, i) => first + i);
});
const minutesOf = (t) => +t.slice(0, 2) * 60 + +t.slice(3, 5);
const topOf = (t) => (minutesOf(t) - hours.value[0] * 60) / 60 * HOUR;

const byDay = computed(() => appts.value.reduce((m, a) => { (m[a.starts_at.slice(0, 10)] ??= []).push(a); return m; }, {}));

/** Médicos con turno o citas ese día (para dividir la columna en carriles). */
function lanesOf(dt) {
  const dow = parseDate(dt).getDay();
  const ids = new Set([...schedules.value.filter((s) => s.day_of_week === dow).map((s) => s.user_id), ...(byDay.value[dt] || []).map((a) => a.user_id)]);
  return catalogs.doctors.map((d) => d.id).filter((id) => ids.has(id));
}

function apptStyle(a, dt) {
  const top = topOf(hm(a.starts_at));
  const h = Math.max(22, (minutesOf(hm(a.ends_at)) - minutesOf(hm(a.starts_at))) / 60 * HOUR - 2);
  const style = { top: top + 'px', height: h + 'px', borderLeftColor: doctorColor(a.user_id) };
  // Solo se dividen en carriles si dos médicos se traslapan ese día
  const lanes = doctorFilter.value ? [] : lanesOf(dt);
  const overlaps = lanes.length > 1 && (byDay.value[dt] || []).some((b) => b.user_id !== a.user_id && b.starts_at < a.ends_at && b.ends_at > a.starts_at);
  if (overlaps) {
    const w = 100 / lanes.length;
    Object.assign(style, { left: `calc(${lanes.indexOf(a.user_id) * w}% + 2px)`, right: 'auto', width: `calc(${w}% - 4px)` });
  }
  return style;
}
const visibleSchedules = computed(() => schedules.value.filter((s) => !doctorFilter.value || s.user_id === doctorFilter.value));
const openRanges = (dd) => visibleSchedules.value.filter((s) => s.day_of_week === dd.dow)
  .map((s) => ({ top: topOf(s.start_time) + 'px', height: (minutesOf(s.end_time) - minutesOf(s.start_time)) / 60 * HOUR + 'px' }));

const nowTop = computed(() => {
  const d = new Date(nowTick.value);
  const t = `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
  const top = topOf(t);
  return top >= 0 && top <= hours.value.length * HOUR ? top : null;
});

const rangeLabel = computed(() => (view.value === 'day' ? longDate(current.value)
  : `${parseDate(start.value).toLocaleDateString('es-MX', { day: 'numeric', month: 'short' })} – ${parseDate(end.value).toLocaleDateString('es-MX', { day: 'numeric', month: 'long', year: 'numeric' })}`));

function move(dir) { current.value = addDays(current.value, dir * (view.value === 'week' ? 7 : 1)); }
function openDay(dt) { current.value = dt; view.value = 'day'; }

/** Clic en un espacio vacío: nueva cita en esa hora (redondeada al intervalo de la agenda). */
function clickCell(ev, dt) {
  if (justDragged) return;
  const step = catalogs.settings?.slot_minutes || 15;
  const y = ev.offsetY;
  const mins = Math.floor((hours.value[0] * 60 + (y / HOUR) * 60) / step) * step;
  const time = `${String(Math.floor(mins / 60)).padStart(2, '0')}:${String(mins % 60).padStart(2, '0')}`;
  ui.openAppointment(null, { date: dt, time, user_id: doctorFilter.value });
}

// ===================== Arrastrar para mover / cambiar duración =====================
const drag = ref(null);
let justDragged = false; // evita que el "clic" al soltar abra el detalle o una cita nueva
const DRAG_THRESHOLD = 4; // px antes de considerar que es arrastre y no clic

const canMove = (a) => ['programada', 'confirmada'].includes(a.status);
const apptTitle = (a) => [a.doctor?.name, a.patient.full_name, canMove(a) && !mobile.value ? 'Arrastra para mover' : null].filter(Boolean).join(' · ');
const minToTime = (m) => `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`;
const topOfMin = (m) => (m - hours.value[0] * 60) / 60 * HOUR;
const stepMin = () => catalogs.settings?.slot_minutes || 15;
const snap = (m) => Math.round(m / stepMin()) * stepMin();

function openAppt(a) {
  if (justDragged) return;
  selected.value = a;
}

function startDrag(ev, a, mode) {
  // Solo con mouse o lápiz: en pantallas táctiles se usa el diálogo (no estorba al desplazarse)
  if (!canMove(a) || ev.button !== 0 || ev.pointerType === 'touch') return;
  ev.currentTarget.setPointerCapture?.(ev.pointerId);
  const startMin = minutesOf(hm(a.starts_at));
  drag.value = {
    id: a.id, appt: a, mode, x0: ev.clientX, y0: ev.clientY, active: false,
    origDate: a.starts_at.slice(0, 10), origStart: startMin, origDuration: minutesOf(hm(a.ends_at)) - startMin,
    date: a.starts_at.slice(0, 10), start: startMin, duration: minutesOf(hm(a.ends_at)) - startMin, conflict: false,
  };
  window.addEventListener('pointermove', onDragMove);
  window.addEventListener('pointerup', onDragEnd);
  window.addEventListener('keydown', onDragKey);
}

function onDragMove(ev) {
  const d = drag.value;
  if (!d) return;
  const dy = ev.clientY - d.y0;
  if (!d.active && Math.hypot(ev.clientX - d.x0, dy) < DRAG_THRESHOLD) return;
  d.active = true;
  const first = hours.value[0] * 60;
  const last = (hours.value.at(-1) + 1) * 60;
  if (d.mode === 'resize') {
    d.duration = Math.max(stepMin(), Math.min(last - d.start, snap(d.origDuration + dy / HOUR * 60)));
  } else {
    // Columna (día) bajo el puntero; la hora conserva el punto donde se tomó la cita
    const col = document.elementsFromPoint(ev.clientX, ev.clientY).find((el) => el.classList?.contains('day-col'));
    if (col) d.date = col.dataset.date;
    d.start = Math.max(first, Math.min(last - d.duration, snap(d.origStart + dy / HOUR * 60)));
  }
  // Aviso visual si choca con otra cita del mismo médico
  const s = `${d.date} ${minToTime(d.start)}`;
  const e = `${d.date} ${minToTime(d.start + d.duration)}`;
  d.conflict = (byDay.value[d.date] || []).some((b) => b.id !== d.id && b.user_id === d.appt.user_id && !['cancelada', 'no_asistio'].includes(b.status) && b.starts_at < e && b.ends_at > s);
}

function stopListening() {
  window.removeEventListener('pointermove', onDragMove);
  window.removeEventListener('pointerup', onDragEnd);
  window.removeEventListener('keydown', onDragKey);
}

function onDragKey(ev) {
  if (ev.key === 'Escape') { stopListening(); drag.value = null; }
}

function onDragEnd() {
  stopListening();
  const d = drag.value;
  drag.value = null;
  if (!d?.active) return; // fue un clic normal
  justDragged = true;
  setTimeout(() => { justDragged = false; }, 0);
  if (d.date === d.origDate && d.start === d.origStart && d.duration === d.origDuration) return;
  const startsAt = `${d.date} ${minToTime(d.start)}`;
  if (d.mode === 'move' && parseDate(startsAt) < new Date()) {
    toast('No se puede mover una cita a una hora que ya pasó', 'warning');
    return;
  }
  moveAppt(d.appt, { starts_at: startsAt, duration_minutes: d.duration }, d.mode);
}

/** Guarda el cambio (con vista previa inmediata) y ofrece deshacer o avisar al paciente. */
async function moveAppt(a, payload, mode, force = false) {
  const before = { starts_at: a.starts_at, ends_at: a.ends_at };
  Object.assign(a, { starts_at: payload.starts_at, ends_at: `${payload.starts_at.slice(0, 10)} ${minToTime(minutesOf(payload.starts_at.slice(11)) + payload.duration_minutes)}` });
  try {
    const { data } = await api.patch(`/appointments/${a.id}/move`, { ...payload, force });
    const name = a.patient.first_name || a.patient.full_name;
    const when = `${longDate(data.starts_at).toLowerCase()} a las ${hm(data.starts_at)}`;
    const msg = `Hola ${name}, le avisamos de ${catalogs.settings?.clinic_name || 'el consultorio'} que su cita se cambió al ${when}. Si no le queda, responda a este mensaje.`;
    const actions = [{ label: 'Deshacer', icon: 'mdi-undo', onClick: () => undo(a, data.previous) }];
    if (mode === 'move' && a.patient.phone) actions.push({ label: 'Avisar', icon: 'mdi-whatsapp', onClick: () => window.open(waLink(a.patient.phone, msg), '_blank') });
    toast(mode === 'resize' ? `${name}: ahora termina a las ${hm(data.ends_at)}` : `${name}: ${dateTime(data.starts_at)}`, 'success', actions);
    ui.changed();
  } catch (e) {
    Object.assign(a, before);
    if (e.response?.status === 409 && e.response.data?.needs_confirmation) {
      if (await ui.ask('¿Mover de todos modos?', e.response.data.message, 'warning')) return moveAppt(a, payload, mode, true);
      return;
    }
    toast(errorMessage(e), 'error');
  }
}

async function undo(a, prev) {
  try {
    await api.patch(`/appointments/${a.id}/move`, { ...prev, force: true });
    toast('Cambio deshecho');
    ui.changed();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

let loadId = 0;
async function load() {
  const id = ++loadId;
  try {
    const { data } = await api.get('/appointments', { params: { from: start.value, to: end.value, doctor_id: doctorFilter.value || undefined } });
    // Si hubo otra recarga después (p. ej. mover y deshacer rápido), se descarta esta respuesta vieja
    if (id !== loadId) return;
    appts.value = data;
    if (selected.value) selected.value = data.find((a) => a.id === selected.value.id) || null;
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

watch([start, end, doctorFilter], load);
watch(() => ui.version, load);
let timer;
onMounted(async () => {
  schedules.value = (await api.get('/schedules')).data.schedules;
  load();
  timer = setInterval(() => { nowTick.value = Date.now(); }, 60000);
});
onBeforeUnmount(() => { clearInterval(timer); stopListening(); });
</script>

<style scoped>
.week { display: grid; min-width: 760px; }
.head { position: sticky; top: 0; z-index: 2; background: rgb(var(--v-theme-surface)); border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity)); text-align: center; padding: 8px 0; }
.head.today { color: rgb(var(--v-theme-primary)); font-weight: 600; }
.hours { border-right: 1px solid rgba(var(--v-border-color), var(--v-border-opacity)); }
.hour-label { font-size: 11px; opacity: .6; text-align: right; padding-right: 6px; transform: translateY(-7px); }
.hour-label:first-child { transform: none; }
.day-col {
  position: relative; border-right: 1px solid rgba(var(--v-border-color), var(--v-border-opacity)); cursor: copy;
  background-image: repeating-linear-gradient(to bottom, transparent 0, transparent 63px, rgba(var(--v-border-color), .12) 63px, rgba(var(--v-border-color), .12) 64px);
  background-color: rgba(var(--v-border-color), .04);
}
.open-range { position: absolute; left: 0; right: 0; background: rgb(var(--v-theme-surface)); pointer-events: none; }
.now-line { position: absolute; left: 0; right: 0; height: 2px; background: rgb(var(--v-theme-error)); z-index: 3; pointer-events: none; }
.appt {
  position: absolute; left: 3px; right: 3px; z-index: 1; border-radius: 6px; padding: 2px 6px; font-size: 12px; line-height: 1.3;
  overflow: hidden; cursor: pointer; border-left: 4px solid; background: rgba(var(--v-theme-primary), .12);
}
.appt:hover { filter: brightness(.95); box-shadow: 0 1px 4px rgba(0,0,0,.15); }
.st-confirmada { background: rgba(var(--v-theme-info), .16); }
.st-en_espera { background: rgba(var(--v-theme-warning), .22); }
.st-en_consulta { background: rgba(var(--v-theme-primary), .28); }
.st-atendida { background: rgba(var(--v-theme-success), .16); }
.st-cancelada, .st-no_asistio { background: rgba(var(--v-theme-error), .08); text-decoration: line-through; opacity: .6; }
.st-programada { background: rgba(var(--v-border-color), .1); }
/* Arrastrar */
.appt.movable { cursor: grab; user-select: none; }
.appt .resize { position: absolute; left: 0; right: 0; bottom: 0; height: 7px; cursor: ns-resize; }
.appt .resize:hover { background: rgba(var(--v-theme-primary), .35); }
.is-dragging, .is-dragging * { cursor: grabbing !important; user-select: none; }
.is-dragging .appt:not(.ghost) { pointer-events: none; }
.appt.drag-source { opacity: .3; }
.appt.ghost {
  z-index: 4; pointer-events: none; background: rgba(var(--v-theme-primary), .22); box-shadow: 0 4px 14px rgba(0,0,0,.22);
  outline: 2px dashed rgb(var(--v-theme-primary)); outline-offset: -2px;
}
.appt.ghost.conflict { background: rgba(var(--v-theme-error), .2); outline-color: rgb(var(--v-theme-error)); }
.legend { display: inline-block; width: 14px; height: 14px; border-radius: 3px; margin-right: 4px; border: 1px solid rgba(var(--v-border-color), .3); }
</style>
