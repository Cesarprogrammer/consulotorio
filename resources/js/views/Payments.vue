<template>
  <div>
    <div class="page-header">
      <h1>Cobros</h1>
      <v-chip-group v-model="preset" mandatory selected-class="text-primary" @update:model-value="applyPreset">
        <v-chip value="today" filter>Hoy</v-chip><v-chip value="week" filter>Esta semana</v-chip>
        <v-chip value="month" filter>Este mes</v-chip><v-chip value="prev" filter>Mes anterior</v-chip><v-chip value="custom" filter>Otro</v-chip>
      </v-chip-group>
      <v-btn color="primary" variant="flat" prepend-icon="mdi-cash-plus" @click="ui.openPayment()">Registrar cobro</v-btn>
    </div>

    <v-row v-if="preset === 'custom'" dense class="mb-2">
      <v-col cols="6" sm="3"><v-text-field v-model="from" label="Desde" type="date" hide-details /></v-col>
      <v-col cols="6" sm="3"><v-text-field v-model="to" label="Hasta" type="date" hide-details /></v-col>
    </v-row>

    <v-row v-if="data" class="mb-1">
      <v-col cols="12" md="3"><v-card class="pa-4"><div class="stat-label">Total cobrado</div><div class="stat-value money text-success">{{ money(data.total) }}</div>
        <div class="text-caption text-medium-emphasis">{{ data.items.length }} cobro(s)</div></v-card></v-col>
      <v-col v-for="m in PAY_METHODS" :key="m.value" cols="4" md="3">
        <v-card class="pa-4 clickable" :color="method === m.value ? 'primary' : undefined" :variant="method === m.value ? 'tonal' : undefined"
          @click="method = method === m.value ? null : m.value">
          <div class="d-flex align-center"><span class="stat-label">{{ m.title }}</span><v-spacer /><v-icon :icon="m.icon" size="20" /></div>
          <div class="text-h6 money">{{ money(data.by_method[m.value]?.total || 0) }}</div>
        </v-card>
      </v-col>
    </v-row>

    <v-card v-if="data && catalogs.doctors.length > 1" class="pa-4 mb-4">
      <div class="d-flex align-center mb-2">
        <div class="stat-label">Por médico</div><v-spacer />
        <v-btn v-if="doctor" size="small" variant="text" @click="doctor = null">Ver todos</v-btn>
      </div>
      <div class="d-flex flex-wrap" style="gap: 8px">
        <v-chip v-for="x in data.by_doctor" :key="x.name" :variant="doctor === x.id && x.id ? 'flat' : 'tonal'" :color="x.color || 'grey'" size="large"
          :disabled="!x.id" @click="doctor = doctor === x.id ? null : x.id">
          {{ x.name }}: <strong class="ml-1 money">{{ money(x.total) }}</strong>
        </v-chip>
      </div>
      <div class="text-caption text-medium-emphasis mt-2">Se asigna según el médico de la cita cobrada. Los cobros sin cita aparecen como “Sin médico”.</div>
    </v-card>

    <v-card>
      <v-table density="comfortable" hover>
        <thead><tr><th>Fecha</th><th>Paciente</th><th>Concepto</th><th v-if="catalogs.doctors.length > 1">Médico</th><th>Forma de pago</th><th>Registró</th><th class="text-end">Monto</th><th style="width: 56px" /></tr></thead>
        <tbody>
          <tr v-for="p in data?.items || []" :key="p.id" class="clickable" @click="ui.openPayment({ ...p })">
            <td>{{ date(p.paid_at) }}</td>
            <td>{{ p.patient?.full_name || '—' }}</td>
            <td>{{ p.concept || '—' }}</td>
            <td v-if="catalogs.doctors.length > 1">
              <span v-if="p.appointment?.doctor"><v-icon icon="mdi-circle" :color="p.appointment.doctor.color" size="10" /> {{ p.appointment.doctor.name }}</span>
              <span v-else class="text-medium-emphasis">—</span>
            </td>
            <td><v-chip size="small" :prepend-icon="PAY_METHODS.find((m) => m.value === p.method)?.icon">{{ PAY_METHODS.find((m) => m.value === p.method)?.title }}</v-chip></td>
            <td class="text-medium-emphasis">{{ p.user?.name }}</td>
            <td class="text-end money font-weight-medium">{{ money(p.amount) }}</td>
            <td><v-btn icon="mdi-receipt-text-outline" size="small" variant="text" title="Recibo: ver, imprimir o enviar" @click.stop="sendReceipt(ui, p)" /></td>
          </tr>
          <tr v-if="data && !data.items.length"><td :colspan="catalogs.doctors.length > 1 ? 8 : 7" class="text-center text-medium-emphasis pa-8">Sin cobros en este periodo.</td></tr>
        </tbody>
      </v-table>
    </v-card>
  </div>
</template>

<script setup>
import { onMounted, ref, watch } from 'vue';
import api, { errorMessage, toast } from '@/api';
import { useCatalogStore } from '@/stores/catalogs';
import { useUiStore } from '@/stores/ui';
import { PAY_METHODS, addDays, date, money, sendReceipt, today, weekStart, ymd } from '@/utils/format';

const ui = useUiStore();
const data = ref(null);
const preset = ref('today');
const from = ref(today());
const to = ref(today());
const method = ref(null);
const doctor = ref(null);
const catalogs = useCatalogStore();

function applyPreset(p) {
  const t = new Date();
  if (p === 'today') { from.value = to.value = today(); }
  if (p === 'week') { from.value = weekStart(today()); to.value = addDays(from.value, 6); }
  if (p === 'month') { from.value = ymd(new Date(t.getFullYear(), t.getMonth(), 1)); to.value = today(); }
  if (p === 'prev') { from.value = ymd(new Date(t.getFullYear(), t.getMonth() - 1, 1)); to.value = ymd(new Date(t.getFullYear(), t.getMonth(), 0)); }
}

async function load() {
  try {
    data.value = (await api.get('/payments', { params: { from: from.value, to: to.value, method: method.value || undefined, doctor_id: doctor.value || undefined } })).data;
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

watch([from, to, method, doctor], load);
watch(() => ui.version, load);
onMounted(load);
</script>
