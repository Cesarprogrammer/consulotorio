<template>
  <div>
    <div class="page-header">
      <h1>Pacientes</h1>
      <v-text-field v-model="search" prepend-inner-icon="mdi-magnify" placeholder="Buscar por nombre, teléfono, correo o CURP" density="compact"
        hide-details clearable style="max-width: 380px" />
      <v-btn-toggle v-model="archived" density="compact" variant="outlined" divided color="primary">
        <v-btn :value="false">Activos</v-btn><v-btn :value="true">Archivados</v-btn>
      </v-btn-toggle>
      <v-btn color="primary" variant="flat" prepend-icon="mdi-account-plus" @click="dialog = true">Paciente nuevo</v-btn>
    </div>

    <v-card>
      <v-data-table-server :headers="headers" :items="items" :items-length="total" :loading="loading" v-model:page="page"
        v-model:items-per-page="perPage" :items-per-page-options="[25, 50, 100]" class="clickable-rows"
        no-data-text="No hay pacientes con ese criterio" @click:row="(_, { item }) => router.push(`/pacientes/${item.id}`)">
        <template #item.full_name="{ item }">
          <div class="d-flex align-center py-2">
            <v-avatar :color="item.sex === 'F' ? 'pink' : item.sex === 'M' ? 'blue' : 'grey'" variant="tonal" size="34" class="mr-3">
              <span class="text-caption font-weight-bold">{{ item.first_name[0] }}{{ item.last_name[0] }}</span>
            </v-avatar>
            <div>
              <div class="font-weight-medium">{{ item.full_name }}</div>
              <div class="text-caption text-medium-emphasis">{{ [ageText(item.birth_date), item.phone].filter(Boolean).join(' · ') }}</div>
            </div>
          </div>
        </template>
        <template #item.allergies="{ item }">
          <v-chip v-if="item.allergies && !/negad|ningun|no\b/i.test(item.allergies)" color="error" variant="tonal" prepend-icon="mdi-alert">{{ item.allergies }}</v-chip>
        </template>
        <template #item.last_visit="{ item }">{{ item.last_visit ? date(item.last_visit) : '—' }}</template>
        <template #item.next_appointment="{ item }">
          <span v-if="item.next_appointment" class="text-primary">{{ dateTime(item.next_appointment) }}</span><span v-else>—</span>
        </template>
        <template #item.actions="{ item }">
          <v-btn v-if="!archived" size="small" variant="text" icon="mdi-calendar-plus" title="Agendar" @click.stop="ui.openAppointment(null, { patient: item })" />
          <v-btn v-else size="small" variant="text" prepend-icon="mdi-restore" @click.stop="restore(item)">Restaurar</v-btn>
        </template>
      </v-data-table-server>
    </v-card>

    <PatientDialog v-model="dialog" :initial-name="search" @saved="(p) => router.push(`/pacientes/${p.id}`)" />
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import api, { errorMessage, toast } from '@/api';
import { useAuthStore } from '@/stores/auth';
import { useUiStore } from '@/stores/ui';
import PatientDialog from '@/components/PatientDialog.vue';
import { ageText, date, dateTime } from '@/utils/format';

const router = useRouter();
const auth = useAuthStore();
const ui = useUiStore();
const items = ref([]);
const total = ref(0);
const loading = ref(false);
const page = ref(1);
const perPage = ref(25);
const search = ref('');
const archived = ref(false);
const dialog = ref(false);

const headers = computed(() => [
  { title: 'Paciente', key: 'full_name', sortable: false },
  ...(auth.isDoctor ? [{ title: 'Alergias', key: 'allergies', sortable: false }] : []),
  { title: 'Última consulta', key: 'last_visit', sortable: false },
  { title: 'Próxima cita', key: 'next_appointment', sortable: false },
  { title: '', key: 'actions', sortable: false, align: 'end' },
]);

let timer;
async function load() {
  loading.value = true;
  try {
    const { data } = await api.get('/patients', { params: { search: search.value || undefined, archived: archived.value ? 1 : undefined, page: page.value, per_page: perPage.value } });
    items.value = data.data;
    total.value = data.total;
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    loading.value = false;
  }
}
watch([page, perPage, archived], load, { immediate: true });
watch(search, () => { clearTimeout(timer); timer = setTimeout(() => { page.value = 1; load(); }, 300); });
watch(() => ui.version, load);

async function restore(p) {
  await api.post(`/patients/${p.id}/restore`);
  toast('Paciente restaurado');
  load();
}
</script>

<style scoped>
.clickable-rows :deep(tbody tr) { cursor: pointer; }
</style>
