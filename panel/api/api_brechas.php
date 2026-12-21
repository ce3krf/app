<?php
// ************************************************************
// Autor: Marcelo Jiménez
// Fulltrust Software
// https://www.fulltrust.net
// Fecha última actualización: 2026-11-23
// ************************************************************
//
// API de brechas (tabla brechas, clave aid)
//   GET  task=list                   listado para DataTables (aaData)
//   POST task=insert  + campos       crea una brecha       => {ok, id}
//   POST task=update  aid + campos   actualiza una brecha  => {ok, id}
//   POST task=delete  aid            elimina una brecha    => {ok}
// ************************************************************

//error_reporting(E_ALL);
//ini_set('display_errors', 1);

@session_start();

include("../../conf/db.php");
require __DIR__ . '/inc_seguridad.php';
include('functions.php');
require_once __DIR__ . '/../inc_auditoria.php';


if (
    (!isset($_GET["token"]) || $_GET["token"] != session_id()) &&
    (!isset($_POST["token"]) || $_POST["token"] != session_id())
) {
    exit;
}

$q = "set names utf8mb4";
if (!$preg = $db->query($q)) {
    die('Ha ocurrido un error ejecutando la consulta [' . $db->error . ']');
}

$user_id = (int) ($_SESSION["net_fulltrust_fas_id"] ?? 0);
$perfil  = $_SESSION['usuarios_profile'] ?? '';


// **************************************************************************************
// Definiciones de la tabla brechas
// **************************************************************************************

// Perfiles que pueden crear, editar y eliminar brechas (mismo valor en brechas.php y brechas_editar.php)
$PERFILES_EDICION = ['ADMINISTRADOR'];

// Columnas editables (nombre del campo POST = nombre de la columna) => largo máximo en caracteres
$CAMPOS_BRECHA = [
    'variable'            => 20000,
    'definicion'          => 20000,
    'unidad_escala'       => 20000,
    'situacion_base'      => 20000,
    'periodo_base'        => 20000,
    'medicion_t'          => 1000,    // VARCHAR(1000)
    'fecha_medicion_t'    => 1000,    // VARCHAR(1000)
    'descripcion'         => 20000,
    'referencia'          => 20000,
    'caracter_referencia' => 20000,
];

// Columnas de medición: si traen un número se guardan normalizados ("31%" => 0.31, "4,5" => 4.5)
$CAMPOS_VALOR = ['situacion_base', 'medicion_t', 'referencia'];


// **************************************************************************************
// LISTADO
// **************************************************************************************
if ( isset($_GET["task"]) && $_GET["task"] == "list" ) {

    $result = $db->query("SELECT * FROM brechas ORDER BY aid ASC");
    if (!$result) {
        die('Ha ocurrido un error ejecutando la consulta [' . $db->error . ']');
    }

    $data = [];
    while ($row = $result->fetch_assoc()) {
        // Evitar null en DataTables
        foreach ($row as $k => $v) {
            if ($v === null) $row[$k] = '';
        }
        $data[] = $row;
    }

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        "sEcho"                => 1,
        "iTotalRecords"        => count($data),
        "iTotalDisplayRecords" => count($data),
        "aaData"               => $data
    ], JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
// **************************************************************************************


// A partir de aquí, solo modificaciones
$task = $_POST['task'] ?? '';
if (!in_array($task, ['insert', 'update', 'delete'], true)) {
    exit;
}

header('Content-Type: application/json; charset=utf-8');

if (!in_array($perfil, $PERFILES_EDICION, true)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'mensaje' => 'No tiene permisos para modificar brechas.']);
    exit;
}


// **************************************************************************************
// CREAR
// **************************************************************************************
if ($task === 'insert') {

    $valores = _valores_post($CAMPOS_BRECHA, $CAMPOS_VALOR);
    if (($valores['variable'] ?? null) === null) {
        echo json_encode(['ok' => false, 'mensaje' => 'Ingrese el nombre de la variable.']);
        exit;
    }

    $cols = array_keys($valores);
    $sql  = "INSERT INTO brechas (" . implode(', ', $cols) . ") VALUES (" . implode(', ', array_fill(0, count($cols), '?')) . ")";
    $stmt = $db->prepare($sql);
    $vals = array_values($valores);
    $stmt->bind_param(str_repeat('s', count($vals)), ...$vals);
    if (!$stmt->execute()) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'mensaje' => 'No se pudo crear la brecha [' . $db->error . ']']);
        exit;
    }

    $aid = (int) $db->insert_id;
    _auditar(function () use ($db, $aid) { audit_crear($db, 'brechas', $aid, 'Brecha creada'); });

    echo json_encode(['ok' => true, 'id' => $aid]);
    exit;
}


// **************************************************************************************
// EDITAR
// **************************************************************************************
if ($task === 'update') {

    $aid   = (int) ($_POST['aid'] ?? 0);
    $antes = _brecha($db, $aid);
    if (!$antes) {
        echo json_encode(['ok' => false, 'mensaje' => 'La brecha no existe.']);
        exit;
    }

    $valores = _valores_post($CAMPOS_BRECHA, $CAMPOS_VALOR);
    if (array_key_exists('variable', $valores) && $valores['variable'] === null) {
        echo json_encode(['ok' => false, 'mensaje' => 'Ingrese el nombre de la variable.']);
        exit;
    }
    if (!$valores) {
        echo json_encode(['ok' => true, 'id' => $aid]);
        exit;
    }

    $sets = [];
    foreach ($valores as $c => $v) $sets[] = "$c = ?";
    $sql  = "UPDATE brechas SET " . implode(', ', $sets) . " WHERE aid = ?";
    $stmt = $db->prepare($sql);
    $vals = array_values($valores);
    $vals[] = $aid;
    $stmt->bind_param(str_repeat('s', count($vals) - 1) . 'i', ...$vals);
    if (!$stmt->execute()) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'mensaje' => 'No se pudo guardar la brecha [' . $db->error . ']']);
        exit;
    }

    _auditar(function () use ($db, $aid, $antes) { audit_cambios($db, 'brechas', $aid, $antes); });

    echo json_encode(['ok' => true, 'id' => $aid]);
    exit;
}


// **************************************************************************************
// ELIMINAR
// **************************************************************************************
if ($task === 'delete') {

    $aid   = (int) ($_POST['aid'] ?? 0);
    $antes = _brecha($db, $aid);
    if (!$antes) {
        echo json_encode(['ok' => false, 'mensaje' => 'La brecha no existe.']);
        exit;
    }

    $stmt = $db->prepare("DELETE FROM brechas WHERE aid = ?");
    $stmt->bind_param('i', $aid);
    if (!$stmt->execute()) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'mensaje' => 'No se pudo eliminar la brecha [' . $db->error . ']']);
        exit;
    }

    _auditar(function () use ($db, $aid, $antes) { audit_eliminar($db, 'brechas', $aid, $antes, 'Brecha eliminada'); });

    echo json_encode(['ok' => true]);
    exit;
}




// **************************************************************************************
// Funciones
// **************************************************************************************

/**
 * Fila completa de una brecha (o null si no existe).
 */
function _brecha(mysqli $db, int $aid): ?array {
    if ($aid <= 0) return null;
    $stmt = $db->prepare("SELECT * FROM brechas WHERE aid = ? LIMIT 1");
    $stmt->bind_param('i', $aid);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ?: null;
}


/**
 * Toma de $_POST solo las columnas que vienen. Vacío => NULL.
 */
function _valores_post(array $campos, array $campos_valor): array {
    $out = [];
    foreach ($campos as $c => $max) {
        if (!array_key_exists($c, $_POST)) continue;
        $v = trim((string) $_POST[$c]);
        if ($v === '') { $out[$c] = null; continue; }
        if (in_array($c, $campos_valor, true)) $v = _normalizar_valor($v);
        $out[$c] = mb_substr($v, 0, $max);
    }
    return $out;
}


/**
 * Si el texto es un número lo deja con punto decimal y los porcentajes como fracción:
 *   "31%" => "0.31"   "0,7%" => "0.007"   "4,5" => "4.5"   "1.234,5" => "1234.5"   "333.7" => "333.7"
 * Cualquier otro texto ("Exploración", "Solo dos puentes...") queda igual.
 */
function _normalizar_valor(string $v): string {
    $s   = preg_replace('/\s+/u', '', $v);
    $pct = false;
    if (substr($s, -1) === '%') { $pct = true; $s = substr($s, 0, -1); }
    if (strpos($s, ',') !== false) $s = str_replace(',', '.', str_replace('.', '', $s));
    if (!preg_match('/^-?(\d+(\.\d+)?|\.\d+)$/', $s)) return $v;

    $n = (float) $s;
    if ($pct) $n = $n / 100;
    $txt = rtrim(rtrim(sprintf('%.10F', $n), '0'), '.');
    return ($txt === '-0' || $txt === '') ? '0' : $txt;
}


/**
 * Ejecuta el registro de auditoría sin interrumpir el guardado si falla
 * (por ejemplo, si inc_auditoria no reconoce la clave aid de la tabla brechas).
 */
function _auditar(callable $fn): void {
    try {
        $fn();
    } catch (Throwable $e) {
        error_log('Auditoría brechas: ' . $e->getMessage());
    }
}
// **************************************************************************************
?>
