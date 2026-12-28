<?php
// ************************************************************
// Autor: Marcelo Jiménez
// Fulltrust Software
// https://www.fulltrust.net
// Fecha última actualización: 2026-12-21
// ************************************************************
?>
<?php
//error_reporting(E_ALL);
//ini_set('display_errors', '1');

@session_start();
include("../conf/db.php");
include('functions.php');
require_once __DIR__ . '/api/inc_acciones_archivos.php';


if (!isset($_GET['proyectos_id'], $_GET['acciones_id']) || !is_numeric($_GET['proyectos_id']) || !is_numeric($_GET['acciones_id'])) {
    die('Parámetros no válidos');
}

$proyectos_id = (int) $_GET['proyectos_id'];
$acciones_id  = (int) $_GET['acciones_id'];
$es_nueva     = ($acciones_id === 0);

function h($v) {
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}


// -----------------------------------------------------
// Iniciativa
// -----------------------------------------------------
$stmt = $db->prepare("SELECT id, codigo, nombre_iniciativa, n_inst FROM proyectos WHERE id = ?");
$stmt->bind_param('i', $proyectos_id);
$stmt->execute();
$pro = $stmt->get_result()->fetch_assoc();
if (!$pro) {
    die('La iniciativa no existe.');
}
$codigo = trim((string) $pro['codigo']);
if ($codigo === '') {
    die('La iniciativa no tiene código. Asígnele uno antes de registrar acciones.');
}


// -----------------------------------------------------
// Acción (debe pertenecer a la iniciativa)
// -----------------------------------------------------
// Estados posibles de una acción
$ESTADOS_ACCION = ['Programada', 'En proceso', 'Realizada'];

// Etapas de la matriz de ruta crítica (misma lista que api_acciones.php)
$ETAPAS_ACCION = ['Idea', 'Perfil', 'Prefactibilidad - Factibilidad', 'Diseño', 'Ejecución'];

$acc = [
    'codigo_accion' => '', 'etapa' => '', 'nombre_accion' => '', 'resultado_esperado' => '', 'verificador' => '',
    'responsable' => '', 'actores' => '', 'inicio' => '', 'duracion_meses' => '', 'fin' => '', 'fin_bloque' => '',
    'estado' => 'Programada',
];
if (!$es_nueva) {
    $stmt = $db->prepare("SELECT * FROM acciones WHERE id = ? AND codigo_iniciativa = ?");
    $stmt->bind_param('is', $acciones_id, $codigo);
    $stmt->execute();
    $acc = $stmt->get_result()->fetch_assoc();
    if (!$acc) {
        die('La acción no existe o no pertenece a esta iniciativa.');
    }
}


// -----------------------------------------------------
// Permisos (mismo criterio que la ficha: ADMINISTRADOR, o ÁREA con el instrumento asignado)
// -----------------------------------------------------
$perfil_usuario = $_SESSION['usuarios_profile'] ?? '';
$user_id_areas  = (int) ($_SESSION["net_fulltrust_fas_id"] ?? 0);

$puede_editar = false;
if ($perfil_usuario === 'ADMINISTRADOR') {
    $puede_editar = true;
} elseif ($perfil_usuario === 'ÁREA') {
    $n_inst = (int) $pro['n_inst'];
    $r = $db->query("SELECT COUNT(*) AS c FROM usuarios_areas WHERE usuarios_id = $user_id_areas AND instrumentos_id = $n_inst");
    $puede_editar = $r && (int) $r->fetch_assoc()['c'] > 0;
}
$solo_lectura = !$puede_editar;

if ($es_nueva && $solo_lectura) {
    die('No tiene permisos para crear acciones en esta iniciativa.');
}

// Responsables ya usados (sugerencias)
$r_resp = $db->query("SELECT DISTINCT responsable FROM acciones WHERE responsable IS NOT NULL AND responsable <> '' ORDER BY responsable");
$responsables = $r_resp ? $r_resp->fetch_all(MYSQLI_ASSOC) : [];

$url_volver = 'proyectos_editar.php?proyectos_id=' . (int) $pro['id'] . '#acciones';
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo $es_nueva ? 'Nueva acción' : 'Editar acción'; ?></title>

<link rel="icon" type="image/png" href="../favicon.png">
<script src="js/jquery-3.5.1.min.js"></script>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/jquery-confirm/3.3.2/jquery-confirm.min.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery-confirm/3.3.2/jquery-confirm.min.js"></script>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.2/css/all.min.css">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" type="text/css" href="css/styles.css"/>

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
    display: inline-flex; align-items: center; justify-content: center;
    width: 34px; height: 34px; border-radius: 50%;
    background: rgba(255, 255, 255, .18); font-size: 15px; flex-shrink: 0;
}
.ficha-seccion-titulo { font-size: 16px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase; }
.iniciativa-ref {
    background: #f4f8fc; border: 1px solid #d6e3f0; border-radius: 10px;
    padding: 12px 16px; margin-bottom: 24px; font-size: 14px; color: #495057;
}
.iniciativa-ref strong { color: #023047; }
.arch-zona {
    border: 2px dashed #b8cfe8; border-radius: 10px; background: #f4f8fc;
    padding: 18px; margin-bottom: 16px; text-align: center; font-size: 14px; color: #495057;
}
.arch-zona.activa { background: #dcebfa; border-color: #1a5276; }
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
    <span>Estás viendo esta acción en <strong>modo lectura</strong>.</span>
</div>
<?php endif; ?>

            <div class="row top-info-div">
                <div class="col">
                    <h5><?php echo $es_nueva ? 'CREAR NUEVA ACCIÓN' : 'EDITAR ACCIÓN'; ?></h5>
                </div>
                <div class="col text-end">
                    <button onclick="window.location='<?php echo h($url_volver); ?>'" type="button" class="btn btn-primary"><i class="fa-solid fa-chevron-left"></i>&nbsp;Volver</button>
                </div>
            </div>

            <div class="container">
            <form id="form1" name="form1" autocomplete="off">

<div style="height:20px"></div>
<div class="iniciativa-ref">
  <i class="fa-solid fa-lightbulb"></i>&nbsp;Iniciativa <strong><?php echo h($codigo); ?></strong>: <?php echo h($pro['nombre_iniciativa']); ?>
</div>

<div class="ficha-seccion">
  <span class="ficha-seccion-icono"><i class="fa-solid fa-list-check"></i></span>
  <span class="ficha-seccion-titulo">Acción de la ruta crítica</span>
</div>

<div class="row">
  <div class="col-md-3">
    <div class="form-group">
      <label for="codigo_accion">ID acción</label>
      <input type="text" class="form-control" id="codigo_accion" name="codigo_accion" maxlength="20" value="<?php echo h($acc['codigo_accion']); ?>" placeholder="<?php echo $es_nueva ? 'Automático' : ''; ?>">
      <small class="text-muted"><?php echo $es_nueva ? 'Si se deja vacío, se asigna el siguiente.' : 'Código único. Ej: ' . h($codigo) . '-A01.'; ?></small>
    </div>
  </div>
  <div class="col-md-5">
    <div class="form-group">
      <label for="etapa">Etapa</label>
      <select class="form-select" id="etapa" name="etapa">
        <option value="">Seleccione...</option>
        <?php
        $etapa_actual = (string) ($acc['etapa'] ?? '');
        foreach ($ETAPAS_ACCION as $e) {
            echo '<option value="' . h($e) . '"' . ($e === $etapa_actual ? ' selected' : '') . '>' . h($e) . '</option>';
        }
        // Valor que no está en la lista: se muestra para no perderlo
        if ($etapa_actual !== '' && !in_array($etapa_actual, $ETAPAS_ACCION, true)) {
            echo '<option value="' . h($etapa_actual) . '" selected>' . h($etapa_actual) . '</option>';
        }
        ?>
      </select>
      <small class="text-muted">Etapa del proyecto a la que corresponde la acción.</small>
    </div>
  </div>
  <div class="col-md-4">
    <div class="form-group">
      <label for="estado">Estado</label>
      <select class="form-select" id="estado" name="estado">
        <option value="">Seleccione...</option>
        <?php
        $estado_actual = (string) ($acc['estado'] ?? '');
        foreach ($ESTADOS_ACCION as $e) {
            echo '<option value="' . h($e) . '"' . ($e === $estado_actual ? ' selected' : '') . '>' . h($e) . '</option>';
        }
        // Valor antiguo que ya no está en la lista: se muestra para no perderlo
        if ($estado_actual !== '' && !in_array($estado_actual, $ESTADOS_ACCION, true)) {
            echo '<option value="' . h($estado_actual) . '" selected>' . h($estado_actual) . '</option>';
        }
        ?>
      </select>
      <small class="text-muted">Situación actual de la acción.</small>
    </div>
  </div>
</div>

<div class="row">
  <div class="col-12">
    <div class="form-group">
      <label for="nombre_accion">Acción a realizar</label>
      <textarea class="form-control" id="nombre_accion" name="nombre_accion" rows="3" maxlength="500"><?php echo h($acc['nombre_accion']); ?></textarea>
      <small class="text-muted">Máximo 500 caracteres (<span id="nombre_cnt">0</span>/500).</small>
    </div>
  </div>
</div>

<div class="row">
  <div class="col-md-6">
    <div class="form-group">
      <label for="resultado_esperado">Resultado / hito esperado</label>
      <textarea class="form-control" id="resultado_esperado" name="resultado_esperado" rows="3" maxlength="255"><?php echo h($acc['resultado_esperado']); ?></textarea>
      <small class="text-muted">Qué se logra al completar la acción.</small>
    </div>
  </div>
  <div class="col-md-6">
    <div class="form-group">
      <label for="verificador">Verificador</label>
      <textarea class="form-control" id="verificador" name="verificador" rows="3" maxlength="255"><?php echo h($acc['verificador']); ?></textarea>
      <small class="text-muted">Documento o medio que acredita el resultado. Ej: acta, informe, ficha.</small>
    </div>
  </div>
</div>

<div class="row">
  <div class="col-md-6">
    <div class="form-group">
      <label for="responsable">Responsable</label>
      <input type="text" class="form-control" id="responsable" name="responsable" maxlength="255" list="dl_responsable" value="<?php echo h($acc['responsable']); ?>">
      <datalist id="dl_responsable">
        <?php foreach ($responsables as $x): ?><option value="<?php echo h($x['responsable']); ?>"><?php endforeach; ?>
      </datalist>
      <small class="text-muted">Institución o unidad a cargo de la acción.</small>
    </div>
  </div>
  <div class="col-md-6">
    <div class="form-group">
      <label for="actores">Actores a coordinar</label>
      <input type="text" class="form-control" id="actores" name="actores" maxlength="255" value="<?php echo h($acc['actores']); ?>">
      <small class="text-muted">Separados por punto y coma. Ej: GORE; Municipalidad; SERNATUR.</small>
    </div>
  </div>
</div>

<div class="row">
  <div class="col-md-3">
    <div class="form-group">
      <label for="inicio">Inicio</label>
      <input type="date" class="form-control" id="inicio" name="inicio" value="<?php echo h($acc['inicio']); ?>">
      <small class="text-muted">Fecha de inicio. Define el orden en la lista.</small>
    </div>
  </div>
  <div class="col-md-3">
    <div class="form-group">
      <label for="duracion_meses">Duración (meses)</label>
      <input type="number" class="form-control" id="duracion_meses" name="duracion_meses" min="1" max="600" step="1" value="<?php echo h($acc['duracion_meses']); ?>">
      <small class="text-muted">Al cambiarla se recalcula el fin.</small>
    </div>
  </div>
  <div class="col-md-3">
    <div class="form-group">
      <label for="fin">Fin</label>
      <input type="date" class="form-control" id="fin" name="fin" value="<?php echo h($acc['fin']); ?>">
      <small class="text-muted">Al cambiarlo se recalcula la duración.</small>
    </div>
  </div>
  <div class="col-md-3">
    <div class="form-group">
      <label for="fin_bloque">Fin del bloque</label>
      <input type="date" class="form-control" id="fin_bloque" name="fin_bloque" value="<?php echo h($acc['fin_bloque']); ?>">
      <small class="text-muted">Término del grupo de acciones simultáneas.</small>
    </div>
  </div>
</div>

<div style="height:14px"></div>
<div class="ficha-seccion">
  <span class="ficha-seccion-icono"><i class="fa-solid fa-paperclip"></i></span>
  <span class="ficha-seccion-titulo">Archivos de respaldo</span>
</div>
<?php if ($es_nueva): ?>
<p class="text-muted"><i class="fa-solid fa-circle-info"></i>&nbsp;Podrá adjuntar archivos después de guardar la acción.</p>
<?php else: ?>
<p class="text-muted" style="font-size:14px">Documentos e imágenes que respaldan el verificador.<?php if (!$solo_lectura): ?> Se guardan de inmediato, sin presionar "Guardar cambios".<?php endif; ?></p>
<?php if (!$solo_lectura): ?>
<div id="archZona" class="arch-zona">
  <input type="file" id="archInput" multiple accept="<?php echo h('.' . implode(',.', array_keys(ACC_ARCH_TIPOS))); ?>" style="display:none">
  <button type="button" id="archBoton" class="btn btn-primary btn-sm"><i class="fa-solid fa-upload"></i>&nbsp;Seleccionar archivos</button>
  <span>o arrástrelos aquí</span>
  <small class="text-muted d-block mt-2">PDF, Word, Excel, PowerPoint, imágenes, CSV, TXT o ZIP. Máximo <?php echo h(acc_arch_mb(acc_arch_limite())); ?> por archivo.</small>
  <div id="archProgreso" class="mt-2" role="status" style="display:none"></div>
</div>
<?php endif; ?>
<div class="table-responsive">
<table class="table table-hover align-middle">
  <thead>
    <tr class="table-primary">
      <th scope="col">ARCHIVO</th>
      <th scope="col" class="text-end" style="width:110px">TAMAÑO</th>
      <th scope="col" class="text-center" style="width:150px">SUBIDO</th>
      <th scope="col" class="text-center" style="width:120px">OPCIONES</th>
    </tr>
  </thead>
  <tbody id="archBody"><tr><td colspan="4" class="text-muted">Cargando...</td></tr></tbody>
</table>
</div>
<?php endif; ?>

<input type="hidden" name="proyectos_id" value="<?php echo (int) $pro['id']; ?>">
<input type="hidden" name="acciones_id" id="acciones_id" value="<?php echo (int) $acciones_id; ?>">
<input type="hidden" name="task" value="save">
<input type="hidden" name="token" id="token" value="<?php echo h(session_id()); ?>">

<?php if (!$solo_lectura): ?>
<div class="row top-info-div">
  <div class="col" style="text-align:center">
    <div style="height:50px; clear:both"></div>
    <?php if (!$es_nueva): ?>
    <button id="btdelete" type="button" class="btn btn-danger"><i class="fa-regular fa-trash-can"></i>&nbsp;Eliminar acción</button>
    <?php endif; ?>
  </div>
  <div class="col" style="text-align:center">
    <div style="height:50px; clear:both"></div>
    <button id="btsend" type="button" class="btn btn-primary"><i class="fa-regular fa-floppy-disk"></i>&nbsp;Guardar cambios</button>
  </div>
</div>
<?php endif; ?>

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
var URL_VOLVER = <?php echo json_encode($url_volver); ?>;

function aviso(titulo, texto, tipo) {
    $.alert({ title: titulo, content: texto, type: tipo || 'red', typeAnimated: true });
}

// ---------- Fechas: fin = inicio + duración - 1 día (igual que la planilla)
function isoFecha(d) {
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
}

function calcularFin(ini, meses) {
    var a = new Date(ini + 'T00:00:00');
    var dia = a.getDate();
    var b = new Date(a.getFullYear(), a.getMonth() + meses, 1);
    var ultimo = new Date(b.getFullYear(), b.getMonth() + 1, 0).getDate();
    b.setDate(Math.min(dia, ultimo));
    b.setDate(b.getDate() - 1);
    return isoFecha(b);
}

// Meses entre inicio y fin (mínimo 1), o '' si no se puede calcular
function calcularDuracion(ini, fin) {
    if (!ini || !fin || fin < ini) return '';
    var a = new Date(ini + 'T00:00:00'), b = new Date(fin + 'T00:00:00');
    b.setDate(b.getDate() + 1);
    var meses = (b.getFullYear() - a.getFullYear()) * 12 + (b.getMonth() - a.getMonth()) + (b.getDate() < a.getDate() ? -1 : 0);
    return Math.max(1, meses);
}

// El fin del bloque acompaña al fin mientras sean iguales, o si queda antes que él
var finAnterior = '';
function sincronizarBloque() {
    var fin = $('#fin').val(), bloque = $('#fin_bloque').val();
    if (fin && (bloque === '' || bloque === finAnterior || bloque < fin)) $('#fin_bloque').val(fin);
    finAnterior = fin;
}

function alCambiarInicioODuracion() {
    var ini = $('#inicio').val(), meses = parseInt($('#duracion_meses').val(), 10);
    if (!ini) return;
    if (meses >= 1 && meses <= 600) $('#fin').val(calcularFin(ini, meses));
    else if ($('#duracion_meses').val() === '') $('#duracion_meses').val(calcularDuracion(ini, $('#fin').val()));
    sincronizarBloque();
}

function alCambiarFin() {
    var ini = $('#inicio').val(), fin = $('#fin').val();
    if (ini && fin) $('#duracion_meses').val(calcularDuracion(ini, fin));
    sincronizarBloque();
}

function actualizarContador() {
    $('#nombre_cnt').text($('#nombre_accion').val().length);
}

$(document).ready(function () {

    finAnterior = $('#fin').val();
    $('#inicio, #duracion_meses').on('change', alCambiarInicioODuracion);
    $('#fin').on('change', alCambiarFin);
    $('#nombre_accion').on('input', actualizarContador);
    actualizarContador();

<?php if ($solo_lectura): ?>
    $('#form1 input, #form1 textarea, #form1 select').prop('disabled', true);
<?php else: ?>
    var modificado = false, saliendo = false;
    $('#form1').find('input, textarea, select').not('#archInput').on('change input', function () { modificado = true; });
    window.addEventListener('beforeunload', function (e) {
        if (modificado && !saliendo) { e.preventDefault(); e.returnValue = ''; }
    });

    $('#btsend').on('click', function () {
        var nombre = $.trim($('#nombre_accion').val());
        var ini = $('#inicio').val(), fin = $('#fin').val();
        if (nombre === '')             { aviso('Atención', 'Ingrese el nombre de la acción.'); return; }
        if ($('#estado').val() === '') { aviso('Atención', 'Seleccione el estado de la acción.'); return; }
        if (ini && fin && fin < ini)   { aviso('Atención', 'La fecha de fin no puede ser anterior a la de inicio.'); return; }
        var bloque = $('#fin_bloque').val();
        if (fin && bloque && bloque < fin) { aviso('Atención', 'El fin del bloque no puede ser anterior al fin de la acción.'); return; }

        var $b = $(this).prop('disabled', true);
        $('.fa-floppy-disk').addClass('spin-icon');

        $.post('api/api_acciones.php', $('#form1').serialize(), function (r) {
            if (r && r.ok) {
                saliendo = true;
                $.confirm({
                    title: 'Éxito', content: 'La acción se guardó correctamente', type: 'green', typeAnimated: true,
                    buttons: {
<?php if ($es_nueva): ?>
                        adjuntar: { text: 'Adjuntar archivos', action: function () { window.location = 'acciones_editar.php?proyectos_id=<?php echo (int) $pro['id']; ?>&acciones_id=' + r.id; } },
<?php endif; ?>
                        ok: { text: 'Aceptar', btnClass: 'btn-green', action: function () { window.location = URL_VOLVER; } }
                    }
                });
            } else {
                aviso('Atención', (r && r.mensaje) || 'No se pudo guardar la acción.');
            }
        }, 'json').fail(function (x) {
            aviso('Error', (x.responseJSON && x.responseJSON.mensaje) || 'No se pudo guardar la acción.');
        }).always(function () {
            $b.prop('disabled', false);
            $('.fa-floppy-disk').removeClass('spin-icon');
        });
    });

    $('#btdelete').on('click', function () {
        $.confirm({
            title: 'Confirmar eliminación',
            content: '¿Está seguro que desea eliminar esta acción y sus archivos adjuntos?<br><strong>Esta acción no se puede deshacer.</strong>',
            type: 'red',
            typeAnimated: true,
            buttons: {
                eliminar: {
                    text: 'Sí, eliminar', btnClass: 'btn-red',
                    action: function () {
                        $.post('api/api_acciones.php', {
                            token: $('#token').val(), task: 'delete',
                            proyectos_id: <?php echo (int) $pro['id']; ?>, acciones_id: $('#acciones_id').val()
                        }, function (r) {
                            if (r && r.ok) { saliendo = true; window.location = URL_VOLVER; }
                            else aviso('Atención', (r && r.mensaje) || 'No se pudo eliminar la acción.');
                        }, 'json').fail(function (x) {
                            aviso('Error', (x.responseJSON && x.responseJSON.mensaje) || 'No se pudo eliminar la acción.');
                        });
                    }
                },
                cancelar: { text: 'Cancelar' }
            }
        });
    });
<?php endif; ?>
});
<?php if (!$es_nueva): ?>

// ============================================================
// Archivos de respaldo (tabla acciones_archivos, guardado inmediato)
// ============================================================
var ARCH_API      = 'api/api_acciones_archivos.php';
var ARCH_PID      = <?php echo (int) $pro['id']; ?>;
var ARCH_AID      = <?php echo (int) $acciones_id; ?>;
var ARCH_EDITABLE = <?php echo $solo_lectura ? 'false' : 'true'; ?>;
var ARCH_EXT      = <?php echo json_encode(array_keys(ACC_ARCH_TIPOS)); ?>;
var ARCH_MAX      = <?php echo acc_arch_limite(); ?>;
var ARCH_MAX_TXT  = <?php echo json_encode(acc_arch_mb(acc_arch_limite())); ?>;
var archLista     = [];
var archSubiendo  = false;

function escH(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }

function archTamano(b) {
    b = parseInt(b, 10) || 0;
    if (b < 1024) return b + ' B';
    if (b < 1048576) return Math.round(b / 1024) + ' KB';
    return (b / 1048576).toLocaleString('es-CL', { maximumFractionDigits: 1 }) + ' MB';
}

function archIcono(ext) {
    if (ext === 'pdf') return ['fa-file-pdf', '#c0392b'];
    if (/^docx?$/.test(ext)) return ['fa-file-word', '#2a5699'];
    if (/^(xlsx?|csv)$/.test(ext)) return ['fa-file-excel', '#1e7145'];
    if (/^pptx?$/.test(ext)) return ['fa-file-powerpoint', '#d04423'];
    if (/^(jpe?g|png|gif|webp)$/.test(ext)) return ['fa-file-image', '#6c4ab6'];
    if (ext === 'zip') return ['fa-file-zipper', '#8a6d3b'];
    return ['fa-file-lines', '#6c757d'];
}

function archCargar() {
    return $.getJSON(ARCH_API, { token: $('#token').val(), task: 'list', proyectos_id: ARCH_PID, acciones_id: ARCH_AID }, function (r) {
        if (!r || !r.ok) { archErrorLista(); return; }
        archLista = r.data;
        archPintar();
    }).fail(archErrorLista);
}

function archErrorLista() {
    $('#archBody').html('<tr><td colspan="4" class="text-danger">No se pudieron cargar los archivos.</td></tr>');
}

function archPintar() {
    if (!archLista.length) {
        $('#archBody').html('<tr><td colspan="4" class="text-muted">Esta acción no tiene archivos adjuntos.</td></tr>');
        return;
    }
    var html = '';
    archLista.forEach(function (f) {
        var ic = archIcono(f.extension), url = ARCH_API + '?task=download&archivos_id=' + f.id;
        html += '<tr><td style="word-break:break-word"><i class="fa-solid ' + ic[0] + ' fa-lg" style="color:' + ic[1] + '"></i>&nbsp;&nbsp;' +
            '<a href="' + url + (f.ver ? '&ver=1" target="_blank" rel="noopener"' : '"') + '>' + escH(f.nombre_original) + '</a></td>' +
            '<td class="text-end text-nowrap">' + archTamano(f.tamano) + '</td>' +
            '<td class="text-center text-nowrap">' + escH(f.fecha) + '</td>' +
            '<td class="text-center text-nowrap"><a href="' + url + '" class="btn btn-sm btn-outline-primary" title="Descargar" aria-label="Descargar"><i class="fa-solid fa-download"></i></a>' +
            (ARCH_EDITABLE ? ' <button type="button" class="btn btn-sm btn-outline-danger arch-eliminar" data-id="' + f.id + '" title="Eliminar" aria-label="Eliminar"><i class="fa-regular fa-trash-can"></i></button>' : '') +
            '</td></tr>';
    });
    $('#archBody').html(html);
}

// Sube los archivos de a uno, para no superar el límite de envío de PHP
function archSubir(files) {
    if (archSubiendo || !files.length) return;
    var cola = [], errores = [], total;
    files.forEach(function (f) {
        var ext = f.name.indexOf('.') === -1 ? '' : f.name.split('.').pop().toLowerCase();
        if (ARCH_EXT.indexOf(ext) === -1) errores.push(f.name + ': tipo de archivo no permitido.');
        else if (f.size > ARCH_MAX)       errores.push(f.name + ': supera el máximo de ' + ARCH_MAX_TXT + '.');
        else if (f.size === 0)            errores.push(f.name + ': está vacío.');
        else cola.push(f);
    });
    total = cola.length;
    archSubiendo = true;
    $('#archBoton').prop('disabled', true);

    function siguiente(i) {
        if (i >= total) {
            archSubiendo = false;
            $('#archBoton').prop('disabled', false);
            $('#archProgreso').hide().text('');
            if (total) archCargar();
            if (errores.length) aviso('Archivos no subidos', errores.map(escH).join('<br>'));
            return;
        }
        var f = cola[i], fd = new FormData();
        fd.append('token', $('#token').val());
        fd.append('task', 'upload');
        fd.append('proyectos_id', ARCH_PID);
        fd.append('acciones_id', ARCH_AID);
        fd.append('archivo', f);
        $('#archProgreso').show().text('Subiendo ' + (i + 1) + ' de ' + total + ': ' + f.name);
        $.ajax({
            type: 'POST', url: ARCH_API, data: fd, contentType: false, processData: false, dataType: 'json',
            xhr: function () {
                var x = $.ajaxSettings.xhr();
                if (x.upload) x.upload.addEventListener('progress', function (e) {
                    if (e.lengthComputable) $('#archProgreso').text('Subiendo ' + (i + 1) + ' de ' + total + ': ' + f.name + ' (' + Math.round(e.loaded * 100 / e.total) + '%)');
                });
                return x;
            }
        }).done(function (r) {
            if (!r || !r.ok) errores.push(f.name + ': ' + ((r && r.mensaje) || 'no se pudo subir.'));
        }).fail(function (x) {
            errores.push(f.name + ': ' + ((x.responseJSON && x.responseJSON.mensaje) || 'no se pudo subir.'));
        }).always(function () { siguiente(i + 1); });
    }
    siguiente(0);
}

$(document).ready(function () {
    archCargar();
    if (!ARCH_EDITABLE) return;

    $('#archBoton').on('click', function () { $('#archInput').trigger('click'); });
    $('#archInput').on('change', function () {
        var files = Array.prototype.slice.call(this.files);
        this.value = '';
        archSubir(files);
    });

    // Arrastrar y soltar. Fuera de la zona se ignora, para que el navegador no abra el archivo
    $(document).on('dragover drop', function (e) { e.preventDefault(); });
    $('#archZona').on('dragover', function () { $(this).addClass('activa'); })
        .on('dragleave drop', function () { $(this).removeClass('activa'); })
        .on('drop', function (e) { archSubir(Array.prototype.slice.call(e.originalEvent.dataTransfer.files)); });

    // Aviso si se intenta salir durante una subida
    window.addEventListener('beforeunload', function (e) {
        if (archSubiendo) { e.preventDefault(); e.returnValue = ''; }
    });

    $('#archBody').on('click', '.arch-eliminar', function () {
        var id = $(this).data('id');
        var f  = archLista.find(function (x) { return x.id == id; });
        $.confirm({
            title: 'Eliminar archivo',
            content: '¿Eliminar <strong>' + escH(f ? f.nombre_original : '') + '</strong>?<br>Esta acción no se puede deshacer.',
            type: 'red', typeAnimated: true,
            buttons: {
                eliminar: {
                    text: 'Sí, eliminar', btnClass: 'btn-red',
                    action: function () {
                        $.post(ARCH_API, { token: $('#token').val(), task: 'delete', proyectos_id: ARCH_PID, acciones_id: ARCH_AID, archivos_id: id }, function (r) {
                            if (r && r.ok) archCargar();
                            else aviso('Atención', (r && r.mensaje) || 'No se pudo eliminar el archivo.');
                        }, 'json').fail(function (x) {
                            aviso('Error', (x.responseJSON && x.responseJSON.mensaje) || 'No se pudo eliminar el archivo.');
                        });
                    }
                },
                cancelar: { text: 'Cancelar' }
            }
        });
    });
});
<?php endif; ?>
</script>
</body>
</html>
