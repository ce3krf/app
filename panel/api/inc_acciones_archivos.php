<?php
// ************************************************************
// Autor: Marcelo Jiménez
// Fulltrust Software
// https://www.fulltrust.net
// Fecha última actualización: 2026-12-21
// ************************************************************
//
// Configuración y funciones comunes de los archivos adjuntos de las acciones.
// La usan acciones_editar.php, api/api_acciones.php y api/api_acciones_archivos.php
// ************************************************************

// Carpeta de destino: ..\adjuntos\acciones respecto de la carpeta del panel
define('ACC_ARCH_DIR', dirname(__DIR__, 2) . '/adjuntos/acciones');

// Tamaño máximo por archivo (además rige el límite de php.ini)
define('ACC_ARCH_MAX', 20 * 1024 * 1024);

// Extensiones permitidas => tipo de contenido
define('ACC_ARCH_TIPOS', [
    'pdf'  => 'application/pdf',
    'doc'  => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls'  => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'ppt'  => 'application/vnd.ms-powerpoint',
    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'gif'  => 'image/gif',
    'webp' => 'image/webp',
    'csv'  => 'text/csv',
    'txt'  => 'text/plain',
    'zip'  => 'application/zip',
]);

// Los que el navegador puede mostrar sin descargar
define('ACC_ARCH_VER', ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp']);


// Valor de php.ini ("40M", "1G") en bytes. 0 = sin límite
function acc_arch_ini_bytes(string $clave): int {
    $v = trim((string) ini_get($clave));
    $n = (int) $v;
    switch (strtoupper(substr($v, -1))) {
        case 'G': $n *= 1024;
        case 'M': $n *= 1024;
        case 'K': $n *= 1024;
    }
    return max(0, $n);
}

// Límite real por archivo: el menor entre ACC_ARCH_MAX y lo que permite php.ini
function acc_arch_limite(): int {
    $lim  = ACC_ARCH_MAX;
    $up   = acc_arch_ini_bytes('upload_max_filesize');
    $post = acc_arch_ini_bytes('post_max_size');
    if ($up > 0)   $lim = min($lim, $up);
    if ($post > 0) $lim = min($lim, max(1, $post - 16384));   // margen para los demás campos del envío
    return $lim;
}

function acc_arch_mb(int $bytes): string {
    return rtrim(rtrim(number_format($bytes / 1048576, 1, ',', ''), '0'), ',') . ' MB';
}

// Nombre sin tildes, espacios ni símbolos: "Informe Técnico (v2)" => "informe-tecnico-v2"
function acc_arch_sanitizar(string $nombre): string {
    $nombre = strtr($nombre, [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u', 'Ñ' => 'n',
    ]);
    $nombre = preg_replace('/\p{M}+/u', '', $nombre) ?? '';          // tildes separadas (archivos de Mac)
    $nombre = preg_replace('/[^a-z0-9]+/', '-', strtolower($nombre));
    $nombre = trim(substr(trim($nombre, '-'), 0, 80), '-');
    return $nombre === '' ? 'archivo' : $nombre;
}

// Comprueba que el contenido corresponda a la extensión (primeros bytes del archivo)
function acc_arch_contenido_ok(string $ruta, string $ext): bool {
    $ini = (string) file_get_contents($ruta, false, null, 0, 1024);
    $zip = strncmp($ini, "PK\x03\x04", 4) === 0;
    $ole = strncmp($ini, "\xD0\xCF\x11\xE0", 4) === 0;
    switch ($ext) {
        case 'pdf':  return strpos($ini, '%PDF-') !== false;
        case 'jpg':
        case 'jpeg': return strncmp($ini, "\xFF\xD8\xFF", 3) === 0;
        case 'png':  return strncmp($ini, "\x89PNG", 4) === 0;
        case 'gif':  return strncmp($ini, 'GIF8', 4) === 0;
        case 'webp': return strncmp($ini, 'RIFF', 4) === 0 && substr($ini, 8, 4) === 'WEBP';
        case 'zip':  return $zip;
        case 'docx':
        case 'xlsx':
        case 'pptx': return $zip || $ole;    // con contraseña de apertura Office los guarda como OLE
        case 'doc':
        case 'xls':
        case 'ppt':  return $ole;
        case 'csv':
        case 'txt':  return strpos($ini, '<?php') === false;
    }
    return false;
}

// Crea la carpeta si no existe y bloquea su acceso directo por URL (Apache 2.4)
function acc_arch_preparar_carpeta(): bool {
    if (!is_dir(ACC_ARCH_DIR) && !@mkdir(ACC_ARCH_DIR, 0775, true) && !is_dir(ACC_ARCH_DIR)) return false;
    $ht = ACC_ARCH_DIR . '/.htaccess';
    if (!is_file($ht)) @file_put_contents($ht, "Require all denied\n");
    return is_writable(ACC_ARCH_DIR);
}

// Ruta en disco. basename() evita salir de la carpeta
function acc_arch_ruta(string $archivo): string {
    return ACC_ARCH_DIR . '/' . basename($archivo);
}
?>
