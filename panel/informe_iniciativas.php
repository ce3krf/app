<?php
// ************************************************************
// Autor: Marcelo Jiménez
// Fulltrust Software
// https://www.fulltrust.net
// Fecha última actualización: 2026-12-22
// ************************************************************
//
// INVERSIÓN POR INSTRUMENTO (informe_iniciativas.php)
// Emula la tabla dinámica de la planilla "Iniciativas" (hoja Hoja1):
//   Filtro: instrumento de origen
//   Filas:  nombre, descripción, brecha principal, objetivo estratégico, UTR,
//           localización, inicio, término (orden alfabético por nombre)
//   Valores: M$ financiamiento = costo por etapa (prefactibilidad + diseño + ejecución)
//            M$ gasto         = gasto efectivo por etapa (prefactibilidad + diseño + ejecución)
// Se suman las etapas en vez de usar suma_costo_total y gasto_total, porque
// esos totales guardados pueden no estar al día.
// Si una iniciativa no tiene ninguna etapa registrada, la celda queda vacía.
// Sobre la tabla: indicadores calculados con las mismas filas.
// ************************************************************
?>
<?php
//error_reporting(E_ALL);
//ini_set('display_errors', '1');

@session_start();
include("../conf/db.php");
include('functions.php');

$db->query("set names utf8mb4");

function h($v) {
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

// Monto en M$ con formato chileno y 2 decimales (igual que la ficha), vacío si no hay
function m($v) {
    return $v === null ? '' : number_format((float) $v, 2, ',', '.');
}


// -----------------------------------------------------
// Filtro: instrumento de origen (0 = todos)
// -----------------------------------------------------
$inst = isset($_GET['inst']) && ctype_digit((string) $_GET['inst']) ? (int) $_GET['inst'] : 0;

// Solo los instrumentos que tienen iniciativas (como el filtro de la tabla dinámica)
$instrumentos = [];
$r = $db->query("
    SELECT p.n_inst AS id, COALESCE(i.instrumentos_descripcion, p.instrumento_de_origen) AS nombre, COUNT(*) AS n
    FROM proyectos p
    LEFT JOIN instrumentos i ON i.instrumentos_id = p.n_inst
    WHERE p.n_inst IS NOT NULL
    GROUP BY p.n_inst, nombre
    ORDER BY nombre
");
if (!$r) die('Hay un error [' . $db->error . ']');
while ($x = $r->fetch_assoc()) $instrumentos[(int) $x['id']] = $x;
if (!isset($instrumentos[$inst])) $inst = 0;


// -----------------------------------------------------
// Datos
// -----------------------------------------------------
$sql = "
    SELECT p.id, p.numero, p.codigo, p.nombre_iniciativa, p.descripcion, p.brecha_principal,
           p.objetivo_estrategico, p.utr, p.localizacion_2, p.inicio, p.termino,
           COALESCE(i.instrumentos_descripcion, p.instrumento_de_origen) AS instrumento,
           CASE WHEN COALESCE(p.costos_perfil_prefactibilidad, p.costos_diseno, p.costos_ejecucion) IS NULL THEN NULL
                ELSE COALESCE(p.costos_perfil_prefactibilidad, 0) + COALESCE(p.costos_diseno, 0) + COALESCE(p.costos_ejecucion, 0)
           END AS financiamiento,
           CASE WHEN COALESCE(p.gasto_perfil_prefactibilidad, p.gasto_diseno, p.gasto_ejecucion) IS NULL THEN NULL
                ELSE COALESCE(p.gasto_perfil_prefactibilidad, 0) + COALESCE(p.gasto_diseno, 0) + COALESCE(p.gasto_ejecucion, 0)
           END AS gasto
    FROM proyectos p
    LEFT JOIN instrumentos i ON i.instrumentos_id = p.n_inst
    " . ($inst > 0 ? "WHERE p.n_inst = ?" : "") . "
    ORDER BY p.nombre_iniciativa, p.numero
";
$stmt = $db->prepare($sql);
if ($inst > 0) $stmt->bind_param('i', $inst);
$stmt->execute();
$filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$total_fin = 0;
$total_gas = 0;
$hay_fin   = false;
$hay_gas   = false;
foreach ($filas as $f) {
    if ($f['financiamiento'] !== null) { $total_fin += (float) $f['financiamiento']; $hay_fin = true; }
    if ($f['gasto'] !== null)          { $total_gas += (float) $f['gasto'];          $hay_gas = true; }
}
$filtro_txt = $inst > 0 ? $instrumentos[$inst]['nombre'] : 'Todos los instrumentos';


// Indicadores
$sin_costo = 0;
foreach ($filas as $f) {
    if ((float) ($f['financiamiento'] ?? 0) <= 0) $sin_costo++;
}
$pct_gasto = ($total_fin > 0) ? $total_gas * 100 / $total_fin : null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Inversión por instrumento</title>

<link rel="icon" type="image/png" href="../favicon.png">
<script src="js/jquery-3.5.1.min.js"></script>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/jquery-confirm/3.3.2/jquery-confirm.min.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery-confirm/3.3.2/jquery-confirm.min.js"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.2/css/all.min.css">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" type="text/css" href="css/styles.css"/>
<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>

<style>
.informe-filtro {
    background: #f4f8fc; border: 1px solid #d6e3f0; border-radius: 10px;
    padding: 12px 16px; margin-bottom: 18px;
}
.informe-resumen { font-size: 14px; color: #495057; }
/* La tabla no va dentro de un contenedor con scroll: si no cabe, se desplaza la página completa
   con la barra horizontal del navegador (ver el script al final). */
.informe-tabla { font-size: 13px; margin-bottom: 0; table-layout: fixed; width: 1920px; min-width: 100%; }
.informe-tabla thead th { vertical-align: middle; }
.informe-tabla td { vertical-align: top; }
.informe-tabla .col-nombre { width: 260px; font-weight: 600; }
.informe-tabla .col-nombre a { color: #023047; text-decoration: none; }
.informe-tabla .col-nombre a:hover { text-decoration: underline; }
.informe-tabla .col-desc { width: 400px; }
.informe-tabla .col-texto { width: 200px; }
.informe-tabla .col-anio { width: 80px; text-align: center; }
.informe-tabla .col-monto { width: 150px; text-align: right; white-space: nowrap; }
.informe-codigo { display: block; font-size: 11px; font-weight: 600; color: #6c757d; }
/* Descripción: 4 líneas, clic para ver completa */
.desc-corta { display: -webkit-box; -webkit-line-clamp: 4; -webkit-box-orient: vertical; overflow: hidden; cursor: pointer; }
.desc-corta.abierta { display: block; }
.informe-tabla tfoot td { font-weight: 700; color: #023047; background: #eaf0fb; border-top: 2px solid #b8cfe8; }
.sin-dato { color: #adb5bd; }

/* Indicadores */
.kpi { background: #fff; border: 1px solid #dee2e6; border-left: 4px solid #2a81cb; border-radius: 8px; padding: 14px 16px; height: 100%; }
.kpi-titulo { font-size: 12px; font-weight: 600; color: #6c757d; text-transform: uppercase; letter-spacing: .4px; }
.kpi-valor { font-size: 26px; font-weight: 700; color: #023047; line-height: 1.2; margin-top: 4px; font-variant-numeric: tabular-nums; }
.kpi-valor small { font-size: 14px; font-weight: 600; color: #6c757d; }
.kpi-detalle { font-size: 12px; color: #6c757d; margin-top: 4px; }
.kpi-barra { height: 8px; background: #e9ecef; border-radius: 4px; overflow: hidden; margin-top: 8px; }
.kpi-barra > div { height: 100%; background: #2e9e5b; border-radius: 4px; }
</style>
</head>
<body>

<?php include("header.php");?>

<div id="wrapper">
    <div id="sidebar-wrapper">
        <?php include("sidebar.php");?>
    </div>

    <div id="page-content-wrapper">
        <div class="container-fluid p-4">

            <div class="row top-info-div">
                <div class="col">
                    <h5>INVERSIÓN POR INSTRUMENTO</h5>
                </div>
                <div class="col text-end">
                    <?php if ($filas): ?>
                    <button id="btnExcel" type="button" class="btn btn-success"><i class="fas fa-file-excel"></i>&nbsp;Exportar a Excel</button>
                    <?php endif; ?>
                </div>
            </div>

            <form method="get" class="informe-filtro d-flex flex-wrap align-items-center gap-3">
                <label for="inst" class="mb-0 fw-semibold">Instrumento de origen</label>
                <select name="inst" id="inst" class="form-select" style="max-width:520px" onchange="this.form.submit()">
                    <option value="0">(Todos)</option>
                    <?php foreach ($instrumentos as $id => $x): ?>
                    <option value="<?php echo (int) $id; ?>"<?php echo $id === $inst ? ' selected' : ''; ?>><?php echo h($x['nombre']); ?> (<?php echo (int) $x['n']; ?>)</option>
                    <?php endforeach; ?>
                </select>
                <noscript><button type="submit" class="btn btn-primary btn-sm">Filtrar</button></noscript>
                <span class="informe-resumen ms-auto">
                    <?php echo count($filas); ?> <?php echo count($filas) === 1 ? 'iniciativa' : 'iniciativas'; ?> · Montos en miles de pesos (M$)
                </span>
            </form>

<?php if (!$filas): ?>
            <p class="text-muted"><i class="fa-solid fa-circle-info"></i>&nbsp;No hay iniciativas para el filtro seleccionado.</p>
<?php else: ?>
            <!-- ========== INDICADORES ========== -->
            <div class="row g-3 mb-3">
                <div class="col-md-6 col-xl-3">
                    <div class="kpi">
                        <div class="kpi-titulo">Iniciativas</div>
                        <div class="kpi-valor"><?php echo count($filas); ?></div>
                        <div class="kpi-detalle"><?php echo $sin_costo ? $sin_costo . ' sin costo registrado' : 'Todas con costo registrado'; ?></div>
                    </div>
                </div>
                <div class="col-md-6 col-xl-3">
                    <div class="kpi">
                        <div class="kpi-titulo">Financiamiento</div>
                        <div class="kpi-valor"><small>M$</small> <?php echo number_format($total_fin, 0, ',', '.'); ?></div>
                        <div class="kpi-detalle">Costo de prefactibilidad, diseño y ejecución</div>
                    </div>
                </div>
                <div class="col-md-6 col-xl-3">
                    <div class="kpi">
                        <div class="kpi-titulo">Gasto efectivo</div>
                        <div class="kpi-valor"><small>M$</small> <?php echo number_format($total_gas, 0, ',', '.'); ?></div>
                        <div class="kpi-detalle"><?php echo $hay_gas && $total_gas > 0 ? 'Gasto registrado en las fichas' : 'Aún sin gasto registrado'; ?></div>
                    </div>
                </div>
                <div class="col-md-6 col-xl-3">
                    <div class="kpi" style="border-left-color:#2e9e5b">
                        <div class="kpi-titulo">Ejecución financiera</div>
                        <div class="kpi-valor"><?php echo $pct_gasto === null ? '-' : number_format($pct_gasto, 1, ',', '.') . '%'; ?></div>
                        <div class="kpi-barra" role="img" aria-label="Gasto sobre financiamiento"><div style="width:<?php echo $pct_gasto === null ? 0 : round(min(100, $pct_gasto), 1); ?>%"></div></div>
                        <div class="kpi-detalle">Gasto sobre financiamiento</div>
                    </div>
                </div>
            </div>

            <table class="table table-hover table-bordered informe-tabla" id="tablaInforme">
                <thead>
                    <tr class="table-primary">
                        <th class="col-nombre">NOMBRE DE LA INICIATIVA</th>
                        <th class="col-desc">DESCRIPCIÓN</th>
                        <th class="col-texto">BRECHA PRINCIPAL</th>
                        <th class="col-texto">OBJETIVO ESTRATÉGICO</th>
                        <th class="col-texto">UNIDAD TÉCNICA RESPONSABLE (UTR)</th>
                        <th class="col-texto">LOCALIZACIÓN</th>
                        <th class="col-anio">INICIO</th>
                        <th class="col-anio">TÉRMINO</th>
                        <th class="col-monto">M$<br>FINANCIAMIENTO</th>
                        <th class="col-monto">M$<br>GASTO</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($filas as $f): ?>
                    <tr>
                        <td class="col-nombre">
                            <span class="informe-codigo"><?php echo h($f['codigo']); ?></span>
                            <a href="proyectos_editar.php?proyectos_id=<?php echo (int) $f['id']; ?>"><?php echo h($f['nombre_iniciativa']); ?></a>
                        </td>
                        <td class="col-desc"><div class="desc-corta" title="Clic para ver completa"><?php echo h($f['descripcion']); ?></div></td>
                        <td class="col-texto"><?php echo h($f['brecha_principal']); ?></td>
                        <td class="col-texto"><?php echo h($f['objetivo_estrategico']); ?></td>
                        <td class="col-texto"><?php echo h($f['utr']); ?></td>
                        <td class="col-texto"><?php echo h($f['localizacion_2']); ?></td>
                        <td class="col-anio"><?php echo $f['inicio'] ? (int) $f['inicio'] : '<span class="sin-dato">-</span>'; ?></td>
                        <td class="col-anio"><?php echo $f['termino'] ? (int) $f['termino'] : '<span class="sin-dato">-</span>'; ?></td>
                        <td class="col-monto"><?php echo $f['financiamiento'] !== null ? m($f['financiamiento']) : '<span class="sin-dato">-</span>'; ?></td>
                        <td class="col-monto"><?php echo $f['gasto'] !== null ? m($f['gasto']) : '<span class="sin-dato">-</span>'; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <!-- La etiqueta va en la primera columna para que se vea sin desplazar la tabla -->
                        <td class="col-nombre">Total general<span class="informe-codigo fw-normal"><?php echo count($filas); ?> <?php echo count($filas) === 1 ? 'iniciativa' : 'iniciativas'; ?> · montos en las dos últimas columnas</span></td>
                        <td colspan="7"></td>
                        <td class="col-monto"><?php echo $hay_fin ? m($total_fin) : '-'; ?></td>
                        <td class="col-monto"><?php echo $hay_gas ? m($total_gas) : '-'; ?></td>
                    </tr>
                </tfoot>
            </table>
            <small class="text-muted d-block mt-2">Financiamiento: suma del costo por etapa (prefactibilidad, diseño y ejecución). Gasto: suma del gasto efectivo por etapa. Ambos se registran en la sección Financiamiento de la ficha de cada iniciativa.</small>
<?php endif; ?>

            <div style="height:60px"></div>
        </div>
    </div>
</div>

<?php include("footer.php");?>

<script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.6/dist/umd/popper.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.min.js"></script>
<script src="app.js"></script>

<?php if ($filas): ?>
<script>
<?php
$xl = [];
foreach ($filas as $f) {
    $xl[] = [
        (string) $f['codigo'], (string) $f['nombre_iniciativa'], (string) $f['descripcion'], (string) $f['brecha_principal'],
        (string) $f['objetivo_estrategico'], (string) $f['utr'], (string) $f['localizacion_2'],
        $f['inicio'] ? (int) $f['inicio'] : null, $f['termino'] ? (int) $f['termino'] : null,
        $f['financiamiento'] !== null ? (float) $f['financiamiento'] : null,
        $f['gasto'] !== null ? (float) $f['gasto'] : null,
    ];
}
?>
var INFORME = {
    filtro: <?php echo json_encode($filtro_txt, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE); ?>,
    filas:  <?php echo json_encode($xl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE); ?>
};

$('#tablaInforme').on('click', '.desc-corta', function () { $(this).toggleClass('abierta'); });

// ============================================================
// Barra horizontal de la página
// Si algún contenedor de la plantilla recorta lo que se sale (overflow hidden),
// se libera solo en esta página, para que la tabla haga crecer la página
// y el navegador muestre su barra horizontal.
// ============================================================
(function () {
    var el = document.getElementById('tablaInforme').parentElement;
    while (el && el !== document.documentElement) {
        var cs = getComputedStyle(el);
        if (cs.overflowX !== 'visible' || cs.overflowY !== 'visible') {
            // Hay que liberar ambos sentidos: con overflow-y hidden, overflow-x visible se convierte en scroll interno
            if (el === document.body) el.style.overflowX = 'auto';
            else el.style.setProperty('overflow', 'visible', 'important');
        }
        el = el.parentElement;
    }
    if (getComputedStyle(document.documentElement).overflowX === 'hidden') document.documentElement.style.overflowX = 'auto';
})();

// ============================================================
// Exportar a Excel (mismas columnas y total que la pantalla)
// ============================================================
function informeConstruirExcel(ExcelJS) {
    var COLS = [
        { t: 'CÓDIGO', w: 9, al: 'center' },
        { t: 'NOMBRE DE LA INICIATIVA', w: 38 },
        { t: 'DESCRIPCIÓN', w: 70 },
        { t: 'BRECHA PRINCIPAL', w: 28 },
        { t: 'OBJETIVO ESTRATÉGICO', w: 36 },
        { t: 'UNIDAD TÉCNICA RESPONSABLE (UTR)', w: 30 },
        { t: 'LOCALIZACIÓN', w: 20 },
        { t: 'INICIO', w: 9, al: 'center' },
        { t: 'TÉRMINO', w: 9, al: 'center' },
        { t: 'M$ FINANCIAMIENTO', w: 15, al: 'right', num: true },
        { t: 'M$ GASTO', w: 15, al: 'right', num: true }
    ];
    var FILA_CAB = 5, ULT = COLS.length;
    function relleno(h) { return { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF' + h } }; }
    function lineas(txt, ancho) { return Math.max(1, Math.ceil(String(txt || '').length / (ancho * 1.1))); }

    var wb = new ExcelJS.Workbook();
    wb.creator = 'Fulltrust Software';
    wb.created = new Date();
    var ws = wb.addWorksheet('Informe', {
        views: [{ state: 'frozen', ySplit: FILA_CAB, xSplit: 2 }],
        pageSetup: { paperSize: 1, orientation: 'landscape', fitToPage: true, fitToWidth: 1, fitToHeight: 0,
                     printTitlesRow: FILA_CAB + ':' + FILA_CAB,
                     margins: { left: 0.4, right: 0.4, top: 0.5, bottom: 0.5, header: 0.2, footer: 0.2 } },
        headerFooter: { oddFooter: '&C&8Página &P de &N' }
    });
    ws.columns = COLS.map(function (c) { return { width: c.w }; });

    var ahora = new Date();
    var cab = [
        ['INVERSIÓN POR INSTRUMENTO', { bold: true, size: 16, color: { argb: 'FF023047' } }, 26],
        ['Instrumento de origen: ' + INFORME.filtro, { bold: true, size: 11, color: { argb: 'FF1A5276' } }, 18],
        ['Exportado el ' + ahora.toLocaleDateString('es-CL') + ' ' + ahora.toLocaleTimeString('es-CL', { hour: '2-digit', minute: '2-digit' }) +
         '   ·   ' + INFORME.filas.length + ' iniciativas   ·   Montos en miles de pesos (M$)', { italic: true, size: 9, color: { argb: 'FF6C757D' } }, 16]
    ];
    cab.forEach(function (c, i) {
        ws.mergeCells(i + 1, 1, i + 1, ULT);
        var cel = ws.getCell(i + 1, 1);
        cel.value = c[0]; cel.font = c[1];
        ws.getRow(i + 1).height = c[2];
    });

    COLS.forEach(function (c, i) {
        var cel = ws.getCell(FILA_CAB, i + 1);
        cel.value = c.t;
        cel.font = { bold: true, size: 9, color: { argb: 'FFFFFFFF' } };
        cel.fill = relleno('023047');
        cel.alignment = { vertical: 'middle', horizontal: c.al || 'left', wrapText: true };
        cel.border = { right: { style: 'thin', color: { argb: 'FF1A5276' } } };
    });
    ws.getRow(FILA_CAB).height = 30;

    var totFin = 0, totGas = 0, hayFin = false, hayGas = false;
    INFORME.filas.forEach(function (f, k) {
        var r = FILA_CAB + 1 + k, alto = 1;
        f.forEach(function (v, i) {
            var cel = ws.getCell(r, i + 1);
            cel.value = (v === '' ? null : v);
            cel.font = { size: 9, bold: i === 1 };
            cel.alignment = { vertical: 'top', wrapText: true, horizontal: COLS[i].al || 'left' };
            cel.border = { bottom: { style: 'thin', color: { argb: 'FFDEE2E6' } } };
            if (COLS[i].num) cel.numFmt = '#,##0.00';
            if (k % 2 === 1) cel.fill = relleno('F8F9FA');
            if (typeof v === 'string') alto = Math.max(alto, lineas(v, COLS[i].w));
        });
        if (f[9] !== null)  { totFin += f[9];  hayFin = true; }
        if (f[10] !== null) { totGas += f[10]; hayGas = true; }
        totFin = Math.round(totFin * 100) / 100;
        totGas = Math.round(totGas * 100) / 100;
        ws.getRow(r).height = Math.min(409, alto * 12 + 4);
    });

    var rt = FILA_CAB + 1 + INFORME.filas.length;
    ws.mergeCells(rt, 1, rt, ULT - 2);
    ws.getCell(rt, 1).value = 'Total general';
    ws.getCell(rt, ULT - 1).value = hayFin ? totFin : null;
    ws.getCell(rt, ULT).value = hayGas ? totGas : null;
    for (var x = 1; x <= ULT; x++) {
        var c = ws.getCell(rt, x);
        c.font = { bold: true, size: 10, color: { argb: 'FF023047' } };
        c.fill = relleno('EAF0FB');
        c.border = { top: { style: 'medium', color: { argb: 'FFB8CFE8' } } };
        c.alignment = { horizontal: x === 1 ? 'left' : 'right', vertical: 'middle' };
        if (x >= ULT - 1) c.numFmt = '#,##0.00';
    }
    ws.getRow(rt).height = 20;

    ws.autoFilter = { from: { row: FILA_CAB, column: 1 }, to: { row: rt - 1, column: ULT } };
    return wb;
}

$('#btnExcel').on('click', async function () {
    var btn = this, original = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Generando...';
    try {
        if (typeof ExcelJS === 'undefined') throw new Error('No se pudo cargar la librería de Excel.');
        var buf  = await informeConstruirExcel(ExcelJS).xlsx.writeBuffer();
        var blob = new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
        var a = document.createElement('a');
        var d = new Date();
        a.href = URL.createObjectURL(blob);
        a.download = 'inversion-por-instrumento-' + d.getFullYear() + String(d.getMonth() + 1).padStart(2, '0') + String(d.getDate()).padStart(2, '0') + '.xlsx';
        document.body.appendChild(a);
        a.click();
        setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
    } catch (e) {
        console.error(e);
        $.alert({ title: 'Error', content: 'No se pudo generar el Excel. ' + $('<div>').text(e.message || '').html(), type: 'red', typeAnimated: true });
    } finally {
        btn.disabled = false;
        btn.innerHTML = original;
    }
});
</script>
<?php endif; ?>
</body>
</html>
