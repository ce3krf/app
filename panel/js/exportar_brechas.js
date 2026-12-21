// ************************************************************
// Autor: Marcelo Jiménez
// Fulltrust Software
// https://www.fulltrust.net
// Fecha última actualización: 2026-11-23
// ************************************************************
//
// Exportación del listado de brechas a Excel (ExcelJS), con el mismo formato
// que la planilla "Propuesta tabla brechas Plan Maestro SJM":
//   fila 2: título, fila 4: encabezados, desde la fila 5: una brecha por fila.
// Requiere js/brechas_comun.js (BrechasFmt).
// ************************************************************

var BrechasExcel = (function () {

    var FUENTE = 'Arial';
    var C = {
        texto:     '243447',
        cabecera:  '233B53',
        base:      'EBF0F5',   // Situación base
        medicionT: 'FFF2CC',   // Medición en el momento t
        refer:     'F4EFE5',   // Referencia
        gris:      '6C757D',
        linea:     'D9DEE5'
    };

    // Columnas en el orden de la planilla. tipo: 'valor' = número o texto según la unidad
    var COLUMNAS = [
        { campo: 'variable',            titulo: 'Variable',                        ancho: 24.25 },
        { campo: 'definicion',          titulo: 'Definición de la variable',       ancho: 32 },
        { campo: 'unidad_escala',       titulo: 'Unidad / escala',                 ancho: 14.375 },
        { campo: 'situacion_base',      titulo: 'Situación base: medición',        ancho: 20.875, tipo: 'valor', fondo: C.base },
        { campo: 'periodo_base',        titulo: 'Período de la base',              ancho: 20.625 },
        { campo: 'medicion_t',          titulo: 'Medición en el momento t',        ancho: 16.625, tipo: 'valor', fondo: C.medicionT },
        { campo: 'fecha_medicion_t',    titulo: 'Fecha de medición t',             ancho: 14,     tipo: 'fecha', fondo: C.medicionT },
        { campo: 'descripcion',         titulo: 'Descripción',                     ancho: 31.375 },
        { campo: 'referencia',          titulo: 'Referencia o condición deseada',  ancho: 23.25,  tipo: 'valor', fondo: C.refer },
        { campo: 'caracter_referencia', titulo: 'Carácter de la referencia',       ancho: 19.875, fondo: C.refer }
    ];

    // Lista desplegable que la planilla ofrece para el nivel IDDT
    var NIVELES_IDDT = '"Incipiente,Exploración,Crecimiento,Expansión,Consolidado"';

    function argb(h) { return 'FF' + h; }
    function relleno(h) { return { type: 'pattern', pattern: 'solid', fgColor: { argb: argb(h) } }; }

    function fechaISO(v) {
        var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(v || '').trim());
        return m ? new Date(Date.UTC(+m[1], +m[2] - 1, +m[3])) : null;
    }

    // Líneas aproximadas que ocupa un texto en una columna de "ancho" caracteres
    function lineas(txt, ancho) {
        var cap = Math.max(1, Math.floor(ancho * 1.1));
        return String(txt === null || txt === undefined ? '' : txt).split('\n').reduce(function (s, p) {
            return s + Math.max(1, Math.ceil(p.length / cap));
        }, 0);
    }

    /**
     * filas:    registros del listado (objetos con los campos de la tabla brechas)
     * opciones: { fecha: Date, filtros: ['Carácter: ...', ...] }
     */
    function construir(ExcelJS, filas, opciones) {
        opciones = opciones || {};
        var ULT = COLUMNAS.length;

        var wb = new ExcelJS.Workbook();
        wb.creator = 'Fulltrust Software';
        wb.created = new Date();

        var ws = wb.addWorksheet('Brechas', {
            views: [{ state: 'frozen', ySplit: 4, showGridLines: false }],
            pageSetup: {
                paperSize: 9, orientation: 'landscape', fitToPage: true, fitToWidth: 1, fitToHeight: 0,
                printTitlesRow: '4:4',
                margins: { left: 0.4, right: 0.4, top: 0.5, bottom: 0.5, header: 0.2, footer: 0.2 }
            },
            headerFooter: { oddFooter: '&C&8Página &P de &N' }
        });
        ws.columns = COLUMNAS.map(function (c) { return { width: c.ancho }; });

        // Fila 2: título
        var t = ws.getCell(2, 1);
        t.value = 'Brechas para el seguimiento del Plan Maestro de San José de Maipo';
        t.font = { name: FUENTE, bold: true, size: 16, color: { argb: argb(C.texto) } };
        t.alignment = { vertical: 'middle' };
        ws.getRow(2).height = 20.25;

        // Fila 3: fecha de exportación y filtros aplicados
        var f = opciones.fecha || new Date();
        var info = 'Exportado el ' + f.toLocaleDateString('es-CL') + ' ' +
                   f.toLocaleTimeString('es-CL', { hour: '2-digit', minute: '2-digit' }) +
                   '   ·   ' + filas.length + (filas.length === 1 ? ' brecha' : ' brechas');
        if (opciones.filtros && opciones.filtros.length) info += '   ·   ' + opciones.filtros.join('   ·   ');
        var ci = ws.getCell(3, 1);
        ci.value = info;
        ci.font = { name: FUENTE, italic: true, size: 9, color: { argb: argb(C.gris) } };

        // Fila 4: encabezados
        COLUMNAS.forEach(function (col, i) {
            var c = ws.getCell(4, i + 1);
            c.value = col.titulo;
            c.font = { name: FUENTE, bold: true, size: 10, color: { argb: 'FFFFFFFF' } };
            c.fill = relleno(C.cabecera);
            c.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
        });
        ws.getRow(4).height = 25.5;

        // Datos
        filas.forEach(function (reg, k) {
            var r = 5 + k;
            var unidad = reg.unidad_escala || '';
            var maxL = 1;

            COLUMNAS.forEach(function (col, i) {
                var c = ws.getCell(r, i + 1);
                var v = reg[col.campo];
                var derecha = false;

                if (col.tipo === 'valor') {
                    var x = BrechasFmt.celdaExcel(v, unidad);
                    c.value = x.value;
                    if (x.numFmt) c.numFmt = x.numFmt;
                    derecha = x.numero;
                } else if (col.tipo === 'fecha') {
                    var d = fechaISO(v);
                    c.value = d || ((v === '' || v === null || v === undefined) ? null : String(v));
                    if (d) c.numFmt = 'dd-mm-yyyy';
                } else {
                    c.value = (v === '' || v === null || v === undefined) ? null : String(v);
                }

                c.font = { name: FUENTE, size: 10, color: { argb: argb(C.texto) } };
                c.alignment = { vertical: 'middle', wrapText: true, horizontal: derecha ? 'right' : 'left' };
                c.border = { bottom: { style: 'thin', color: { argb: argb(C.linea) } } };
                if (col.fondo) c.fill = relleno(col.fondo);

                if (typeof c.value === 'string') maxL = Math.max(maxL, lineas(c.value, col.ancho));
            });

            // Nivel IDDT: lista desplegable en "Medición en el momento t", igual que la planilla
            if (/IDDT/i.test(unidad)) {
                ws.getCell(r, 6).dataValidation = { type: 'list', allowBlank: true, formulae: [NIVELES_IDDT] };
            }

            ws.getRow(r).height = Math.max(38.25, maxL * 12.75 + 6);
        });

        ws.autoFilter = { from: { row: 4, column: 1 }, to: { row: 4 + Math.max(1, filas.length), column: ULT } };
        return wb;
    }

    function descargar(wb, nombre) {
        return wb.xlsx.writeBuffer().then(function (buf) {
            var blob = new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
            var a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = nombre;
            document.body.appendChild(a);
            a.click();
            setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
        });
    }

    return { construir: construir, descargar: descargar, COLUMNAS: COLUMNAS };
})();
