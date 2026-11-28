<template>
  <div class="chart-box" :style="{ height: height + 'px' }">
    <canvas ref="canvas" />
  </div>
</template>

<script setup>
import { computed, markRaw, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useTheme } from 'vuetify';
import {
  ArcElement, BarController, BarElement, CategoryScale, Chart, DoughnutController, Filler, Legend, LinearScale,
  LineController, LineElement, PointElement, Tooltip,
} from 'chart.js';
import { money } from '@/utils/format';

Chart.register(
  ArcElement, BarController, BarElement, CategoryScale, DoughnutController, Filler, Legend, LinearScale,
  LineController, LineElement, PointElement, Tooltip,
);

const props = defineProps({
  type: { type: String, default: 'bar' },
  data: { type: Object, required: true },
  options: { type: Object, default: () => ({}) },
  height: { type: Number, default: 280 },
  moneyAxis: { type: Boolean, default: true },
  /** Franjas horizontales de referencia (rango normal): [{ from, to, color }] en unidades del eje Y. */
  bands: { type: Array, default: () => [] },
});

/** Dibuja las franjas detrás de las líneas. */
const bandsPlugin = {
  id: 'bands',
  beforeDatasetsDraw(chart) {
    const { ctx, chartArea: a, scales: { y } } = chart;
    if (!y || !props.bands.length) return;
    ctx.save();
    for (const b of props.bands) {
      const top = Math.max(a.top, y.getPixelForValue(b.to));
      const bottom = Math.min(a.bottom, y.getPixelForValue(b.from));
      if (bottom <= top) continue;
      ctx.fillStyle = b.color || 'rgba(22,163,74,.10)';
      ctx.fillRect(a.left, top, a.right - a.left, bottom - top);
    }
    ctx.restore();
  },
};

const canvas = ref(null);
const theme = useTheme();
let chart = null;

const mergedOptions = computed(() => {
  const dark = theme.global.current.value.dark;
  const text = dark ? 'rgba(255,255,255,.7)' : 'rgba(0,0,0,.65)';
  const grid = dark ? 'rgba(255,255,255,.08)' : 'rgba(0,0,0,.06)';
  const base = {
    responsive: true,
    maintainAspectRatio: false,
    animation: { duration: 400 },
    plugins: {
      legend: { labels: { color: text, usePointStyle: true, boxWidth: 8, padding: 14 } },
      tooltip: {
        callbacks: {
          label: (ctx) => {
            const v = ctx.parsed?.y ?? ctx.parsed;
            const label = ctx.dataset.label || ctx.label || '';
            return `${label}: ${props.moneyAxis ? money(v) : v}`;
          },
        },
      },
    },
  };
  if (props.type !== 'doughnut') {
    base.scales = {
      x: { ticks: { color: text }, grid: { display: false } },
      y: {
        ticks: { color: text, callback: (v) => (props.moneyAxis ? '$' + Intl.NumberFormat('es-MX', { notation: 'compact' }).format(v) : v) },
        grid: { color: grid },
        beginAtZero: true,
      },
    };
  } else {
    base.cutout = '68%';
    base.plugins.legend.position = 'right';
  }
  return deepMerge(base, props.options);
});

function deepMerge(a, b) {
  const out = { ...a };
  for (const [k, v] of Object.entries(b || {})) {
    out[k] = v && typeof v === 'object' && !Array.isArray(v) && typeof a[k] === 'object' ? deepMerge(a[k], v) : v;
  }
  return out;
}

/** Copia profunda simple para que Chart.js no mute los objetos reactivos de Vue. */
const plain = (o) => JSON.parse(JSON.stringify(o));

function render() {
  chart?.destroy();
  if (!canvas.value) return;
  chart = markRaw(new Chart(canvas.value, { type: props.type, data: plain(props.data), options: mergedOptions.value, plugins: [bandsPlugin] }));
}

watch(() => props.data, (d) => {
  if (!chart) return render();
  chart.data = plain(d);
  chart.update();
}, { deep: true });

watch([mergedOptions, () => props.type, () => JSON.stringify(props.bands)], render);

onMounted(render);
onBeforeUnmount(() => chart?.destroy());
</script>
