<template>
  <div v-if="p">
    <div class="page-header">
      <v-btn icon="mdi-arrow-left" variant="text" to="/pacientes" />
      <v-avatar :color="p.sex === 'F' ? 'pink' : p.sex === 'M' ? 'blue' : 'grey'" variant="tonal" size="48">
        <span class="font-weight-bold">{{ p.first_name[0] }}{{ p.last_name[0] }}</span>
      </v-avatar>
      <div class="mr-auto">
        <h1 class="mb-0">{{ p.full_name }} <v-chip v-if="p.deleted_at" color="grey" size="small">Archivado</v-chip></h1>
        <div class="text-medium-emphasis">
          {{ [p.age !== null ? `${p.age} años` : null, sexLabel, p.phone, `Expediente #${String(p.id).padStart(5, '0')}`].filter(Boolean).join(' · ') }}
        </div>
      </div>
      <v-btn variant="tonal" prepend-icon="mdi-calendar-plus" @click="ui.openAppointment(null, { patient: p })">Agendar</v-btn>
      <v-btn v-if="auth.isDoctor" color="primary" variant="flat" prepend-icon="mdi-stethoscope" @click="newConsultation">Nueva consulta</v-btn>
      <v-menu>
        <template #activator="{ props }"><v-btn v-bind="props" icon="mdi-dots-vertical" variant="text" /></template>
        <v-list density="compact">
          <v-list-item prepend-icon="mdi-pencil" title="Editar datos" @click="editDialog = true" />
          <v-list-item prepend-icon="mdi-cash" title="Registrar cobro" @click="ui.openPayment({ patient: p })" />
          <v-list-item prepend-icon="mdi-account-clock" title="Agregar a lista de espera" @click="ui.openWaitlist(null, { patient: p })" />
          <v-list-item v-if="p.phone" prepend-icon="mdi-whatsapp" title="Enviar WhatsApp" :href="`https://wa.me/${waPhone}`" target="_blank" />
          <v-divider />
          <v-list-item v-if="!p.deleted_at" prepend-icon="mdi-archive" title="Archivar paciente" base-color="error" @click="archive" />
          <v-list-item v-else prepend-icon="mdi-restore" title="Restaurar" @click="restore" />
        </v-list>
      </v-menu>
    </div>

    <!-- Alertas clínicas siempre visibles para el médico -->
    <div v-if="auth.isDoctor" class="d-flex flex-wrap mb-4" style="gap: 8px">
      <v-chip v-if="hasAllergies" color="error" variant="flat" prepend-icon="mdi-alert" size="default">Alergias: {{ p.allergies }}</v-chip>
      <v-chip v-else-if="p.allergies" color="success" variant="tonal" size="default">Alergias: {{ p.allergies }}</v-chip>
      <v-chip v-else color="warning" variant="tonal" size="default" prepend-icon="mdi-help-circle" @click="editDialog = true">Alergias no registradas</v-chip>
      <v-chip v-if="p.blood_type" variant="tonal" size="default" prepend-icon="mdi-water">{{ p.blood_type }}</v-chip>
      <v-chip v-if="p.chronic_conditions" color="warning" variant="tonal" size="default" prepend-icon="mdi-heart-pulse">{{ p.chronic_conditions }}</v-chip>
      <v-chip v-if="p.current_medications" variant="tonal" size="default" prepend-icon="mdi-pill">{{ p.current_medications }}</v-chip>
    </div>

    <v-row class="mb-1">
      <v-col cols="6" md="3"><v-card class="pa-4"><div class="stat-label">Consultas</div><div class="stat-value">{{ p.stats.consultations }}</div></v-card></v-col>
      <v-col cols="6" md="3"><v-card class="pa-4"><div class="stat-label">Última consulta</div><div class="text-h6">{{ p.stats.last_visit ? date(p.stats.last_visit) : '—' }}</div></v-card></v-col>
      <v-col cols="6" md="3"><v-card class="pa-4"><div class="stat-label">Inasistencias</div><div class="stat-value" :class="{ 'text-error': p.stats.no_shows > 1 }">{{ p.stats.no_shows }}</div></v-card></v-col>
      <v-col cols="6" md="3"><v-card class="pa-4"><div class="stat-label">Total pagado</div><div class="stat-value money">{{ money(p.stats.paid_total) }}</div></v-card></v-col>
    </v-row>

    <v-card>
      <v-tabs v-model="tab" color="primary" show-arrows>
        <v-tab v-if="auth.isDoctor" value="consultations" prepend-icon="mdi-file-document-multiple">Consultas</v-tab>
        <v-tab v-if="auth.isDoctor" value="files" prepend-icon="mdi-file-image">
          Estudios <v-badge v-if="p.stats.files" :content="p.stats.files" color="primary" inline />
        </v-tab>
        <v-tab value="record" prepend-icon="mdi-folder-account">Expediente</v-tab>
        <v-tab v-if="auth.isDoctor" value="vitals" prepend-icon="mdi-chart-line">Signos vitales</v-tab>
        <v-tab value="appointments" prepend-icon="mdi-calendar">Citas</v-tab>
        <v-tab value="payments" prepend-icon="mdi-cash">Pagos</v-tab>
      </v-tabs>
      <v-divider />

      <v-window v-model="tab">
        <!-- Consultas -->
        <v-window-item v-if="auth.isDoctor" value="consultations" class="pa-4">
          <v-timeline v-if="p.consultations.length" side="end" density="compact" align="start" truncate-line="both">
            <v-timeline-item v-for="c in p.consultations" :key="c.id" dot-color="primary" size="small">
              <v-card class="pa-4 clickable" @click="router.push(`/consultas/${c.id}`)">
                <div class="d-flex flex-wrap align-center mb-1" style="gap: 8px">
                  <strong>{{ longDate(c.date) }}</strong>
                  <span class="text-caption text-medium-emphasis">{{ c.doctor?.name }}</span>
                  <v-spacer />
                  <v-chip v-if="c.files_count" size="x-small" prepend-icon="mdi-paperclip" class="mr-1">{{ c.files_count }} estudio(s)</v-chip>
                  <v-chip v-if="c.items_count" size="x-small" prepend-icon="mdi-pill">{{ c.items_count }} medicamento(s)</v-chip>
                </div>
                <div v-if="c.reason"><span class="text-medium-emphasis">Motivo:</span> {{ c.reason }}</div>
                <div v-if="c.diagnosis"><span class="text-medium-emphasis">Diagnóstico:</span> <strong>{{ c.diagnosis }}</strong></div>
                <div class="text-caption text-medium-emphasis mt-1">
                  {{ [c.weight && `${c.weight} kg`, c.systolic && `TA ${c.systolic}/${c.diastolic}`, c.heart_rate && `FC ${c.heart_rate}`,
                      c.temperature && `${c.temperature} °C`, c.glucose && `Glu ${c.glucose}`].filter(Boolean).join(' · ') }}
                </div>
              </v-card>
            </v-timeline-item>
          </v-timeline>
          <div v-else class="pa-8 text-center text-medium-emphasis">Sin consultas registradas.</div>
        </v-window-item>

        <!-- Estudios -->
        <v-window-item v-if="auth.isDoctor" value="files" class="pa-4">
          <PatientFiles :patient-id="p.id" @changed="refreshStats" />
        </v-window-item>

        <!-- Expediente -->
        <v-window-item value="record" class="pa-5">
          <div class="d-flex align-center mb-3">
            <div class="stat-label">Datos generales</div><v-spacer />
            <v-btn size="small" variant="tonal" prepend-icon="mdi-pencil" @click="editDialog = true">Editar</v-btn>
          </div>
          <v-row dense>
            <v-col v-for="f in generalFields" :key="f.label" cols="12" sm="6" md="4">
              <div class="text-caption text-medium-emphasis">{{ f.label }}</div><div>{{ f.value || '—' }}</div>
            </v-col>
          </v-row>
          <template v-if="auth.isDoctor">
            <v-divider class="my-4" />
            <div class="stat-label mb-3">Antecedentes</div>
            <v-row dense>
              <v-col v-for="f in clinicalFields" :key="f.label" cols="12" md="6">
                <div class="text-caption text-medium-emphasis">{{ f.label }}</div>
                <div style="white-space: pre-line">{{ f.value || '—' }}</div>
              </v-col>
            </v-row>
          </template>
        </v-window-item>

        <!-- Signos vitales -->
        <v-window-item v-if="auth.isDoctor" value="vitals" class="pa-5">
          <VitalsPanel :vitals="vitals" :age="p.age" />
        </v-window-item>

        <!-- Citas -->
        <v-window-item value="appointments">
          <v-table density="comfortable">
            <thead><tr><th>Fecha</th><th>Servicio</th><th>Motivo</th><th>Estado</th><th class="text-end">Precio</th></tr></thead>
            <tbody>
              <tr v-for="a in p.appointments" :key="a.id" class="clickable" @click="ui.openAppointment({ ...a, patient: p })">
                <td>{{ dateTime(a.starts_at) }}</td><td>{{ a.service?.name || '—' }}</td><td>{{ a.reason || '—' }}</td>
                <td><v-chip :color="STATUS[a.status].color" size="x-small" variant="flat">{{ STATUS[a.status].label }}</v-chip></td>
                <td class="text-end money">{{ a.price ? money(a.price) : '—' }}</td>
              </tr>
              <tr v-if="!p.appointments.length"><td colspan="5" class="text-center text-medium-emphasis pa-6">Sin citas.</td></tr>
            </tbody>
          </v-table>
        </v-window-item>

        <!-- Pagos -->
        <v-window-item value="payments">
          <v-table density="comfortable">
            <thead><tr><th>Fecha</th><th>Concepto</th><th>Forma de pago</th><th class="text-end">Monto</th><th style="width: 56px" /></tr></thead>
            <tbody>
              <tr v-for="x in p.payments" :key="x.id" class="clickable" @click="ui.openPayment({ ...x, patient: p })">
                <td>{{ date(x.paid_at) }}</td><td>{{ x.concept || '—' }}</td><td class="text-capitalize">{{ x.method }}</td>
                <td class="text-end money">{{ money(x.amount) }}</td>
                <td><v-btn icon="mdi-receipt-text-outline" size="small" variant="text" title="Recibo: ver, imprimir o enviar" @click.stop="sendReceipt(ui, { ...x, patient: p })" /></td>
              </tr>
              <tr v-if="!p.payments.length"><td colspan="5" class="text-center text-medium-emphasis pa-6">Sin pagos.</td></tr>
            </tbody>
          </v-table>
        </v-window-item>
      </v-window>
    </v-card>

    <PatientDialog v-model="editDialog" :patient="p" @saved="load" />
  </div>
  <div v-else class="d-flex justify-center pa-16"><v-progress-circular indeterminate color="primary" /></div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api, { errorMessage, toast } from '@/api';
import { useAuthStore } from '@/stores/auth';
import { useUiStore } from '@/stores/ui';
import PatientDialog from '@/components/PatientDialog.vue';
import PatientFiles from '@/components/PatientFiles.vue';
import VitalsPanel from '@/components/VitalsPanel.vue';
import { SEX, STATUS, date, dateTime, longDate, money, sendReceipt } from '@/utils/format';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const ui = useUiStore();
const p = ref(null);
const vitals = ref([]);
const tab = ref(route.query.tab || (auth.isDoctor ? 'consultations' : 'record'));
const editDialog = ref(false);

const sexLabel = computed(() => SEX.find((s) => s.value === p.value.sex)?.title);
const hasAllergies = computed(() => p.value.allergies && !/negad|ningun|^no$/i.test(p.value.allergies.trim()));
const waPhone = computed(() => { const d = (p.value.phone || '').replace(/\D/g, ''); return d.length === 10 ? '52' + d : d; });

const generalFields = computed(() => [
  { label: 'Fecha de nacimiento', value: p.value.birth_date ? date(p.value.birth_date) : null },
  { label: 'Sexo', value: sexLabel.value },
  { label: 'Teléfono', value: p.value.phone },
  { label: 'Correo', value: p.value.email },
  { label: 'CURP', value: p.value.curp },
  { label: 'Ocupación', value: p.value.occupation },
  { label: 'Domicilio', value: p.value.address },
  { label: 'Contacto de emergencia', value: [p.value.emergency_contact, p.value.emergency_phone].filter(Boolean).join(' · ') },
  { label: 'Registrado', value: date(p.value.created_at?.slice(0, 10)) },
]);
const clinicalFields = computed(() => [
  { label: 'Alergias', value: p.value.allergies },
  { label: 'Tipo de sangre', value: p.value.blood_type },
  { label: 'Enfermedades crónicas', value: p.value.chronic_conditions },
  { label: 'Medicamentos actuales', value: p.value.current_medications },
  { label: 'Personales patológicos', value: p.value.personal_history },
  { label: 'Quirúrgicos / hospitalizaciones', value: p.value.surgical_history },
  { label: 'Heredofamiliares', value: p.value.family_history },
  { label: 'Hábitos', value: p.value.habits },
  ...(p.value.sex !== 'M' ? [{ label: 'Gineco-obstétricos', value: p.value.gyneco_history }] : []),
  { label: 'Notas', value: p.value.notes },
]);


async function refreshStats() {
  const { data } = await api.get(`/patients/${route.params.id}`);
  p.value.stats = data.stats;
}

async function newConsultation() {
  try {
    const { data } = await api.post('/consultations', { patient_id: p.value.id });
    router.push(`/consultas/${data.id}`);
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

async function archive() {
  if (!(await ui.ask('¿Archivar paciente?', 'Su expediente se conserva y puedes restaurarlo cuando quieras desde "Archivados".', 'warning'))) return;
  await api.delete(`/patients/${p.value.id}`);
  toast('Paciente archivado');
  router.push('/pacientes');
}
async function restore() {
  await api.post(`/patients/${p.value.id}/restore`);
  toast('Paciente restaurado');
  load();
}

async function load() {
  try {
    p.value = (await api.get(`/patients/${route.params.id}`)).data;
    document.title = `${p.value.full_name} · Consultorio`;
    if (auth.isDoctor) vitals.value = (await api.get(`/patients/${route.params.id}/vitals`)).data;
  } catch (e) {
    toast(errorMessage(e), 'error');
    router.push('/pacientes');
  }
}

watch(() => ui.version, load);
onMounted(load);
</script>
