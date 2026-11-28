<template>
  <v-card class="pa-6 text-center">
    <v-avatar color="success" size="64" class="mb-3"><v-icon icon="mdi-check" size="38" /></v-avatar>
    <div class="text-h5 font-weight-bold mb-1">{{ title }}</div>
    <div class="text-body-1 mb-4">{{ booking.patient_name }}, te esperamos el</div>
    <div class="text-h6 text-primary">{{ longDate(booking.starts_at.slice(0, 10)) }}</div>
    <div class="text-h4 font-weight-bold my-1">{{ booking.starts_at.slice(11) }}</div>
    <div class="text-medium-emphasis">{{ booking.service?.name }}<span v-if="booking.service?.price"> · {{ money(booking.service.price) }}</span></div>
    <div v-if="booking.doctor" class="mb-4"><v-icon icon="mdi-stethoscope" size="16" /> {{ booking.doctor.name }}<span v-if="booking.doctor.specialty" class="text-medium-emphasis"> · {{ booking.doctor.specialty }}</span></div>
    <div v-else class="mb-4" />

    <v-alert v-if="message" type="info" variant="tonal" class="text-left mb-4" density="compact" style="white-space: pre-line">{{ message }}</v-alert>

    <div class="d-flex flex-wrap justify-center" style="gap: 8px">
      <v-btn :href="calendarUrl" target="_blank" variant="tonal" prepend-icon="mdi-calendar-plus">Agregar a mi calendario</v-btn>
      <v-btn :href="whatsappUrl" target="_blank" variant="tonal" color="success" prepend-icon="mdi-whatsapp">Guardar en WhatsApp</v-btn>
    </div>

    <v-divider class="my-5" />
    <div class="text-body-2 mb-2">Guarda este enlace para <strong>cambiar o cancelar</strong> tu cita (hasta {{ booking.cancel_hours }} h antes):</div>
    <div class="d-flex align-center justify-center" style="gap: 6px">
      <code class="link">{{ manageUrl }}</code>
      <v-btn icon="mdi-content-copy" size="small" variant="text" title="Copiar" @click="copy" />
    </div>
    <v-btn class="mt-3" variant="text" :to="`/cita/${booking.token}`">Ver mi cita</v-btn>
  </v-card>
</template>

<script setup>
import { computed } from 'vue';
import { toast } from '@/api';
import { longDate, money } from '@/utils/format';

const props = defineProps({ booking: { type: Object, required: true }, message: String, title: { type: String, default: '¡Tu cita está confirmada!' } });

const manageUrl = computed(() => `${location.origin}/cita/${props.booking.token}`);
const stamp = (s) => s.replace(/[-: ]/g, '').slice(0, 12) + '00';
const calendarUrl = computed(() => {
  const b = props.booking;
  const p = new URLSearchParams({
    action: 'TEMPLATE',
    text: `Cita: ${b.service?.name || 'consulta'}${b.doctor ? ` con ${b.doctor.name}` : ''} · ${b.clinic.name}`,
    dates: `${stamp(b.starts_at)}/${stamp(b.ends_at)}`,
    details: `Para cambiar o cancelar: ${manageUrl.value}`,
    location: b.clinic.address || '',
    ctz: 'America/Mexico_City',
  });
  return `https://calendar.google.com/calendar/render?${p}`;
});
const whatsappUrl = computed(() => {
  const b = props.booking;
  const text = `Mi cita en ${b.clinic.name}: ${longDate(b.starts_at.slice(0, 10))} a las ${b.starts_at.slice(11)} (${b.service?.name}). Cambiar o cancelar: ${manageUrl.value}`;
  return `https://wa.me/?text=${encodeURIComponent(text)}`;
});

async function copy() {
  try { await navigator.clipboard.writeText(manageUrl.value); toast('Enlace copiado'); } catch { toast('No se pudo copiar; selecciónalo y cópialo', 'warning'); }
}
</script>

<style scoped>
.link { font-size: 12px; padding: 6px 10px; border-radius: 6px; background: rgba(var(--v-border-color), .08); word-break: break-all; }
</style>
