<template>
  <div class="print-wrap">
    <div class="no-print toolbar">
      <v-btn color="primary" variant="flat" prepend-icon="mdi-printer" @click="print">Imprimir</v-btn>
      <v-btn-toggle v-model="size" density="compact" variant="outlined" divided color="primary">
        <v-btn value="half">Media carta</v-btn><v-btn value="letter">Carta</v-btn>
      </v-btn-toggle>
      <v-switch v-model="showDx" label="Incluir diagnóstico" density="compact" hide-details color="primary" />
      <v-btn color="success" variant="tonal" prepend-icon="mdi-send" :disabled="!c" @click="send">PDF / Enviar</v-btn>
      <v-btn variant="text" prepend-icon="mdi-close" @click="close">Cerrar</v-btn>
    </div>
    <SendDocumentDialog />

    <div v-if="c && s" class="sheet" :class="size">
      <header>
        <div>
          <div class="doctor">{{ doctor.name }}</div>
          <div v-if="doctor.specialty">{{ doctor.specialty }}</div>
          <div v-if="doctor.professional_license">Céd. Prof. {{ doctor.professional_license }}</div>
        </div>
        <div class="clinic">
          <div class="clinic-name">{{ s.clinic_name }}</div>
          <div v-if="s.address">{{ s.address }}</div>
          <div>{{ [s.phone && `Tel. ${s.phone}`, s.email].filter(Boolean).join(' · ') }}</div>
        </div>
      </header>

      <section class="patient">
        <div><span class="lbl">Paciente:</span> <strong>{{ c.patient.full_name }}</strong></div>
        <div><span class="lbl">Edad:</span> {{ c.patient.age !== null ? `${c.patient.age} años` : '—' }}</div>
        <div><span class="lbl">Fecha:</span> {{ date(c.date, { day: 'numeric', month: 'long', year: 'numeric' }) }}</div>
      </section>
      <section v-if="vitals" class="vitals">{{ vitals }}</section>
      <section v-if="hasAllergies" class="allergy">Alergias: {{ c.patient.allergies }}</section>
      <section v-if="showDx && c.diagnosis" class="dx"><span class="lbl">Dx:</span> {{ c.diagnosis }}</section>

      <section class="rx">
        <div class="rp">Rp.</div>
        <ol>
          <li v-for="it in c.items" :key="it.id">
            <div class="med">{{ it.medication }}</div>
            <div>{{ [it.dose, it.route && `vía ${it.route.toLowerCase()}`, it.frequency?.toLowerCase(), it.duration && `durante ${it.duration}`].filter(Boolean).join(', ') }}.</div>
            <div v-if="it.instructions" class="muted">{{ it.instructions }}</div>
          </li>
        </ol>
        <div v-if="!c.items.length" class="muted">Sin medicamentos.</div>
      </section>

      <section v-if="c.indications" class="indications"><span class="lbl">Indicaciones:</span> <span style="white-space: pre-line">{{ c.indications }}</span></section>
      <section v-if="c.next_visit" class="next"><span class="lbl">Próxima cita:</span> {{ date(c.next_visit, { weekday: 'long', day: 'numeric', month: 'long' }) }}</section>

      <footer>
        <div class="sign"><div class="line" />{{ doctor.name }}</div>
        <div v-if="s.prescription_footer" class="foot">{{ s.prescription_footer }}</div>
      </footer>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import api from '@/api';
import { useAuthStore } from '@/stores/auth';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import SendDocumentDialog from '@/components/SendDocumentDialog.vue';
import { date } from '@/utils/format';

const route = useRoute();
const auth = useAuthStore();
const ui = useUiStore();
const catalogs = useCatalogStore();
const c = ref(null);
const s = ref(null);
const size = ref((() => { try { return localStorage.getItem('rxSize') || 'half'; } catch { return 'half'; } })());
const showDx = ref(true);

const doctor = computed(() => c.value.doctor || auth.user || {});
const hasAllergies = computed(() => c.value.patient.allergies && !/negad|ningun|^no$/i.test(c.value.patient.allergies.trim()));
const vitals = computed(() => {
  const v = c.value;
  return [v.weight && `Peso ${v.weight} kg`, v.height && `Talla ${v.height} cm`, v.bmi && `IMC ${v.bmi}`, v.systolic && `TA ${v.systolic}/${v.diastolic} mmHg`,
    v.heart_rate && `FC ${v.heart_rate} lpm`, v.respiratory_rate && `FR ${v.respiratory_rate} rpm`, v.temperature && `Temp ${v.temperature} °C`,
    v.oxygen_saturation && `SpO₂ ${v.oxygen_saturation}%`, v.glucose && `Glu ${v.glucose} mg/dL`].filter(Boolean).join(' · ');
});

function print() {
  try { localStorage.setItem('rxSize', size.value); } catch { /* sin almacenamiento */ }
  window.print();
}
function close() { window.close(); history.length > 1 && history.back(); }

/** El PDF respeta el tamaño y si lleva diagnóstico, igual que la impresión. */
function send() {
  ui.sendDocument({ type: 'receta', id: c.value.id, patient: c.value.patient, date: c.value.date, params: { dx: showDx.value, size: size.value } });
}

onMounted(async () => {
  catalogs.load().catch(() => {});
  const [cr, sr] = await Promise.all([api.get(`/consultations/${route.params.id}`), api.get('/settings')]);
  c.value = cr.data;
  s.value = sr.data;
  document.title = `Receta ${c.value.patient.full_name}`;
});
</script>

<style>
@media print {
  .no-print { display: none !important; }
  .v-application, .v-main, body { background: #fff !important; }
  @page { margin: 10mm; }
}
</style>

<style scoped>
.print-wrap { min-height: 100vh; background: rgb(var(--v-theme-background)); padding: 16px; }
.toolbar { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: center; margin-bottom: 16px; }
.sheet {
  background: #fff; color: #111; margin: 0 auto; padding: 14mm 14mm 10mm; font-family: Georgia, 'Times New Roman', serif; font-size: 12.5px;
  box-shadow: 0 2px 12px rgba(0,0,0,.15); display: flex; flex-direction: column;
}
.sheet.letter { width: 216mm; min-height: 279mm; }
.sheet.half { width: 216mm; min-height: 139mm; }
header { display: flex; justify-content: space-between; gap: 16px; border-bottom: 2px solid #0E7490; padding-bottom: 8px; margin-bottom: 10px; }
.doctor { font-size: 17px; font-weight: bold; color: #0E7490; }
.clinic { text-align: right; font-size: 11px; }
.clinic-name { font-weight: bold; font-size: 13px; }
.patient { display: flex; flex-wrap: wrap; gap: 6px 24px; }
.vitals { font-size: 11px; color: #444; margin-top: 4px; }
.allergy { margin-top: 6px; color: #b91c1c; font-weight: bold; }
.dx { margin-top: 6px; }
.lbl { color: #555; }
.rx { margin-top: 12px; flex-grow: 1; }
.rp { font-size: 22px; font-style: italic; font-weight: bold; color: #0E7490; }
.rx ol { padding-left: 22px; margin-top: 4px; }
.rx li { margin-bottom: 8px; }
.med { font-weight: bold; font-size: 13.5px; }
.muted { color: #555; font-style: italic; }
.indications, .next { margin-top: 8px; }
footer { margin-top: 18px; }
.sign { width: 230px; margin-left: auto; text-align: center; font-size: 11px; }
.sign .line { border-top: 1px solid #333; margin-bottom: 3px; margin-top: 30px; }
.foot { font-size: 10px; color: #666; text-align: center; margin-top: 10px; }
@media print {
  .print-wrap { padding: 0; background: #fff; }
  .sheet { box-shadow: none; width: auto !important; min-height: 0 !important; padding: 0; }
}
</style>
