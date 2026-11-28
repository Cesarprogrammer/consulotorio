<template>
  <v-dialog :model-value="modelValue" max-width="820" :fullscreen="mobile" scrollable @update:model-value="emit('update:modelValue', $event)">
    <v-card>
      <v-card-title class="d-flex align-center pt-4 px-6">
        {{ form.id ? 'Editar paciente' : 'Paciente nuevo' }}
        <v-spacer />
        <v-btn icon="mdi-close" variant="text" size="small" @click="emit('update:modelValue', false)" />
      </v-card-title>
      <v-card-text class="px-6">
        <v-form ref="formRef" @submit.prevent="save">
          <div class="stat-label mb-2">Datos generales</div>
          <v-row dense>
            <v-col cols="12" sm="5"><v-text-field v-model="form.first_name" label="Nombre(s)" :rules="req" :error-messages="errors.first_name" autofocus /></v-col>
            <v-col cols="12" sm="7"><v-text-field v-model="form.last_name" label="Apellidos" :rules="req" :error-messages="errors.last_name" /></v-col>
            <v-col cols="6" sm="4"><v-text-field v-model="form.birth_date" label="Fecha de nacimiento" type="date" :max="today()" :error-messages="errors.birth_date"
              :hint="ageText(form.birth_date)" persistent-hint /></v-col>
            <v-col cols="6" sm="3"><v-select v-model="form.sex" :items="SEX" label="Sexo" clearable /></v-col>
            <v-col cols="12" sm="5"><v-text-field v-model="form.phone" label="Teléfono / WhatsApp" prepend-inner-icon="mdi-phone" :error-messages="errors.phone" /></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.email" label="Correo" type="email" :error-messages="errors.email" /></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.curp" label="CURP (opcional)" maxlength="18" :error-messages="errors.curp" @update:model-value="(v) => (form.curp = v?.toUpperCase())" /></v-col>
            <v-col cols="12" sm="8"><v-text-field v-model="form.address" label="Domicilio" /></v-col>
            <v-col cols="12" sm="4"><v-text-field v-model="form.occupation" label="Ocupación" /></v-col>
            <v-col cols="12" sm="7"><v-text-field v-model="form.emergency_contact" label="Contacto de emergencia" /></v-col>
            <v-col cols="12" sm="5"><v-text-field v-model="form.emergency_phone" label="Teléfono de emergencia" /></v-col>
          </v-row>

          <template v-if="auth.isDoctor">
            <v-divider class="my-4" />
            <div class="stat-label mb-2">Antecedentes clínicos <span class="text-caption">(solo los ve el médico)</span></div>
            <v-row dense>
              <v-col cols="12" sm="3"><v-select v-model="form.blood_type" :items="BLOOD" label="Tipo de sangre" clearable /></v-col>
              <v-col cols="12" sm="9"><v-text-field v-model="form.allergies" label="Alergias" prepend-inner-icon="mdi-alert" placeholder="Ej. Penicilina, AINEs, mariscos — o “Negadas”" :error-messages="errors.allergies" /></v-col>
              <v-col cols="12" sm="6"><v-textarea v-model="form.chronic_conditions" label="Enfermedades crónicas" placeholder="Diabetes, hipertensión, asma…" /></v-col>
              <v-col cols="12" sm="6"><v-textarea v-model="form.current_medications" label="Medicamentos actuales" /></v-col>
              <v-col cols="12" sm="6"><v-textarea v-model="form.personal_history" label="Antecedentes personales patológicos" /></v-col>
              <v-col cols="12" sm="6"><v-textarea v-model="form.surgical_history" label="Cirugías / hospitalizaciones / traumatismos" /></v-col>
              <v-col cols="12" sm="6"><v-textarea v-model="form.family_history" label="Antecedentes heredofamiliares" /></v-col>
              <v-col cols="12" sm="6"><v-textarea v-model="form.habits" label="Hábitos (tabaco, alcohol, ejercicio, alimentación)" /></v-col>
              <v-col v-if="form.sex !== 'M'" cols="12" sm="6"><v-textarea v-model="form.gyneco_history" label="Gineco-obstétricos" placeholder="Menarca, FUM, gestas, partos, cesáreas, MPF…" /></v-col>
              <v-col cols="12" :sm="form.sex !== 'M' ? 6 : 12"><v-textarea v-model="form.notes" label="Notas" /></v-col>
            </v-row>
          </template>
        </v-form>
      </v-card-text>
      <v-card-actions class="px-6 pb-4">
        <v-spacer />
        <v-btn variant="text" @click="emit('update:modelValue', false)">Cancelar</v-btn>
        <v-btn color="primary" variant="flat" :loading="saving" @click="save">Guardar</v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import api, { errorMessage, fieldErrors, toast } from '@/api';
import { useAuthStore } from '@/stores/auth';
import { BLOOD, SEX, ageText, today } from '@/utils/format';

const props = defineProps({ modelValue: Boolean, patient: Object, initialName: String });
const emit = defineEmits(['update:modelValue', 'saved']);
const { mobile } = useDisplay();
const auth = useAuthStore();

const formRef = ref();
const form = ref({});
const errors = ref({});
const saving = ref(false);
const req = [(v) => !!v?.trim?.() || 'Requerido'];

watch(() => props.modelValue, (open) => {
  if (!open) return;
  errors.value = {};
  if (props.patient) {
    form.value = { ...props.patient };
  } else {
    // Si se escribió un nombre en el buscador, se usa para prellenar
    const words = (props.initialName || '').trim().split(/\s+/).filter(Boolean);
    form.value = { first_name: words.slice(0, 1).join(' '), last_name: words.slice(1).join(' '), sex: null, blood_type: null };
  }
});

async function save() {
  const { valid } = await formRef.value.validate();
  if (!valid) return;
  saving.value = true;
  errors.value = {};
  try {
    const f = form.value;
    const { data } = f.id ? await api.put(`/patients/${f.id}`, f) : await api.post('/patients', f);
    toast(f.id ? 'Paciente actualizado' : 'Paciente registrado');
    emit('update:modelValue', false);
    emit('saved', data);
  } catch (e) {
    errors.value = fieldErrors(e);
    toast(errorMessage(e), 'error');
  } finally {
    saving.value = false;
  }
}
</script>
