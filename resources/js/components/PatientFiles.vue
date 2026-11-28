<template>
  <div class="files-root" :class="{ dragging }" @dragenter.prevent="onDragEnter" @dragover.prevent @dragleave="onDragLeave" @drop.prevent="onDrop">
    <!-- Barra -->
    <div class="d-flex align-center flex-wrap mb-3" style="gap: 8px">
      <template v-if="!compact">
        <v-chip-group v-model="filter" selected-class="text-primary" column>
          <v-chip value="all" filter variant="outlined">Todos ({{ files.length }})</v-chip>
          <v-chip v-for="c in usedCategories" :key="c.value" :value="c.value" filter variant="outlined" :prepend-icon="c.icon">{{ c.title }} ({{ countOf(c.value) }})</v-chip>
        </v-chip-group>
        <v-spacer />
      </template>
      <div v-else class="stat-label mr-auto">Estudios ({{ files.length }})</div>
      <v-btn :size="compact ? 'small' : 'default'" color="primary" variant="flat" prepend-icon="mdi-upload" @click="pick()">Subir</v-btn>
      <v-btn :size="compact ? 'small' : 'default'" variant="tonal" icon="mdi-camera" title="Tomar foto (celular)" @click="pick(true)" />
      <input ref="input" type="file" multiple hidden :accept="ACCEPT" @change="onPicked">
      <input ref="camera" type="file" hidden accept="image/*" capture="environment" @change="onPicked">
    </div>

    <div v-if="dragging" class="drop-hint"><v-icon icon="mdi-cloud-upload" size="48" /><div>Suelta los archivos para subirlos</div></div>

    <div v-if="loading" class="text-center pa-6"><v-progress-circular indeterminate color="primary" /></div>

    <!-- Vista compacta (consulta) -->
    <v-list v-else-if="compact" density="compact" class="py-0">
      <v-list-item v-for="f in files.slice(0, showAll ? undefined : 6)" :key="f.id" class="px-0" @click="open(f)">
        <template #prepend><v-avatar :color="catOf(f).color" variant="tonal" size="32" rounded="lg"><v-icon :icon="iconOf(f)" size="18" /></v-avatar></template>
        <v-list-item-title class="text-body-2">{{ f.title }}</v-list-item-title>
        <v-list-item-subtitle>{{ date(f.study_date) }} · {{ catOf(f).title }}<span v-if="consultationId && Number(f.consultation_id) === consultationId" class="text-primary"> · esta consulta</span></v-list-item-subtitle>
      </v-list-item>
      <v-btn v-if="files.length > 6 && !showAll" size="small" variant="text" block @click="showAll = true">Ver los {{ files.length }}</v-btn>
      <div v-if="!files.length" class="text-body-2 text-medium-emphasis py-2">Sin estudios. Arrastra archivos aquí o usa “Subir”.</div>
    </v-list>

    <!-- Galería (expediente) -->
    <template v-else>
      <div v-for="g in grouped" :key="g.key" class="mb-4">
        <div class="text-caption text-medium-emphasis mb-2">{{ g.label }}</div>
        <v-row dense>
          <v-col v-for="f in g.files" :key="f.id" cols="6" sm="4" md="3" xl="2">
            <v-card class="file-card clickable h-100" @click="open(f)">
              <div class="thumb">
                <img v-if="thumbs[f.id]" :src="thumbs[f.id]" :alt="f.title">
                <v-icon v-else :icon="iconOf(f)" size="44" :color="catOf(f).color" />
                <v-chip size="x-small" :color="catOf(f).color" variant="flat" class="cat-chip">{{ catOf(f).title }}</v-chip>
              </div>
              <div class="pa-2">
                <div class="text-body-2 font-weight-medium text-truncate" :title="f.title">{{ f.title }}</div>
                <div class="text-caption text-medium-emphasis">{{ date(f.study_date) }} · {{ sizeLabel(f.size) }}</div>
                <div v-if="f.notes" class="text-caption text-truncate" :title="f.notes"><v-icon icon="mdi-note-text" size="12" /> {{ f.notes }}</div>
              </div>
            </v-card>
          </v-col>
        </v-row>
      </div>
      <div v-if="!files.length" class="pa-8 text-center text-medium-emphasis drop-empty clickable" @click="pick()">
        <v-icon icon="mdi-file-upload-outline" size="44" class="mb-2" /><br>
        Arrastra aquí laboratorios, radiografías, ultrasonidos o reportes (PDF o imagen), o haz clic para elegirlos.
      </div>
    </template>

    <!-- Diálogo de subida -->
    <v-dialog v-model="uploadDialog" max-width="560" persistent>
      <v-card>
        <v-card-title class="pt-4 px-6">Subir {{ pending.length }} archivo(s)</v-card-title>
        <v-card-text class="px-6">
          <v-list density="compact" class="mb-3 border rounded">
            <v-list-item v-for="(p, i) in pending" :key="i" :title="p.file.name" :subtitle="sizeLabel(p.file.size)" :prepend-icon="p.file.type.startsWith('image/') ? 'mdi-image' : 'mdi-file-document'">
              <template #append>
                <v-chip v-if="p.file.size > MAX" color="error" size="x-small" class="mr-1">Muy grande</v-chip>
                <v-select v-if="pending.length > 1" v-model="p.category" :items="CATEGORIES" density="compact" variant="plain" hide-details
                  style="width: 150px" :item-title="(c) => c.title.split(' (')[0]" />
                <v-btn icon="mdi-close" size="x-small" variant="text" :disabled="uploading" @click="pending.splice(i, 1)" />
              </template>
            </v-list-item>
          </v-list>
          <v-select v-if="pending.length === 1" v-model="pending[0].category" :items="CATEGORIES" label="Tipo de estudio">
            <template #item="{ props, item }"><v-list-item v-bind="props" :prepend-icon="item.raw.icon" /></template>
          </v-select>
          <v-row dense>
            <v-col cols="12" sm="7"><v-text-field v-model="meta.title" :label="pending.length > 1 ? 'Título común (opcional)' : 'Título'" :placeholder="placeholder" /></v-col>
            <v-col cols="12" sm="5"><v-text-field v-model="meta.study_date" label="Fecha del estudio" type="date" :max="today()" /></v-col>
          </v-row>
          <v-textarea v-model="meta.notes" label="Interpretación / hallazgos (opcional)" rows="2" />
          <v-checkbox v-if="consultationId" v-model="meta.link" label="Vincular a esta consulta" hide-details density="compact" color="primary" />
          <v-progress-linear v-if="uploading" :model-value="progress" color="primary" height="8" rounded class="mt-3" />
          <v-alert v-if="uploadError" type="error" variant="tonal" density="compact" class="mt-3">{{ uploadError }}</v-alert>
        </v-card-text>
        <v-card-actions class="px-6 pb-4">
          <v-spacer />
          <v-btn variant="text" :disabled="uploading" @click="uploadDialog = false">Cancelar</v-btn>
          <v-btn color="primary" variant="flat" :loading="uploading" :disabled="!pending.length || pending.some((p) => p.file.size > MAX)" @click="upload">Subir</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Visor -->
    <v-dialog v-model="viewer" :fullscreen="mobile" max-width="1100" scrollable>
      <v-card v-if="current">
        <div class="d-flex align-center pa-3 pl-5" style="gap: 6px">
          <v-avatar :color="catOf(current).color" variant="tonal" size="34" rounded="lg"><v-icon :icon="iconOf(current)" size="20" /></v-avatar>
          <div class="mr-auto overflow-hidden">
            <div class="font-weight-medium text-truncate">{{ current.title }}</div>
            <div class="text-caption text-medium-emphasis">{{ catOf(current).title }} · {{ date(current.study_date) }} · {{ sizeLabel(current.size) }}
              <span v-if="current.user"> · subió {{ current.user.name }}</span></div>
          </div>
          <v-btn icon="mdi-chevron-left" variant="text" :disabled="index <= 0" title="Anterior" @click="go(-1)" />
          <v-btn icon="mdi-chevron-right" variant="text" :disabled="index >= visible.length - 1" title="Siguiente" @click="go(1)" />
          <v-btn icon="mdi-open-in-new" variant="text" title="Abrir en otra pestaña" :disabled="!viewUrl" @click="openTab" />
          <v-btn icon="mdi-download" variant="text" title="Descargar" @click="downloadFile(current)" />
          <v-btn icon="mdi-close" variant="text" @click="viewer = false" />
        </div>
        <v-divider />
        <v-card-text class="pa-0 viewer-body">
          <div v-if="viewLoading" class="d-flex justify-center align-center h-100"><v-progress-circular indeterminate color="primary" /></div>
          <img v-else-if="viewUrl && isImage(current)" :src="viewUrl" class="viewer-img" :alt="current.title">
          <iframe v-else-if="viewUrl && isPdf(current)" :src="viewUrl" class="viewer-pdf" title="Vista previa" />
          <div v-else class="d-flex flex-column justify-center align-center h-100 text-medium-emphasis pa-8 text-center">
            <v-icon :icon="iconOf(current)" size="64" class="mb-3" />
            <div>Este formato no se puede previsualizar en el navegador{{ /heic|heif/i.test(current.mime) ? ' (HEIC de iPhone)' : '' }}.</div>
            <v-btn class="mt-4" color="primary" variant="tonal" prepend-icon="mdi-download" @click="downloadFile(current)">Descargar {{ current.original_name }}</v-btn>
          </div>
        </v-card-text>
        <v-divider />
        <div class="pa-4">
          <v-row dense>
            <v-col cols="12" md="5"><v-text-field v-model="edit.title" label="Título" density="compact" hide-details /></v-col>
            <v-col cols="6" md="4"><v-select v-model="edit.category" :items="CATEGORIES" label="Tipo" density="compact" hide-details /></v-col>
            <v-col cols="6" md="3"><v-text-field v-model="edit.study_date" label="Fecha" type="date" density="compact" hide-details :max="today()" /></v-col>
            <v-col cols="12"><v-textarea v-model="edit.notes" label="Interpretación / hallazgos" rows="2" density="compact" hide-details class="mt-2" /></v-col>
          </v-row>
          <div class="d-flex mt-3" style="gap: 8px">
            <v-btn color="error" variant="text" prepend-icon="mdi-delete" @click="remove(current)">Eliminar</v-btn>
            <v-spacer />
            <v-btn v-if="consultationId && Number(current.consultation_id) !== consultationId" variant="tonal" prepend-icon="mdi-link" @click="saveEdit({ consultation_id: consultationId })">Vincular a esta consulta</v-btn>
            <v-btn color="primary" variant="flat" :disabled="!editDirty" :loading="savingEdit" @click="saveEdit()">Guardar cambios</v-btn>
          </div>
        </div>
      </v-card>
    </v-dialog>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useDisplay } from 'vuetify';
import api, { errorMessage, toast } from '@/api';
import { useUiStore } from '@/stores/ui';
import { date, today } from '@/utils/format';

const props = defineProps({
  patientId: { type: Number, required: true },
  consultationId: { type: Number, default: null },
  compact: Boolean,
});
const emit = defineEmits(['changed']);
const { mobile } = useDisplay();
const ui = useUiStore();

const MAX = 30 * 1024 * 1024;
const ACCEPT = '.pdf,.jpg,.jpeg,.png,.webp,.gif,.heic,.heif,.bmp,.tif,.tiff,.doc,.docx,.xls,.xlsx,.txt,.dcm,image/*,application/pdf';
const CATEGORIES = [
  { value: 'laboratorio', title: 'Laboratorio', icon: 'mdi-flask', color: 'purple' },
  { value: 'imagen', title: 'Imagen (Rx, USG, TAC, RM)', icon: 'mdi-radiology-box', color: 'blue' },
  { value: 'electro', title: 'Electrocardiograma', icon: 'mdi-heart-pulse', color: 'red' },
  { value: 'reporte', title: 'Reporte / interconsulta', icon: 'mdi-file-document', color: 'teal' },
  { value: 'foto', title: 'Foto clínica', icon: 'mdi-camera', color: 'orange' },
  { value: 'otro', title: 'Otro', icon: 'mdi-paperclip', color: 'grey' },
];

const files = ref([]);
const loading = ref(true);
const filter = ref('all');
const showAll = ref(false);
const thumbs = ref({});

const catOf = (f) => CATEGORIES.find((c) => c.value === f.category) || CATEGORIES.at(-1);
const isImage = (f) => /^image\/(jpeg|png|webp|gif|bmp)/.test(f.mime);
const isPdf = (f) => f.mime === 'application/pdf';
const iconOf = (f) => (isPdf(f) ? 'mdi-file-pdf-box' : isImage(f) ? 'mdi-file-image' : /word/.test(f.mime) ? 'mdi-file-word' : /sheet|excel/.test(f.mime) ? 'mdi-file-excel' : catOf(f).icon);
const sizeLabel = (b) => (b >= 1048576 ? `${(b / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(b / 1024))} KB`);
const countOf = (cat) => files.value.filter((f) => f.category === cat).length;
const usedCategories = computed(() => CATEGORIES.filter((c) => countOf(c.value)));
const visible = computed(() => (filter.value === 'all' || !filter.value ? files.value : files.value.filter((f) => f.category === filter.value)));

/** Agrupados por mes del estudio. */
const grouped = computed(() => {
  const g = [];
  visible.value.forEach((f) => {
    const key = f.study_date.slice(0, 7);
    const last = g.at(-1);
    if (last?.key === key) { last.files.push(f); return; }
    const label = date(f.study_date, { month: 'long', year: 'numeric' });
    g.push({ key, label: label.charAt(0).toUpperCase() + label.slice(1), files: [f] });
  });
  return g;
});

// ---- Carga y miniaturas (se piden con el token: los archivos no son públicos)
async function load() {
  loading.value = true;
  try {
    files.value = (await api.get(`/patients/${props.patientId}/files`)).data;
    if (!props.compact) loadThumbs();
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    loading.value = false;
  }
}
async function loadThumbs() {
  for (const f of files.value.filter((x) => x.has_thumb && !thumbs.value[x.id])) {
    try {
      const { data } = await api.get(`/patient-files/${f.id}/thumb`, { responseType: 'blob' });
      thumbs.value[f.id] = URL.createObjectURL(data);
    } catch { /* sin miniatura */ }
  }
}

// ---- Subida
const input = ref();
const camera = ref();
const pending = ref([]);
const uploadDialog = ref(false);
const uploading = ref(false);
const progress = ref(0);
const uploadError = ref('');
const meta = ref({});
const dragging = ref(false);
let dragDepth = 0;

const placeholder = computed(() => ({ laboratorio: 'Ej. Biometría hemática y química sanguínea', imagen: 'Ej. Rx de tórax PA', electro: 'Ej. ECG de reposo',
  reporte: 'Ej. Valoración por cardiología', foto: 'Ej. Lesión en antebrazo' }[pending.value[0]?.category] || ''));

/** Sugiere el tipo de estudio a partir del nombre del archivo. */
function guessCategory(f) {
  const list = [f];
  const names = f.name.toLowerCase();
  if (/\b(lab|bh|qs|ego|biometr|quimic|perfil|glucosa|hba1c|lipid|orina|cultivo|tsh|examen general)/.test(names)) return 'laboratorio';
  if (/\b(rx|rayos|radiograf|usg|ultra|eco(?!g)|tac|tomograf|rm\b|resonan|mastograf|densito)/.test(names)) return 'imagen';
  if (/\b(ecg|ekg|electro|holter)/.test(names)) return 'electro';
  if (list.every((f) => f.type.startsWith('image/')) && /img_|image|photo|foto|whatsapp/.test(names)) return 'foto';
  return list.every((f) => f.type.startsWith('image/')) ? 'imagen' : 'laboratorio';
}

function pick(useCamera = false) { (useCamera ? camera : input).value.click(); }
function onPicked(e) { startUpload([...e.target.files]); e.target.value = ''; }
function onDragEnter(e) { if (e.dataTransfer?.types?.includes('Files')) { dragDepth++; dragging.value = true; } }
function onDragLeave() { if (--dragDepth <= 0) { dragDepth = 0; dragging.value = false; } }
function onDrop(e) { dragDepth = 0; dragging.value = false; startUpload([...(e.dataTransfer?.files || [])]); }

function startUpload(list) {
  if (!list.length) return;
  pending.value = list.map((file) => ({ file, category: guessCategory(file) }));
  uploadError.value = '';
  progress.value = 0;
  meta.value = { title: '', study_date: today(), notes: '', link: !!props.consultationId };
  uploadDialog.value = true;
}

async function upload() {
  const fd = new FormData();
  pending.value.forEach((p) => { fd.append('files[]', p.file); fd.append('categories[]', p.category); });
  fd.append('category', pending.value[0].category);
  if (meta.value.title) fd.append('title', meta.value.title);
  fd.append('study_date', meta.value.study_date);
  if (meta.value.notes) fd.append('notes', meta.value.notes);
  if (props.consultationId && meta.value.link) fd.append('consultation_id', props.consultationId);

  uploading.value = true;
  uploadError.value = '';
  try {
    const { data } = await api.post(`/patients/${props.patientId}/files`, fd, {
      onUploadProgress: (ev) => { progress.value = ev.total ? Math.round(ev.loaded / ev.total * 100) : 0; },
    });
    toast(`${data.length} archivo(s) subido(s)`);
    uploadDialog.value = false;
    files.value = [...data, ...files.value].sort((a, b) => b.study_date.localeCompare(a.study_date) || b.id - a.id);
    if (!props.compact) loadThumbs();
    emit('changed');
  } catch (e) {
    uploadError.value = e.response?.status === 413 ? 'Los archivos son demasiado grandes para el servidor.' : errorMessage(e);
  } finally {
    uploading.value = false;
  }
}

// ---- Visor
const viewer = ref(false);
const current = ref(null);
const viewUrl = ref(null);
const viewLoading = ref(false);
const edit = ref({});
const savingEdit = ref(false);
const index = computed(() => visible.value.findIndex((f) => f.id === current.value?.id));
const editDirty = computed(() => current.value && ['title', 'category', 'study_date', 'notes'].some((k) => (edit.value[k] || '') !== (current.value[k] || '')));

async function open(f) {
  current.value = f;
  edit.value = { title: f.title, category: f.category, study_date: f.study_date, notes: f.notes || '' };
  viewer.value = true;
  revokeView();
  if (!isImage(f) && !isPdf(f)) return;
  viewLoading.value = true;
  try {
    const { data } = await api.get(`/patient-files/${f.id}/download`, { params: { inline: 1 }, responseType: 'blob' });
    if (current.value?.id === f.id) viewUrl.value = URL.createObjectURL(new Blob([data], { type: f.mime }));
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    viewLoading.value = false;
  }
}
function go(dir) { const next = visible.value[index.value + dir]; if (next) open(next); }
function revokeView() { if (viewUrl.value) URL.revokeObjectURL(viewUrl.value); viewUrl.value = null; }
function openTab() { window.open(viewUrl.value, '_blank'); }
watch(viewer, (v) => { if (!v) revokeView(); });

async function downloadFile(f) {
  try {
    const { data } = await api.get(`/patient-files/${f.id}/download`, { responseType: 'blob' });
    const url = URL.createObjectURL(data);
    const a = Object.assign(document.createElement('a'), { href: url, download: f.original_name });
    a.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

async function saveEdit(extra = {}) {
  savingEdit.value = true;
  try {
    const { data } = await api.put(`/patient-files/${current.value.id}`, { ...edit.value, consultation_id: current.value.consultation_id, ...extra });
    Object.assign(current.value, data);
    toast(extra.consultation_id ? 'Vinculado a esta consulta' : 'Cambios guardados');
    emit('changed');
  } catch (e) {
    toast(errorMessage(e), 'error');
  } finally {
    savingEdit.value = false;
  }
}

async function remove(f) {
  if (!(await ui.ask('¿Eliminar este archivo?', `Se borrará “${f.title}” del expediente y del servidor.`))) return;
  try {
    await api.delete(`/patient-files/${f.id}`);
    files.value = files.value.filter((x) => x.id !== f.id);
    if (thumbs.value[f.id]) URL.revokeObjectURL(thumbs.value[f.id]);
    viewer.value = false;
    toast('Archivo eliminado');
    emit('changed');
  } catch (e) {
    toast(errorMessage(e), 'error');
  }
}

onMounted(load);
onBeforeUnmount(() => { revokeView(); Object.values(thumbs.value).forEach((u) => URL.revokeObjectURL(u)); });
</script>

<style scoped>
.files-root { position: relative; min-height: 80px; }
.files-root.dragging { outline: 2px dashed rgb(var(--v-theme-primary)); outline-offset: 4px; border-radius: 8px; }
.drop-hint {
  position: absolute; inset: 0; z-index: 5; display: flex; flex-direction: column; align-items: center; justify-content: center;
  background: rgba(var(--v-theme-surface), .92); color: rgb(var(--v-theme-primary)); font-weight: 500; pointer-events: none; border-radius: 8px;
}
.drop-empty { border: 2px dashed rgba(var(--v-border-color), .25); border-radius: 12px; }
.thumb { position: relative; height: 130px; display: flex; align-items: center; justify-content: center; background: rgba(var(--v-border-color), .05); overflow: hidden; border-radius: 8px 8px 0 0; }
.thumb img { width: 100%; height: 100%; object-fit: cover; }
.cat-chip { position: absolute; top: 6px; left: 6px; }
.file-card:hover { box-shadow: 0 2px 10px rgba(0,0,0,.12); }
.viewer-body { height: 65vh; background: #2a2a2a; }
.viewer-img { display: block; max-width: 100%; max-height: 100%; margin: auto; object-fit: contain; height: 100%; }
.viewer-pdf { width: 100%; height: 100%; border: 0; background: #fff; }
</style>
