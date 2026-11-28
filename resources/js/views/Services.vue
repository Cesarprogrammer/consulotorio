<template>
  <div>
    <div class="page-header">
      <h1>Servicios</h1>
      <v-btn color="primary" variant="flat" prepend-icon="mdi-plus" @click="edit()">Nuevo servicio</v-btn>
    </div>
    <v-row>
      <v-col v-for="s in catalogs.services" :key="s.id" cols="12" sm="6" lg="4">
        <v-card class="pa-4 clickable" :class="{ 'opacity-60': !s.is_active }" :style="{ borderLeft: `5px solid ${s.color}` }" @click="edit(s)">
          <div class="d-flex align-center">
            <div class="font-weight-medium flex-grow-1">{{ s.name }}</div>
            <v-chip v-if="!s.is_active" size="x-small">Inactivo</v-chip>
            <v-chip v-else-if="s.online" size="x-small" variant="outlined" prepend-icon="mdi-web" color="primary">En línea</v-chip>
          </div>
          <div class="text-caption text-medium-emphasis">{{ s.description || ' ' }}</div>
          <div class="d-flex mt-2" style="gap: 16px">
            <span class="text-h6 money">{{ money(s.price) }}</span>
            <span class="text-medium-emphasis d-flex align-center"><v-icon icon="mdi-clock-outline" size="16" class="mr-1" />{{ s.duration_minutes }} min</span>
          </div>
        </v-card>
      </v-col>
    </v-row>

    <v-dialog v-model="dialog" max-width="480">
      <v-card class="pa-2">
        <v-card-title>{{ form.id ? 'Editar servicio' : 'Nuevo servicio' }}</v-card-title>
        <v-card-text>
          <v-text-field v-model="form.name" label="Nombre" :error-messages="errors.name" autofocus />
          <v-text-field v-model="form.description" label="Descripción (opcional)" />
          <v-row dense>
            <v-col cols="6"><v-text-field v-model.number="form.price" label="Precio" type="number" prefix="$" :error-messages="errors.price" /></v-col>
            <v-col cols="6"><v-select v-model="form.duration_minutes" :items="[10, 15, 20, 30, 40, 45, 60, 90, 120]" label="Duración" suffix="min" /></v-col>
          </v-row>
          <ColorIconPicker v-model:color="form.color" :with-icon="false" />
          <v-switch v-model="form.is_active" label="Disponible para agendar" color="primary" hide-details />
          <v-switch v-model="form.online" label="Los pacientes lo pueden reservar en línea" color="primary" hide-details :disabled="!form.is_active" />
        </v-card-text>
        <v-card-actions>
          <v-btn v-if="form.id" color="error" variant="text" @click="remove">Eliminar</v-btn>
          <v-spacer /><v-btn variant="text" @click="dialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="saving" @click="save">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import ColorIconPicker from '@/components/ColorIconPicker.vue';
import { money } from '@/utils/format';

const catalogs = useCatalogStore();
const ui = useUiStore();
const dialog = ref(false);
const form = ref({});
const errors = ref({});
const saving = ref(false);

function edit(s = null) {
  errors.value = {};
  form.value = s ? { ...s } : { name: '', description: '', price: 0, duration_minutes: 30, color: '#0E7490', is_active: true, online: true };
  dialog.value = true;
}

async function save() {
  saving.value = true;
  try {
    if (form.value.id) await api.put(`/services/${form.value.id}`, form.value);
    else await api.post('/services', form.value);
    toast('Servicio guardado');
    dialog.value = false;
    await catalogs.refresh();
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}

async function remove() {
  if (!(await ui.ask('¿Eliminar servicio?'))) return;
  try {
    await api.delete(`/services/${form.value.id}`);
    toast('Servicio eliminado');
    dialog.value = false;
    await catalogs.refresh();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}
</script>
