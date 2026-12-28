<?php
// ************************************************************
// Autor: Marcelo Jiménez
// Fulltrust Software
// https://www.fulltrust.net
// Fecha última actualización: 2026-12-21
// ************************************************************
//
// ARCHIVOS ADJUNTOS DE LAS ACCIONES (tabla acciones_archivos, carpeta adjuntos/acciones)
//   GET  task=list      token, proyectos_id, acciones_id
//   POST task=upload    token, proyectos_id, acciones_id, archivo (uno por petición)
//   POST task=delete    token, proyectos_id, acciones_id, archivos_id
//   GET  task=download  archivos_id, ver=1 (opcional: mostrar en el navegador)
// Responde JSON { ok, mensaje?, id?, data? }, salvo download, que entrega el archivo.
// ************************************************************

//error_reporting(E_ALL);
//ini_set('display_errors', 1);

@session_start();

include("../../conf/db.php");
require __DIR__ . '/inc_seguridad.php';
include('functions.php');
require_once __DIR__ . '/../inc_auditoria.php';
require_once __DIR__ . '/inc_acciones_archivos.php';

function responder(array $r, int $http = 200): void {
    if ($http !== 200) http_response_code($http);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($r, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$user_id = (int) ($_SESSION["net_fulltrust_fas_id"] ?? 0);
$perfil  = $_SESSION['usuarios_profile'] ?? '';
$task    = $_GET['task'] ?? $_POST['task'] ?? '';

if ($user_id <= 0) {
    responder(['ok' => false, 'mensaje' => 'Su sesión expiró. Vuelva a ingresar.'], 401);
}

$db->query("set names utf8mb4");


// ---------- Descargar / ver (basta la sesión: el enlace no lleva token)
if ($task === 'download') {
    $id   = (int) ($_GET['archivos_id'] ?? 0);
    $stmt = $db->prepare("SELECT archivo, nombre_original, extension FROM acciones_archivos WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $f    = $stmt->get_result()->fetch_assoc();
    $ruta = $f ? acc_arch_ruta($f['archivo']) : '';
    if (!$f || !is_file($ruta)) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        exit('El archivo no existe.');
    }
    $ver = !empty($_GET['ver']) && in_array($f['extension'], ACC_ARCH_VER, true);

    session_write_close();
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: ' . (ACC_ARCH_TIPOS[$f['extension']] ?? 'application/octet-stream'));
    header('Content-Length: ' . filesize($ruta));
    header('Content-Disposition: ' . ($ver ? 'inline' : 'attachment') . '; filename="' . $f['archivo'] . '"; filename*=UTF-8\'\'' . rawurlencode($f['nombre_original']));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($ruta);
    exit;
}


// Si el envío supera post_max_size, PHP descarta todo el POST (incluido el token)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    responder(['ok' => false, 'mensaje' => 'El archivo supera el máximo de ' . acc_arch_mb(acc_arch_limite()) . '.'], 413);
}

if (
    (!isset($_GET["token"]) || $_GET["token"] != session_id()) &&
    (!isset($_POST["token"]) || $_POST["token"] != session_id())
) {
    responder(['ok' => false, 'mensaje' => 'Su sesión expiró. Recargue la página.'], 401);
}

if (!in_array($task, ['list', 'upload', 'delete'], true)) {
    responder(['ok' => false, 'mensaje' => 'Tarea no válida.'], 400);
}
// Subir y eliminar solo por POST
if ($task !== 'list' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(['ok' => false, 'mensaje' => 'Método no permitido.'], 405);
}


// ---------- Acción (debe pertenecer a la iniciativa)
$pid  = (int) ($_GET['proyectos_id'] ?? $_POST['proyectos_id'] ?? 0);
$aid  = (int) ($_GET['acciones_id'] ?? $_POST['acciones_id'] ?? 0);

$stmt = $db->prepare("SELECT id, codigo, n_inst FROM proyectos WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $pid);
$stmt->execute();
$pro    = $stmt->get_result()->fetch_assoc();
$codigo = trim((string) ($pro['codigo'] ?? ''));

$stmt = $db->prepare("SELECT id, codigo_accion FROM acciones WHERE id = ? AND codigo_iniciativa = ? LIMIT 1");
$stmt->bind_param('is', $aid, $codigo);
$stmt->execute();
$accion = $stmt->get_result()->fetch_assoc();
if (!$pro || $codigo === '' || !$accion) {
    responder(['ok' => false, 'mensaje' => 'Acción no encontrada.']);
}


// ---------- Listar
if ($task === 'list') {
    $stmt = $db->prepare("SELECT id, archivo, nombre_original, extension, tamano, creado FROM acciones_archivos WHERE acciones_id = ? ORDER BY creado DESC, id DESC");
    $stmt->bind_param('i', $aid);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    foreach ($data as &$f) {
        $f['fecha'] = date('d/m/Y H:i', strtotime($f['creado']));
        $f['ver']   = in_array($f['extension'], ACC_ARCH_VER, true);
    }
    unset($f);
    responder(['ok' => true, 'data' => $data]);
}


// ---------- Permisos para modificar (mismo criterio que api_acciones.php)
$puede = ($perfil === 'ADMINISTRADOR');
if ($perfil === 'ÁREA') {
    $n_inst = (int) $pro['n_inst'];
    $r = $db->query("SELECT COUNT(*) AS c FROM usuarios_areas WHERE usuarios_id = $user_id AND instrumentos_id = $n_inst");
    $puede = $r && (int) $r->fetch_assoc()['c'] > 0;
}
if (!$puede) {
    responder(['ok' => false, 'mensaje' => 'No tiene permisos para modificar los archivos de esta acción.'], 403);
}


// ---------- Eliminar
if ($task === 'delete') {
    $id   = (int) ($_POST['archivos_id'] ?? 0);
    $stmt = $db->prepare("SELECT archivo, nombre_original FROM acciones_archivos WHERE id = ? AND acciones_id = ? LIMIT 1");
    $stmt->bind_param('ii', $id, $aid);
    $stmt->execute();
    $f = $stmt->get_result()->fetch_assoc();
    if (!$f) responder(['ok' => false, 'mensaje' => 'Archivo no encontrado.']);

    $antes = audit_snapshot($db, 'acciones_archivos', $id);
    $stmt  = $db->prepare("DELETE FROM acciones_archivos WHERE id = ?");
    $stmt->bind_param('i', $id);
    if (!$stmt->execute()) responder(['ok' => false, 'mensaje' => 'No se pudo eliminar el archivo.'], 500);

    $ruta = acc_arch_ruta($f['archivo']);
    if (is_file($ruta)) @unlink($ruta);
    audit_eliminar($db, 'acciones_archivos', $id, $antes, 'Archivo eliminado: ' . $f['nombre_original']);

    responder(['ok' => true]);
}


// ---------- Subir
$up  = $_FILES['archivo'] ?? null;
$err = (is_array($up) && !is_array($up['error'])) ? $up['error'] : UPLOAD_ERR_NO_FILE;
if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || ($err === UPLOAD_ERR_OK && $up['size'] > acc_arch_limite())) {
    responder(['ok' => false, 'mensaje' => 'El archivo supera el máximo de ' . acc_arch_mb(acc_arch_limite()) . '.']);
}
if ($err === UPLOAD_ERR_NO_FILE) {
    responder(['ok' => false, 'mensaje' => 'Seleccione un archivo.']);
}
if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($up['tmp_name'])) {
    responder(['ok' => false, 'mensaje' => 'El archivo no se recibió completo. Intente nuevamente.']);
}
if ((int) $up['size'] === 0) {
    responder(['ok' => false, 'mensaje' => 'El archivo está vacío.']);
}

$original = mb_scrub((string) $up['name'], 'UTF-8');
$original = preg_replace('/[\x00-\x1F\x7F]/', '', $original);
$punto    = strrpos($original, '.');
$ext      = $punto === false ? '' : strtolower(substr($original, $punto + 1));
$base     = $punto === false ? $original : substr($original, 0, $punto);

if (!isset(ACC_ARCH_TIPOS[$ext])) {
    responder(['ok' => false, 'mensaje' => 'Tipo de archivo no permitido. Use: ' . implode(', ', array_keys(ACC_ARCH_TIPOS)) . '.']);
}
if (!acc_arch_contenido_ok($up['tmp_name'], $ext)) {
    responder(['ok' => false, 'mensaje' => 'El contenido del archivo no corresponde a la extensión .' . $ext . '.']);
}
// Recorta el nombre visible sin perder la extensión
$original = mb_substr($base, 0, 254 - strlen($ext)) . '.' . $ext;

if (!acc_arch_preparar_carpeta()) {
    responder(['ok' => false, 'mensaje' => 'No se puede escribir en la carpeta adjuntos/acciones. Revise sus permisos.'], 500);
}

// codigo-fecha-nombre.ext. Si ya existe, agrega -2, -3, ...
$cod_accion = $accion['codigo_accion'];
$prefijo    = trim(preg_replace('/[^A-Za-z0-9]+/', '-', (string) $cod_accion), '-');
if ($prefijo === '') $prefijo = 'ACCION' . $aid;
$raiz    = $prefijo . '-' . date('Ymd') . '-' . acc_arch_sanitizar($base);
$archivo = '';
for ($i = 1; $i <= 500; $i++) {
    $cand = $raiz . ($i > 1 ? '-' . $i : '') . '.' . $ext;
    $fh   = @fopen(acc_arch_ruta($cand), 'x');   // 'x' reserva el nombre: falla si ya existe
    if ($fh) {
        fclose($fh);
        $archivo = $cand;
        break;
    }
}
if ($archivo === '' || !move_uploaded_file($up['tmp_name'], acc_arch_ruta($archivo))) {
    if ($archivo !== '') @unlink(acc_arch_ruta($archivo));
    responder(['ok' => false, 'mensaje' => 'No se pudo guardar el archivo en el servidor.'], 500);
}

$tamano = (int) $up['size'];
$ok     = false;
try {
    $stmt = $db->prepare("INSERT INTO acciones_archivos (acciones_id, codigo_accion, archivo, nombre_original, extension, tamano, usuario_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param('issssii', $aid, $cod_accion, $archivo, $original, $ext, $tamano, $user_id);
        $ok = $stmt->execute();
    }
} catch (mysqli_sql_exception $e) {
    $ok = false;
}
if (!$ok) {
    @unlink(acc_arch_ruta($archivo));   // no dejar archivos sin registro
    responder(['ok' => false, 'mensaje' => 'No se pudo registrar el archivo.'], 500);
}
$id = (int) $db->insert_id;
audit_crear($db, 'acciones_archivos', $id, 'Archivo adjuntado: ' . $original);

responder(['ok' => true, 'id' => $id]);
?>
