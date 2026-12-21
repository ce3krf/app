<?php
// ************************************************************
// Filtros del mapa público: definiciones compartidas por
// index.php (panel de filtros) y datos.php (consulta).
// ************************************************************

// Localidades cubiertas: columna de la tabla proyectos => nombre visible
// (mismo orden que en la ficha de la iniciativa)
$FILTRO_LOCALIDADES = [
    'la_obra'           => 'La Obra',
    'las_vertientes'    => 'Las Vertientes',
    'el_canelo'         => 'El Canelo',
    'el_manzano'        => 'El Manzano',
    'los_maitenes'      => 'Los Maitenes',
    'el_alfalfal'       => 'El Alfalfal',
    'el_colorado'       => 'El Colorado',
    'el_guayacan'       => 'El Guayacán',
    'san_jose_de_maipo' => 'San José de Maipo',
    'el_melocoton'      => 'El Melocotón',
    'lagunillas'        => 'Lagunillas',
    'el_toyo'           => 'El Toyo',
    'san_alfonso'       => 'San Alfonso',
    'el_ingenio'        => 'El Ingenio',
    'bollenar'          => 'Bollenar',
    'san_gabriel'       => 'San Gabriel',
    'el_yeso'           => 'El Yeso',
    'las_melosas'       => 'Las Melosas',
    'los_queltehues'    => 'Los Queltehues',
    'el_volcan'         => 'El Volcán',
    'banos_morales'     => 'Baños Morales',
    'lo_valdes'         => 'Lo Valdés',
    'el_romeral'        => 'El Romeral',
    'los_nogales'       => 'Los Nogales',
];

// Brechas del Plan Maestro. En proyectos.brecha_principal el texto empieza con
// el código (B1...B4) y una iniciativa puede tener dos ("B2 .../B3 ...").
$FILTRO_BRECHAS = [
    '1' => 'B1 Accesibilidad y ordenamiento de flujos',
    '2' => 'B2 Capacidad de acogida e infraestructura habilitante',
    '3' => 'B3 Puesta en valor de principales atributos',
    '4' => 'B4 Resiliencia y habitabilidad',
];

// Iniciativas de alcance comunal (campo Alcance de la ficha)
define('FILTRO_COMUNAL', "TRIM(p.localizacion_2) = 'Comunal'");

// Condición base: iniciativas visibles que tienen al menos una ubicación.
// Es la misma para el contador, los puntos y las cifras de cada filtro.
function filtro_where_base() {
    return "p.proyectos_status = 1
  AND (
        (p.point_x IS NOT NULL AND p.point_x <> 0 AND p.point_y IS NOT NULL AND p.point_y <> 0)
     OR EXISTS (SELECT 1 FROM ubicaciones u
                WHERE u.numero = p.numero
                  AND u.latitud  IS NOT NULL AND u.latitud  <> '' AND u.latitud  <> '0'
                  AND u.longitud IS NOT NULL AND u.longitud <> '' AND u.longitud <> '0')
  )";
}

// Lee un parámetro que puede venir como arreglo (filtro[]=a&filtro[]=b)
// o como lista separada por comas (filtro=a,b).
function filtro_valores($nombre) {
    $v = $_GET[$nombre] ?? ($_GET[$nombre . '[]'] ?? []);
    if (!is_array($v)) $v = explode(',', urldecode((string) $v));
    $v = array_map('trim', $v);
    return array_values(array_filter($v, function ($x) { return $x !== ''; }));
}

function filtro_enteros($nombre) {
    $ids = array_filter(array_map('intval', filtro_valores($nombre)), function ($n) { return $n > 0; });
    return array_values(array_unique($ids));
}

// Condiciones SQL de los filtros seleccionados.
// Dentro de un mismo filtro las opciones se suman (O); entre filtros se combinan (Y).
function filtro_condiciones($db) {
    global $FILTRO_LOCALIDADES, $FILTRO_BRECHAS;
    $c = [];

    // Localidades cubiertas
    $cols = array_values(array_intersect(filtro_valores('localidad'), array_keys($FILTRO_LOCALIDADES)));
    if ($cols) {
        // las iniciativas de alcance comunal benefician a todas las localidades
        $c[] = '(' . implode(' OR ', array_map(function ($col) { return "p.`$col` = 1"; }, $cols)) . " OR " . FILTRO_COMUNAL . ')';
    }

    // Etapa actual
    if ($ids = filtro_enteros('etapa')) {
        $c[] = 'p.cod_etapa_actual IN (' . implode(',', $ids) . ')';
    }

    // Sector
    if ($ids = filtro_enteros('sector')) {
        $c[] = 'p.cod_sector IN (' . implode(',', $ids) . ')';
    }

    // Brecha del Plan Maestro (B1...B4)
    $bs = array_values(array_intersect(filtro_valores('brecha'), array_keys($FILTRO_BRECHAS)));
    if ($bs) {
        $c[] = '(' . implode(' OR ', array_map(function ($b) { return "p.brecha_principal LIKE '%B$b%'"; }, $bs)) . ')';
    }

    // Atributo del territorio
    $at = filtro_valores('atributo');
    if ($at) {
        $at = array_map(function ($a) use ($db) { return "'" . mysqli_real_escape_string($db, $a) . "'"; }, $at);
        $c[] = 'p.atributo_al_que_responde IN (' . implode(',', $at) . ')';
    }

    // Proceso (se mantiene por compatibilidad, ya no aparece en el panel)
    if ($ids = filtro_enteros('proceso')) {
        $c[] = 'p.cod_actividad_actual IN (' . implode(',', $ids) . ')';
    }

    return $c;
}
