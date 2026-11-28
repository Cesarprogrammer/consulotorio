<template>
  <v-dialog :model-value="!!ui.doc" max-width="540" :fullscreen="mobile" scrollable @update:model-value="close">
    <v-card v-if="d">
      <v-card-title class="d-flex align-center pt-4 px-6">
        <v-icon :icon="d.type === 'receta' ? 'mdi-file-document-outline' : 'mdi-receipt-text-outline'" class="mr-2" color="primary" />
        {{ d.title || (d.type === 'receta' ? 'Enviar receta' : 'Enviar recibo') }}
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="close" />
      </v-card-title>
      <v-card-subtitle v-if="d.patient" class="px-6 pb-2">{{ patientName }}</v-card-subtitle>

      <v-card-text class="px-6">
        <!-- PDF -->
        <div class="d-flex flex-wrap" style="gap: 8px">
          <v-btn variant="tonal" prepend-icon="mdi-printer" :loading="loadingPdf && pending === 'view'" @click="view">Ver / imprimir</v-btn>
          <v-btn variant="tonal" prepend-icon="mdi-download" :loading="loadingPdf && pending === 'download'" @click="download">Descargar PDF</v-btn>
          <v-btn v-if="canShareFiles" variant="tonal" prepend-icon="mdi-share-variant" :loading="loadingPdf && pending === 'share'" @click="share">Compartir archivo</v-btn>
        </div>

        <!-- WhatsApp -->
        <div class="section">
          <div class="d-flex align-center mb-2"><v-icon icon="mdi-whatsapp" color="success" class="mr-2" /><span class="font-weight-medium">WhatsApp</span></div>
          <div class="d-flex align-start" style="gap: 8px">
            <v-text-field v-model="phone" label="Celular" type="tel" density="compact" placeholder="10 dígitos" hide-details="auto" class="flex-grow-1"
              :hint="phone ? '' : 'Vacío: eliges el contacto en WhatsApp'" persistent-hint />
            <v-btn color="success" variant="flat" :loading="sendingWa" prepend-icon="mdi-send" height="40" @click="whatsapp">Enviar</v-btn>
          </div>
          <div class="text-caption text-medium-emphasis mt-2">
            Se envía un enlace para descargar el PDF, válido {{ linkDays }} días.
            <span v-if="d.type === 'receta' && d.params?.dx === false">No incluye el diagnóstico.</span>
          </div>
        </div>

        <!-- Correo -->
        <div class="section">
          <div class="d-flex align-center mb-2"><v-icon icon="mdi-email-outline" color="primary" class="mr-2" /><span class="font-weight-medium">Correo</span></div>
          <div class="d-flex align-start" style="gap: 8px">
            <v-text-field v-model="email" label="Correo del paciente" type="email" density="compact" :error-messages="emailError" hide-details="auto" class="flex-grow-1"
              @update:model-value="emailError = ''" @keydown.enter="sendEmail" />
            <v-btn color="primary" variant="flat" :loading="sendingMail" :disabled="!email" prepend-icon="mdi-send" height="40" @click="sendEmail">Enviar</v-btn>
          </div>
          <v-checkbox v-if="d.patient?.id && !d.patient.email && email" v-model="saveEmail" label="Guardar este correo en su expediente" density="compact" hide-details color="primary" />
          <v-expand-transition>
            <v-textarea v-if="showNote" v-model="note" label="Mensaje (opcional)" rows="2" auto-grow density="compact" class="mt-2" hide-details />
          </v-expand-transition>
          <v-btn v-if="!showNote" variant="text" size="small" class="px-1 mt-1" prepend-icon="mdi-message-text-outline" @click="showNote = true">Agregar mensaje</v-btn>
          <v-alert v-if="testMode" type="warning" variant="tonal" density="compact" class="mt-3" icon="mdi-flask-outline">
            El correo está en <strong>modo prueba</strong>: no sale a internet, se guarda en <code>storage/logs/laravel.log</code>.
            Para enviarlo de verdad configura el servidor de correo (SMTP) en el archivo <code>.env</code>.
          </v-alert>
        </div>
      </v-card-text>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import { longDate } from '@/utils/format';

const ui = useUiStore();
const catalogs = useCatalogStore();
const { mobile } = useDisplay();

const d = computed(() => ui.doc);
const phone = ref('');
const email = ref('');
const emailError = ref('');
const saveEmail = ref(true);
const note = ref('');
const showNote = ref(false);
const sendingWa = ref(false);
const sendingMail = ref(false);
const testMode = ref(false);
const linkDays = ref(7);
const loadingPdf = ref(false);
const pending = ref('');
let pdf = null; // { blob, name } — se descarga una vez por apertura

const canShareFiles = (() => {
  try { return !!navigator.canShare?.({ files: [new File(['x'], 'x.pdf', { type: 'application/pdf' })] }); } catch { return false; }
})();

const patientName = computed(() => d.value?.patient?.full_name || [d.value?.patient?.first_name, d.value?.patient?.last_name].filter(Boolean).join(' '));
const base = computed(() => `/documents/${d.value.type}/${d.value.id}`);

watch(d, (doc) => {
  if (!doc) return;
  phone.value = doc.patient?.phone || '';
  email.value = doc.patient?.email || '';
  emailError.value = '';
  note.value = '';
  showNote.value = false;
  testMode.value = false;
  saveEmail.value = true;
  pdf = null;
});

function close() { ui.doc = null; }

/** Antes de enviar (p. ej. guardar la nota de la consulta). */
async function ready() {
  if (d.value.beforeSend) return (await d.value.beforeSend()) !== false;
  return true;
}

async function getPdf() {
  if (pdf) return pdf;
  const { data, headers } = await api.get(`${base.value}/pdf`, { params: d.value.params, responseType: 'blob' });
  const name = /filename="?([^";]+)"?/i.exec(headers['content-disposition'] || '')?.[1] || `${d.value.type}.pdf`;
  pdf = { blob: data, name };
  return pdf;
}

async function withPdf(kind, fn) {
  pending.value = kind;
  loadingPdf.value = true;
  try {
    if (!(await ready())) return false;
    await fn(await getPdf());
    return true;
  } catch (e) {
    if (e?.name !== 'AbortError') toast(errorMessage(e), 'error');
    return false;
  } finally {
    loadingPdf.value = false;
  }
}

async function view() {
  const w = window.open('', '_blank'); // se abre antes de esperar para que el navegador no lo bloquee
  const ok = await withPdf('view', ({ blob }) => {
    const url = URL.createObjectURL(blob);
    if (w) w.location.href = url; else location.href = url;
    setTimeout(() => URL.revokeObjectURL(url), 60000);
  });
  if (!ok) w?.close();
}

function download() {
  withPdf('download', ({ blob, name }) => {
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = name;
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 10000);
  });
}

function share() {
  withPdf('share', ({ blob, name }) => navigator.share({ files: [new File([blob], name, { type: 'application/pdf' })], title: name }));
}

function waNumber() {
  const digits = phone.value.replace(/\D/g, '');
  return digits.length === 10 ? `52${digits}` : digits;
}

async function whatsapp() {
  const w = window.open('', '_blank');
  sendingWa.value = true;
  try {
    if (!(await ready())) { w?.close(); return; }
    const { data } = await api.post(`${base.value}/link`, d.value.params || {});
    linkDays.value = data.days;
    const first = d.value.patient?.first_name ? ` ${d.value.patient.first_name}` : '';
    const clinic = catalogs.settings?.clinic_name || 'el consultorio';
    const what = d.value.type === 'receta'
      ? `su receta${d.value.date ? ` de la consulta del ${longDate(d.value.date).toLowerCase()}` : ''}`
      : 'su recibo de pago';
    const text = `Hola${first}, le compartimos ${what} de ${clinic}. Puede descargarla aquí (disponible ${data.days} días):\n${data.url}`;
    const url = `https://wa.me/${waNumber()}?text=${encodeURIComponent(text)}`;
    if (w) w.location.href = url; else window.open(url, '_blank');
  } catch (e) {
    w?.close();
    toast(errorMessage(e), 'error');
  } finally {
    sendingWa.value = false;
  }
}

async function sendEmail() {
  if (!email.value || sendingMail.value) return;
  sendingMail.value = true;
  emailError.value = '';
  try {
    if (!(await ready())) return;
    const { data } = await api.post(`${base.value}/email`, {
      ...(d.value.params || {}), email: email.value, message: note.value || null,
      save_email: !!(d.value.patient?.id && !d.value.patient.email && saveEmail.value),
    });
    testMode.value = data.test_mode;
    if (d.value.patient && saveEmail.value && !d.value.patient.email) d.value.patient.email = email.value;
    toast(data.test_mode ? `${data.message} (modo prueba)` : data.message, data.test_mode ? 'warning' : 'success');
    if (!data.test_mode) close();
  } catch (e) {
    emailError.value = fieldErrors(e).email || '';
    if (!emailError.value) toast(errorMessage(e), 'error');
  } finally {
    sendingMail.value = false;
  }
}
</script>

<style scoped>
.section { margin-top: 20px; padding-top: 16px; border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity)); }
</style>
