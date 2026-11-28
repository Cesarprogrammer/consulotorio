<template>
  <div>
    <div class="page-header"><h1>Mi perfil</h1></div>
    <v-row>
      <v-col cols="12" md="7">
        <v-card class="pa-5">
          <v-text-field v-model="form.name" label="Nombre completo" :error-messages="errors.name" :hint="auth.isDoctor ? 'Así aparece en la receta. Ej. Dr. Juan Pérez López' : ''" persistent-hint />
          <v-text-field v-model="form.email" label="Correo" :error-messages="errors.email" class="mt-2" />
          <v-text-field v-model="form.phone" label="Teléfono" />
          <v-row v-if="auth.isDoctor" dense>
            <v-col cols="7"><v-text-field v-model="form.specialty" label="Especialidad" /></v-col>
            <v-col cols="5"><v-text-field v-model="form.professional_license" label="Cédula profesional" /></v-col>
          </v-row>
          <v-divider class="my-4" />
          <div class="stat-label mb-2">Cambiar contraseña (opcional)</div>
          <v-text-field v-model="form.current_password" label="Contraseña actual" type="password" :error-messages="errors.current_password" />
          <v-row dense>
            <v-col cols="6"><v-text-field v-model="form.password" label="Nueva contraseña" type="password" :error-messages="errors.password" /></v-col>
            <v-col cols="6"><v-text-field v-model="form.password_confirmation" label="Confirmar" type="password" /></v-col>
          </v-row>
          <v-btn color="primary" variant="flat" :loading="saving" @click="save">Guardar</v-btn>
        </v-card>
      </v-col>
    </v-row>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { useAuthStore } from '@/stores/auth';
import { useCatalogStore } from '@/stores/catalogs';

const auth = useAuthStore();
const catalogs = useCatalogStore();
const form = ref({ ...auth.user, current_password: '', password: '', password_confirmation: '' });
const errors = ref({});
const saving = ref(false);

async function save() {
  saving.value = true;
  errors.value = {};
  try {
    const payload = { ...form.value };
    if (!payload.password) { delete payload.password; delete payload.current_password; delete payload.password_confirmation; }
    auth.user = (await api.put('/me', payload)).data;
    Object.assign(form.value, { current_password: '', password: '', password_confirmation: '' });
    catalogs.refresh();
    toast('Perfil actualizado');
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
</script>
