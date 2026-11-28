<template>
  <v-main class="d-flex align-center justify-center" style="min-height: 100vh">
    <v-container style="max-width: 980px">
      <v-row class="align-center">
        <v-col cols="12" md="6" class="d-none d-md-block pr-md-10">
          <v-avatar color="primary" size="56" rounded="lg" class="mb-6"><v-icon icon="mdi-stethoscope" size="30" /></v-avatar>
          <h1 class="text-h4 font-weight-bold mb-3">Tu consultorio, en orden</h1>
          <p class="text-medium-emphasis mb-6">Agenda, expedientes, consultas, recetas y cobros en un solo lugar.</p>
          <div v-for="f in features" :key="f.text" class="d-flex align-center mb-3">
            <v-icon :icon="f.icon" color="secondary" class="mr-3" />{{ f.text }}
          </div>
        </v-col>
        <v-col cols="12" md="6">
          <v-card class="pa-6 pa-sm-8">
            <h2 class="text-h5 font-weight-bold mb-1">Iniciar sesión</h2>
            <p class="text-medium-emphasis mb-6">Ingresa con tu usuario del consultorio</p>
            <v-form @submit.prevent="submit">
              <v-text-field v-model="form.email" label="Correo electrónico" type="email" prepend-inner-icon="mdi-email-outline" :error-messages="errors.email" autofocus />
              <v-text-field v-model="form.password" label="Contraseña" :type="show ? 'text' : 'password'" prepend-inner-icon="mdi-lock-outline"
                :append-inner-icon="show ? 'mdi-eye-off' : 'mdi-eye'" :error-messages="errors.password" @click:append-inner="show = !show" />
              <v-btn type="submit" color="primary" size="large" block :loading="loading" class="mt-2">Entrar</v-btn>
            </v-form>
          </v-card>
        </v-col>
      </v-row>
    </v-container>
  </v-main>
</template>

<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { errorMessage, fieldErrors, toast } from '@/api';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();
const router = useRouter();
const form = ref({ email: '', password: '' });
const errors = ref({});
const loading = ref(false);
const show = ref(false);

const features = [
  { icon: 'mdi-calendar-clock', text: 'Agenda con horarios disponibles' },
  { icon: 'mdi-folder-account', text: 'Expediente clínico por paciente' },
  { icon: 'mdi-file-document-edit', text: 'Notas de consulta y recetas imprimibles' },
  { icon: 'mdi-cash-register', text: 'Cobros y saldos pendientes' },
];

async function submit() {
  loading.value = true;
  errors.value = {};
  try {
    await auth.login(form.value);
    router.push('/');
  } catch (e) {
    errors.value = fieldErrors(e);
    if (!Object.keys(errors.value).length) toast(errorMessage(e), 'error');
  } finally {
    loading.value = false;
  }
}
</script>
