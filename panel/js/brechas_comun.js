// ************************************************************
// Autor: Marcelo Jiménez
// Fulltrust Software
// https://www.fulltrust.net
// Fecha última actualización: 2026-11-23
// ************************************************************
//
// Utilidades compartidas del módulo de brechas (listado, ficha y exportación).
//
// Los valores de medición (situacion_base, medicion_t, referencia) se guardan como texto:
//   - numéricos con punto decimal, y los porcentajes como fracción (0.31 = 31%)
//   - o texto libre / categorías ("Exploración", "Solo dos puentes...")
// Si la unidad empieza con "%", el número se muestra como porcentaje.
// ************************************************************

var BrechasFmt = (function () {

    function esPct(unidad) {
        return /^\s*%/.test(unidad || '');
    }

    // Número desde el texto guardado o escrito por el usuario.
    // Acepta "0.31", "31%", "0,7%", "1.234,5", "333.7". Devuelve null si no es número.
    function num(v) {
        if (v === null || v === undefined) return null;
        var s = String(v).replace(/\s/g, '');
        if (s === '') return null;
        var pct = false;
        if (/%$/.test(s)) { pct = true; s = s.slice(0, -1); }
        if (s.indexOf(',') !== -1) s = s.replace(/\./g, '').replace(',', '.');
        if (!/^-?\d+(\.\d+)?$/.test(s) && !/^-?\.\d+$/.test(s)) return null;
        var n = parseFloat(s);
        if (isNaN(n)) return null;
        return pct ? n / 100 : n;
    }

    function fmtNum(n, minDec, maxDec) {
        return n.toLocaleString('es-CL', {
            minimumFractionDigits: (minDec === undefined) ? 1 : minDec,
            maximumFractionDigits: (maxDec === undefined) ? 2 : maxDec
        });
    }

    // Valor para mostrar en pantalla
    function fmt(v, unidad) {
        var n = num(v);
        if (n === null) return (v === null || v === undefined) ? '' : String(v);
        return esPct(unidad) ? fmtNum(n * 100) + '%' : fmtNum(n);
    }

    // Diferencia entre una medición y la referencia (solo si ambas son numéricas)
    function brecha(medicion, referencia, unidad) {
        var a = num(medicion), b = num(referencia);
        if (a === null || b === null) return null;
        var d = a - b;
        if (esPct(unidad)) d = d * 100;
        d = Math.round(d * 1000) / 1000;
        var signo = d > 0 ? '+' : '';
        return { valor: d, texto: signo + fmtNum(d) + (esPct(unidad) ? ' pp' : '') };
    }

    // Valor y formato para una celda de Excel (mismos formatos que la planilla)
    function celdaExcel(v, unidad) {
        var n = num(v);
        if (n === null) return { value: (v === null || v === undefined || v === '') ? null : String(v), numFmt: null, numero: false };
        return { value: n, numFmt: esPct(unidad) ? '0.0%' : '#,##0.0', numero: true };
    }

    function escH(s) {
        return String(s === null || s === undefined ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    return { esPct: esPct, num: num, fmt: fmt, fmtNum: fmtNum, brecha: brecha, celdaExcel: celdaExcel, escH: escH };
})();
