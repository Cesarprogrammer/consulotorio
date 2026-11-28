<template>
  <div>
    <div class="page-header">
      <h1>Configuración</h1>
      <v-btn color="primary" variant="flat" prepend-icon="mdi-content-save" :loading="saving" @click="save">Guardar</v-btn>
    </div>
    <v-row>
      <v-col cols="12" lg="7">
        <v-card class="pa-5">
          <div class="stat-label mb-3">Datos del consultorio (salen en la receta)</div>
          <v-text-field v-model="form.clinic_name" label="Nombre del consultorio" :error-messages="errors.clinic_name" />
          <v-text-field v-model="form.address" label="Dirección" />
          <v-row dense>
            <v-col cols="6"><v-text-field v-model="form.phone" label="Teléfono" /></v-col>
            <v-col cols="6"><v-text-field v-model="form.email" label="Correo" :error-messages="errors.email" /></v-col>
          </v-row>
          <v-textarea v-model="form.prescription_footer" label="Leyenda al pie de la receta" rows="2" />
          <v-divider class="my-4" />
          <div class="stat-label mb-3">Agenda</div>
          <v-select v-model="form.slot_minutes" :items="[5, 10, 15, 20, 30, 60]" label="Intervalo de horarios" suffix="min"
            hint="Cada cuánto se ofrecen horarios al agendar (ej. 9:00, 9:15, 9:30…)" persistent-hint style="max-width: 320px" />
        </v-card>
      </v-col>
      <v-col cols="12" lg="7">
        <v-card class="pa-5">
          <div class="d-flex align-center mb-2">
            <div class="stat-label">Agenda en línea para pacientes</div><v-spacer />
            <v-switch v-model="form.online_enabled" color="primary" hide-details density="compact" class="flex-grow-0" />
          </div>
          <div class="text-body-2 text-medium-emphasis mb-3">
            Los pacientes eligen servicio, día y hora libres y la cita se <strong>confirma sola</strong>. Te avisamos en “Hoy”.
            Elige qué servicios se ofrecen en <router-link to="/servicios">Servicios</router-link>.
          </div>
          <div class="d-flex align-center flex-wrap mb-3" style="gap: 8px">
            <code class="pub-link">{{ bookingUrl }}</code>
            <v-btn size="small" variant="tonal" prepend-icon="mdi-content-copy" @click="copyUrl">Copiar</v-btn>
            <v-btn size="small" variant="tonal" prepend-icon="mdi-open-in-new" :href="bookingUrl" target="_blank">Abrir</v-btn>
            <v-btn size="small" variant="tonal" color="success" prepend-icon="mdi-whatsapp" :href="shareUrl" target="_blank">Compartir</v-btn>
          </div>
          <v-alert v-if="isLocal" type="warning" variant="tonal" density="compact" class="mb-3">
            Esta dirección solo funciona en esta computadora. Para que tus pacientes reserven desde su celular, publica el sistema en internet (hosting con dominio y HTTPS).
          </v-alert>
          <v-row dense :class="{ 'opacity-50': !form.online_enabled }">
            <v-col cols="6" sm="3"><v-text-field v-model.number="form.online_min_hours" label="Anticipación mín." suffix="h" type="number" /></v-col>
            <v-col cols="6" sm="3"><v-text-field v-model.number="form.online_max_days" label="Hasta" suffix="días" type="number" /></v-col>
            <v-col cols="6" sm="3"><v-text-field v-model.number="form.online_cancel_hours" label="Cambiar/cancelar" suffix="h antes" type="number" /></v-col>
            <v-col cols="6" sm="3"><v-text-field v-model.number="form.online_max_per_phone" label="Citas por paciente" type="number" hint="Próximas, en línea" persistent-hint /></v-col>
            <v-col cols="12"><v-textarea v-model="form.online_message" label="Indicaciones para el paciente (se muestran al confirmar)" rows="2"
              placeholder="Ej. Llega 10 minutos antes y trae tus estudios previos." /></v-col>
          </v-row>
        </v-card>
      </v-col>
      <v-col cols="12" lg="5">
        <v-card class="pa-5">
          <div class="stat-label mb-2">Médico en la receta</div>
          <div v-if="catalogs.doctor">
            <div class="font-weight-medium">{{ catalogs.doctor.name }}</div>
            <div class="text-body-2">{{ catalogs.doctor.specialty || 'Sin especialidad' }} · Céd. {{ catalogs.doctor.professional_license || 'sin registrar' }}</div>
          </div>
          <v-alert v-if="!auth.user?.professional_license" type="warning" variant="tonal" density="compact" class="mt-3">
            Registra tu cédula profesional en <router-link to="/perfil">Mi perfil</router-link>: es obligatoria en las recetas.
          </v-alert>
          <div class="text-caption text-medium-emphasis mt-3">Cada receta lleva el nombre y la cédula del médico que atendió la consulta.</div>
        </v-card>
        <v-card class="pa-5 mt-4">
          <div class="stat-label mb-2">Privacidad</div>
          <div class="text-body-2">
            Los expedientes contienen datos personales sensibles. Ten a la vista tu aviso de privacidad, usa contraseñas seguras y respalda la base de datos periódicamente.
            Los pacientes se <strong>archivan</strong> en lugar de borrarse (la NOM-004-SSA3 pide conservar el expediente al menos 5 años).
          </div>
        </v-card>
      </v-col>
    </v-row>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { useAuthStore } from '@/stores/auth';
import { useCatalogStore } from '@/stores/catalogs';

const auth = useAuthStore();
const catalogs = useCatalogStore();
const form = ref({});
const errors = ref({});
const saving = ref(false);

const bookingUrl = `${location.origin}/agendar`;
const isLocal = /^(localhost|127\.|192\.168\.|10\.)/.test(location.hostname);
const shareUrl = computed(() => `https://wa.me/?text=${encodeURIComponent(`Agenda tu cita en ${form.value.clinic_name || 'nuestro consultorio'} aquí: ${bookingUrl}`)}`);
async function copyUrl() {
  try { await navigator.clipboard.writeText(bookingUrl); toast('Enlace copiado'); } catch { toast('No se pudo copiar', 'error'); }
}

async function save() {
  saving.value = true;
  errors.value = {};
  try {
    await api.put('/settings', form.value);
    await catalogs.refresh();
    toast('Configuración guardada');
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}

onMounted(() => { form.value = { ...catalogs.settings }; });
</script>

<style scoped>
.pub-link { font-size: 13px; padding: 6px 10px; border-radius: 6px; background: rgba(var(--v-border-color), .08); word-break: break-all; }
</style>
