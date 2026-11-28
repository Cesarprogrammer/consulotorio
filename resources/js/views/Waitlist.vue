<template>
  <div>
    <div class="page-header">
      <h1>Lista de espera</h1>
      <v-btn-toggle v-model="status" mandatory density="compact" variant="outlined" divided color="primary">
        <v-btn value="activa">Esperando</v-btn>
        <v-btn value="agendada">Agendados</v-btn>
        <v-btn value="descartada">Descartados</v-btn>
      </v-btn-toggle>
      <v-btn color="primary" variant="flat" prepend-icon="mdi-account-plus" @click="ui.openWaitlist()">Agregar paciente</v-btn>
    </div>

    <!-- Horarios que se liberaron y le sirven a alguien -->
    <v-card v-if="status === 'activa' && openings.length" class="mb-4" color="success" variant="tonal">
      <div class="pa-4 pb-2 d-flex align-center">
        <v-icon icon="mdi-calendar-star" class="mr-2" />
        <strong>Se liberaron {{ openings.length }} horario(s) que le sirven a pacientes en espera</strong>
      </div>
      <v-list bg-color="transparent" density="comfortable" class="pt-0">
        <v-list-item v-for="o in openings" :key="o.appointment_id" @click="ui.openOffer(o)">
          <v-list-item-title class="font-weight-medium">{{ longDate(o.starts_at) }} · {{ hm(o.starts_at) }}–{{ hm(o.ends_at) }}
            <span v-if="o.doctor && catalogs.doctors.length > 1" class="text-body-2"> · {{ o.doctor.name }}</span></v-list-item-title>
          <v-list-item-subtitle>
            Canceló {{ o.cancelled_by }}<span v-if="o.source === 'en_linea'"> (en línea)</span> · {{ o.candidates }} interesado(s)
          </v-list-item-subtitle>
          <template #append><v-btn color="success" variant="flat" size="small">Ofrecer</v-btn></template>
        </v-list-item>
      </v-list>
    </v-card>

    <v-card>
      <div v-if="loading" class="d-flex justify-center pa-10"><v-progress-circular indeterminate color="primary" /></div>
      <v-list v-else-if="entries.length" lines="three" class="py-0">
        <template v-for="(e, i) in entries" :key="e.id">
          <v-divider v-if="i" />
          <v-list-item class="py-3" :class="{ 'opacity-60': expired(e) }">
            <template #prepend>
              <v-avatar :color="status === 'activa' ? 'primary' : 'grey'" variant="tonal" class="mr-1">
                <span class="font-weight-bold">{{ e.patient.first_name[0] }}{{ e.patient.last_name[0] }}</span>
              </v-avatar>
            </template>
            <v-list-item-title class="font-weight-medium">
              <router-link :to="`/pacientes/${e.patient_id}`" class="text-high-emphasis text-decoration-none">{{ e.patient.full_name }}</router-link>
              <span class="text-caption text-medium-emphasis ml-2">{{ e.patient.phone }}</span>
              <v-chip v-if="expired(e)" size="x-small" color="grey" class="ml-2">Vencida</v-chip>
              <v-chip v-if="e.offered_at && status === 'activa'" size="x-small" color="info" variant="tonal" prepend-icon="mdi-whatsapp" class="ml-2">Ofrecido {{ daysAgo(e.offered_at) }}</v-chip>
            </v-list-item-title>
            <div class="text-body-2 mt-1">
              <v-icon icon="mdi-calendar-search" size="16" class="mr-1" />{{ waitPrefs(e) }}
              <span v-if="e.service"> · {{ e.service.name }}</span>
              <span v-if="e.doctor && catalogs.doctors.length > 1"> · <v-icon icon="mdi-circle" :color="e.doctor.color" size="10" /> {{ e.doctor.name }}</span>
            </div>
            <div class="text-caption text-medium-emphasis">
              {{ status === 'activa' ? `En espera ${daysAgo(e.created_at)}` : `Actualizado ${daysAgo(e.updated_at)}` }}
              <span v-if="e.notes"> · “{{ e.notes }}”</span>
              <span v-if="e.next_appointment && status === 'activa'"> · Tiene cita el {{ dateTime(e.next_appointment.starts_at) }}</span>
              <span v-if="status === 'agendada' && e.appointment"> · Cita: {{ dateTime(e.appointment.starts_at) }}</span>
            </div>
            <template #append>
              <div class="d-flex align-center" style="gap: 4px">
                <template v-if="status === 'activa'">
                  <v-btn v-if="e.patient.phone" icon="mdi-whatsapp" size="small" variant="text" color="success" title="Escribirle" :href="waLink(e.patient.phone, `Hola ${e.patient.first_name}, `)" target="_blank" />
                  <v-btn size="small" variant="tonal" color="primary" prepend-icon="mdi-calendar-search" class="d-none d-sm-flex" @click="findSlot(e)">Buscar horario</v-btn>
                  <v-btn icon="mdi-calendar-search" size="small" variant="tonal" color="primary" class="d-sm-none" @click="findSlot(e)" />
                </template>
                <v-menu>
                  <template #activator="{ props }"><v-btn v-bind="props" icon="mdi-dots-vertical" size="small" variant="text" /></template>
                  <v-list density="compact">
                    <v-list-item prepend-icon="mdi-pencil" title="Editar" @click="ui.openWaitlist(e)" />
                    <v-list-item v-if="status !== 'activa'" prepend-icon="mdi-undo" title="Volver a la lista" @click="setStatus(e, 'activa')" />
                    <v-list-item v-if="status === 'activa'" prepend-icon="mdi-check" title="Ya se agendó" @click="setStatus(e, 'agendada')" />
                    <v-list-item v-if="status === 'activa'" prepend-icon="mdi-close" title="Ya no le interesa" base-color="error" @click="setStatus(e, 'descartada')" />
                  </v-list>
                </v-menu>
              </div>
            </template>
          </v-list-item>
        </template>
      </v-list>
      <div v-else class="pa-10 text-center text-medium-emphasis">
        <v-icon icon="mdi-account-clock-outline" size="44" class="mb-2" /><br>
        <template v-if="status === 'activa'">
          No hay pacientes esperando un horario.
          <div class="text-body-2 mt-1">Agrega a quien te pida “si se libera algo, avísenme”. Cuando alguien cancele, el sistema te sugerirá a quién ofrecerle el lugar.</div>
          <v-btn class="mt-4" color="primary" variant="tonal" prepend-icon="mdi-account-plus" @click="ui.openWaitlist()">Agregar paciente</v-btn>
        </template>
        <template v-else>Sin registros.</template>
      </div>
    </v-card>
  </div>
</template>

<script setup>
import { onMounted, ref, watch } from 'vue';
import api, { errorMessage, toast } from '@/api';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import { dateTime, daysAgo, hm, longDate, today, waLink, waitPrefs } from '@/utils/format';

const ui = useUiStore();
const catalogs = useCatalogStore();
const status = ref('activa');
const entries = ref([]);
const openings = ref([]);
const loading = ref(true);

const expired = (e) => status.value === 'activa' && e.date_to && e.date_to < today();

/** Abre "Nueva cita" con el paciente y su primer día posible; al agendar sale de la lista. */
function findSlot(e) {
  const start = e.date_from > today() ? e.date_from : today();
  ui.openAppointment(null, { patient: e.patient, service_id: e.service_id, user_id: e.user_id, date: start, waitlist_id: e.id });
}

async function setStatus(e, s) {
  try {
    await api.put(`/waitlist/${e.id}`, { status: s });
    toast(s === 'activa' ? 'De vuelta en la lista de espera' : s === 'agendada' ? 'Marcado como agendado' : 'Salió de la lista de espera');
    ui.changed();
  } catch (err) {
    toast(errorMessage(err), 'error');
  }
}

async function load() {
  try {
    const { data } = await api.get('/waitlist', { params: { status: status.value } });
    entries.value = data.entries;
    openings.value = data.openings;
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    loading.value = false;
  }
}

watch(status, () => { loading.value = true; load(); });
watch(() => ui.version, load);
onMounted(load);
</script>
