<?php
// ************************************************************
// Autor: Marcelo Jiménez
// Fulltrust Software
// https://www.fulltrust.net
// Fecha última actualización: 2026-11-23
// ************************************************************

@session_start();
include("../conf/db.php");
include('functions.php');

// Perfiles que pueden crear, editar y eliminar brechas (mismo valor en api/api_brechas.php)
$PERFILES_EDICION = ['ADMINISTRADOR'];
$puede_editar     = in_array($_SESSION['usuarios_profile'] ?? '', $PERFILES_EDICION, true);

// Columnas ocultas: sirven para la búsqueda del listado.
// La exportación a Excel se arma aparte en js/exportar_brechas.js (formato de la planilla de brechas).
$columnas_ocultas = [
    ['data' => 'definicion',       'titulo' => 'Definición de la variable'],
    ['data' => 'periodo_base',     'titulo' => 'Período de la base'],
    ['data' => 'fecha_medicion_t', 'titulo' => 'Fecha de medición t'],
    ['data' => 'descripcion',      'titulo' => 'Descripción'],
];
?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Lista de Brechas</title>

<link rel="icon" type="image/png" href="../favicon.png">

<script src="js/jquery-3.5.1.min.js"></script>

<link rel="stylesheet" type="text/css" href="https://cdn.datatables.net/1.10.25/css/jquery.dataTables.min.css"/>
<script type="text/javascript" charset="utf8" src="https://cdn.datatables.net/1.10.25/js/jquery.dataTables.min.js"></script>

<!-- Exportación a Excel con el formato de la planilla de brechas -->
<script src="https://cdn.jsdelivr.net/npm/exceljs@4.4.0/dist/exceljs.min.js"></script>
<script src="js/brechas_comun.js"></script>
<script src="js/exportar_brechas.js"></script>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/jquery-confirm/3.3.2/jquery-confirm.min.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery-confirm/3.3.2/jquery-confirm.min.js"></script>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.2/css/all.min.css">

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">

<link rel="stylesheet" type="text/css" href="css/styles.css"/>

<style>
.dataTables_filter{
    display: block !important;
    margin: 0px !important;
    background-color: white !important;
}
.dataTables_wrapper .dataTables_paginate { margin-top: 5px; }
.dataTables_wrapper .dataTables_paginate .paginate_button {
    padding: 5px 10px; margin: 0 2px;
    border: 1px solid #ddd; background-color: #f9f9f9; color: #333; cursor: pointer;
}
.dataTables_wrapper .dataTables_paginate .paginate_button.current {
    background-color: #007bff; color: white; border: 1px solid #007bff;
}
.dataTables_wrapper .dataTables_paginate .paginate_button.disabled {
    background-color: #e9ecef; color: #6c757d; cursor: not-allowed;
}

/* ── Barra de filtros ── */
.filtros-bar {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: flex-end;
    background: #ffffff;
    border: 1px solid #e0e0e0;
    border-radius: 10px;
    padding: 14px 18px;
    margin-bottom: 14px;
    box-shadow: 0 2px 6px rgba(0,0,0,0.06);
}
.filtro-item {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-width: 160px;
    flex: 1 1 160px;
}
.filtro-item label {
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.6px;
    color: var(--main, #023047);
    margin: 0;
}
.filtro-item label i { margin-right: 4px; opacity: 0.7; }
.filtro-item select {
    padding: 7px 10px;
    border: 1px solid #ced4da;
    border-radius: 6px;
    font-size: 13px;
    color: #333;
    background-color: #f8f9fa;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%23555' d='M6 8L1 3h10z'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 10px center;
    appearance: none;
    -webkit-appearance: none;
    cursor: pointer;
    transition: border-color 0.2s, box-shadow 0.2s;
}
.filtro-item select:focus {
    outline: none;
    border-color: var(--topdiv, #4a8ecd);
    box-shadow: 0 0 0 3px rgba(74,142,205,0.18);
    background-color: #fff;
}
.filtro-item select:hover { border-color: var(--topdiv, #4a8ecd); }

/* ── Celdas del listado ── */
.nombre-principal { font-weight: 600; color: #1a1a2e; line-height: 1.4; }
.nombre-detalle   { font-size: 12px; color: #6c757d; margin-top: 3px; line-height: 1.35; }

.valor-num   { font-weight: 600; color: #023047; white-space: nowrap; }
.valor-texto { font-size: 12px; color: #495057; }
.valor-vacio { color: #adb5bd; }

.brecha-badge {
    display: inline-block;
    padding: 2px 9px;
    border-radius: 20px;
    font-size: 13px;
    font-weight: 600;
    white-space: nowrap;
    background: #fdecea;
    color: #b02a37;
    border: 1px solid #f5c2c7;
}
.brecha-badge.cero { background: #e8f5e9; color: #2e7d32; border-color: #c8e6c9; }
.brecha-badge.neg  { background: #e8f4fd; color: #1565c0; border-color: #bbdefb; }

.caracter-badge {
    display: inline-block;
    padding: 2px 8px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 500;
    background: #f4efe5;
    color: #5c4300;
    border: 1px solid #e6dcc6;
    white-space: nowrap;
}
</style>

<script>
$(document).ready(function() {

    var token = $("#sid").val();
    var columnasOcultas = <?php echo json_encode($columnas_ocultas, JSON_UNESCAPED_UNICODE); ?>;

    var tabla = $('#tabla').DataTable({

        initComplete: function () { agregarFiltros(); },

        searching: true,
        bFilter:   true,
        search: { regex: true, smart: true },

        retrieve:        true,
        bPaginate:       true,
        sPaginationType: "full_numbers",
        iDisplayLength:  50,
        aaSorting:       [[2, 'asc']],   // Variable
        dom: '<"top"ifp<"clear">>rt<"bottom"ip<"clear">>',
        responsive:  true,
        processing:  true,

        "sAjaxSource": "api/api_brechas.php?token=" + token + "&task=list",

        // Visibles: VER, (aid oculto para el orden), Variable, Unidad, Base, Medición t, Referencia, Brecha, Carácter
        // Luego las ocultas (definidas en PHP, mismo orden que el <thead>)
        "aoColumns": [
            { mData: mixVer,                name: 'ver',        width: '4%', orderable: false },
            { mData: 'aid',                 name: 'aid',        visible: false },
            { mData: mixVariable,           name: 'variable',   width: '30%' },
            { mData: 'unidad_escala',       name: 'unidad',     width: '11%' },
            { mData: mixBase,               name: 'base',       width: '12%' },
            { mData: mixMedicionT,          name: 'medicion_t', width: '11%' },
            { mData: mixReferencia,         name: 'referencia', width: '12%' },
            { mData: mixBrecha,             name: 'brecha',     width: '8%', className: 'text-center' },
            { mData: 'caracter_referencia', name: 'caracter',   width: '12%' }
        ].concat(columnasOcultas.map(function (c) {
            return { mData: c.data, name: c.name || c.data, visible: false, defaultContent: '' };
        })),

        "columnDefs": [
            { targets: 8, render: function (d, type) {
                return (type === 'display' && d) ? '<span class="caracter-badge">' + BrechasFmt.escH(d) + '</span>' : d;
            } }
        ],

        "language": {
            "sProcessing":   "<p align='center'><img src='img/ajax-loader.svg' /></p>",
            "sLengthMenu":   "Mostrar _MENU_ registros",
            "sZeroRecords":  "No se encontraron resultados",
            "sEmptyTable":   "Ningún dato disponible en esta tabla",
            "sInfo":         "(_START_ al _END_ de _TOTAL_) registros",
            "sInfoEmpty":    "0 al 0 ",
            "sInfoFiltered": "de _MAX_ totales",
            "sInfoPostFix":  "",
            "sSearch":       "",
            "searchPlaceholder": "Buscar",
            "sUrl":          "",
            "sInfoThousands": ",",
            "sLoadingRecords": "",
            "oPaginate": { "sFirst": "<<", "sLast": ">>", "sNext": ">", "sPrevious": "<" },
            "oAria": {
                "sSortAscending":  ": Activar para ordenar la columna de manera ascendente",
                "sSortDescending": ": Activar para ordenar la columna de manera descendente"
            }
        }
    });

    // ── Filtros (Unidad / escala, Carácter de la referencia, Medición t) ──
    function agregarFiltros() {
        if ($("#filtroUnidad").length === 0) {
            $("#tabla_wrapper .top").prepend(
                '<div class="filtros-bar">' +
                  '<div class="filtro-item">' +
                    '<label><i class="fa-solid fa-ruler"></i>Unidad / escala</label>' +
                    '<select id="filtroUnidad"><option value="">Todas</option></select>' +
                  '</div>' +
                  '<div class="filtro-item">' +
                    '<label><i class="fa-solid fa-scale-balanced"></i>Carácter de la referencia</label>' +
                    '<select id="filtroCaracter"><option value="">Todos</option></select>' +
                  '</div>' +
                  '<div class="filtro-item">' +
                    '<label><i class="fa-solid fa-calendar-check"></i>Medición en el momento t</label>' +
                    '<select id="filtroMedicion">' +
                      '<option value="">Todas</option>' +
                      '<option value="con">Con medición</option>' +
                      '<option value="sin">Sin medición</option>' +
                    '</select>' +
                  '</div>' +
                '</div>'
            );
        }

        poblar('#filtroUnidad', 'unidad_escala');
        poblar('#filtroCaracter', 'caracter_referencia');

        $("#filtroUnidad").on("change", function () { filtrarExacto('unidad:name', $(this).val()); });
        $("#filtroCaracter").on("change", function () { filtrarExacto('caracter:name', $(this).val()); });
        $("#filtroMedicion").on("change", function () { tabla.draw(); });
    }

    function poblar(sel, campo) {
        var valores = [];
        tabla.rows().data().each(function (r) {
            var v = r[campo];
            if (v && valores.indexOf(v) === -1) valores.push(v);
        });
        valores.sort(function (a, b) { return a.localeCompare(b, 'es'); }).forEach(function (v) {
            $(sel).append($('<option>').val(v).text(v));
        });
    }

    function filtrarExacto(col, val) {
        tabla.column(col).search(val === '' ? '' : '^' + $.fn.dataTable.util.escapeRegex(val) + '$', true, false).draw();
    }

    // Filtro "con / sin medición en t" (sobre los datos, no sobre el texto mostrado)
    $.fn.dataTable.ext.search.push(function (settings, searchData, index) {
        if (settings.nTable.id !== 'tabla') return true;
        var f = $('#filtroMedicion').val();
        if (!f) return true;
        var tiene = $.trim(tabla.row(index).data().medicion_t || '') !== '';
        return f === 'con' ? tiene : !tiene;
    });

    // ── Exportar a Excel (formato de la planilla) ──
    // Exporta las filas que cumplen los filtros y la búsqueda actuales, en el orden de la tabla.
    $("#bexcel").on("click", function () {
        var $b = $(this);
        var filas = tabla.rows({ search: 'applied', order: 'applied' }).data().toArray();

        if (!filas.length) {
            $.alert({ title: 'Exportar datos', content: 'No hay brechas para exportar con los filtros actuales.', type: 'orange' });
            return;
        }
        if (typeof ExcelJS === 'undefined' || typeof BrechasExcel === 'undefined') {
            $.alert({ title: 'Exportar datos', content: 'No se pudo cargar el generador de Excel. Recargue la página e intente nuevamente.', type: 'red' });
            return;
        }

        var htmlOriginal = $b.html();
        $b.prop('disabled', true).html('<i class="fa-solid fa-spinner fa-spin"></i>&nbsp;Generando...');

        Promise.resolve()
            .then(function () {
                var wb = BrechasExcel.construir(ExcelJS, filas, { filtros: describirFiltros(), fecha: new Date() });
                return BrechasExcel.descargar(wb, nombreArchivoExcel());
            })
            .catch(function (err) {
                console.error('Error al exportar:', err);
                $.alert({ title: 'Error', content: 'No se pudo generar el archivo Excel.', type: 'red' });
            })
            .then(function () {
                $b.prop('disabled', false).html(htmlOriginal);
            });
    });

    // Filtros activos, para el encabezado del Excel
    function describirFiltros() {
        var partes = [];
        [['#filtroUnidad', 'Unidad'], ['#filtroCaracter', 'Carácter'], ['#filtroMedicion', 'Medición t']].forEach(function (f) {
            var $s = $(f[0]);
            if ($s.length && $s.val() !== '') partes.push(f[1] + ': ' + $.trim($s.find('option:selected').text()));
        });
        var q = $.trim(tabla.search());
        if (q) partes.push('Búsqueda: "' + q + '"');
        return partes;
    }

    // Brechas_AAAA-MM-DD_HH-MM.xlsx
    function nombreArchivoExcel() {
        var d = new Date(), z = function (n) { return (n < 10 ? '0' : '') + n; };
        return 'Brechas_' + d.getFullYear() + '-' + z(d.getMonth() + 1) + '-' + z(d.getDate()) +
               '_' + z(d.getHours()) + '-' + z(d.getMinutes()) + '.xlsx';
    }

    // ── Celdas ──
    function mixVer(data) {
        return '<a href="brechas_editar.php?aid=' + data.aid + '">' +
               '<img src="img/document.png" width="32"></a>';
    }

    function mixVariable(data, type) {
        if (type !== 'display') return data.variable || '';
        var def = data.definicion || '';
        if (def.length > 160) def = def.substring(0, 157) + '...';
        return '<div class="nombre-principal">' + BrechasFmt.escH(data.variable) + '</div>' +
               (def ? '<div class="nombre-detalle">' + BrechasFmt.escH(def) + '</div>' : '');
    }

    // Valor de medición: número formateado según la unidad, o texto
    function celdaValor(v, unidad, type) {
        var n = BrechasFmt.num(v);
        if (type === 'sort' || type === 'type') return n === null ? (v || '') : n;
        if (type !== 'display') return BrechasFmt.fmt(v, unidad) + ' ' + (v || '');
        if (v === '' || v === null || v === undefined) return '<span class="valor-vacio">-</span>';
        if (n === null) return '<span class="valor-texto">' + BrechasFmt.escH(v) + '</span>';
        return '<span class="valor-num">' + BrechasFmt.escH(BrechasFmt.fmt(v, unidad)) + '</span>';
    }
    function mixBase(data, type)       { return celdaValor(data.situacion_base, data.unidad_escala, type); }
    function mixMedicionT(data, type)  { return celdaValor(data.medicion_t, data.unidad_escala, type); }
    function mixReferencia(data, type) { return celdaValor(data.referencia, data.unidad_escala, type); }

    // Brecha vigente: medición t (o la base si no hay medición t) menos la referencia
    function mixBrecha(data, type) {
        var med = (data.medicion_t !== '' && data.medicion_t !== null) ? data.medicion_t : data.situacion_base;
        var b = BrechasFmt.brecha(med, data.referencia, data.unidad_escala);
        if (type === 'sort' || type === 'type') return b ? b.valor : -Infinity;
        if (!b) return type === 'display' ? '<span class="valor-vacio">-</span>' : '';
        if (type !== 'display') return b.texto;
        var cls = b.valor === 0 ? ' cero' : (b.valor < 0 ? ' neg' : '');
        return '<span class="brecha-badge' + cls + '">' + BrechasFmt.escH(b.texto) + '</span>';
    }

    $('#tabla').on('error.dt', function (e, settings, techNote, message) {
        console.log('DataTables error: ', message);
    });

});
</script>

</head>
<body>

<?php include("header.php");?>

<!-- Token de sesión para el Ajax -->
<input type="hidden" id="sid" value="<?php echo session_id(); ?>">

<div id="wrapper">
    <div id="sidebar-wrapper">
        <?php include("sidebar.php");?>
    </div>

    <div id="page-content-wrapper">
        <div class="container-fluid p-4">

            <div class="row top-info-div">
                <div class="col">
                    <h5>BRECHAS</h5>
                </div>
                <div class="col text-end">
                    <button id="bexcel" type="button" class="btn btn-primary btn-exportar">
                        <i class="fa-solid fa-file-arrow-down"></i>&nbsp;Exportar datos
                    </button>
                    <?php if ($puede_editar): ?>
                    <button onclick="window.location='brechas_editar.php?aid=0'" type="button" class="btn btn-primary">
                        <i class="fa-solid fa-plus"></i>&nbsp;Nueva brecha
                    </button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="container mt-3">
                <table id="tabla" class="table display hoverable" style="width:100% !important">
                    <thead>
                        <tr>
                            <!-- Visibles -->
                            <th>VER</th>
                            <th>Id</th>
                            <th>Variable</th>
                            <th>Unidad / escala</th>
                            <th>Situación base</th>
                            <th>Medición t</th>
                            <th>Referencia</th>
                            <th>Brecha</th>
                            <th>Carácter de la referencia</th>
                            <!-- Ocultas / búsqueda -->
<?php foreach ($columnas_ocultas as $c): ?>
                            <th><?php echo htmlspecialchars($c['titulo']); ?></th>
<?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>

                <div class="mt-3 mb-2">
                    <small class="text-muted">
                        La columna <strong>Brecha</strong> es la diferencia entre la medición en el momento t (o la situación base, si aún no hay medición) y la referencia. En los indicadores en % se expresa en puntos porcentuales (pp).
                    </small>
                </div>
            </div>

        </div>
    </div>
</div>

<?php include("footer.php");?>

<script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.6/dist/umd/popper.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.min.js"></script>
<script src="app.js"></script>
<script>
// En esta pantalla todos los perfiles pueden exportar, aunque una regla general oculte o deshabilite el botón.
(function () {
    function habilitarExportar() {
        $('#bexcel').prop('disabled', false).removeClass('d-none disabled')
            .each(function () { this.style.setProperty('display', 'inline-block', 'important'); });
    }
    $(habilitarExportar);
    $(window).on('load', habilitarExportar);
})();
</script>
</body>
</html>
