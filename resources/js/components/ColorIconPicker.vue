<template>
  <div>
    <div class="text-caption text-medium-emphasis mb-1">Color</div>
    <div class="d-flex flex-wrap mb-3" style="gap: 6px">
      <v-btn v-for="c in PALETTE" :key="c" :color="c" size="28" icon flat rounded="circle" @click="$emit('update:color', c)">
        <v-icon v-if="color === c" icon="mdi-check" size="16" color="white" />
      </v-btn>
    </div>
    <template v-if="withIcon">
      <div class="text-caption text-medium-emphasis mb-1">Ícono</div>
      <div class="d-flex flex-wrap" style="gap: 4px; max-height: 120px; overflow-y: auto">
        <v-btn v-for="i in ICONS" :key="i" :icon="i" size="34" :variant="icon === i ? 'flat' : 'text'" :color="icon === i ? color : undefined"
          @click="$emit('update:icon', i)" />
      </div>
    </template>
  </div>
</template>

<script setup>
import { ICONS, PALETTE } from '@/utils/format';

defineProps({ color: String, icon: String, withIcon: { type: Boolean, default: true } });
defineEmits(['update:color', 'update:icon']);
</script>
