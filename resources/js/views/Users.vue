<template>
  <div>
    <div class="page-header">
      <h1>Usuarios</h1>
      <v-btn color="primary" variant="flat" prepend-icon="mdi-account-plus" @click="edit()">Nuevo usuario</v-btn>
    </div>
    <v-alert type="info" variant="tonal" density="compact" class="mb-4">
      <strong>Médico:</strong> ve expedientes, consultas y recetas, y configura el consultorio.
      <strong>Recepción:</strong> agenda, registra pacientes (sin antecedentes clínicos) y cobra.
    </v-alert>
    <v-card>
      <v-table density="comfortable" hover>
        <thead><tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Cédula</th><th>Estado</th></tr></thead>
        <tbody>
          <tr v-for="u in users" :key="u.id" class="clickable" @click="edit(u)">
            <td class="font-weight-medium"><v-icon v-if="u.role === 'medico'" icon="mdi-circle" :color="u.color" size="12" class="mr-1" />{{ u.name }} <v-chip v-if="u.id === auth.user?.id" size="x-small">Tú</v-chip></td>
            <td>{{ u.email }}</td>
            <td><v-chip :color="u.role === 'medico' ? 'primary' : 'secondary'" size="small" variant="tonal">{{ u.role === 'medico' ? 'Médico' : 'Recepción' }}</v-chip></td>
            <td>{{ u.professional_license || '—' }}</td>
            <td><v-chip :color="u.is_active ? 'success' : 'grey'" size="small" variant="tonal">{{ u.is_active ? 'Activo' : 'Inactivo' }}</v-chip></td>
          </tr>
        </tbody>
      </v-table>
    </v-card>

    <v-dialog v-model="dialog" max-width="520">
      <v-card class="pa-2">
        <v-card-title>{{ form.id ? 'Editar usuario' : 'Nuevo usuario' }}</v-card-title>
        <v-card-text>
          <v-text-field v-model="form.name" label="Nombre completo" :error-messages="errors.name" placeholder="Ej. Dra. Laura Méndez" />
          <v-text-field v-model="form.email" label="Correo (para iniciar sesión)" type="email" :error-messages="errors.email" />
          <v-select v-model="form.role" :items="[{ value: 'medico', title: 'Médico' }, { value: 'recepcion', title: 'Recepción' }]" label="Rol" />
          <template v-if="form.role === 'medico'">
            <v-row dense>
              <v-col cols="7"><v-text-field v-model="form.specialty" label="Especialidad" /></v-col>
              <v-col cols="5"><v-text-field v-model="form.professional_license" label="Cédula profesional" /></v-col>
            </v-row>
            <ColorIconPicker v-model:color="form.color" :with-icon="false" class="mb-3" />
          </template>
          <v-text-field v-model="form.phone" label="Teléfono" />
          <v-text-field v-model="form.password" :label="form.id ? 'Nueva contraseña (opcional)' : 'Contraseña'" type="password" :error-messages="errors.password" hint="Mínimo 8 caracteres" />
          <v-switch v-model="form.is_active" label="Puede iniciar sesión" color="primary" hide-details />
        </v-card-text>
        <v-card-actions>
          <v-btn v-if="form.id && form.id !== auth.user?.id" color="error" variant="text" @click="remove">Eliminar</v-btn>
          <v-spacer /><v-btn variant="text" @click="dialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="saving" @click="save">Guardar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { useAuthStore } from '@/stores/auth';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import ColorIconPicker from '@/components/ColorIconPicker.vue';

const auth = useAuthStore();
const catalogs = useCatalogStore();
const ui = useUiStore();
const users = ref([]);
const dialog = ref(false);
const form = ref({});
const errors = ref({});
const saving = ref(false);

function edit(u = null) {
  errors.value = {};
  form.value = u ? { ...u, password: '' } : { name: '', email: '', role: 'recepcion', phone: '', specialty: '', professional_license: '', password: '', is_active: true, color: '#DB2777' };
  dialog.value = true;
}

async function load() { users.value = (await api.get('/users')).data; }

async function save() {
  saving.value = true;
  try {
    if (form.value.id) await api.put(`/users/${form.value.id}`, form.value);
    else await api.post('/users', form.value);
    toast('Usuario guardado');
    dialog.value = false;
    if (form.value.id === auth.user?.id) await auth.fetchUser();
    load();
    catalogs.refresh();
    if (form.value.role === 'medico' && !form.value.id) toast('Asígnale sus turnos en Horario para que aparezca en la agenda', 'info');
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}

async function remove() {
  if (!(await ui.ask('¿Eliminar usuario?', 'Si ya tiene historial (consultas, citas o cobros) solo se desactivará.'))) return;
  try {
    const { data } = await api.delete(`/users/${form.value.id}`);
    toast(data?.message || 'Usuario eliminado', data?.message ? 'info' : 'success');
    dialog.value = false;
    load();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

onMounted(load);
</script>
