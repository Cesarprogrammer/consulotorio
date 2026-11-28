<template>
  <v-main class="public-bg">
    <v-container style="max-width: 760px" class="py-6 px-4">
      <div v-if="clinic" class="d-flex align-center mb-5" style="gap: 14px">
        <v-avatar color="primary" size="52" rounded="lg"><v-icon icon="mdi-stethoscope" size="28" /></v-avatar>
        <div class="overflow-hidden">
          <div class="text-h6 font-weight-bold">{{ clinic.name }}</div>
          <div v-if="doctor" class="text-body-2">{{ doctor.name }}<span v-if="doctor.specialty"> · {{ doctor.specialty }}</span></div>
          <div v-else-if="doctors?.length > 1" class="text-body-2">{{ doctors.map((d) => d.name).join(' · ') }}</div>
          <div class="text-caption text-medium-emphasis">
            <span v-if="clinic.address"><v-icon icon="mdi-map-marker" size="13" /> {{ clinic.address }}</span>
            <a v-if="clinic.phone" :href="`tel:${clinic.phone}`" class="ml-2 text-primary text-decoration-none"><v-icon icon="mdi-phone" size="13" /> {{ clinic.phone }}</a>
          </div>
        </div>
      </div>
      <slot />
      <div class="text-center text-caption text-medium-emphasis mt-8">Tus datos solo se usan para gestionar tu cita en {{ clinic?.name || 'el consultorio' }}.</div>
    </v-container>
  </v-main>
</template>

<script setup>
defineProps({ clinic: Object, doctor: Object, doctors: Array });
</script>

<style scoped>
.public-bg { min-height: 100vh; background: linear-gradient(180deg, rgba(var(--v-theme-primary), .08) 0, rgb(var(--v-theme-background)) 320px); }
</style>
