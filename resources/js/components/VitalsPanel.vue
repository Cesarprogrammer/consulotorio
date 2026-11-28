<template>
  <div>
    <div v-if="!vitals.length" class="pa-8 text-center text-medium-emphasis">
      <v-icon icon="mdi-chart-line" size="40" class="mb-2" /><br>
      Aún no hay signos vitales registrados.<br>
      <span class="text-body-2">Se toman de cada consulta (peso, presión, glucosa…).</span>
    </div>

    <template v-else>
      <!-- Últimos valores -->
      <v-row dense class="mb-2">
        <v-col v-for="t in tiles" :key="t.key" cols="6" sm="4" lg="2">
          <v-card variant="outlined" class="pa-3 h-100 clickable" :class="{ 'tile-on': focus === t.key }" @click="focus = focus === t.key ? null : t.key">
            <div class="stat-label">{{ t.label }}</div>
            <div class="d-flex align-baseline flex-wrap" style="gap: 4px">
              <span class="text-h6 font-weight-bold">{{ t.value }}</span><span class="text-caption text-medium-emphasis">{{ t.unit }}</span>
              <span v-if="t.delta" class="text-caption font-weight-medium" :class="`text-${t.delta.color}`">
                <v-icon :icon="t.delta.up ? 'mdi-arrow-up' : 'mdi-arrow-down'" size="12" />{{ t.delta.text }}
              </span>
            </div>
            <v-chip v-if="t.flag" :color="t.flag.color" size="x-small" variant="flat" class="mt-1">{{ t.flag.text }}</v-chip>
            <div class="text-caption text-medium-emphasis mt-1">{{ shortDate(t.date) }}</div>
          </v-card>
        </v-col>
      </v-row>

      <div class="d-flex align-center flex-wrap mb-3" style="gap: 8px">
        <v-chip-group v-model="range" mandatory selected-class="text-primary">
          <v-chip value="6" filter variant="outlined">6 meses</v-chip>
          <v-chip value="12" filter variant="outlined">1 año</v-chip>
          <v-chip value="all" filter variant="outlined">Todo</v-chip>
        </v-chip-group>
        <v-chip v-if="focus && mode === 'charts'" closable color="primary" variant="tonal" @click:close="focus = null">
          Solo {{ tiles.find((t) => t.key === focus)?.label.toLowerCase() }}
        </v-chip>
        <v-spacer />
        <v-btn-toggle v-model="mode" mandatory density="compact" variant="outlined" divided color="primary">
          <v-btn value="charts" prepend-icon="mdi-chart-line">Gráficas</v-btn>
          <v-btn value="table" prepend-icon="mdi-table">Tabla</v-btn>
        </v-btn-toggle>
      </div>

      <v-alert v-if="minor" type="info" variant="tonal" density="compact" class="mb-3">
        Paciente menor de edad: no se muestran rangos ni clasificaciones (los de referencia son para adultos).
      </v-alert>
      <div v-if="!shown.length" class="pa-6 text-center text-medium-emphasis">Sin registros en este periodo.</div>

      <!-- Gráficas -->
      <v-row v-else-if="mode === 'charts'">
        <v-col v-for="c in charts" :key="c.key" cols="12" :md="focus ? 12 : 6">
          <v-card variant="outlined" class="pa-4">
            <div class="d-flex align-center mb-1">
              <div class="stat-label">{{ c.title }}</div><v-spacer />
              <span v-if="c.hint" class="text-caption text-medium-emphasis">{{ c.hint }}</span>
            </div>
            <ChartView type="line" :data="c.data" :bands="c.bands" :height="focus ? 300 : 210" :money-axis="false" :options="c.options" />
          </v-card>
        </v-col>
        <v-col cols="12" class="text-caption text-medium-emphasis pt-0">
          <span v-if="!minor"><span class="band-dot" /> Franja verde: rango de referencia en adultos. </span>Toca un punto para abrir esa consulta.
        </v-col>
      </v-row>

      <!-- Tabla -->
      <v-card v-else variant="outlined">
        <v-table density="compact" hover class="vitals-table">
          <thead>
            <tr><th>Fecha</th><th>Peso</th><th>IMC</th><th>TA</th><th>FC</th><th>FR</th><th>Temp.</th><th>SpO₂</th><th>Glucosa</th><th v-if="catalogs.doctors.length > 1">Médico</th></tr>
          </thead>
          <tbody>
            <tr v-for="v in [...shown].reverse()" :key="v.id" class="clickable" @click="router.push(`/consultas/${v.id}`)">
              <td class="text-no-wrap">{{ date(v.date) }}</td>
              <td>{{ v.weight ?? '—' }}</td>
              <td :class="cls(bmiFlag(v.bmi))">{{ v.bmi ?? '—' }}</td>
              <td :class="cls(bpFlag(v))" class="text-no-wrap">{{ v.systolic ? `${v.systolic}/${v.diastolic ?? '—'}` : '—' }}</td>
              <td :class="cls(rangeFlag(v.heart_rate, 'heart_rate'))">{{ v.heart_rate ?? '—' }}</td>
              <td>{{ v.respiratory_rate ?? '—' }}</td>
              <td :class="cls(rangeFlag(v.temperature, 'temperature'))">{{ v.temperature ?? '—' }}</td>
              <td :class="cls(rangeFlag(v.oxygen_saturation, 'oxygen_saturation'))">{{ v.oxygen_saturation ?? '—' }}</td>
              <td :class="cls(rangeFlag(v.glucose, 'glucose'))">{{ v.glucose ?? '—' }}</td>
              <td v-if="catalogs.doctors.length > 1" class="text-medium-emphasis">{{ v.doctor?.name }}</td>
            </tr>
          </tbody>
        </v-table>
      </v-card>
    </template>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import ChartView from '@/components/ChartView.vue';
import { useCatalogStore } from '@/stores/catalogs';
import { bmiLabel, date, parseDate, shortDate } from '@/utils/format';

const props = defineProps({ vitals: { type: Array, required: true }, age: { type: Number, default: null } });
const router = useRouter();
const catalogs = useCatalogStore();
const range = ref('12');
const mode = ref('charts');
const focus = ref(null);

const minor = computed(() => props.age !== null && props.age < 18);
const GREEN = 'rgba(22,163,74,.12)';

/** Rangos de referencia en adultos. `higherIsBad`: si subir es mala señal (para colorear el cambio). */
const REF = {
  weight: { label: 'Peso', unit: 'kg', color: '#0E7490' },
  bp: { label: 'Presión', unit: 'mmHg', higherIsBad: true },
  glucose: { label: 'Glucosa', unit: 'mg/dL', color: '#D97706', min: 70, max: 100, higherIsBad: true },
  heart_rate: { label: 'Frec. cardiaca', unit: 'lpm', color: '#DB2777', min: 60, max: 100 },
  temperature: { label: 'Temperatura', unit: '°C', color: '#EA580C', min: 36, max: 37.5, higherIsBad: true },
  oxygen_saturation: { label: 'Saturación O₂', unit: '%', color: '#2563EB', min: 95, max: 100, higherIsBad: false },
};

const shown = computed(() => {
  if (range.value === 'all') return props.vitals;
  const from = new Date();
  from.setMonth(from.getMonth() - Number(range.value));
  return props.vitals.filter((v) => parseDate(v.date) >= from);
});

// ---- Clasificación ----
function bpFlag(v) {
  if (minor.value || !v.systolic || !v.diastolic) return null;
  const s = v.systolic; const d = v.diastolic;
  if (s >= 180 || d >= 120) return { text: 'Crisis hipertensiva', color: 'error' };
  if (s >= 140 || d >= 90) return { text: 'Alta (grado 2)', color: 'error' };
  if (s >= 130 || d >= 80) return { text: 'Alta (grado 1)', color: 'warning' };
  if (s >= 120) return { text: 'Elevada', color: 'warning' };
  if (s < 90 || d < 60) return { text: 'Baja', color: 'warning' };
  return { text: 'Normal', color: 'success' };
}
const bmiFlag = (bmi) => (minor.value || !bmi ? null : bmiLabel(bmi));
function rangeFlag(value, key) {
  if (minor.value || value == null) return null;
  if (key === 'temperature') return value >= 38 ? { text: 'Fiebre', color: 'error' } : value >= 37.5 ? { text: 'Febrícula', color: 'warning' } : value < 35.5 ? { text: 'Baja', color: 'warning' } : { text: 'Normal', color: 'success' };
  if (key === 'glucose') return value < 70 ? { text: 'Baja', color: 'error' } : value >= 126 ? { text: 'Alta', color: 'error' } : value >= 100 ? { text: 'Elevada', color: 'warning' } : { text: 'Normal', color: 'success' };
  if (key === 'oxygen_saturation') return value < 92 ? { text: 'Baja', color: 'error' } : value < 95 ? { text: 'Limítrofe', color: 'warning' } : { text: 'Normal', color: 'success' };
  const r = REF[key];
  return value < r.min ? { text: 'Baja', color: 'warning' } : value > r.max ? { text: 'Alta', color: 'warning' } : { text: 'Normal', color: 'success' };
}
const cls = (flag) => (flag && flag.color !== 'success' ? `text-${flag.color} font-weight-bold` : '');

// ---- Tarjetas con el último valor y el cambio respecto al anterior ----
const lastTwo = (key) => props.vitals.filter((v) => v[key] != null).slice(-2);
/** Cambio vs. la medición anterior. Solo se colorea (mejora/empeora) si el valor actual está fuera de lo normal. */
function delta(key, higherIsBad, decimals = 0, flag = null) {
  const [a, b] = lastTwo(key);
  if (!b || a[key] === b[key]) return null;
  const diff = b[key] - a[key];
  const up = diff > 0;
  const neutral = higherIsBad === undefined || minor.value || !flag || flag.color === 'success';
  const color = neutral ? 'medium-emphasis' : (up === higherIsBad ? 'error' : 'success');
  return { up, text: Math.abs(diff).toFixed(decimals).replace(/\.0+$/, ''), color };
}

const tiles = computed(() => {
  const out = [];
  const last = (key) => lastTwo(key).at(-1);
  const bp = last('systolic');
  if (bp) out.push({ key: 'bp', label: 'Presión', value: `${bp.systolic}/${bp.diastolic ?? '—'}`, unit: 'mmHg', date: bp.date, flag: bpFlag(bp), delta: delta('systolic', true, 0, bpFlag(bp)) });
  const w = last('weight');
  if (w) out.push({ key: 'weight', label: 'Peso', value: w.weight, unit: 'kg', date: w.date, flag: bmiFlag(w.bmi) && { ...bmiFlag(w.bmi), text: `IMC ${w.bmi} · ${bmiFlag(w.bmi).text}` }, delta: delta('weight', undefined, 1) });
  for (const key of ['glucose', 'heart_rate', 'temperature', 'oxygen_saturation']) {
    const v = last(key);
    const flag = rangeFlag(v?.[key], key);
    if (v) out.push({ key, label: REF[key].label, value: v[key], unit: REF[key].unit, date: v.date, flag, delta: delta(key, REF[key].higherIsBad, key === 'temperature' ? 1 : 0, flag) });
  }
  return out;
});

// ---- Gráficas ----
const labels = computed(() => shown.value.map((v) => shortDate(v.date)));
const series = (label, key, color) => ({
  label, data: shown.value.map((v) => v[key] ?? null), borderColor: color, backgroundColor: color, tension: 0.25, spanGaps: true, pointRadius: 4, pointHoverRadius: 7,
});
/** El eje incluye la franja de referencia y deja aire arriba y abajo. */
function axis(values, bands) {
  const all = [...values.filter((x) => x != null), ...bands.flatMap((b) => [b.from, b.to])];
  if (!all.length) return {};
  const min = Math.min(...all); const max = Math.max(...all); const pad = Math.max(1, (max - min) * 0.12);
  return { suggestedMin: Math.floor(min - pad), suggestedMax: Math.ceil(max + pad), beginAtZero: false };
}
const options = (values, bands) => ({
  scales: { y: axis(values, bands) },
  plugins: { legend: { display: false } },
  onClick: (_e, els) => { if (els.length) router.push(`/consultas/${shown.value[els[0].index].id}`); },
  onHover: (e, els) => { e.native.target.style.cursor = els.length ? 'pointer' : 'default'; },
});

const height = computed(() => props.vitals.filter((v) => v.height).at(-1)?.height || null);

const charts = computed(() => {
  const out = [];
  const has = (k) => shown.value.some((v) => v[k] != null);
  const band = (from, to) => (minor.value ? [] : [{ from, to, color: GREEN }]);

  if (has('systolic')) {
    const bands = minor.value ? [] : [{ from: 90, to: 120, color: GREEN }, { from: 60, to: 80, color: 'rgba(37,99,235,.08)' }];
    const vals = shown.value.flatMap((v) => [v.systolic, v.diastolic]);
    out.push({ key: 'bp', title: 'Presión arterial (mmHg)', hint: minor.value ? '' : 'Normal < 120/80', bands,
      data: { labels: labels.value, datasets: [series('Sistólica', 'systolic', '#DC2626'), series('Diastólica', 'diastolic', '#2563EB')] },
      options: { ...options(vals, bands), plugins: { legend: { display: true } } } });
  }
  if (has('weight')) {
    // Peso saludable para su talla: IMC 18.5–24.9
    const m = height.value / 100;
    const bands = height.value && !minor.value ? [{ from: +(18.5 * m * m).toFixed(1), to: +(24.9 * m * m).toFixed(1), color: GREEN }] : [];
    out.push({ key: 'weight', title: 'Peso (kg)', hint: bands.length ? `Saludable para ${height.value} cm: ${bands[0].from}–${bands[0].to} kg` : '', bands,
      data: { labels: labels.value, datasets: [series('Peso', 'weight', REF.weight.color)] }, options: options(shown.value.map((v) => v.weight), bands) });
  }
  for (const key of ['glucose', 'heart_rate', 'temperature', 'oxygen_saturation']) {
    if (!has(key)) continue;
    const r = REF[key];
    const bands = band(r.min, r.max);
    out.push({ key, title: `${r.label} (${r.unit})`, hint: minor.value ? '' : `Referencia ${r.min}–${r.max}${key === 'glucose' ? ' en ayunas' : ''}`, bands,
      data: { labels: labels.value, datasets: [series(r.label, key, r.color)] }, options: options(shown.value.map((v) => v[key]), bands) });
  }
  // Al tocar una tarjeta se muestra solo esa gráfica, en grande
  return focus.value && out.some((c) => c.key === focus.value) ? out.filter((c) => c.key === focus.value) : out;
});
</script>

<style scoped>
.tile-on { border-color: rgb(var(--v-theme-primary)); box-shadow: 0 0 0 1px rgb(var(--v-theme-primary)); }
.band-dot { display: inline-block; width: 12px; height: 10px; background: rgba(22,163,74,.25); border-radius: 2px; vertical-align: middle; margin-right: 2px; }
.vitals-table td, .vitals-table th { white-space: nowrap; }
</style>
