/**
 * ═══════════════════════════════════════════════════
 *  Librería CBTis 198 — Validaciones y utilidades
 *  v2 — Correcciones aplicadas:
 *    · setBtnLoading usa textContent para evitar XSS
 *    · showToast es más robusto si no existe el elemento
 * ═══════════════════════════════════════════════════
 */

"use strict";

/* ══════════════════════════════
   VALIDACIONES DE FORMULARIO
══════════════════════════════ */

/**
 * Valida el formulario de alta de libro.
 * @param {Object} datos - Campos del formulario
 * @returns {{ ok: boolean, msg: string }}
 */
export function validarAlta({ title, author, year }) {
  if (!title || title.trim() === '')
    return { ok: false, msg: 'El título es obligatorio.' };

  if (!author || author.trim() === '')
    return { ok: false, msg: 'El autor es obligatorio.' };

  const maxYear = new Date().getFullYear() + 1;
  const y = parseInt(year);
  if (isNaN(y) || y < 1800 || y > maxYear)
    return { ok: false, msg: `El año debe estar entre 1800 y ${maxYear}.` };

  return { ok: true, msg: '' };
}

/**
 * Valida el formulario de préstamo.
 * @param {Object} datos - Campos del modal de préstamo
 * @returns {{ ok: boolean, msg: string }}
 */
export function validarPrestamo({ student, control, dueDate }) {
  if (!student || student.trim() === '')
    return { ok: false, msg: 'El nombre del alumno es obligatorio.' };

  if (!control || !/^\d{14}$/.test(control.trim()))
    return { ok: false, msg: 'El número de control debe tener exactamente 14 dígitos.' };

  if (!dueDate)
    return { ok: false, msg: 'La fecha de devolución es obligatoria.' };

  const hoy      = new Date(new Date().toDateString());
  const devolver = new Date(dueDate);
  if (devolver <= hoy)
    return { ok: false, msg: 'La fecha de devolución debe ser posterior a hoy.' };

  return { ok: true, msg: '' };
}

/**
 * Verifica si un alumno ya alcanzó el límite de préstamos.
 * @param {Array}  books   - Array global de libros
 * @param {string} control - Número de control del alumno
 * @param {string} [excludeId] - firebaseId a excluir del conteo
 * @returns {boolean}
 */
export function limiteAlcanzado(books, control, excludeId = '') {
  const activos = books.filter(
    b => b.status === 'prestado'
      && b.loanControl === control
      && b.firebaseId  !== excludeId
  );
  return activos.length >= 3;
}

/**
 * Valida que el color sea un valor CSS reconocido.
 * @param {string} str
 * @returns {boolean}
 */
export function isValidColor(str) {
  const s = new Option().style;
  s.color = str;
  return s.color !== '';
}

/* ══════════════════════════════
   CÁLCULOS DE MULTAS Y FECHAS
══════════════════════════════ */

/**
 * Devuelve la fecha de hoy en formato YYYY-MM-DD.
 * @returns {string}
 */
export function today() {
  return new Date().toISOString().split('T')[0];
}

/**
 * Determina si un libro está vencido.
 * @param {Object} book
 * @returns {boolean}
 */
export function isOverdue(book) {
  if (book.status !== 'prestado' || !book.loanDueDate) return false;
  return new Date(book.loanDueDate) < new Date(new Date().toDateString());
}

/**
 * Calcula los días de retraso de un préstamo vencido.
 * @param {Object} book
 * @returns {number}
 */
export function diasVencido(book) {
  if (!isOverdue(book)) return 0;
  const due = new Date(book.loanDueDate);
  const now = new Date(new Date().toDateString());
  return Math.floor((now - due) / 86_400_000);
}

/**
 * Calcula la multa total de un libro vencido.
 * @param {Object} book
 * @returns {string} - Monto con dos decimales
 */
export function calcMulta(book) {
  return (diasVencido(book) * (book.multaDiaria || 2)).toFixed(2);
}

/**
 * Cuenta copias disponibles de un mismo título
 * (comparación insensible a mayúsculas y espacios extra).
 * @param {Array}  books
 * @param {Object} book
 * @returns {{ disponibles: number, total: number }}
 */
export function copiasDisponibles(books, book) {
  const normalizar = s => (s || '').trim().toLowerCase();
  const tituloRef  = normalizar(book.title);
  const mismoTitulo = books.filter(b => normalizar(b.title) === tituloRef);
  return {
    disponibles: mismoTitulo.filter(b => b.status === 'disponible').length,
    total:       mismoTitulo.length,
  };
}

/* ══════════════════════════════
   UTILIDADES DE SEGURIDAD / UI
══════════════════════════════ */

/**
 * Escapa caracteres HTML para prevenir XSS.
 * Usar siempre al insertar datos del usuario en el DOM via innerHTML.
 * @param {string} str
 * @returns {string}
 */
export function esc(str) {
  if (!str) return '';
  return String(str)
    .replace(/&/g,  '&amp;')
    .replace(/</g,  '&lt;')
    .replace(/>/g,  '&gt;')
    .replace(/"/g,  '&quot;')
    .replace(/'/g,  '&#39;');
}

/**
 * Convierte un color CSS (rgb, nombre) a formato hexadecimal.
 * @param {string} color
 * @returns {string|null}
 */
export function rgbToHex(color) {
  const d = document.createElement('div');
  d.style.color = color;
  document.body.appendChild(d);
  const rgb = getComputedStyle(d).color;
  document.body.removeChild(d);
  const m = rgb.match(/\d+/g);
  if (!m || m.length < 3) return null;
  return '#' + m.slice(0, 3).map(x => parseInt(x).toString(16).padStart(2, '0')).join('');
}

/**
 * Muestra u oculta el estado de carga en un botón.
 * CORRECCIÓN: usa textContent para el texto del botón (evita XSS)
 * y manipula el spinner por separado como elemento DOM.
 * @param {HTMLButtonElement} btn
 * @param {boolean} loading
 * @param {string}  text    - Texto original del botón
 */
export function setBtnLoading(btn, loading, text) {
  btn.disabled = loading;
  if (loading) {
    const spinner = document.createElement('span');
    spinner.className = 'spinner';
    btn.innerHTML = '';
    btn.appendChild(spinner);
    btn.appendChild(document.createTextNode(text));
  } else {
    btn.textContent = text;
  }
}

/**
 * Muestra el toast de notificación.
 * @param {string} msg
 * @param {'ok'|'err'} type
 * @param {number} ms  - Duración en milisegundos
 */
export function showToast(msg, type = 'ok', ms = 3200) {
  const t = document.getElementById('toast');
  if (!t) return;
  t.textContent  = msg;
  t.className    = `toast ${type} show`;
  setTimeout(() => t.classList.remove('show'), ms);
}