<template>
  <div class="d-flex" style="gap: 8px">
    <v-autocomplete :model-value="modelValue" :items="items" :loading="loading" item-title="label" item-value="id" return-object
      :label="label" no-filter clearable :error-messages="errorMessages" prepend-inner-icon="mdi-account-search"
      :no-data-text="search ? 'Sin resultados — usa + para registrar al paciente' : 'Escribe nombre o teléfono'"
      class="flex-grow-1" @update:search="onSearch" @update:model-value="emit('update:modelValue', $event)">
      <template #item="{ props, item }">
        <v-list-item v-bind="props" :subtitle="[item.raw.phone, ageText(item.raw.birth_date)].filter(Boolean).join(' · ')" />
      </template>
    </v-autocomplete>
    <v-btn icon="mdi-account-plus" variant="tonal" color="primary" class="mt-1" title="Paciente nuevo" @click="dialog = true" />
    <PatientDialog v-model="dialog" :initial-name="search" @saved="onCreated" />
  </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import api from '@/api';
import PatientDialog from '@/components/PatientDialog.vue';
import { ageText } from '@/utils/format';

const props = defineProps({ modelValue: Object, label: { type: String, default: 'Paciente' }, errorMessages: [String, Array] });
const emit = defineEmits(['update:modelValue']);

const results = ref([]);
const loading = ref(false);
const search = ref('');
const dialog = ref(false);

const withLabel = (p) => ({ ...p, label: p.full_name || `${p.first_name} ${p.last_name}` });
const items = computed(() => {
  const list = results.value.map(withLabel);
  if (props.modelValue && !list.some((p) => p.id === props.modelValue.id)) list.unshift(withLabel(props.modelValue));
  return list;
});

let timer;
function onSearch(q) {
  search.value = q || '';
  if (props.modelValue && q === withLabel(props.modelValue).label) return;
  clearTimeout(timer);
  timer = setTimeout(async () => {
    loading.value = true;
    try { results.value = (await api.get('/patients/search', { params: { q } })).data; } finally { loading.value = false; }
  }, 250);
}

function onCreated(p) {
  results.value = [p];
  emit('update:modelValue', withLabel(p));
}
</script>
