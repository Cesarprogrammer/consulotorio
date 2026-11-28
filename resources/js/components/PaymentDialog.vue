<template>
  <v-dialog v-model="ui.payDialog" max-width="520" :fullscreen="mobile" scrollable>
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        {{ form.id ? 'Editar cobro' : 'Registrar cobro' }}
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="ui.payDialog = false" />
      </v-card-title>
      <v-card-text class="px-6">
        <v-alert v-if="pending > 0" type="info" variant="tonal" density="compact" class="mb-4">
          Saldo de la cita: <strong>{{ money(pending) }}</strong> (precio {{ money(ui.payDefaults.price) }}, pagado {{ money(ui.payDefaults.paid || 0) }})
        </v-alert>
        <PatientPicker v-model="form.patient" label="Paciente (opcional)" />
        <v-row dense>
          <v-col cols="6"><v-text-field v-model.number="form.amount" label="Monto" type="number" prefix="$" min="0" autofocus :error-messages="errors.amount" /></v-col>
          <v-col cols="6"><v-text-field v-model="form.paid_at" label="Fecha" type="date" :error-messages="errors.paid_at" /></v-col>
        </v-row>
        <v-btn-toggle v-model="form.method" mandatory divided color="primary" variant="outlined" class="w-100 d-flex mb-4" density="comfortable">
          <v-btn v-for="m in PAY_METHODS" :key="m.value" :value="m.value" class="flex-grow-1" :prepend-icon="m.icon">{{ m.title }}</v-btn>
        </v-btn-toggle>
        <v-text-field v-model="form.concept" label="Concepto" placeholder="Ej. Consulta general" />
        <v-textarea v-model="form.notes" label="Notas (opcional)" />
      </v-card-text>
      <v-card-actions class="px-6 pb-4">
        <v-btn v-if="form.id" color="error" variant="text" prepend-icon="mdi-delete" @click="remove">Eliminar</v-btn>
        <v-spacer />
        <v-btn variant="text" @click="ui.payDialog = false">Cancelar</v-btn>
        <v-btn color="primary" variant="flat" :loading="saving" :disabled="!(form.amount > 0)" @click="save">Guardar</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { useUiStore } from '@/stores/ui';
import PatientPicker from '@/components/PatientPicker.vue';
import { PAY_METHODS, money, sendReceipt, today } from '@/utils/format';

const ui = useUiStore();
const { mobile } = useDisplay();
const form = ref({});
const errors = ref({});
const saving = ref(false);

const pending = computed(() => (ui.payDefaults.price ? Math.max(0, ui.payDefaults.price - (ui.payDefaults.paid || 0)) : 0));

watch(() => ui.payDialog, (open) => {
  if (!open) return;
  errors.value = {};
  const d = ui.payDefaults;
  form.value = d.id
    ? { ...d }
    : { id: null, patient: d.patient || null, appointment_id: d.appointment_id || null, amount: pending.value || d.amount || null,
      paid_at: today(), method: 'efectivo', concept: d.concept || '', notes: '' };
});

async function save() {
  saving.value = true;
  errors.value = {};
  const f = form.value;
  const payload = { patient_id: f.patient?.id ?? null, appointment_id: f.appointment_id, amount: f.amount, method: f.method, paid_at: f.paid_at, concept: f.concept, notes: f.notes };
  try {
    const { data } = f.id ? await api.put(`/payments/${f.id}`, payload) : await api.post('/payments', payload);
    // El recibo se ofrece al momento de cobrar, que es cuando el paciente lo pide
    toast(f.id ? 'Cobro actualizado' : `Cobro registrado: ${money(f.amount)}`, 'success',
      [{ label: 'Recibo', icon: 'mdi-receipt-text-outline', onClick: () => sendReceipt(ui, { ...data, patient: data.patient || f.patient }) }]);
    ui.payDialog = false;
    ui.changed();
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}

async function remove() {
  if (!(await ui.ask('¿Eliminar este cobro?'))) return;
  try {
    await api.delete(`/payments/${form.value.id}`);
    toast('Cobro eliminado');
    ui.payDialog = false;
    ui.changed();
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}
</script>
