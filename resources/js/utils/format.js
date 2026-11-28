const currency = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });

export const money = (v) => currency.format(Number(v || 0));

const pad = (n) => String(n).padStart(2, '0');

/** 'YYYY-MM-DD' o 'YYYY-MM-DD HH:mm(:ss)' → Date local (sin desfase de zona horaria). */
export const parseDate = (s) => {
    if (!s) return null;
    if (s instanceof Date) return s;
    const [d, t = '00:00'] = String(s).replace('T', ' ').split(' ');
    const [y, m, day] = d.split('-').map(Number);
    const [h, min] = t.split(':').map(Number);
    return new Date(y, m - 1, day, h || 0, min || 0);
};

export const ymd = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
export const hm = (s) => (s ? String(s).replace('T', ' ').slice(11, 16) : '');
export const today = () => ymd(new Date());
export const nowLocal = () => { const d = new Date(); return `${ymd(d)} ${pad(d.getHours())}:${pad(d.getMinutes())}`; };
export const addDays = (s, n) => { const d = parseDate(s); d.setDate(d.getDate() + n); return ymd(d); };

export const date = (s, opts = { day: '2-digit', month: 'short', year: 'numeric' }) =>
    s ? parseDate(s).toLocaleDateString('es-MX', opts) : '—';
/** "Viernes, 20 de noviembre de 2026" (solo la primera letra en mayúscula). */
export const longDate = (s) => { const t = date(s, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }); return t.charAt(0).toUpperCase() + t.slice(1); };
export const dateTime = (s) => (s ? `${date(s)} · ${hm(s)}` : '—');
export const shortDate = (s) => date(s, { day: '2-digit', month: 'short' });

/** Lunes de la semana de una fecha. */
export const weekStart = (s) => { const d = parseDate(s); const w = (d.getDay() + 6) % 7; d.setDate(d.getDate() - w); return ymd(d); };

export const ageFrom = (birth) => {
    if (!birth) return null;
    const b = parseDate(birth); const t = new Date();
    let a = t.getFullYear() - b.getFullYear();
    if (t.getMonth() < b.getMonth() || (t.getMonth() === b.getMonth() && t.getDate() < b.getDate())) a--;
    return a;
};
export const ageText = (birth) => { const a = ageFrom(birth); return a === null ? '' : `${a} año${a === 1 ? '' : 's'}`; };

export const DAYS = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];

export const STATUS = {
    programada: { label: 'Programada', color: 'grey', icon: 'mdi-calendar-blank' },
    confirmada: { label: 'Confirmada', color: 'info', icon: 'mdi-calendar-check' },
    en_espera: { label: 'En sala de espera', color: 'warning', icon: 'mdi-seat' },
    en_consulta: { label: 'En consulta', color: 'primary', icon: 'mdi-stethoscope' },
    atendida: { label: 'Atendida', color: 'success', icon: 'mdi-check-circle' },
    cancelada: { label: 'Cancelada', color: 'error', icon: 'mdi-close-circle' },
    no_asistio: { label: 'No asistió', color: 'error', icon: 'mdi-account-off' },
};

export const PAY_METHODS = [
    { value: 'efectivo', title: 'Efectivo', icon: 'mdi-cash' },
    { value: 'tarjeta', title: 'Tarjeta', icon: 'mdi-credit-card' },
    { value: 'transferencia', title: 'Transferencia', icon: 'mdi-bank-transfer' },
];

export const SEX = [{ value: 'F', title: 'Femenino' }, { value: 'M', title: 'Masculino' }, { value: 'O', title: 'Otro' }];
export const BLOOD = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

export const PALETTE = ['#0E7490', '#1E4FD8', '#0F9D8A', '#16A34A', '#D97706', '#DC2626', '#7C3AED', '#DB2777', '#0891B2', '#65A30D', '#475569', '#B45309'];
export const ICONS = [];

/** Interpretación rápida de signos vitales (adultos). */
export const vitalFlags = (c) => {
    const f = [];
    if (c.systolic && c.diastolic) {
        if (c.systolic >= 180 || c.diastolic >= 120) f.push({ color: 'error', text: 'Crisis hipertensiva' });
        else if (c.systolic >= 140 || c.diastolic >= 90) f.push({ color: 'error', text: 'Presión alta' });
        else if (c.systolic >= 130 || c.diastolic >= 80) f.push({ color: 'warning', text: 'Presión elevada' });
        else if (c.systolic < 90 || c.diastolic < 60) f.push({ color: 'warning', text: 'Presión baja' });
    }
    if (c.temperature >= 38) f.push({ color: 'error', text: 'Fiebre' });
    if (c.oxygen_saturation && c.oxygen_saturation < 92) f.push({ color: 'error', text: 'Saturación baja' });
    if (c.heart_rate && (c.heart_rate > 100 || c.heart_rate < 50)) f.push({ color: 'warning', text: c.heart_rate > 100 ? 'Taquicardia' : 'Bradicardia' });
    if (c.glucose && c.glucose >= 126) f.push({ color: 'warning', text: 'Glucosa alta' });
    if (c.glucose && c.glucose < 70) f.push({ color: 'error', text: 'Hipoglucemia' });
    return f;
};

export const bmiLabel = (bmi) => {
    if (!bmi) return null;
    if (bmi < 18.5) return { text: 'Bajo peso', color: 'warning' };
    if (bmi < 25) return { text: 'Normal', color: 'success' };
    if (bmi < 30) return { text: 'Sobrepeso', color: 'warning' };
    return { text: 'Obesidad', color: 'error' };
};

const DAY_SHORT = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
const PART_LABEL = { manana: 'por la mañana', tarde: 'por la tarde' };

/** "Martes y jueves · por la mañana · del 20 nov al 4 dic" */
export const waitPrefs = (e) => {
    const days = (e.day_list || []).slice().sort((a, b) => ((a || 7) - (b || 7))).map((d) => DAY_SHORT[d]);
    const dayText = days.length ? (days.length === 1 ? days[0] : `${days.slice(0, -1).join(', ')} y ${days.at(-1)}`) : 'cualquier día';
    const range = e.date_to ? `del ${shortDate(e.date_from)} al ${shortDate(e.date_to)}` : `desde el ${shortDate(e.date_from)}`;
    return [dayText.charAt(0).toUpperCase() + dayText.slice(1), PART_LABEL[e.part], range].filter(Boolean).join(' · ');
};

/** "hoy", "ayer", "hace 5 días" */
export const daysAgo = (s) => {
    if (!s) return '';
    const n = Math.round((parseDate(today()) - parseDate(String(s).slice(0, 10))) / 86400000);
    return n <= 0 ? 'hoy' : n === 1 ? 'ayer' : `hace ${n} días`;
};

/** Número para wa.me: 10 dígitos de México → 52 + número. */
export const waNumber = (phone) => { const d = (phone || '').replace(/\D/g, ''); return d.length === 10 ? `52${d}` : d; };
export const waLink = (phone, text) => `https://wa.me/${waNumber(phone)}?text=${encodeURIComponent(text)}`;

/** Abre el diálogo de envío del recibo de un cobro. */
export const sendReceipt = (ui, p) => ui.sendDocument({
    type: 'recibo', id: p.id, patient: p.patient || null,
    title: `Recibo ${'R-' + String(p.id).padStart(5, '0')} · ${money(p.amount)}`,
});
