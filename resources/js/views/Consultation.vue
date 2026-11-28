<template>
  <div v-if="c">
    <div class="page-header">
      <v-btn icon="mdi-arrow-left" variant="text" :to="`/pacientes/${c.patient.id}`" />
      <div class="mr-auto">
        <h1 class="mb-0">{{ c.patient.full_name }}</h1>
        <div class="text-medium-emphasis">
          {{ [c.patient.age !== null ? `${c.patient.age} años` : null, sexLabel, c.appointment?.service?.name].filter(Boolean).join(' · ') }}
        </div>
      </div>
      <v-chip v-if="dirty" color="warning" variant="tonal" prepend-icon="mdi-content-save-alert">Cambios sin guardar</v-chip>
      <v-chip v-else-if="savedAt" color="success" variant="text" prepend-icon="mdi-check">Guardado {{ savedAt }}</v-chip>
      <v-btn variant="tonal" prepend-icon="mdi-content-save" :loading="saving" @click="save(false)">Guardar</v-btn>
      <v-btn color="primary" variant="flat" prepend-icon="mdi-check-all" :loading="saving" @click="finish">Terminar consulta</v-btn>
    </div>

    <v-row>
      <v-col cols="12" lg="8">
        <!-- Motivo -->
        <v-card class="pa-5 mb-4">
          <v-row dense>
            <v-col cols="12" sm="8"><v-text-field v-model="f.reason" label="Motivo de consulta" /></v-col>
            <v-col cols="12" sm="4"><v-text-field v-model="f.date" label="Fecha y hora" type="datetime-local" /></v-col>
            <v-col cols="12"><v-textarea v-model="f.current_illness" label="Padecimiento actual" rows="3" placeholder="Inicio, evolución, síntomas, tratamientos previos…" /></v-col>
          </v-row>
        </v-card>

        <!-- Signos vitales -->
        <v-card class="pa-5 mb-4">
          <div class="d-flex align-center flex-wrap mb-3" style="gap: 6px">
            <div class="stat-label mr-2">Signos vitales</div>
            <v-chip v-for="fl in flags" :key="fl.text" :color="fl.color" variant="flat" size="small">{{ fl.text }}</v-chip>
          </div>
          <v-row dense>
            <v-col cols="6" sm="3"><v-text-field v-model.number="f.weight" label="Peso" suffix="kg" type="number" :error-messages="errors.weight" /></v-col>
            <v-col cols="6" sm="3"><v-text-field v-model.number="f.height" label="Talla" suffix="cm" type="number" :error-messages="errors.height" /></v-col>
            <v-col cols="6" sm="3">
              <v-text-field :model-value="bmi ?? ''" label="IMC" readonly variant="filled" :hint="bmiInfo?.text" persistent-hint
                :base-color="bmiInfo?.color" :color="bmiInfo?.color" />
            </v-col>
            <v-col cols="6" sm="3"><v-text-field v-model.number="f.temperature" label="Temperatura" suffix="°C" type="number" step="0.1" :error-messages="errors.temperature" /></v-col>
            <v-col cols="6" sm="3">
              <div class="d-flex align-center" style="gap: 4px">
                <v-text-field v-model.number="f.systolic" label="TA sist." type="number" :error-messages="errors.systolic" />
                <span>/</span>
                <v-text-field v-model.number="f.diastolic" label="diast." type="number" :error-messages="errors.diastolic" />
              </div>
            </v-col>
            <v-col cols="6" sm="3"><v-text-field v-model.number="f.heart_rate" label="Frec. cardiaca" suffix="lpm" type="number" :error-messages="errors.heart_rate" /></v-col>
            <v-col cols="4" sm="2"><v-text-field v-model.number="f.respiratory_rate" label="FR (rpm)" type="number" :error-messages="errors.respiratory_rate" /></v-col>
            <v-col cols="4" sm="2"><v-text-field v-model.number="f.oxygen_saturation" label="SpO₂" suffix="%" type="number" :error-messages="errors.oxygen_saturation" /></v-col>
            <v-col cols="4" sm="2"><v-text-field v-model.number="f.glucose" label="Glucosa mg/dL" type="number" :error-messages="errors.glucose" /></v-col>
          </v-row>
        </v-card>

        <!-- Exploración, diagnóstico y plan -->
        <v-card class="pa-5 mb-4">
          <v-textarea v-model="f.physical_exam" label="Exploración física" rows="3" />
          <v-textarea v-model="f.diagnosis" label="Diagnóstico(s)" rows="2" class="mt-2" placeholder="Ej. Faringoamigdalitis aguda" />
          <v-textarea v-model="f.treatment" label="Plan / tratamiento" rows="2" class="mt-2" placeholder="Estudios solicitados, interconsultas, medidas generales…" />
          <v-textarea v-model="f.notes" label="Notas privadas (no salen en la receta)" rows="2" class="mt-2" />
        </v-card>

        <!-- Receta -->
        <v-card class="pa-5 mb-4">
          <div class="d-flex align-center mb-3">
            <div class="stat-label">Receta</div><v-spacer />
            <v-btn size="small" variant="tonal" prepend-icon="mdi-plus" @click="addItem">Agregar medicamento</v-btn>
          </div>
          <v-alert v-for="w in allergyWarnings" :key="w" type="error" variant="tonal" density="compact" class="mb-3" icon="mdi-alert-octagon">{{ w }}</v-alert>

          <v-card v-for="(it, i) in f.items" :key="it._k" variant="outlined" class="pa-3 mb-3">
            <div class="d-flex align-start" style="gap: 8px">
              <div class="text-h6 text-medium-emphasis pt-2" style="width: 22px">{{ i + 1 }}</div>
              <v-row dense class="flex-grow-1">
                <v-col cols="12" md="6">
                  <v-combobox v-model="it.medication" :items="medOptions" label="Medicamento y presentación" placeholder="Ej. Amoxicilina 500 mg cápsulas"
                    :error-messages="errors[`items.${i}.medication`]" hide-no-data @update:search="searchMeds" />
                </v-col>
                <v-col cols="6" md="3"><v-text-field v-model="it.dose" label="Dosis" placeholder="1 cápsula" /></v-col>
                <v-col cols="6" md="3"><v-combobox v-model="it.route" :items="ROUTES" label="Vía" /></v-col>
                <v-col cols="6" md="4"><v-combobox v-model="it.frequency" :items="FREQS" label="Frecuencia" /></v-col>
                <v-col cols="6" md="3"><v-combobox v-model="it.duration" :items="DURATIONS" label="Duración" /></v-col>
                <v-col cols="12" md="5"><v-text-field v-model="it.instructions" label="Indicación adicional" placeholder="Con alimentos" /></v-col>
              </v-row>
              <v-btn icon="mdi-close" size="small" variant="text" @click="f.items.splice(i, 1)" />
            </div>
          </v-card>
          <div v-if="!f.items.length" class="text-body-2 text-medium-emphasis mb-3">Sin medicamentos.</div>

          <v-textarea v-model="f.indications" label="Indicaciones generales (salen en la receta)" rows="2" placeholder="Reposo, abundantes líquidos, dieta blanda…" />
          <div class="d-flex align-center flex-wrap mt-2" style="gap: 12px">
            <v-text-field v-model="f.next_visit" label="Próxima revisión" type="date" hide-details style="max-width: 220px" />
            <v-chip v-for="n in [7, 14, 30]" :key="n" variant="outlined" @click="f.next_visit = addDays(today(), n)">En {{ n }} días</v-chip>
            <v-spacer />
            <v-btn color="primary" variant="tonal" prepend-icon="mdi-printer" @click="print">Imprimir receta</v-btn>
            <v-btn color="success" variant="tonal" prepend-icon="mdi-send" @click="sendRx">Enviar receta</v-btn>
          </div>
        </v-card>
      </v-col>

      <!-- Panel lateral -->
      <v-col cols="12" lg="4">
        <div class="side">
          <v-card class="pa-4 mb-4">
            <div class="stat-label mb-2">Antecedentes</div>
            <div class="mb-2">
              <v-chip v-if="hasAllergies" color="error" variant="flat" prepend-icon="mdi-alert">Alergias: {{ c.patient.allergies }}</v-chip>
              <v-chip v-else-if="c.patient.allergies" color="success" variant="tonal">Alergias: {{ c.patient.allergies }}</v-chip>
              <v-chip v-else color="warning" variant="tonal" prepend-icon="mdi-help-circle">Alergias sin registrar</v-chip>
            </div>
            <div v-for="a in background" :key="a.label" class="text-body-2 mb-1"><span class="text-medium-emphasis">{{ a.label }}:</span> {{ a.value }}</div>
            <v-btn size="small" variant="text" class="mt-1 px-0" :to="`/pacientes/${c.patient.id}`">Ver expediente completo</v-btn>
          </v-card>

          <v-card class="pa-4 mb-4">
            <PatientFiles :patient-id="c.patient.id" :consultation-id="c.id" compact />
          </v-card>

          <v-card v-if="c.previous.length" class="pa-4 mb-4">
            <div class="stat-label mb-2">Consultas anteriores</div>
            <v-expansion-panels variant="accordion" flat>
              <v-expansion-panel v-for="pc in c.previous" :key="pc.id">
                <v-expansion-panel-title class="px-2 text-body-2">
                  <div><strong>{{ date(pc.date) }}</strong> · {{ pc.diagnosis || pc.reason || 'Sin diagnóstico' }}</div>
                </v-expansion-panel-title>
                <v-expansion-panel-text class="text-body-2">
                  <div v-if="pc.reason"><span class="text-medium-emphasis">Motivo:</span> {{ pc.reason }}</div>
                  <div v-if="pc.treatment" style="white-space: pre-line"><span class="text-medium-emphasis">Plan:</span> {{ pc.treatment }}</div>
                  <div v-if="pc.weight || pc.systolic" class="text-medium-emphasis">{{ [pc.weight && `${pc.weight} kg`, pc.systolic && `TA ${pc.systolic}/${pc.diastolic}`].filter(Boolean).join(' · ') }}</div>
                  <v-btn size="x-small" variant="text" class="px-0 mt-1" :to="`/consultas/${pc.id}`">Abrir</v-btn>
                </v-expansion-panel-text>
              </v-expansion-panel>
            </v-expansion-panels>
          </v-card>

          <v-card v-if="c.appointment" class="pa-4">
            <div class="stat-label mb-2">Cita</div>
            <div class="text-body-2 mb-2">{{ dateTime(c.appointment.starts_at) }} · {{ c.appointment.service?.name }} · {{ money(c.appointment.price) }}</div>
            <v-btn size="small" color="success" variant="tonal" prepend-icon="mdi-cash"
              @click="ui.openPayment({ patient: c.patient, appointment_id: c.appointment.id, price: c.appointment.price, paid: 0, concept: c.appointment.service?.name || 'Consulta' })">Cobrar</v-btn>
          </v-card>
        </div>
      </v-col>
    </v-row>
  </div>
  <div v-else class="d-flex justify-center pa-16"><v-progress-circular indeterminate color="primary" /></div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import PatientFiles from '@/components/PatientFiles.vue';
import { useUiStore } from '@/stores/ui';
import { SEX, addDays, bmiLabel, date, dateTime, money, today, vitalFlags } from '@/utils/format';

const route = useRoute();
const router = useRouter();
const ui = useUiStore();

const c = ref(null);
const f = ref(null);
const errors = ref({});
const saving = ref(false);
const savedAt = ref('');
const snapshot = ref('');
const medOptions = ref([]);
let k = 0;

const ROUTES = ['Oral', 'Sublingual', 'Tópica', 'Oftálmica', 'Ótica', 'Nasal', 'Inhalada', 'Intramuscular', 'Intravenosa', 'Subcutánea', 'Rectal', 'Vaginal'];
const FREQS = ['Cada 4 horas', 'Cada 6 horas', 'Cada 8 horas', 'Cada 12 horas', 'Cada 24 horas', 'Antes de cada comida', 'Por la noche', 'En caso de dolor o fiebre', 'Dosis única'];
const DURATIONS = ['3 días', '5 días', '7 días', '10 días', '14 días', '1 mes', '3 meses', 'Uso continuo', 'Hasta nueva indicación'];

/** Familias de medicamentos para detectar alergias cruzadas (ayuda, no sustituye el criterio médico). */
const FAMILIES = {
  penicilina: ['penicilina', 'amoxicilina', 'ampicilina', 'dicloxacilina', 'bencilpenicilina', 'clavulan'],
  cefalosporina: ['cefalexina', 'cefuroxima', 'ceftriaxona', 'cefixima', 'cefadroxilo', 'cefaclor'],
  sulfa: ['sulfametoxazol', 'trimetoprim', 'sulfa'],
  aine: ['ibuprofeno', 'naproxeno', 'diclofenaco', 'ketorolaco', 'aspirina', 'acetilsalicílico', 'meloxicam', 'ketoprofeno', 'indometacina', 'piroxicam', 'celecoxib', 'metamizol'],
  quinolona: ['ciprofloxacino', 'levofloxacino', 'moxifloxacino', 'norfloxacino'],
  macrolido: ['azitromicina', 'claritromicina', 'eritromicina'],
};
const norm = (s) => (s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');

const sexLabel = computed(() => SEX.find((s) => s.value === c.value.patient.sex)?.title);
const hasAllergies = computed(() => c.value.patient.allergies && !/negad|ningun|^no$/i.test(c.value.patient.allergies.trim()));
const bmi = computed(() => (f.value.weight && f.value.height ? Math.round(f.value.weight / (f.value.height / 100) ** 2 * 10) / 10 : null));
const bmiInfo = computed(() => bmiLabel(bmi.value));
const flags = computed(() => vitalFlags(f.value));
const background = computed(() => [
  { label: 'Tipo de sangre', value: c.value.patient.blood_type },
  { label: 'Crónicas', value: c.value.patient.chronic_conditions },
  { label: 'Medicamentos', value: c.value.patient.current_medications },
  { label: 'Quirúrgicos', value: c.value.patient.surgical_history },
].filter((x) => x.value));

const allergyWarnings = computed(() => {
  if (!hasAllergies.value) return [];
  const allergy = norm(c.value.patient.allergies);
  const out = [];
  f.value.items.forEach((it) => {
    const med = norm(it.medication);
    if (!med) return;
    for (const [family, members] of Object.entries(FAMILIES)) {
      const allergicToFamily = allergy.includes(family) || members.some((m) => allergy.includes(norm(m)));
      const medInFamily = members.some((m) => med.includes(norm(m)));
      if (allergicToFamily && medInFamily) { out.push(`“${it.medication}” pertenece al grupo de ${family}s y el paciente refiere alergia: ${c.value.patient.allergies}.`); return; }
    }
    const word = allergy.split(/[\s,;.]+/).find((w) => w.length >= 5 && med.includes(w));
    if (word) out.push(`“${it.medication}” coincide con la alergia registrada (${c.value.patient.allergies}).`);
  });
  return out;
});

const payload = () => ({
  ...f.value, date: f.value.date?.replace('T', ' '),
  items: f.value.items.filter((i) => i.medication?.trim() || i.dose || i.frequency).map(({ _k, ...i }) => i),
});
const dirty = computed(() => f.value && snapshot.value !== JSON.stringify(payload()));

function fill(data) {
  c.value = data;
  const pick = ['reason', 'current_illness', 'weight', 'height', 'temperature', 'systolic', 'diastolic', 'heart_rate', 'respiratory_rate',
    'oxygen_saturation', 'glucose', 'physical_exam', 'diagnosis', 'treatment', 'indications', 'notes', 'next_visit'];
  f.value = Object.fromEntries(pick.map((x) => [x, data[x] ?? null]));
  f.value.date = data.date?.replace(' ', 'T').slice(0, 16);
  f.value.items = data.items.map((i) => ({ ...i, _k: ++k }));
  if (!f.value.items.length) addItem(); // renglón vacío listo para escribir (no cuenta como cambio)
  snapshot.value = JSON.stringify(payload());
}

function addItem() { f.value.items.push({ _k: ++k, medication: '', dose: '', route: 'Oral', frequency: '', duration: '', instructions: '' }); }

let medTimer;
function searchMeds(q) {
  clearTimeout(medTimer);
  medTimer = setTimeout(async () => { medOptions.value = (await api.get('/consultations/medications', { params: { q } })).data; }, 250);
}

async function save(finishIt = false) {
  saving.value = true;
  errors.value = {};
  try {
    const { data } = await api.put(`/consultations/${c.value.id}`, { ...payload(), finish: finishIt });
    fill(data);
    savedAt.value = new Date().toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' });
    return true;
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
    return false;
  } finally {
    saving.value = false;
  }
}

async function finish() {
  if (allergyWarnings.value.length && !(await ui.ask('Hay alertas de alergia en la receta', allergyWarnings.value.join(' '), 'error'))) return;
  if (await save(true)) {
    toast('Consulta terminada');
    router.push('/');
  }
}

async function print() {
  if (dirty.value && !(await save(false))) return;
  window.open(`/receta/${c.value.id}`, '_blank');
}

/** WhatsApp, correo o PDF. Antes de enviar se guardan los cambios para que la receta salga completa. */
function sendRx() {
  ui.sendDocument({
    type: 'receta', id: c.value.id, patient: c.value.patient, date: c.value.date,
    beforeSend: async () => (dirty.value ? save(false) : true),
  });
}

// Ctrl+S guarda; avisar si se sale con cambios sin guardar
const onKey = (e) => { if ((e.ctrlKey || e.metaKey) && e.key === 's') { e.preventDefault(); save(false); } };
const onUnload = (e) => { if (dirty.value) { e.preventDefault(); e.returnValue = ''; } };
onBeforeRouteLeave(async () => (dirty.value ? ui.ask('¿Salir sin guardar?', 'Hay cambios en la nota que no se han guardado.', 'warning') : true));

onMounted(async () => {
  window.addEventListener('keydown', onKey);
  window.addEventListener('beforeunload', onUnload);
  try {
    const { data } = await api.get(`/consultations/${route.params.id}`);
    fill(data);
    // En adultos la talla casi no cambia: se propone la de la consulta anterior
    if (!f.value.height) {
      const lastHeight = (await api.get(`/patients/${data.patient.id}/vitals`)).data.filter((v) => v.height).at(-1)?.height;
      if (lastHeight) f.value.height = lastHeight;
    }
  } catch (e) {
    toast(errorMessage(e), 'error');
    router.push('/');
  }
});
onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKey);
  window.removeEventListener('beforeunload', onUnload);
});
</script>

<style scoped>
@media (min-width: 1280px) { .side { position: sticky; top: 80px; } }
</style>
