<?php
// ************************************************************
// Autor: Marcelo Jiménez
// Fulltrust Software
// https://www.fulltrust.net
// Fecha última actualización: 2026-11-23
// ************************************************************
?>
<?php
//error_reporting(E_ALL);
//ini_set('display_errors', '1');

@session_start();
include("../conf/db.php");
include('functions.php');


if (!isset($_GET['aid']) || !is_numeric($_GET['aid'])) {
    die('ID de brecha no válido');
}

$aid      = (int) $_GET['aid'];
$es_nuevo = ($aid === 0);

// Perfiles que pueden crear, editar y eliminar brechas (mismo valor en api/api_brechas.php)
$PERFILES_EDICION = ['ADMINISTRADOR'];
$puede_editar     = in_array($_SESSION['usuarios_profile'] ?? '', $PERFILES_EDICION, true);

if ($es_nuevo && !$puede_editar) {
    die('No tiene permisos para crear brechas.');
}
$solo_lectura = !$puede_editar;


// -----------------------------------------------------
// Helpers de presentación
// -----------------------------------------------------
function h($v) {
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

// Título de grupo de datos
function seccion($icono, $titulo) {
    echo '<div style="height:34px; clear:both"></div>
<div class="row"><div class="col-12">
<div class="ficha-seccion">
  <span class="ficha-seccion-icono"><i class="' . $icono . '"></i></span>
  <span class="ficha-seccion-titulo">' . $titulo . '</span>
</div>
</div></div>';
}

// Input de texto. $o: type, datalist, class, placeholder, maxlength, col, attrs
function campo($row, $name, $label, $ayuda = '', $o = []) {
    $type  = $o['type'] ?? 'text';
    $class = 'form-control' . (!empty($o['class']) ? ' ' . $o['class'] : '');
    $valor = $o['value'] ?? ($row[$name] ?? '');
    $col   = $o['col'] ?? 'col-md-6';

    echo '<div class="' . $col . '"><div class="form-group">';
    echo '<label for="' . $name . '">' . $label . '</label>';
    echo '<input type="' . $type . '" class="' . $class . '" id="' . $name . '" name="' . $name . '" value="' . h($valor) . '"';
    if (!empty($o['datalist']))    echo ' list="dl_' . $o['datalist'] . '" autocomplete="off"';
    if (!empty($o['placeholder'])) echo ' placeholder="' . h($o['placeholder']) . '"';
    if (!empty($o['maxlength']))   echo ' maxlength="' . (int) $o['maxlength'] . '"';
    if (!empty($o['attrs']))       echo ' ' . $o['attrs'];
    echo '>';
    if (!empty($o['preview']))     echo '<div class="valor-preview" id="prev_' . $name . '"></div>';
    if ($ayuda !== '') echo '<small class="text-muted">' . $ayuda . '</small>';
    echo '</div></div>';
}

// Textarea
function campo_area($row, $name, $label, $ayuda = '', $rows = 3, $col = 'col-12', $preview = false) {
    echo '<div class="' . $col . '"><div class="form-group">';
    echo '<label for="' . $name . '">' . $label . '</label>';
    echo '<textarea class="form-control" id="' . $name . '" name="' . $name . '" rows="' . $rows . '">' . h($row[$name] ?? '') . '</textarea>';
    if ($preview) echo '<div class="valor-preview" id="prev_' . $name . '"></div>';
    if ($ayuda !== '') echo '<small class="text-muted">' . $ayuda . '</small>';
    echo '</div></div>';
}

// Datalist con los valores ya usados en una columna (+ valores fijos)
function datalist($db, $id, $columna, array $extra = []) {
    $valores = $extra;
    $r = $db->query("SELECT DISTINCT $columna AS v FROM brechas WHERE $columna IS NOT NULL AND $columna <> '' ORDER BY $columna");
    if ($r) while ($x = $r->fetch_assoc()) $valores[] = $x['v'];
    $valores = array_unique($valores);
    natcasesort($valores);
    echo '<datalist id="dl_' . $id . '">';
    foreach ($valores as $v) echo '<option value="' . h($v) . '">';
    echo '</datalist>';
}


// -----------------------------------------------------
// Datos de la brecha
// -----------------------------------------------------
$db->query("set names utf8mb4");

$row = [];
if (!$es_nuevo) {
    $stmt = $db->prepare("SELECT * FROM brechas WHERE aid = ?");
    $stmt->bind_param('i', $aid);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if (!$row) {
        die('La brecha no existe.');
    }
}

// Fecha de medición t: selector de fecha si está vacía o viene como AAAA-MM-DD; si no, texto libre
$fecha_t      = (string) ($row['fecha_medicion_t'] ?? '');
$fecha_t_tipo = ($fecha_t === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha_t)) ? 'date' : 'text';

// Valores de referencia de la planilla
$CAT_CARACTER = ['Referencia propuesta', 'Condición propuesta', 'Comparador regional', 'Sin umbral definido'];
$CAT_UNIDADES = ['% (brecha en pp)', 'Descripción cualitativa', 'm²/habitante', 'kg/habitante/año', 'kg/habitante/mes',
                 'Fallecidos / 100.000 hab.', 'Categoría temporal', 'Ordinal IDDT'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo $es_nuevo ? 'Nueva brecha' : h($row['variable'] ?? 'Brecha'); ?></title>

<link rel="icon" type="image/png" href="../favicon.png">
<script src="js/jquery-3.5.1.min.js"></script>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/jquery-confirm/3.3.2/jquery-confirm.min.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery-confirm/3.3.2/jquery-confirm.min.js"></script>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.2/css/all.min.css">

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">

<link rel="stylesheet" type="text/css" href="css/styles.css"/>

<script src="js/brechas_comun.js"></script>

<style>
.ficha-seccion {
    display: flex;
    align-items: center;
    gap: 12px;
    background: linear-gradient(135deg, #023047 0%, #1a5276 100%);
    color: #fff;
    border-left: 6px solid #f0a500;
    border-radius: 8px;
    padding: 10px 16px;
    margin-bottom: 20px;
    box-shadow: 0 3px 10px rgba(2, 48, 71, .18);
}
.ficha-seccion-icono {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    border-radius: 50%;
    background: rgba(255, 255, 255, .18);
    font-size: 15px;
    flex-shrink: 0;
}
.ficha-seccion-titulo {
    font-size: 16px;
    font-weight: 700;
    letter-spacing: 1px;
    text-transform: uppercase;
}

/* Tarjetas de información (mismos colores que las columnas de la planilla) */
.info-card { padding: 16px 18px; border-radius: 8px; height: 100%; }
.info-card-titulo {
    font-size: 11px; color: #6c757d; font-weight: 600;
    text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px;
}
.info-card-valor   { font-size: 26px; font-weight: 700; color: #023047; line-height: 1.15; word-break: break-word; }
.info-card-valor.texto { font-size: 15px; font-weight: 600; line-height: 1.35; }
.info-card-detalle { font-size: 12px; color: #6c757d; margin-top: 6px; }
.info-card-vacio   { font-size: 15px; font-weight: 400; color: #868e96; }
.card-base   { background: #ebf0f5; border-left: 4px solid #4a8ecd; }
.card-t      { background: #fff2cc; border-left: 4px solid #e0a800; }
.card-ref    { background: #f4efe5; border-left: 4px solid #a88b55; }
.card-brecha { background: #fdecea; border-left: 4px solid #b02a37; }
.card-brecha.cero { background: #e8f5e9; border-left-color: #2e9e5b; }
.card-brecha.neg  { background: #e8f4fd; border-left-color: #1565c0; }

/* Cómo se mostrará el valor ingresado */
.valor-preview { font-size: 12px; margin-top: 4px; color: #1a5276; min-height: 18px; }
.valor-preview .etq { color: #6c757d; }
.valor-preview strong { color: #023047; }

/* Fondos de los campos, como en la planilla */
.campo-base   textarea, .campo-base input   { background-color: #f5f8fb; }
.campo-t      textarea, .campo-t input      { background-color: #fffaeb; }
.campo-ref    textarea, .campo-ref input    { background-color: #faf7f1; }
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

<?php if ($solo_lectura): ?>
<div class="alert alert-warning d-flex align-items-center mb-3" role="alert" style="border-left: 4px solid #f0ad4e;">
    <i class="fa-solid fa-eye me-2"></i>
    <span>Estás viendo esta brecha en <strong>modo lectura</strong>. Su perfil no puede modificar brechas.</span>
</div>
<?php endif; ?>

            <div class="row top-info-div">
                <div class="col">
                    <h5><?php echo $es_nuevo ? 'CREAR NUEVA BRECHA' : ($solo_lectura ? 'VER BRECHA' : 'EDITAR BRECHA'); ?></h5>
                </div>
                <div class="col text-end d-flex justify-content-end gap-2">
                    <button onclick="window.location='brechas.php'" type="button" class="btn btn-primary"><i class="fa-solid fa-chevron-left"></i>&nbsp;Volver</button>
                </div>
            </div>

            <div class="container">
            <form id="form1" name="form1" autocomplete="off">


<!-- Tarjetas: se actualizan al modificar los campos -->
<div class="row g-3 mb-2 mt-1">
    <div class="col-md-3">
        <div class="info-card card-base">
            <div class="info-card-titulo">Situación base</div>
            <div id="card_base"></div>
            <div class="info-card-detalle" id="card_base_det"></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="info-card card-t">
            <div class="info-card-titulo">Medición en el momento t</div>
            <div id="card_t"></div>
            <div class="info-card-detalle" id="card_t_det"></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="info-card card-ref">
            <div class="info-card-titulo">Referencia o condición deseada</div>
            <div id="card_ref"></div>
            <div class="info-card-detalle" id="card_ref_det"></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="info-card card-brecha" id="card_brecha_box">
            <div class="info-card-titulo">Brecha</div>
            <div id="card_brecha"></div>
            <div class="info-card-detalle" id="card_brecha_det"></div>
        </div>
    </div>
</div>


<?php
// ============================================================
// VARIABLE
// ============================================================
seccion('fas fa-bullseye', 'VARIABLE');
?>
<div class="row">
  <?php campo($row, 'variable', 'Variable', 'Nombre corto del indicador. Ej: Viviendas sin agua potable.', ['col' => 'col-md-8', 'attrs' => 'required']); ?>
  <?php campo($row, 'unidad_escala', 'Unidad / escala', 'Si empieza con "%", los valores se muestran como porcentaje.', ['col' => 'col-md-4', 'datalist' => 'unidad_escala']); ?>
</div>
<div class="row">
  <?php campo_area($row, 'definicion', 'Definición de la variable', 'Cómo se calcula o qué mide el indicador.', 3); ?>
</div>


<?php
// ============================================================
// SITUACIÓN BASE
// ============================================================
seccion('fas fa-flag', 'SITUACIÓN BASE');
?>
<div class="row campo-base">
  <?php campo_area($row, 'situacion_base', 'Situación base: medición', 'Número o descripción. Los porcentajes pueden escribirse como 31% o 0,31.', 2, 'col-md-6', true); ?>
  <?php campo($row, 'periodo_base', 'Período de la base', 'Año, período o fuente de la medición base. Ej: 2024, Encuesta Plan Maestro 2025.'); ?>
</div>


<?php
// ============================================================
// MEDICIÓN EN EL MOMENTO t
// ============================================================
seccion('fas fa-chart-line', 'MEDICIÓN EN EL MOMENTO t');
?>
<div class="row campo-t">
  <?php campo($row, 'medicion_t', 'Medición en el momento t', 'Nueva medición del indicador, en la misma unidad que la base.', ['maxlength' => 1000, 'preview' => true, 'datalist' => 'medicion_t_sugerida']); ?>
  <?php campo($row, 'fecha_medicion_t', 'Fecha de medición t', 'Fecha en que se realizó la medición.', ['type' => $fecha_t_tipo, 'maxlength' => 1000, 'value' => $fecha_t]); ?>
</div>


<?php
// ============================================================
// REFERENCIA
// ============================================================
seccion('fas fa-crosshairs', 'REFERENCIA');
?>
<div class="row campo-ref">
  <?php campo_area($row, 'referencia', 'Referencia o condición deseada', 'Valor o condición a alcanzar. Ej: 2% (comparador regional), 0, Consolidado.', 2, 'col-md-6', true); ?>
  <?php campo($row, 'caracter_referencia', 'Carácter de la referencia', 'Referencia propuesta, Condición propuesta, Comparador regional o Sin umbral definido.', ['datalist' => 'caracter_referencia']); ?>
</div>


<?php
// ============================================================
// DESCRIPCIÓN
// ============================================================
seccion('fas fa-align-left', 'DESCRIPCIÓN');
?>
<div class="row">
  <?php campo_area($row, 'descripcion', 'Descripción', 'Contexto de la brecha, fuente y antecedentes para interpretarla.', 4); ?>
</div>


<?php
datalist($db, 'unidad_escala',       'unidad_escala',       $CAT_UNIDADES);
datalist($db, 'caracter_referencia', 'caracter_referencia', $CAT_CARACTER);
?>
<!-- Sugerencias para el nivel IDDT (se usan cuando la unidad es "Ordinal IDDT") -->
<datalist id="dl_medicion_t_sugerida"></datalist>


<input name="aid"   type="hidden" id="aid"   value="<?php echo $es_nuevo ? 0 : (int) $row['aid']; ?>" />
<input name="task"  type="hidden" id="task"  value="<?php echo $es_nuevo ? 'insert' : 'update'; ?>" />
<input name="token" type="hidden" id="token" value="<?php echo session_id(); ?>" />


<?php if ($puede_editar) { ?>
<div class="row top-info-div">
  <div class="col" style="text-align:center">
    <div style="height:50px; clear:both"></div>
    <?php if (!$es_nuevo) { ?>
    <button id="btdelete" type="button" class="btn btn-danger"><i class="fa-regular fa-trash-can"></i>&nbsp;Eliminar brecha</button>
    <?php } ?>
  </div>
  <div class="col" style="text-align:center">
    <div style="height:50px; clear:both"></div>
    <button id="btsend" onclick="guardar();" type="button" class="btn btn-primary"><i class="fa-regular fa-floppy-disk"></i>&nbsp;Guardar cambios</button>
  </div>
</div>
<?php } ?>

</form>

<div style="height:60px"></div>

            </div><!-- /container -->
        </div>
    </div>
</div>

<?php include("footer.php");?>

<script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.6/dist/umd/popper.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.min.js"></script>
<script src="app.js"></script>

<script>
var SOLO_LECTURA = <?php echo $solo_lectura ? 'true' : 'false'; ?>;
var NIVELES_IDDT = ['Incipiente', 'Exploración', 'Crecimiento', 'Expansión', 'Consolidado'];

// ============================================================
// Tarjetas y vista previa de los valores (se actualizan al escribir)
// ============================================================
function valorTarjeta(sel, v, unidad) {
    var $c = $(sel);
    v = $.trim(v || '');
    if (v === '') {
        $c.attr('class', 'info-card-vacio').text('Sin dato');
        return;
    }
    var esNum = BrechasFmt.num(v) !== null;
    $c.attr('class', 'info-card-valor' + (esNum ? '' : ' texto')).text(BrechasFmt.fmt(v, unidad));
}

function previa(id, unidad) {
    var v = $.trim($('#' + id).val() || '');
    var $p = $('#prev_' + id);
    if (!$p.length) return;
    if (v === '') { $p.html(''); return; }
    if (BrechasFmt.num(v) === null) {
        $p.html('<span class="etq">Se guardará como texto.</span>');
    } else {
        $p.html('<span class="etq">Se mostrará como </span><strong>' + BrechasFmt.escH(BrechasFmt.fmt(v, unidad)) + '</strong>');
    }
}

function actualizarTarjetas() {
    var u    = $.trim($('#unidad_escala').val());
    var base = $('#situacion_base').val();
    var t    = $('#medicion_t').val();
    var ref  = $('#referencia').val();

    valorTarjeta('#card_base', base, u);
    $('#card_base_det').text($.trim($('#periodo_base').val()));

    valorTarjeta('#card_t', t, u);
    var f = $.trim($('#fecha_medicion_t').val());
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(f);
    $('#card_t_det').text(m ? m[3] + '-' + m[2] + '-' + m[1] : f);

    valorTarjeta('#card_ref', ref, u);
    $('#card_ref_det').text($.trim($('#caracter_referencia').val()));

    // Brecha vigente: medición t si existe, si no la base
    var usaT = $.trim(t || '') !== '';
    var b    = BrechasFmt.brecha(usaT ? t : base, ref, u);
    var $box = $('#card_brecha_box').removeClass('cero neg');
    if (b) {
        $('#card_brecha').attr('class', 'info-card-valor').text(b.texto);
        $('#card_brecha_det').text(usaT ? 'Medición t menos referencia' : 'Situación base menos referencia');
        if (b.valor === 0) $box.addClass('cero'); else if (b.valor < 0) $box.addClass('neg');
    } else {
        $('#card_brecha').attr('class', 'info-card-vacio').text('No calculable');
        $('#card_brecha_det').text('Requiere medición y referencia numéricas.');
    }

    ['situacion_base', 'medicion_t', 'referencia'].forEach(function (id) { previa(id, u); });

    // Nivel IDDT: sugerir los niveles de la escala SERNATUR en "Medición en el momento t"
    var $dl = $('#dl_medicion_t_sugerida').empty();
    if (/IDDT/i.test(u)) NIVELES_IDDT.forEach(function (n) { $dl.append($('<option>').val(n)); });
}


// ============================================================
// Inicialización
// ============================================================
$(document).ready(function () {

    $('#form1').on('input change', 'input, textarea', actualizarTarjetas);
    actualizarTarjetas();

    if (SOLO_LECTURA) {
        $('#form1 input, #form1 select, #form1 textarea').not('[type=hidden]').prop('disabled', true);
        return;
    }

    // Enter en un input no envía el formulario (se guarda con el botón)
    $('#form1').on('keydown', 'input', function (e) {
        if (e.key === 'Enter') e.preventDefault();
    });

    $('form#form1').on('submit', function (e) {
        e.preventDefault();

        if ($.trim($('#variable').val()) === '') {
            $.alert({ title: 'Atención', content: 'Ingrese el nombre de la variable.', type: 'orange' });
            return;
        }

        $.ajax({
            type: "POST",
            url: "api/api_brechas.php",
            data: $('#form1').serialize(),
            dataType: 'json',
            success: function (r) {
                if (!r || !r.ok) {
                    $.alert({ title: 'Atención', content: BrechasFmt.escH((r && r.mensaje) || 'No se pudieron guardar los datos.'), type: 'orange' });
                    return;
                }
                guardando = true;
                $.confirm({
                    title: 'Éxito',
                    content: 'Los datos se guardaron correctamente',
                    type: 'green',
                    typeAnimated: true,
                    buttons: {
                        ok: {
                            text: 'Aceptar',
                            btnClass: 'btn-green',
                            action: function () {
                                window.location = 'brechas_editar.php?aid=' + r.id;
                            }
                        }
                    }
                });
            },
            error: function (xhr) {
                var msg = (xhr.responseJSON && xhr.responseJSON.mensaje) || (xhr.responseText || '').substring(0, 300);
                $.confirm({
                    title: 'Error',
                    content: 'No se pudieron guardar los datos.' + (msg ? '<br><small>' + BrechasFmt.escH(msg) + '</small>' : ''),
                    type: 'red',
                    typeAnimated: true,
                    buttons: { ok: { text: 'Aceptar', btnClass: 'btn-red' } }
                });
            },
            beforeSend: function () {
                $('.fa-floppy-disk').addClass('spin-icon');
                $('#btsend').prop('disabled', true);
            },
            complete: function () {
                $('.fa-floppy-disk').removeClass('spin-icon');
                $('#btsend').prop('disabled', false);
            }
        });
    });

    $("#btdelete").on('click', function () {
        $.confirm({
            title: 'Confirmar eliminación',
            content: '¿Está seguro que desea eliminar esta brecha?<br><strong>Esta acción no se puede deshacer.</strong>',
            type: 'red',
            typeAnimated: true,
            buttons: {
                eliminar: { text: 'Sí, eliminar', btnClass: 'btn-red', action: function () { eliminar(); } },
                cancelar: { text: 'Cancelar', action: function () {} }
            }
        });
    });
});


// ============================================================
// Guardar / eliminar
// ============================================================
var formularioModificado = false;
var guardando = false;

function guardar() {
    $.confirm({
        title: '¡Atención!',
        content: '¿Está seguro que desea guardar los cambios?',
        type: 'blue',
        typeAnimated: true,
        buttons: {
            confirmar: { text: 'Sí, guardar', btnClass: 'btn-blue', action: function () { $("#form1").submit(); } },
            cancelar:  { text: 'Cancelar', action: function () {} }
        }
    });
}

function eliminar() {
    $.ajax({
        type: "POST",
        url: "api/api_brechas.php",
        data: { task: 'delete', aid: $('#aid').val(), token: $('#token').val() },
        dataType: 'json',
        success: function (r) {
            if (!r || !r.ok) {
                $.alert({ title: 'Atención', content: BrechasFmt.escH((r && r.mensaje) || 'No se pudo eliminar la brecha.'), type: 'orange' });
                return;
            }
            guardando = true;
            $.confirm({
                title: 'Eliminada',
                content: 'La brecha ha sido eliminada correctamente',
                type: 'green',
                typeAnimated: true,
                buttons: {
                    ok: { text: 'Aceptar', btnClass: 'btn-green', action: function () { window.location = 'brechas.php'; } }
                }
            });
        },
        error: function (xhr) {
            var msg = (xhr.responseJSON && xhr.responseJSON.mensaje) || 'No se pudo eliminar la brecha. Por favor, intente nuevamente.';
            $.confirm({
                title: 'Error',
                content: BrechasFmt.escH(msg),
                type: 'red',
                typeAnimated: true,
                buttons: { ok: { text: 'Aceptar', btnClass: 'btn-red' } }
            });
        },
        beforeSend: function () {
            $('.fa-trash-can').addClass('spin-icon');
            $('#btdelete').prop('disabled', true);
        },
        complete: function () {
            $('.fa-trash-can').removeClass('spin-icon');
            $('#btdelete').prop('disabled', false);
        }
    });
}

<?php if (!$solo_lectura): ?>
// Advertencia de cambios no guardados
$('#form1').on('change input', 'input, textarea', function () { formularioModificado = true; });
window.addEventListener('beforeunload', function (e) {
    if (formularioModificado && !guardando) {
        e.preventDefault();
        e.returnValue = '';
    }
});
<?php endif; ?>
</script>

</body>
</html>
