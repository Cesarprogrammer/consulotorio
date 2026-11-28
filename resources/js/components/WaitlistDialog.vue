<template>
  <v-dialog v-model="ui.waitDialog" max-width="580" :fullscreen="mobile" scrollable>
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        <v-icon icon="mdi-account-clock" class="mr-2" color="primary" />{{ form.id ? 'Editar en lista de espera' : 'Agregar a lista de espera' }}
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="ui.waitDialog = false" />
      </v-card-title>
      <v-card-text class="px-6">
        <div class="text-body-2 text-medium-emphasis mb-4">Cuando se cancele una cita en un horario que le sirva, el sistema te lo sugerirá para ofrecérselo.</div>
        <PatientPicker v-model="form.patient" :error-messages="errors.patient_id" />
        <v-row dense>
          <v-col cols="12" :sm="catalogs.doctors.length > 1 ? 6 : 12">
            <v-select v-model="form.service_id" :items="serviceItems" label="Servicio" />
          </v-col>
          <v-col v-if="catalogs.doctors.length > 1" cols="12" sm="6">
            <v-select v-model="form.user_id" :items="doctorItems" label="Médico" />
          </v-col>
        </v-row>

        <div class="stat-label mb-2">¿Qué fechas le sirven?</div>
        <v-row dense>
          <v-col cols="6"><v-text-field v-model="form.date_from" label="Desde" type="date" :error-messages="errors.date_from" /></v-col>
          <v-col cols="6"><v-text-field v-model="form.date_to" label="Hasta (opcional)" type="date" :min="form.date_from" clearable :error-messages="errors.date_to" /></v-col>
        </v-row>
        <div class="d-flex flex-wrap mb-4" style="gap: 6px; margin-top: -8px">
          <v-chip v-for="q in quick" :key="q.label" size="small" variant="outlined" @click="form.date_to = q.days ? addDays(form.date_from || today(), q.days) : null">{{ q.label }}</v-chip>
        </div>

        <div class="stat-label mb-2">Días de la semana</div>
        <v-chip-group v-model="form.days" multiple column selected-class="text-primary" class="mb-1">
          <v-chip v-for="dd in weekDays" :key="dd.value" :value="dd.value" filter variant="outlined">{{ dd.label }}</v-chip>
        </v-chip-group>
        <div class="text-caption text-medium-emphasis mb-4">{{ form.days.length ? '' : 'Sin marcar = cualquier día.' }}</div>

        <div class="stat-label mb-2">Horario</div>
        <v-btn-toggle v-model="form.part" mandatory divided variant="outlined" color="primary" density="comfortable" class="mb-4">
          <v-btn value="cualquiera">Cualquier hora</v-btn>
          <v-btn value="manana" prepend-icon="mdi-weather-sunny">Mañana</v-btn>
          <v-btn value="tarde" prepend-icon="mdi-weather-sunset">Tarde</v-btn>
        </v-btn-toggle>

        <v-text-field v-model="form.notes" label="Notas (opcional)" placeholder="Ej. quiere adelantar su cita; solo después de las 5" counter="255" maxlength="255" />
      </v-card-text>
      <v-card-actions class="px-6 pb-4">
        <v-btn v-if="form.id" color="error" variant="text" prepend-icon="mdi-delete" @click="remove">Eliminar</v-btn>
        <v-spacer />
        <v-btn variant="text" @click="ui.waitDialog = false">Cancelar</v-btn>
        <v-btn color="primary" variant="flat" :loading="saving" :disabled="!form.patient" @click="save">{{ form.id ? 'Guardar' : 'Agregar' }}</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import PatientPicker from '@/components/PatientPicker.vue';
import { addDays, today } from '@/utils/format';

const ui = useUiStore();
const catalogs = useCatalogStore();
const { mobile } = useDisplay();
const form = ref({ days: [] });
const errors = ref({});
const saving = ref(false);

const weekDays = [{ value: 1, label: 'Lun' }, { value: 2, label: 'Mar' }, { value: 3, label: 'Mié' }, { value: 4, label: 'Jue' }, { value: 5, label: 'Vie' }, { value: 6, label: 'Sáb' }, { value: 0, label: 'Dom' }];
const quick = [{ label: '1 semana', days: 7 }, { label: '2 semanas', days: 14 }, { label: '1 mes', days: 30 }, { label: 'Sin límite', days: 0 }];
const serviceItems = computed(() => [{ value: null, title: 'Cualquiera' }, ...catalogs.activeServices.map((s) => ({ value: s.id, title: s.name }))]);
const doctorItems = computed(() => [{ value: null, title: 'Cualquier médico' }, ...catalogs.doctors.map((d) => ({ value: d.id, title: d.name }))]);

watch(() => ui.waitDialog, (open) => {
  if (!open) return;
  errors.value = {};
  const w = ui.waitItem;
  const d = ui.waitDefaults;
  form.value = w
    ? { id: w.id, patient: w.patient, service_id: w.service_id, user_id: w.user_id, date_from: w.date_from, date_to: w.date_to, days: [...(w.day_list || [])], part: w.part, notes: w.notes || '' }
    : { id: null, patient: d.patient || null, service_id: d.service_id ?? null, user_id: d.user_id ?? null, date_from: d.date_from || today(),
      date_to: d.date_to ?? addDays(today(), 14), days: d.days || [], part: d.part || 'cualquiera', notes: d.notes || '' };
});

async function save() {
  saving.value = true;
  errors.value = {};
  const f = form.value;
  const payload = { patient_id: f.patient?.id, service_id: f.service_id, user_id: f.user_id, date_from: f.date_from, date_to: f.date_to || null, days: f.days, part: f.part, notes: f.notes || null };
  try {
    if (f.id) await api.put(`/waitlist/${f.id}`, payload);
    else await api.post('/waitlist', payload);
    toast(f.id ? 'Lista de espera actualizada' : `${f.patient.first_name || f.patient.label} está en la lista de espera`);
    ui.waitDialog = false;
    ui.changed();
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}

async function remove() {
  if (!(await ui.ask('¿Quitar de la lista de espera?', 'Se elimina el registro. Si ya se le dio cita, mejor déjalo como "agendada".'))) return;
  await api.delete(`/waitlist/${form.value.id}`);
  toast('Eliminado de la lista de espera');
  ui.waitDialog = false;
  ui.changed();
}
</script>
