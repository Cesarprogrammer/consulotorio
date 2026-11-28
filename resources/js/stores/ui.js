import { defineStore } from 'pinia';

/** Estado de UI global: diálogos de cita y cobro, confirmaciones y señal de "datos cambiaron". */
export const useUiStore = defineStore('ui', {
    state: () => ({
        apptDialog: false,
        apptItem: null,      // cita a editar
        apptDefaults: {},    // { patient, starts_at, ... } para una nueva
        payDialog: false,
        payDefaults: {},
        version: 0,
        confirm: { show: false, title: '', text: '', color: 'error', resolve: null },
        // Enviar receta/recibo: { type: 'receta'|'recibo', id, patient, title, params: { dx, size }, beforeSend }
        doc: null,
        // Lista de espera: registro a editar o valores iniciales de uno nuevo
        waitDialog: false,
        waitItem: null,
        waitDefaults: {},
        // Ofrecer un horario libre: { starts_at, ends_at, user_id, appointment_id?, service_id? }
        offer: null,
        waitSummary: { active: 0, openings: 0 },
    }),
    actions: {
        sendDocument(doc) {
            this.doc = doc;
        },
        openWaitlist(item = null, defaults = {}) {
            this.waitItem = item;
            this.waitDefaults = defaults;
            this.waitDialog = true;
        },
        openOffer(slot) {
            this.offer = slot;
        },
        openAppointment(item = null, defaults = {}) {
            this.apptItem = item;
            this.apptDefaults = defaults;
            this.apptDialog = true;
        },
        openPayment(defaults = {}) {
            this.payDefaults = defaults;
            this.payDialog = true;
        },
        changed() {
            this.version++;
        },
        /** Confirmación con promesa: `if (await ui.ask('¿Eliminar?')) ...` */
        ask(title, text = 'Esta acción no se puede deshacer.', color = 'error') {
            return new Promise((resolve) => {
                this.confirm = { show: true, title, text, color, resolve };
            });
        },
        answer(value) {
            this.confirm.resolve?.(value);
            this.confirm.show = false;
        },
    },
});
