/**
 * App NM · Lectura de resultados de Evolución Consciente (SOLO LECTURA)
 *
 * Pegar este archivo en el proyecto de Apps Script "EC - Creación de evaluaciones y carpetas"
 * (Archivo nuevo → Secuencia de comandos → nombre "AppNM_doGet") y publicarlo como aplicación web.
 *
 * - Devuelve en JSON solo lo que App NM necesita para el panel y el portal: puntajes, niveles,
 *   dimensiones, estado de validación y correo para vincular a la persona.
 * - NO devuelve nombres, respuestas una por una (H, R01–R36), análisis de la IA, recomendaciones
 *   ni enlaces a los informes.
 * - Solo filas con Estado = "Activa" y Duplicado distinto de "Sí".
 * - No escribe nada en la planilla.
 * - Exige el token guardado en Propiedades del script como APP_NM_TOKEN (mínimo 32 caracteres).
 *   Sin token, o con un token distinto, responde {"ok": false, "error": "no_autorizado"}.
 */

const APPNM_VERSION = 1;
const APPNM_PLANILLA_ID = '1KtjxyueUIWOdci2avAtAE_QKTBPAw3rTf9Ts7wxG0oE';
const APPNM_HOJA_QUIZZES = 'Base académica';
const APPNM_HOJA_LIDERAZGO = 'Base liderazgo';

/** Columnas de "Base académica" (A = 0), según la ficha del sistema. */
const APPNM_COL = {
  id: 0,          // A  ID evaluación (EC-0001…)
  correo: 3,      // D  Correo
  empresa: 4,     // E  Empresa (texto del formulario)
  modulo: 5,      // F  Módulo
  fecha: 6,       // G  Fecha
  puntaje: 8,     // I  Puntaje total (0–100)
  nivel: 10,      // K  Nivel
  validacion: 14, // O  Validación (Pendiente / Aprobado)
  duplicado: 15,  // P  Duplicado (Sí / No)
  dimDesde: 16,   // Q  … datos por dimensión (5 × 3 columnas)
  dimHasta: 30,   // AE
  estado: 32,     // AG Estado (Activa / Anulada)
  entrega: 33,    // AH Entrega
  medicion: 35,   // AJ Medición (Inicial / Final)
};

function doGet(e) {
  const token = String((e && e.parameter && e.parameter.token) || '');
  const esperado = PropertiesService.getScriptProperties().getProperty('APP_NM_TOKEN') || '';
  if (esperado.length < 32 || !appnmIguales_(token, esperado)) {
    return appnmJson_({ ok: false, error: 'no_autorizado' });
  }

  try {
    const libro = SpreadsheetApp.openById(APPNM_PLANILLA_ID);
    return appnmJson_({
      ok: true,
      version: APPNM_VERSION,
      generado_en: new Date().toISOString(),
      quizzes: appnmQuizzes_(libro),
      liderazgo: appnmLiderazgo_(libro),
    });
  } catch (err) {
    // Sin detalles internos: solo el tipo de error, para diagnóstico
    return appnmJson_({ ok: false, error: 'error_lectura', detalle: String(err && err.message || err).slice(0, 200) });
  }
}

function appnmQuizzes_(libro) {
  const hoja = libro.getSheetByName(APPNM_HOJA_QUIZZES);
  if (!hoja) throw new Error('No existe la hoja ' + APPNM_HOJA_QUIZZES);

  const valores = hoja.getDataRange().getValues();
  const textos = hoja.getDataRange().getDisplayValues();
  const encabezados = (textos[0] || []).map(String);
  const c = APPNM_COL;

  const filas = [];
  for (let i = 1; i < valores.length; i++) {
    const v = valores[i];
    const t = textos[i];
    if (appnmNormalizar_(t[c.estado]) !== 'activa' || appnmNormalizar_(t[c.duplicado]) === 'si') continue;
    if (appnmTexto_(t[c.id]) === '') continue;

    filas.push({
      id: appnmTexto_(t[c.id]),
      correo: appnmTexto_(t[c.correo]).toLowerCase(),
      empresa: appnmTexto_(t[c.empresa]),
      modulo: appnmTexto_(t[c.modulo]),
      fecha: appnmFecha_(v[c.fecha]),
      medicion: appnmTexto_(t[c.medicion]),
      puntaje: appnmNumero_(v[c.puntaje]),
      nivel: appnmTexto_(t[c.nivel]),
      validacion: appnmTexto_(t[c.validacion]),
      entrega: appnmTexto_(t[c.entrega]),
      dimensiones: v.slice(c.dimDesde, c.dimHasta + 1).map(appnmValor_),
    });
  }

  return {
    encabezados_dimensiones: encabezados.slice(c.dimDesde, c.dimHasta + 1),
    filas: filas,
  };
}

function appnmLiderazgo_(libro) {
  const hoja = libro.getSheetByName(APPNM_HOJA_LIDERAZGO);
  if (!hoja) throw new Error('No existe la hoja ' + APPNM_HOJA_LIDERAZGO);

  const valores = hoja.getDataRange().getValues();
  const textos = hoja.getDataRange().getDisplayValues();
  const encabezados = (textos[0] || []).map(String);
  const norm = encabezados.map(appnmNormalizar_);

  // Esta hoja se lee por encabezado, no por posición
  const buscar = (prueba) => norm.findIndex(prueba);
  const col = {
    id: buscar((h) => h.indexOf('id') === 0),
    fecha: buscar((h) => h === 'fecha'),
    correo: buscar((h) => h.indexOf('correo') === 0),
    cargo: buscar((h) => h.indexOf('cargo') === 0),
    empresa: buscar((h) => h.indexOf('empresa') === 0),
    validacion: buscar((h) => h.indexOf('validacion') === 0),
    duplicado: buscar((h) => h.indexOf('duplicado') === 0),
    estado: buscar((h) => h === 'estado'),
    entrega: buscar((h) => h.indexOf('entrega') === 0),
  };
  const faltan = Object.keys(col).filter((k) => col[k] < 0);
  if (faltan.length) throw new Error('Faltan columnas en ' + APPNM_HOJA_LIDERAZGO + ': ' + faltan.join(', '));

  const dimensiones = [];
  encabezados.forEach((h, i) => {
    const m = String(h).trim().match(/^D(0[1-9]|1[0-2])\b\s*[-–·:]?\s*(.*)$/);
    if (m) dimensiones.push({ codigo: 'D' + m[1], nombre: m[2] || '', indice: i });
  });

  const filas = [];
  for (let i = 1; i < valores.length; i++) {
    const v = valores[i];
    const t = textos[i];
    if (appnmNormalizar_(t[col.estado]) !== 'activa' || appnmNormalizar_(t[col.duplicado]) === 'si') continue;
    if (appnmTexto_(t[col.id]) === '') continue;

    const puntajes = {};
    dimensiones.forEach((d) => { puntajes[d.codigo] = appnmNumero_(v[d.indice]); });

    filas.push({
      id: appnmTexto_(t[col.id]),
      correo: appnmTexto_(t[col.correo]).toLowerCase(),
      cargo: appnmTexto_(t[col.cargo]),
      empresa: appnmTexto_(t[col.empresa]),
      fecha: appnmFecha_(v[col.fecha]),
      validacion: appnmTexto_(t[col.validacion]),
      entrega: appnmTexto_(t[col.entrega]),
      dimensiones: puntajes,
    });
  }

  return {
    dimensiones: dimensiones.map((d) => ({ codigo: d.codigo, nombre: d.nombre })),
    filas: filas,
  };
}

// ── Apoyo ──

function appnmJson_(datos) {
  return ContentService.createTextOutput(JSON.stringify(datos)).setMimeType(ContentService.MimeType.JSON);
}

/** Comparación de longitud fija (no se corta en el primer carácter distinto). */
function appnmIguales_(a, b) {
  if (a.length !== b.length) return false;
  let diferencia = 0;
  for (let i = 0; i < a.length; i++) diferencia |= a.charCodeAt(i) ^ b.charCodeAt(i);
  return diferencia === 0;
}

function appnmTexto_(x) {
  return x === null || x === undefined ? '' : String(x).trim();
}

function appnmNumero_(x) {
  if (typeof x === 'number') return x;
  const n = parseFloat(String(x || '').replace(',', '.'));
  return isNaN(n) ? null : n;
}

function appnmValor_(x) {
  if (x instanceof Date) return x.toISOString();
  return typeof x === 'number' ? x : appnmTexto_(x);
}

function appnmFecha_(x) {
  if (x instanceof Date) return x.toISOString();
  return appnmTexto_(x);
}

function appnmNormalizar_(h) {
  return String(h || '').trim().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
}

/** Para probar desde el editor (Ejecutar → appnmProbar): muestra solo conteos en el registro. */
function appnmProbar() {
  const libro = SpreadsheetApp.openById(APPNM_PLANILLA_ID);
  const q = appnmQuizzes_(libro);
  const l = appnmLiderazgo_(libro);
  Logger.log('Quizzes activos: %s · Liderazgo activos: %s · Dimensiones de liderazgo: %s',
    q.filas.length, l.filas.length, l.dimensiones.map((d) => d.codigo).join(' '));
}
