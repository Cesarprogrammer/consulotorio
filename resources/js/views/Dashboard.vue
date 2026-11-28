<template>
  <div v-if="d">
    <div class="page-header">
      <div class="mr-auto">
        <h1 class="mb-0">{{ greeting }}, {{ firstName }}</h1>
        <div class="text-medium-emphasis">{{ longDate(today()) }}</div>
      </div>
      <v-btn variant="tonal" prepend-icon="mdi-account-plus" @click="patientDialog = true">Paciente nuevo</v-btn>
      <v-btn v-if="auth.isDoctor" variant="tonal" color="primary" prepend-icon="mdi-stethoscope" @click="walkIn = true">Consulta sin cita</v-btn>
    </div>

    <v-alert v-if="d.online_new?.length" type="info" variant="tonal" class="mb-4" icon="mdi-web">
      <div class="d-flex align-center flex-wrap" style="gap: 8px">
        <strong>{{ d.online_new.length }} novedad(es) de la agenda en línea</strong>
        <v-spacer />
        <v-btn size="small" variant="flat" color="info" @click="markSeen">Entendido</v-btn>
      </div>
      <div v-for="a in d.online_new" :key="a.id" class="text-body-2 mt-1">
        <v-icon :icon="a.status === 'cancelada' ? 'mdi-close-circle' : 'mdi-calendar-check'" :color="a.status === 'cancelada' ? 'error' : 'success'" size="16" />
        <strong>{{ a.patient.full_name }}</strong> {{ a.status === 'cancelada' ? 'canceló' : 'agendó' }} {{ a.service?.name?.toLowerCase() }} para el {{ dateTime(a.starts_at) }}
        <a v-if="a.patient.phone" :href="`tel:${a.patient.phone}`" class="ml-1">{{ a.patient.phone }}</a>
      </div>
    </v-alert>

    <!-- Citas canceladas cuyo horario le sirve a alguien de la lista de espera -->
    <v-alert v-if="d.openings?.length" type="success" variant="tonal" class="mb-4" icon="mdi-calendar-star">
      <div class="d-flex align-center flex-wrap" style="gap: 8px">
        <strong>Se liberaron {{ d.openings.length }} horario(s) y hay pacientes en lista de espera que los quieren</strong>
        <v-spacer />
        <v-btn size="small" variant="text" to="/lista-espera">Ver lista</v-btn>
      </div>
      <div v-for="o in d.openings.slice(0, 4)" :key="o.appointment_id" class="d-flex align-center flex-wrap text-body-2 mt-1" style="gap: 6px">
        <span><strong>{{ dateTime(o.starts_at) }}</strong><span v-if="multiDoctor && o.doctor"> · {{ o.doctor.name }}</span> · canceló {{ o.cancelled_by }} · {{ o.candidates }} interesado(s)</span>
        <v-btn size="x-small" color="success" variant="flat" @click="ui.openOffer(o)">Ofrecer</v-btn>
      </div>
    </v-alert>

    <v-row class="mb-1">
      <v-col v-for="k in kpis" :key="k.label" cols="6" lg="3">
        <v-card class="pa-4 h-100" :to="k.to">
          <div class="d-flex align-center mb-1">
            <span class="stat-label">{{ k.label }}</span><v-spacer /><v-icon :icon="k.icon" :color="k.color" />
          </div>
          <div class="stat-value" :class="k.money ? 'money' : ''">{{ k.money ? money(k.value) : k.value }}</div>
          <div class="text-caption text-medium-emphasis">{{ k.hint }}</div>
        </v-card>
      </v-col>
    </v-row>

    <v-row>
      <v-col cols="12" lg="8">
        <v-card>
          <div class="d-flex align-center pa-4 pb-2">
            <div class="stat-label">Agenda de hoy</div>
            <v-spacer />
            <v-btn-toggle v-if="multiDoctor && auth.isDoctor" v-model="onlyMine" mandatory density="compact" variant="outlined" divided color="primary" class="mr-2">
              <v-btn :value="true" size="small">Mis citas</v-btn><v-btn :value="false" size="small">Todas</v-btn>
            </v-btn-toggle>
            <v-chip v-if="waiting" color="warning" variant="flat" prepend-icon="mdi-seat" class="mr-2">{{ waiting }} en sala de espera</v-chip>
            <v-btn size="small" variant="text" to="/agenda">Ver agenda</v-btn>
          </div>
          <v-list v-if="todayList.length" lines="two" class="py-0">
            <template v-for="(a, i) in todayList" :key="a.id">
              <v-divider v-if="i" />
              <v-list-item class="py-3" :class="{ 'bg-waiting': a.status === 'en_espera', 'text-disabled': ['cancelada', 'no_asistio'].includes(a.status) }">
                <template #prepend>
                  <div class="text-center mr-4" style="width: 52px">
                    <div class="text-subtitle-1 font-weight-bold">{{ hm(a.starts_at) }}</div>
                    <div class="text-caption text-medium-emphasis">{{ hm(a.ends_at) }}</div>
                  </div>
                </template>
                <v-list-item-title class="font-weight-medium">
                  <router-link :to="`/pacientes/${a.patient_id}`" class="text-decoration-none text-high-emphasis">{{ a.patient.full_name }}</router-link>
                  <span class="text-caption text-medium-emphasis ml-1">{{ ageText(a.patient.birth_date) }}</span>
                </v-list-item-title>
                <v-list-item-subtitle>
                  <v-chip :color="STATUS[a.status].color" size="x-small" variant="flat" class="mr-1">{{ STATUS[a.status].label }}</v-chip>
                  <v-chip v-if="a.source === 'en_linea'" size="x-small" variant="outlined" prepend-icon="mdi-web" class="mr-1">En línea</v-chip>
                  <span v-if="multiDoctor && a.doctor" class="mr-1"><v-icon icon="mdi-stethoscope" :color="a.doctor.color" size="14" /> {{ a.doctor.name }} ·</span>
                  {{ a.service?.name }}<span v-if="a.reason"> · {{ a.reason }}</span>
                </v-list-item-subtitle>
                <div class="mt-2"><AppointmentActions :appt="a" /></div>
              </v-list-item>
            </template>
          </v-list>
          <div v-else class="pa-8 text-center text-medium-emphasis">
            <v-icon icon="mdi-calendar-blank" size="40" class="mb-2" /><br>{{ onlyMine && multiDoctor && d.today.length ? 'No tienes citas hoy (hay citas de otros médicos).' : 'No hay citas para hoy.' }}
            <div class="mt-3"><v-btn color="primary" variant="tonal" prepend-icon="mdi-calendar-plus" @click="ui.openAppointment()">Agendar cita</v-btn></div>
          </div>
        </v-card>

        <v-card class="pa-5 mt-4">
          <div class="stat-label mb-3">Ingresos de los últimos 6 meses</div>
          <ChartView type="bar" :data="trendChart" :height="220" :options="{ plugins: { legend: { display: false } } }" />
        </v-card>
      </v-col>

      <v-col cols="12" lg="4">
        <v-card v-if="d.unpaid.length" class="mb-4">
          <div class="stat-label pa-4 pb-0">Por cobrar <span class="text-error">({{ money(unpaidTotal) }})</span></div>
          <v-list density="compact">
            <v-list-item v-for="u in d.unpaid.slice(0, 6)" :key="u.id" :title="u.patient.full_name" :subtitle="dateTime(u.starts_at)">
              <template #append>
                <v-btn size="small" variant="tonal" color="success" @click="ui.openPayment({ patient: u.patient, appointment_id: u.id, price: u.price, paid: u.paid, concept: 'Consulta' })">
                  {{ money(u.pending) }}
                </v-btn>
              </template>
            </v-list-item>
          </v-list>
        </v-card>

        <v-card v-if="auth.isDoctor && d.follow_ups?.length" class="mb-4">
          <div class="stat-label pa-4 pb-0">Revisiones pendientes de agendar</div>
          <v-list density="compact">
            <v-list-item v-for="f in d.follow_ups" :key="f.id" :title="f.patient.full_name"
              :subtitle="`Revisión indicada: ${date(f.next_visit)}${f.diagnosis ? ' · ' + f.diagnosis.slice(0, 40) : ''}`">
              <template #append>
                <v-btn size="small" variant="text" icon="mdi-calendar-plus" title="Agendar" @click="ui.openAppointment(null, { patient: f.patient, date: f.next_visit >= today() ? f.next_visit : today() })" />
              </template>
            </v-list-item>
          </v-list>
        </v-card>

        <v-card class="mb-4">
          <div class="stat-label pa-4 pb-0">Próximas citas</div>
          <v-list v-if="d.next.length" density="compact">
            <v-list-item v-for="a in d.next" :key="a.id" :title="a.patient.full_name" :subtitle="`${dateTime(a.starts_at)} · ${a.service?.name || ''}`"
              @click="ui.openAppointment(a)" />
          </v-list>
          <div v-else class="pa-4 text-medium-emphasis text-body-2">Sin citas próximas.</div>
        </v-card>

        <v-card v-if="d.birthdays.length" class="mb-4">
          <div class="stat-label pa-4 pb-0">🎂 Cumpleaños de hoy</div>
          <v-list density="compact">
            <v-list-item v-for="p in d.birthdays" :key="p.id" :title="p.full_name" :subtitle="`Cumple ${p.age} años`" :to="`/pacientes/${p.id}`">
              <template #append>
                <v-btn v-if="p.phone" size="small" variant="text" icon="mdi-whatsapp" color="success" :href="birthdayLink(p)" target="_blank" @click.stop />
              </template>
            </v-list-item>
          </v-list>
        </v-card>

        <v-card v-if="multiDoctor && d.income_by_doctor?.length" class="pa-4 mb-4">
          <div class="stat-label mb-2">Ingresos del mes por médico</div>
          <div v-for="x in d.income_by_doctor" :key="x.name" class="mb-2">
            <div class="d-flex justify-space-between text-body-2">
              <span><v-icon icon="mdi-circle" :color="x.color || 'grey'" size="10" class="mr-1" />{{ x.name }}</span><strong class="money">{{ money(x.total) }}</strong>
            </div>
            <v-progress-linear :model-value="d.income_month ? x.total / d.income_month * 100 : 0" :color="x.color || 'grey'" height="6" rounded />
          </div>
        </v-card>

        <v-card class="pa-4">
          <div class="stat-label mb-2">Este mes</div>
          <div class="d-flex justify-space-between text-body-2 mb-1"><span>Consultas atendidas</span><strong>{{ d.month_stats.attended }}</strong></div>
          <div class="d-flex justify-space-between text-body-2 mb-1"><span>No asistieron</span><strong>{{ d.month_stats.no_show }}</strong></div>
          <div class="d-flex justify-space-between text-body-2"><span>Canceladas</span><strong>{{ d.month_stats.cancelled }}</strong></div>
          <div v-if="noShowRate >= 15" class="text-caption text-warning mt-2">
            {{ noShowRate }}% de inasistencias. Confirmar por WhatsApp un día antes suele reducirlas.
          </div>
        </v-card>
      </v-col>
    </v-row>

    <PatientDialog v-model="patientDialog" @saved="(p) => router.push(`/pacientes/${p.id}`)" />
    <v-dialog v-model="walkIn" max-width="520">
      <v-card class="pa-2">
        <v-card-title>Consulta sin cita</v-card-title>
        <v-card-text>
          <PatientPicker v-model="walkInPatient" />
          <v-text-field v-model="walkInReason" label="Motivo de consulta" />
        </v-card-text>
        <v-card-actions>
          <v-spacer /><v-btn variant="text" @click="walkIn = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :disabled="!walkInPatient" @click="startWalkIn">Iniciar consulta</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
  <div v-else class="d-flex justify-center pa-16"><v-progress-circular indeterminate color="primary" /></div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import api, { errorMessage, toast } from '@/api';
import { useAuthStore } from '@/stores/auth';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import AppointmentActions from '@/components/AppointmentActions.vue';
import ChartView from '@/components/ChartView.vue';
import PatientDialog from '@/components/PatientDialog.vue';
import PatientPicker from '@/components/PatientPicker.vue';
import { STATUS, ageText, date, dateTime, hm, longDate, money, today } from '@/utils/format';

const auth = useAuthStore();
const catalogs = useCatalogStore();
const ui = useUiStore();
const router = useRouter();
const d = ref(null);
const patientDialog = ref(false);
const walkIn = ref(false);
const walkInPatient = ref(null);
const walkInReason = ref('');

const firstName = computed(() => (auth.user?.name || '').split(' ').slice(0, auth.user?.name?.match(/^Dra?\.?\s/) ? 2 : 1).join(' '));
const greeting = computed(() => { const h = new Date().getHours(); return h < 12 ? 'Buenos días' : h < 19 ? 'Buenas tardes' : 'Buenas noches'; });
const multiDoctor = computed(() => catalogs.doctors.length > 1);
const onlyMine = ref(true);
/** Con varios médicos, cada médico ve primero sus citas; recepción ve todas. */
const todayList = computed(() => (multiDoctor.value && auth.isDoctor && onlyMine.value ? d.value.today.filter((a) => a.user_id === auth.user?.id) : d.value.today));
const waiting = computed(() => todayList.value.filter((a) => a.status === 'en_espera').length);
const unpaidTotal = computed(() => d.value.unpaid.reduce((s, u) => s + u.pending, 0));
const noShowRate = computed(() => {
  const s = d.value.month_stats; const total = s.attended + s.no_show;
  return total >= 5 ? Math.round(s.no_show / total * 100) : 0;
});

const kpis = computed(() => {
  const active = d.value.today.filter((a) => !['cancelada', 'no_asistio'].includes(a.status));
  const done = d.value.today.filter((a) => a.status === 'atendida').length;
  const prev = d.value.income_prev_month;
  return [
    { label: 'Citas de hoy', value: active.length, icon: 'mdi-calendar-today', color: 'primary', hint: `${done} atendida(s) · ${d.value.week_count} en 7 días`, to: '/agenda' },
    { label: 'Cobrado hoy', value: d.value.income_today, money: true, icon: 'mdi-cash', color: 'success', hint: 'Ver cobros', to: '/cobros' },
    { label: 'Ingresos del mes', value: d.value.income_month, money: true, icon: 'mdi-chart-line', color: 'secondary',
      hint: prev ? `Mes anterior: ${money(prev)}` : 'Primer mes registrado', to: '/cobros' },
    { label: 'Pacientes', value: d.value.patients_total, icon: 'mdi-account-group', color: 'info', hint: `${d.value.patients_new_month} nuevo(s) este mes`, to: '/pacientes' },
  ];
});

const trendChart = computed(() => ({
  labels: d.value.trend.map((t) => { const [y, m] = t.month.split('-').map(Number); return new Date(y, m - 1, 1).toLocaleDateString('es-MX', { month: 'short', year: '2-digit' }); }),
  datasets: [{ label: 'Ingresos', data: d.value.trend.map((t) => t.total), backgroundColor: '#0E7490', borderRadius: 6, maxBarThickness: 40 }],
}));

function birthdayLink(p) {
  const phone = p.phone.replace(/\D/g, '');
  const text = `¡Feliz cumpleaños, ${p.first_name}! Le deseamos mucha salud. Atentamente, ${catalogs.settings?.clinic_name || 'su consultorio'}.`;
  return `https://wa.me/${phone.length === 10 ? '52' + phone : phone}?text=${encodeURIComponent(text)}`;
}

async function markSeen() {
  await api.post('/appointments/online/seen');
  load();
}

async function startWalkIn() {
  try {
    const { data } = await api.post('/consultations', { patient_id: walkInPatient.value.id, reason: walkInReason.value });
    router.push(`/consultas/${data.id}`);
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

async function load() {
  try {
    d.value = (await api.get('/dashboard')).data;
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

watch(() => ui.version, load);
onMounted(load);
</script>

<style scoped>
.bg-waiting { background: rgba(var(--v-theme-warning), 0.08); }
</style>
