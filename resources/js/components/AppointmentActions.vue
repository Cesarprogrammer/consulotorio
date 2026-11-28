<template>
  <div class="d-flex align-center flex-wrap" style="gap: 6px">
    <!-- Acción principal según el estado -->
    <v-btn v-if="appt.status === 'programada'" size="small" variant="tonal" color="info" prepend-icon="mdi-calendar-check" @click="setStatus('confirmada')">Confirmar</v-btn>
    <v-btn v-if="['programada', 'confirmada'].includes(appt.status)" size="small" variant="tonal" color="warning" prepend-icon="mdi-seat" @click="setStatus('en_espera')">Llegó</v-btn>
    <v-btn v-if="auth.isDoctor && ['programada', 'confirmada', 'en_espera', 'en_consulta'].includes(appt.status)" size="small" variant="flat" color="primary"
      prepend-icon="mdi-stethoscope" :loading="starting" @click="openConsultation">{{ appt.consultation ? 'Continuar consulta' : 'Iniciar consulta' }}</v-btn>
    <v-btn v-if="auth.isDoctor && appt.status === 'atendida' && appt.consultation" size="small" variant="text" prepend-icon="mdi-file-document" :to="`/consultas/${appt.consultation.id}`">Nota</v-btn>
    <v-btn v-if="balance > 0 && !['cancelada', 'no_asistio'].includes(appt.status)" size="small" variant="tonal" color="success" prepend-icon="mdi-cash" @click="charge">
      Cobrar {{ money(balance) }}
    </v-btn>
    <v-chip v-else-if="appt.price > 0 && paid >= appt.price" size="small" color="success" variant="text" prepend-icon="mdi-check">Pagada</v-chip>

    <v-menu>
      <template #activator="{ props }"><v-btn v-bind="props" icon="mdi-dots-vertical" size="small" variant="text" /></template>
      <v-list density="compact">
        <v-list-item prepend-icon="mdi-pencil" title="Editar / reagendar" @click="ui.openAppointment(appt)" />
        <v-list-item :prepend-icon="'mdi-account'" title="Ver expediente" :to="`/pacientes/${appt.patient_id}`" />
        <v-list-item v-if="appt.patient?.phone" prepend-icon="mdi-whatsapp" title="Recordatorio por WhatsApp" :href="whatsapp" target="_blank" />
        <v-list-item v-if="appt.public_token" prepend-icon="mdi-link" title="Copiar enlace del paciente" @click="copyLink" />
        <v-divider />
        <v-list-item v-if="appt.status !== 'atendida'" prepend-icon="mdi-check-circle" title="Marcar atendida" @click="setStatus('atendida')" />
        <v-list-item v-if="!['cancelada', 'atendida'].includes(appt.status)" prepend-icon="mdi-account-off" title="No asistió" @click="setStatus('no_asistio')" />
        <v-list-item v-if="!['cancelada', 'atendida'].includes(appt.status)" prepend-icon="mdi-close-circle" title="Cancelar cita" base-color="error" @click="cancel" />
        <v-list-item v-if="appt.status === 'cancelada' && isFuture" prepend-icon="mdi-account-clock" title="Ofrecer a lista de espera" @click="offer" />
        <v-list-item v-if="['cancelada', 'no_asistio'].includes(appt.status)" prepend-icon="mdi-undo" title="Reactivar" @click="setStatus('programada')" />
      </v-list>
    </v-menu>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import api, { errorMessage, toast } from '@/api';
import { useAuthStore } from '@/stores/auth';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import { STATUS, hm, longDate, money, parseDate } from '@/utils/format';

const props = defineProps({ appt: { type: Object, required: true } });
const auth = useAuthStore();
const catalogs = useCatalogStore();
const ui = useUiStore();
const router = useRouter();
const starting = ref(false);

const paid = computed(() => Number(props.appt.payments_sum_amount || 0));
const balance = computed(() => Math.max(0, (props.appt.price || 0) - paid.value));

const whatsapp = computed(() => {
  const a = props.appt;
  const phone = (a.patient?.phone || '').replace(/\D/g, '');
  const full = phone.length === 10 ? `52${phone}` : phone;
  const text = `Hola ${a.patient?.first_name}, le recordamos su cita en ${catalogs.settings?.clinic_name || 'el consultorio'} el ${longDate(a.starts_at)} a las ${hm(a.starts_at)}. Por favor confirme su asistencia. ¡Gracias!${a.public_token ? ` Si necesita cambiarla: ${location.origin}/cita/${a.public_token}` : ''}`;
  return `https://wa.me/${full}?text=${encodeURIComponent(text)}`;
});

const isFuture = computed(() => parseDate(props.appt.starts_at) > new Date());
const offer = () => ui.openOffer({ starts_at: props.appt.starts_at, ends_at: props.appt.ends_at, user_id: props.appt.user_id, appointment_id: props.appt.id, service_id: props.appt.service_id });

async function setStatus(status, cancel_reason = null) {
  try {
    const { data } = await api.patch(`/appointments/${props.appt.id}/status`, { status, cancel_reason });
    toast(`${props.appt.patient?.first_name}: ${STATUS[status].label.toLowerCase()}`);
    ui.changed();
    // Se liberó un horario que le sirve a alguien de la lista de espera: sugerirlo de inmediato
    if (data.waitlist_matches > 0) offer();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

async function cancel() {
  if (await ui.ask('¿Cancelar la cita?', 'El horario quedará libre para otro paciente.', 'error')) setStatus('cancelada');
}

async function openConsultation() {
  starting.value = true;
  try {
    const { data } = await api.post(`/appointments/${props.appt.id}/consultation`);
    router.push(`/consultas/${data.consultation_id}`);
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    starting.value = false;
  }
}

async function copyLink() {
  try {
    await navigator.clipboard.writeText(`${location.origin}/cita/${props.appt.public_token}`);
    toast('Enlace copiado: el paciente puede ver, cambiar o cancelar su cita');
  } catch { toast('No se pudo copiar', 'error'); }
}

function charge() {
  const a = props.appt;
  ui.openPayment({ patient: a.patient, appointment_id: a.id, price: a.price, paid: paid.value, concept: a.service?.name || 'Consulta' });
}
</script>
