<template>
  <v-app>
    <router-view />

    <v-snackbar v-model="notify.show" :color="notify.color" :timeout="notify.timeout" location="bottom right" max-width="560">
      {{ notify.text }}
      <template #actions>
        <v-btn v-for="a in notify.actions" :key="a.label" variant="text" class="font-weight-bold" :prepend-icon="a.icon"
          @click="notify.show = false; a.onClick()">{{ a.label }}</v-btn>
        <v-btn icon="mdi-close" variant="text" @click="notify.show = false" />
      </template>
    </v-snackbar>

    <v-dialog :model-value="ui.confirm.show" max-width="420" @update:model-value="ui.answer(false)">
      <v-card>
        <v-card-title class="text-h6 pt-5 px-6">{{ ui.confirm.title }}</v-card-title>
        <v-card-text class="px-6">{{ ui.confirm.text }}</v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-spacer />
          <v-btn variant="text" @click="ui.answer(false)">Cancelar</v-btn>
          <v-btn :color="ui.confirm.color" variant="flat" @click="ui.answer(true)">Confirmar</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>
  </v-app>
</template>

<script setup>
import { notify } from '@/api';
import { useUiStore } from '@/stores/ui';

const ui = useUiStore();
</script>

<style>
html { overflow-y: auto; }
body { font-family: 'Roboto', system-ui, sans-serif; }
.money { font-variant-numeric: tabular-nums; white-space: nowrap; }
.text-income { color: rgb(var(--v-theme-income)) !important; }
.text-expense { color: rgb(var(--v-theme-expense)) !important; }
.stat-label { font-size: .78rem; letter-spacing: .02em; text-transform: uppercase; opacity: .65; font-weight: 500; }
.stat-value { font-size: 1.55rem; font-weight: 600; line-height: 1.2; font-variant-numeric: tabular-nums; }
.page-header { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin-bottom: 20px; }
.page-header h1 { font-size: 1.5rem; font-weight: 600; margin-right: auto; }
.chart-box { position: relative; height: 280px; }
.clickable { cursor: pointer; }
</style>
