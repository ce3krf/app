<?php
// ************************************************************
// API Seguimiento - Indicadores de Economía
// Gráfico: M$ gastados por unidad del indicador (meta física)
//
//   M$ por unidad = SUM(gasto_ejecucion) / SUM(cantidad_realizada)
//   agrupado por indicador (indicador_2) y unidad de medida.
//   Solo cuentan iniciativas "con avance": cantidad realizada > 0
//   y gasto de ejecución > 0.
//
//   Referencia (no es parte del indicador): valor unidad ejecución
//   planificado = SUM(costo_unitario_ejecucion * cantidad_proyectada)
//                 / SUM(cantidad_proyectada)
//
// GET (opcionales): instrumento, sector, subsector, brecha
//   Valor "__sin__" = iniciativas sin ese dato.
//
// Respuesta JSON:
//   indicadores: [{indicador, unidad, n, con_avance, realizada, gasto, m_unit, plan_unit}]
//   detalle:     [{codigo, nombre, indicador, unidad, realizada, gasto, m_unit, plan_unit}]
//   total:       {n, con_meta, con_avance, gasto}
//   filtros:     {nombre: [{v, t, n}]}  opciones de cada filtro
// ************************************************************

@session_start();
include_once(__DIR__ . '/../../conf/db.php');

// Tildes y ñ: la conexión debe trabajar en UTF-8
$db->query("SET NAMES utf8");
$db->set_charset('utf8');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const SEG_SIN = '__sin__';   // valor del filtro para "(sin información)"

function seg_responder($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// Solo usuarios con sesión iniciada
// (si las demás APIs validan además el token, agregar aquí la misma validación)
if (empty($_SESSION['net_fulltrust_fas_id'])) {
    seg_responder(['error' => 'Sesión no válida'], 401);
}

// -----------------------------------------------------
// FILTROS DE ESTE GRÁFICO
// Para agregar o quitar un filtro basta con editar este arreglo
// (y el <select data-filtro="..."> correspondiente en seguimiento.php).
// col:   columna de proyectos por la que se filtra
// tipo:  i = entero (código), s = texto
// join:  catálogo para obtener el nombre
// label: nombre de la opción (catálogo y, si no existe, el texto guardado en proyectos)
// -----------------------------------------------------
$SEG_FILTROS = [
    'instrumento' => [
        'col'   => 'p.n_inst',
        'tipo'  => 'i',
        'join'  => 'LEFT JOIN instrumentos c ON c.instrumentos_id = p.n_inst',
        'label' => 'COALESCE(MAX(c.instrumentos_descripcion), MAX(p.instrumento_de_origen))',
    ],
    'sector' => [
        'col'   => 'p.cod_sector',
        'tipo'  => 'i',
        'join'  => 'LEFT JOIN sectores c ON c.sector_id = p.cod_sector',
        'label' => 'COALESCE(MAX(c.sector_descripcion), MAX(p.sector))',
    ],
    'subsector' => [
        'col'   => 'p.cod_subsector',
        'tipo'  => 'i',
        'join'  => 'LEFT JOIN subsectores c ON c.subsector_id = p.cod_subsector',
        'label' => 'COALESCE(MAX(c.subsector_descripcion), MAX(p.subsector_de_inversion_sni))',
    ],
    'brecha' => [
        'col'   => 'TRIM(p.brecha_principal)',
        'tipo'  => 's',
        'join'  => '',
        'label' => 'MAX(TRIM(p.brecha_principal))',
    ],
];

// Lee y valida los filtros recibidos por GET
function seg_leer_filtros() {
    global $SEG_FILTROS;
    $f = [];
    foreach ($SEG_FILTROS as $nombre => $def) {
        if (!isset($_GET[$nombre])) continue;
        $v = trim((string) $_GET[$nombre]);
        if ($v === '') continue;
        if ($v === SEG_SIN) { $f[$nombre] = SEG_SIN; continue; }
        if ($def['tipo'] === 'i') {
            if (!ctype_digit($v)) continue;
            $f[$nombre] = (int) $v;
        } else {
            $f[$nombre] = mb_substr($v, 0, 255);
        }
    }
    return $f;
}

// WHERE para proyectos vigentes con los filtros aplicados.
// $excepto: filtro que se omite (para calcular las opciones de ese mismo filtro)
// Devuelve [sql, tipos, parámetros] para una consulta preparada.
function seg_where(array $f, $excepto = null) {
    global $SEG_FILTROS;
    $sql = ['p.proyectos_status = 1'];
    $tipos = '';
    $params = [];
    foreach ($f as $nombre => $v) {
        if ($nombre === $excepto) continue;
        $def = $SEG_FILTROS[$nombre];
        $col = $def['col'];
        if ($v === SEG_SIN) {
            $sql[] = $def['tipo'] === 'i' ? "($col IS NULL OR $col = 0)" : "($col IS NULL OR $col = '')";
        } else {
            $sql[] = "$col = ?";
            $tipos .= $def['tipo'];
            $params[] = $v;
        }
    }
    return [implode(' AND ', $sql), $tipos, $params];
}

// Ejecuta una consulta preparada y devuelve todas las filas
function seg_query($db, $sql, $tipos = '', array $params = []) {
    $stmt = $db->prepare($sql);
    if (!$stmt) {
        error_log('Seguimiento API: ' . $db->error);
        seg_responder(['error' => 'Error al consultar los datos'], 500);
    }
    if ($tipos !== '') $stmt->bind_param($tipos, ...$params);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// Opciones de cada filtro según los demás filtros aplicados, con su cantidad.
// Así el usuario nunca llega a una combinación vacía sin darse cuenta.
function seg_opciones($db, array $f) {
    global $SEG_FILTROS;
    $out = [];
    foreach ($SEG_FILTROS as $nombre => $def) {
        list($w, $t, $p) = seg_where($f, $nombre);
        $filas = seg_query($db, "
            SELECT {$def['col']} AS v, {$def['label']} AS t, COUNT(*) AS n
            FROM proyectos p {$def['join']}
            WHERE $w
            GROUP BY {$def['col']}", $t, $p);

        $ops = [];
        foreach ($filas as $r) {
            $v = $r['v'];
            $vacio = ($v === null || $v === '' || ($def['tipo'] === 'i' && (int) $v === 0));
            $clave = $vacio ? SEG_SIN : (string) ($def['tipo'] === 'i' ? (int) $v : $v);
            if (!isset($ops[$clave])) {
                $ops[$clave] = ['v' => $clave, 't' => $vacio ? '(sin información)' : trim((string) ($r['t'] ?: $clave)), 'n' => 0];
            }
            $ops[$clave]['n'] += (int) $r['n'];
        }

        // Mantener la opción elegida aunque ya no tenga iniciativas
        if (isset($f[$nombre])) {
            $sel = (string) $f[$nombre];
            if (!isset($ops[$sel])) $ops[$sel] = ['v' => $sel, 't' => $sel === SEG_SIN ? '(sin información)' : $sel, 'n' => 0];
        }

        $ops = array_values($ops);
        usort($ops, function ($a, $b) {
            if ($a['v'] === SEG_SIN) return 1;
            if ($b['v'] === SEG_SIN) return -1;
            return strcasecmp($a['t'], $b['t']);
        });
        $out[$nombre] = $ops;
    }
    return $out;
}


// ============================================================
// DATOS DEL GRÁFICO
// ============================================================
$f = seg_leer_filtros();
list($w, $t, $p) = seg_where($f);

// Valor unidad ejecución planificado (referencia)
$plan = "COALESCE(NULLIF(p.costo_unitario_ejecucion, 0), p.costos_ejecucion / NULLIF(p.cantidad_proyectada, 0), 0)";
// Iniciativa con avance: permite calcular M$ gastados por unidad
$av   = "(p.cantidad_realizada > 0 AND p.gasto_ejecucion > 0)";
$ind  = "COALESCE(NULLIF(TRIM(p.indicador_2), ''), '(sin indicador)')";
$uni  = "COALESCE(NULLIF(TRIM(p.unidad_de_medida), ''), '(sin unidad)')";

// Por indicador y unidad
$res = seg_query($db, "
    SELECT $ind AS indicador, $uni AS unidad,
           COUNT(*)                                                    AS n,
           SUM(CASE WHEN $av THEN 1 ELSE 0 END)                        AS con_avance,
           SUM(CASE WHEN $av THEN p.cantidad_realizada ELSE 0 END)     AS realizada,
           SUM(CASE WHEN $av THEN p.gasto_ejecucion ELSE 0 END)        AS gasto,
           SUM(CASE WHEN ($plan) > 0 AND p.cantidad_proyectada > 0 THEN ($plan) * p.cantidad_proyectada ELSE 0 END) AS plan_monto,
           SUM(CASE WHEN ($plan) > 0 AND p.cantidad_proyectada > 0 THEN p.cantidad_proyectada ELSE 0 END)          AS plan_cant
    FROM proyectos p
    WHERE $w
    GROUP BY $ind, $uni
    ORDER BY con_avance DESC, n DESC, indicador", $t, $p);

$indicadores = [];
$tot = ['n' => 0, 'con_meta' => 0, 'con_avance' => 0, 'gasto' => 0.0];
foreach ($res as $r) {
    $realizada = (float) $r['realizada'];
    $gasto     = (float) $r['gasto'];
    $indicadores[] = [
        'indicador'  => $r['indicador'],
        'unidad'     => $r['unidad'],
        'n'          => (int) $r['n'],
        'con_avance' => (int) $r['con_avance'],
        'realizada'  => $realizada,
        'gasto'      => $gasto,
        'm_unit'     => $realizada > 0 ? $gasto / $realizada : null,
        'plan_unit'  => (float) $r['plan_cant'] > 0 ? (float) $r['plan_monto'] / (float) $r['plan_cant'] : null,
    ];
    $tot['n']          += (int) $r['n'];
    if ($r['indicador'] !== '(sin indicador)') $tot['con_meta'] += (int) $r['n'];
    $tot['con_avance'] += (int) $r['con_avance'];
    $tot['gasto']      += $gasto;
}

// Detalle por iniciativa (solo con avance)
$det = seg_query($db, "
    SELECT p.codigo, p.nombre_iniciativa, $ind AS indicador, $uni AS unidad,
           p.cantidad_realizada, p.gasto_ejecucion, ($plan) AS plan_unit
    FROM proyectos p
    WHERE $w AND $av
    ORDER BY indicador, p.codigo", $t, $p);

$detalle = [];
foreach ($det as $r) {
    $detalle[] = [
        'codigo'    => $r['codigo'],
        'nombre'    => $r['nombre_iniciativa'],
        'indicador' => $r['indicador'],
        'unidad'    => $r['unidad'],
        'realizada' => (float) $r['cantidad_realizada'],
        'gasto'     => (float) $r['gasto_ejecucion'],
        'm_unit'    => (float) $r['gasto_ejecucion'] / (float) $r['cantidad_realizada'],
        'plan_unit' => (float) $r['plan_unit'] > 0 ? (float) $r['plan_unit'] : null,
    ];
}

seg_responder([
    'indicadores' => $indicadores,
    'detalle'     => $detalle,
    'total'       => $tot,
    'filtros'     => seg_opciones($db, $f),
]);
