<?php
// ************************************************************
// API Seguimiento - Indicadores de Resultados Finales
// Gráfico: Avance según meta física, por indicador
//
//   % meta física = SUM(cantidad_realizada) / SUM(cantidad_proyectada)
//   agrupado por indicador (indicador_2) y unidad de medida.
//   Es el mismo avance de la barra "Avance de la meta física" de la
//   ficha, sumado para todas las iniciativas del indicador.
//
// GET (opcionales): instrumento, sector, subsector, brecha
//   Valor "__sin__" = iniciativas sin ese dato.
//
// Respuesta JSON:
//   indicadores: [{indicador, unidad, n, proyectada, realizada, pct}]
//   total:       {iniciativas, indicadores, promedio, cumplidos}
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

$ind = "COALESCE(NULLIF(TRIM(p.indicador_2), ''), '(sin indicador)')";
$uni = "COALESCE(NULLIF(TRIM(p.unidad_de_medida), ''), '(sin unidad)')";

$res = seg_query($db, "
    SELECT $ind AS indicador, $uni AS unidad,
           COUNT(*)                                  AS n,
           COALESCE(SUM(p.cantidad_proyectada), 0)   AS proyectada,
           COALESCE(SUM(p.cantidad_realizada), 0)    AS realizada
    FROM proyectos p
    WHERE $w
    GROUP BY $ind, $uni
    ORDER BY indicador", $t, $p);

$indicadores = [];
$tot = ['iniciativas' => 0, 'indicadores' => 0, 'promedio' => null, 'cumplidos' => 0];
$suma_pct = 0.0;
foreach ($res as $r) {
    $proy = (float) $r['proyectada'];
    $real = (float) $r['realizada'];
    $pct  = $proy > 0 ? $real / $proy : null;
    $indicadores[] = [
        'indicador'  => $r['indicador'],
        'unidad'     => $r['unidad'],
        'n'          => (int) $r['n'],
        'proyectada' => $proy,
        'realizada'  => $real,
        'pct'        => $pct,
    ];
    $tot['iniciativas'] += (int) $r['n'];
    if ($pct !== null) {
        $tot['indicadores']++;
        $suma_pct += $pct;
        if ($pct >= 1) $tot['cumplidos']++;
    }
}
if ($tot['indicadores'] > 0) $tot['promedio'] = $suma_pct / $tot['indicadores'];

seg_responder([
    'indicadores' => $indicadores,
    'total'       => $tot,
    'filtros'     => seg_opciones($db, $f),
]);
