<?php
// ************************************************************
// API Seguimiento - Indicadores de Resultados Finales
// Gráfico: Avance de brechas (tabla brechas)
//
//   % de cierre = (situación base - medición actual) / (situación base - referencia)
//   0% = sigue igual que en la situación base; 100% = llegó a la referencia.
//   Sirve tanto si la brecha baja (ej. viviendas sin agua) como si sube
//   (ej. m² de áreas verdes), porque el signo lo da la propia brecha.
//
//   Solo se puede calcular cuando situación base, referencia y medición
//   actual son números y la base es distinta de la referencia. Para cada
//   variable se informa si se puede graficar y, si no, por qué.
//
//   Las brechas son del territorio, no de las iniciativas: no hay filtros.
//
// Respuesta JSON:
//   filas: [{aid, variable, definicion, unidad, es_pct, base, base_num, periodo_base,
//            medicion, medicion_num, fecha_medicion, referencia, ref_num,
//            caracter_referencia, descripcion, cierre, graficable, estado, estado_tipo}]
//   total: {variables, cuantitativas, con_medicion, graficables}
// ************************************************************

@session_start();
include_once(__DIR__ . '/../../conf/db.php');

// Tildes y ñ: la conexión debe trabajar en UTF-8
$db->query("SET NAMES utf8");
$db->set_charset('utf8');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function seg_responder($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// Solo usuarios con sesión iniciada
if (empty($_SESSION['net_fulltrust_fas_id'])) {
    seg_responder(['error' => 'Sesión no válida'], 401);
}

// Convierte un texto a número si lo es ("0.31", "4,5", " 40.1 "); si no, null
function seg_numero($v) {
    if ($v === null) return null;
    $t = trim((string) $v);
    if ($t === '') return null;
    $t = str_replace(' ', '', $t);
    // Coma decimal (4,5) -> punto; si viene "1.234,5" se quitan los puntos de miles
    if (strpos($t, ',') !== false) $t = str_replace(',', '.', str_replace('.', '', $t));
    return is_numeric($t) ? (float) $t : null;
}

function seg_texto($v) {
    $t = trim((string) ($v ?? ''));
    return $t === '' ? null : $t;
}

$r = $db->query("SELECT aid, variable, definicion, unidad_escala, situacion_base, periodo_base,
                        medicion_t, fecha_medicion_t, descripcion, referencia, caracter_referencia
                 FROM brechas
                 ORDER BY aid");
if (!$r) {
    error_log('Seguimiento brechas: ' . $db->error);
    seg_responder(['error' => 'Error al consultar los datos de brechas'], 500);
}

$filas = [];
$tot = ['variables' => 0, 'cuantitativas' => 0, 'con_medicion' => 0, 'graficables' => 0];

while ($x = $r->fetch_assoc()) {
    $unidad   = seg_texto($x['unidad_escala']);
    $base     = seg_texto($x['situacion_base']);
    $ref      = seg_texto($x['referencia']);
    $med      = seg_texto($x['medicion_t']);
    $base_num = seg_numero($base);
    $ref_num  = seg_numero($ref);
    $med_num  = seg_numero($med);
    $es_pct   = $unidad !== null && strpos($unidad, '%') === 0;   // se guardan como fracción (0.31 = 31%)

    // Estado del dato: por qué se puede o no se puede graficar
    $cierre = null;
    if ($base === null) {
        $estado = 'Sin situación base';                       $tipo = 'sin_dato';
    } elseif ($base_num === null) {
        $estado = 'Dato cualitativo: no se puede graficar';   $tipo = 'cualitativo';
    } elseif ($ref === null) {
        $estado = 'Sin referencia definida';                  $tipo = 'sin_dato';
    } elseif ($ref_num === null) {
        $estado = 'Referencia no numérica';                   $tipo = 'conflicto';
    } elseif (abs($base_num - $ref_num) < 1e-12) {
        $estado = 'Sin brecha: la base ya es igual a la referencia'; $tipo = 'conflicto';
    } elseif ($med === null) {
        $estado = 'Falta la medición actual (t)';             $tipo = 'pendiente';
    } elseif ($med_num === null) {
        $estado = 'Medición actual no numérica';              $tipo = 'conflicto';
    } else {
        $cierre = ($base_num - $med_num) / ($base_num - $ref_num);
        $estado = 'Medido';                                   $tipo = 'ok';
    }

    $tot['variables']++;
    if ($base_num !== null && $ref_num !== null) $tot['cuantitativas']++;
    if ($med !== null) $tot['con_medicion']++;
    if ($cierre !== null) $tot['graficables']++;

    $filas[] = [
        'aid'                 => (int) $x['aid'],
        'variable'            => seg_texto($x['variable']),
        'definicion'          => seg_texto($x['definicion']),
        'unidad'              => $unidad,
        'es_pct'              => $es_pct,
        'base'                => $base,
        'base_num'            => $base_num,
        'periodo_base'        => seg_texto($x['periodo_base']),
        'medicion'            => $med,
        'medicion_num'        => $med_num,
        'fecha_medicion'      => seg_texto($x['fecha_medicion_t']),
        'referencia'          => $ref,
        'ref_num'             => $ref_num,
        'caracter_referencia' => seg_texto($x['caracter_referencia']),
        'descripcion'         => seg_texto($x['descripcion']),
        'cierre'              => $cierre,
        'graficable'          => $cierre !== null,
        'estado'              => $estado,
        'estado_tipo'         => $tipo,
    ];
}

seg_responder(['filas' => $filas, 'total' => $tot]);
