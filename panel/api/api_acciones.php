<?php
// ************************************************************
// Autor: Marcelo Jiménez
// Fulltrust Software
// https://www.fulltrust.net
// Fecha última actualización: 2026-12-21
// ************************************************************
//
// ACCIONES DE LA RUTA CRÍTICA (tabla acciones, enlazada por acciones.codigo_iniciativa = proyectos.codigo)
//   GET  task=list    proyectos_id
//   GET  task=get     proyectos_id, acciones_id
//   POST task=save    proyectos_id, acciones_id (0 = nueva), codigo_accion (vacío al crear = siguiente),
//                     etapa, nombre_accion, resultado_esperado, verificador, responsable, actores,
//                     inicio, duracion_meses, fin, fin_bloque, estado
//   POST task=delete  proyectos_id, acciones_id
// Siempre responde JSON: { ok: true|false, mensaje?, id?, data? }
// ************************************************************

//error_reporting(E_ALL);
//ini_set('display_errors', 1);

@session_start();

include("../../conf/db.php");
require __DIR__ . '/inc_seguridad.php';
include('functions.php');
require_once __DIR__ . '/../inc_auditoria.php';
require_once __DIR__ . '/inc_acciones_archivos.php';


if (
    (!isset($_GET["token"]) || $_GET["token"] != session_id()) &&
    (!isset($_POST["token"]) || $_POST["token"] != session_id())
) {
    exit;
}

header('Content-Type: application/json; charset=utf-8');

$db->query("set names utf8mb4");

$user_id = (int) $_SESSION["net_fulltrust_fas_id"];
$perfil  = $_SESSION['usuarios_profile'];

function responder(array $r, int $http = 200): void {
    if ($http !== 200) http_response_code($http);
    echo json_encode($r, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// Fecha YYYY-MM-DD válida, o null si viene vacía. false si viene con formato inválido.
function fecha_valida($v) {
    $v = trim((string) $v);
    if ($v === '') return null;
    $d = DateTime::createFromFormat('Y-m-d', $v);
    return ($d && $d->format('Y-m-d') === $v) ? $v : false;
}


// Estados permitidos para una acción
$ESTADOS_ACCION = ['Programada', 'En proceso', 'Realizada'];

// Etapas de la matriz de ruta crítica (acciones.etapa se guarda como texto)
$ETAPAS_ACCION = ['Idea', 'Perfil', 'Prefactibilidad - Factibilidad', 'Diseño', 'Ejecución'];

// Campos que se devuelven en list y get
$CAMPOS_ACCION = 'id, codigo_iniciativa, codigo_accion, etapa, nombre_accion, resultado_esperado, verificador, responsable, actores, orden, inicio, duracion_meses, fin, fin_bloque, estado';

// Texto recortado al largo de la columna, o null si viene vacío
function texto_post(string $campo, int $max): ?string {
    $v = mb_substr(trim((string) ($_POST[$campo] ?? '')), 0, $max);
    return $v === '' ? null : $v;
}

// Siguiente código de acción de la iniciativa: P001-A01, P001-A02, ...
function siguiente_codigo_accion($db, string $codigo): string {
    $stmt = $db->prepare("SELECT codigo_accion FROM acciones WHERE codigo_iniciativa = ? AND codigo_accion IS NOT NULL");
    $stmt->bind_param('s', $codigo);
    $stmt->execute();
    $res = $stmt->get_result();
    $max = 0;
    while ($x = $res->fetch_assoc()) {
        if (preg_match('/-A(\d+)$/', $x['codigo_accion'], $m)) $max = max($max, (int) $m[1]);
    }
    return $codigo . '-A' . str_pad((string) ($max + 1), 2, '0', STR_PAD_LEFT);
}


$task = $_GET['task'] ?? $_POST['task'] ?? '';
if (!in_array($task, ['list', 'get', 'save', 'delete'], true)) {
    responder(['ok' => false, 'mensaje' => 'Tarea no válida.'], 400);
}


// ---------- Iniciativa (el código se toma siempre de la BD, nunca de la petición)
$pid  = (int) ($_GET['proyectos_id'] ?? $_POST['proyectos_id'] ?? 0);
$stmt = $db->prepare("SELECT id, codigo, n_inst FROM proyectos WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $pid);
$stmt->execute();
$pro = $stmt->get_result()->fetch_assoc();

if (!$pro) {
    responder(['ok' => false, 'mensaje' => 'Iniciativa no encontrada.']);
}
$codigo = trim((string) $pro['codigo']);
if ($codigo === '') {
    responder(['ok' => false, 'mensaje' => 'La iniciativa no tiene código. Asígnele uno antes de registrar acciones.']);
}


// ---------- Listar (ordenado por inicio, igual que la ficha)
if ($task === 'list') {
    $stmt = $db->prepare("
        SELECT $CAMPOS_ACCION
        FROM acciones
        WHERE codigo_iniciativa = ?
        ORDER BY (inicio IS NULL), inicio, id
    ");
    $stmt->bind_param('s', $codigo);
    $stmt->execute();
    responder(['ok' => true, 'data' => $stmt->get_result()->fetch_all(MYSQLI_ASSOC)]);
}


$aid = (int) ($_GET['acciones_id'] ?? $_POST['acciones_id'] ?? 0);

// La acción debe pertenecer a esta iniciativa
if ($aid > 0) {
    $stmt = $db->prepare("SELECT $CAMPOS_ACCION FROM acciones WHERE id = ? AND codigo_iniciativa = ? LIMIT 1");
    $stmt->bind_param('is', $aid, $codigo);
    $stmt->execute();
    $accion = $stmt->get_result()->fetch_assoc();
    if (!$accion) {
        responder(['ok' => false, 'mensaje' => 'Acción no encontrada.']);
    }
}


// ---------- Obtener una
if ($task === 'get') {
    if ($aid <= 0) responder(['ok' => false, 'mensaje' => 'Acción no encontrada.']);
    responder(['ok' => true, 'data' => $accion]);
}


// ---------- Permisos para modificar (mismo criterio que la ficha, ubicaciones y financiamiento)
$mis_instrumentos = [];
if ($perfil === 'ÁREA') {
    $r = $db->query("SELECT instrumentos_id FROM usuarios_areas WHERE usuarios_id = $user_id AND instrumentos_id IS NOT NULL");
    if ($r) while ($u = $r->fetch_assoc()) $mis_instrumentos[] = (int) $u['instrumentos_id'];
}
if (!in_array($perfil, ['ADMINISTRADOR', 'ÁREA'], true)
    || ($perfil === 'ÁREA' && !in_array((int) $pro['n_inst'], $mis_instrumentos, true))) {
    responder(['ok' => false, 'mensaje' => 'No tiene permisos para modificar las acciones de esta iniciativa.'], 403);
}


// ---------- Eliminar
if ($task === 'delete') {
    if ($aid <= 0) responder(['ok' => false, 'mensaje' => 'Acción no encontrada.']);

    // Archivos adjuntos de la acción
    $stmt = $db->prepare("SELECT archivo FROM acciones_archivos WHERE acciones_id = ?");
    $stmt->bind_param('i', $aid);
    $stmt->execute();
    $adjuntos = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'archivo');

    $antes = audit_snapshot($db, 'acciones', $aid);
    $stmt  = $db->prepare("DELETE FROM acciones WHERE id = ? AND codigo_iniciativa = ?");
    $stmt->bind_param('is', $aid, $codigo);
    $stmt->execute();
    $n_borradas = $stmt->affected_rows;
    audit_eliminar($db, 'acciones', $aid, $antes, 'Acción eliminada' . ($adjuntos ? ' con ' . count($adjuntos) . ' archivo(s)' : ''));

    if ($n_borradas > 0 && $adjuntos) {
        $stmt = $db->prepare("DELETE FROM acciones_archivos WHERE acciones_id = ?");
        $stmt->bind_param('i', $aid);
        $stmt->execute();
        foreach ($adjuntos as $f) {
            if (is_file(acc_arch_ruta($f))) @unlink(acc_arch_ruta($f));
        }
    }

    responder(['ok' => true]);
}


// ---------- Crear / editar
$nombre      = (string) texto_post('nombre_accion', 500);
$cod_accion  = texto_post('codigo_accion', 20);
$etapa       = texto_post('etapa', 100);
$resultado   = texto_post('resultado_esperado', 255);
$verificador = texto_post('verificador', 255);
$responsable = texto_post('responsable', 255);
$actores     = texto_post('actores', 255);
$duracion    = trim((string) ($_POST['duracion_meses'] ?? ''));
$fin_bloque  = fecha_valida($_POST['fin_bloque'] ?? '');
$inicio      = fecha_valida($_POST['inicio'] ?? '');
$fin         = fecha_valida($_POST['fin'] ?? '');
$estado      = trim((string) ($_POST['estado'] ?? ''));

if ($nombre === '') {
    responder(['ok' => false, 'mensaje' => 'Ingrese el nombre de la acción.']);
}
if (!in_array($estado, $ESTADOS_ACCION, true)) {
    responder(['ok' => false, 'mensaje' => 'Seleccione un estado válido para la acción.']);
}
if ($inicio === false || $fin === false || $fin_bloque === false) {
    responder(['ok' => false, 'mensaje' => 'Las fechas deben tener formato válido (AAAA-MM-DD).']);
}
if ($inicio !== null && $fin !== null && $fin < $inicio) {
    responder(['ok' => false, 'mensaje' => 'La fecha de fin no puede ser anterior a la de inicio.']);
}
if ($fin !== null && $fin_bloque !== null && $fin_bloque < $fin) {
    responder(['ok' => false, 'mensaje' => 'El fin del bloque no puede ser anterior al fin de la acción.']);
}
if ($duracion === '') {
    $duracion = null;
} elseif (ctype_digit($duracion) && (int) $duracion >= 1 && (int) $duracion <= 600) {
    $duracion = (int) $duracion;
} else {
    responder(['ok' => false, 'mensaje' => 'La duración debe ser un número entero de meses, mayor que cero.']);
}
// Se acepta también la etapa ya guardada, aunque no esté en la lista
if ($etapa !== null && !in_array($etapa, $ETAPAS_ACCION, true) && !($aid > 0 && $etapa === $accion['etapa'])) {
    responder(['ok' => false, 'mensaje' => 'Seleccione una etapa válida.']);
}

// Código de la acción: si viene vacío se conserva el actual o se asigna el siguiente
if ($cod_accion === null) {
    $cod_accion = ($aid > 0 && !empty($accion['codigo_accion'])) ? $accion['codigo_accion'] : siguiente_codigo_accion($db, $codigo);
}
$cod_accion = mb_strtoupper($cod_accion);
$stmt = $db->prepare("SELECT id FROM acciones WHERE codigo_accion = ? AND id <> ? LIMIT 1");
$stmt->bind_param('si', $cod_accion, $aid);
$stmt->execute();
if ($stmt->get_result()->fetch_assoc()) {
    responder(['ok' => false, 'mensaje' => 'El código ' . $cod_accion . ' ya está en uso por otra acción.']);
}

if ($aid > 0) {
    $antes = audit_snapshot($db, 'acciones', $aid);
    $stmt  = $db->prepare("UPDATE acciones SET codigo_accion = ?, etapa = ?, nombre_accion = ?, resultado_esperado = ?, verificador = ?, responsable = ?, actores = ?, inicio = ?, duracion_meses = ?, fin = ?, fin_bloque = ?, estado = ? WHERE id = ? AND codigo_iniciativa = ?");
    $stmt->bind_param('ssssssssisssis', $cod_accion, $etapa, $nombre, $resultado, $verificador, $responsable, $actores, $inicio, $duracion, $fin, $fin_bloque, $estado, $aid, $codigo);
    if (!$stmt->execute()) responder(['ok' => false, 'mensaje' => 'No se pudo guardar la acción.'], 500);
    audit_cambios($db, 'acciones', $aid, $antes);

    // Mantener el código en los archivos adjuntos (el nombre en disco no cambia)
    if ($cod_accion !== $accion['codigo_accion']) {
        $stmt = $db->prepare("UPDATE acciones_archivos SET codigo_accion = ? WHERE acciones_id = ?");
        $stmt->bind_param('si', $cod_accion, $aid);
        $stmt->execute();
    }
} else {
    $stmt = $db->prepare("INSERT INTO acciones (codigo_iniciativa, codigo_accion, etapa, nombre_accion, resultado_esperado, verificador, responsable, actores, inicio, duracion_meses, fin, fin_bloque, estado) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param('sssssssssisss', $codigo, $cod_accion, $etapa, $nombre, $resultado, $verificador, $responsable, $actores, $inicio, $duracion, $fin, $fin_bloque, $estado);
    if (!$stmt->execute()) responder(['ok' => false, 'mensaje' => 'No se pudo guardar la acción.'], 500);
    $aid = (int) $db->insert_id;
    audit_crear($db, 'acciones', $aid, 'Acción creada');
}

responder(['ok' => true, 'id' => $aid]);
?>
