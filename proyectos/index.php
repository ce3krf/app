<?php 
// ************************************************************
//    __       _ _ _                  _   
//   / _|_   _| | | |_ _ __ _   _ ___| |_ 
//  | |_| | | | | | __| '__| | | / __| __|
//  |  _| |_| | | | |_| |  | |_| \__ \ |_ 
//  |_|  \__,_|_|_|\__|_|   \__,_|___/\__|
//                                         
// Autor: Marcelo Jiménez
// Fulltrust Software
// https://www.fulltrust.net
// Fecha última actualización: 2025-09-19 17:51:09
// ************************************************************

//error_reporting(E_ALL);
//ini_set('display_errors', 1);

@session_start();
$session = session_id();

include("../conf/db.php");	
	
$sql="set names utf8";
if(!$result = $db->query($sql)){
    die('Hay un error [' . $db->error . ']');
}


include_once("inc_filtros.php");

// ------------------------------------------------------------
// Opciones de los filtros del mapa, con la cantidad de iniciativas
// que hay en el mapa para cada opción. Solo se muestran opciones con iniciativas.
// ------------------------------------------------------------
$where_base = filtro_where_base();

function filtro_consulta($db, $sql) {
    $r = $db->query($sql);
    if (!$r) die('Hay un error [' . $db->error . ']');
    $filas = [];
    while ($f = $r->fetch_assoc()) $filas[] = $f;
    return $filas;
}

// Localidades cubiertas
$sumas = [];
foreach ($FILTRO_LOCALIDADES as $col => $nombre) $sumas[] = "SUM(p.`$col` = 1 OR " . FILTRO_COMUNAL . ") AS `$col`";
$fila = filtro_consulta($db, "SELECT " . implode(', ', $sumas) . " FROM proyectos p WHERE $where_base")[0];
$opt_localidad = [];
foreach ($FILTRO_LOCALIDADES as $col => $nombre) {
    if ((int) $fila[$col] > 0) $opt_localidad[] = ['valor' => $col, 'nombre' => $nombre, 'n' => (int) $fila[$col]];
}

// Etapa actual (en el orden del ciclo de desarrollo)
$opt_etapa = [];
foreach (filtro_consulta($db, "SELECT e.etapas_id, TRIM(e.etapas_descripcion) AS nombre, COUNT(p.id) AS n
        FROM proyectos p JOIN etapas e ON e.etapas_id = p.cod_etapa_actual
        WHERE $where_base GROUP BY e.etapas_id, e.etapas_descripcion ORDER BY e.etapas_id") as $f) {
    $opt_etapa[] = ['valor' => $f['etapas_id'], 'nombre' => $f['nombre'], 'n' => (int) $f['n']];
}

// Sector (solo los que tienen iniciativas en el mapa; se usan también en la simbología)
$opt_sector = [];
foreach (filtro_consulta($db, "SELECT s.sector_id, TRIM(s.sector_descripcion) AS nombre, TRIM(s.sector_color) AS color, COUNT(p.id) AS n
        FROM proyectos p JOIN sectores s ON s.sector_id = p.cod_sector
        WHERE $where_base GROUP BY s.sector_id, s.sector_descripcion, s.sector_color ORDER BY nombre") as $f) {
    $opt_sector[] = ['valor' => $f['sector_id'], 'nombre' => $f['nombre'], 'n' => (int) $f['n'], 'color' => $f['color']];
}

// Dibuja un grupo de filtros como fichas (chips) seleccionables
function filtro_grupo($titulo, $ayuda, $name, $opciones, $icono) {
    if (!$opciones) return;
    echo '<section class="fp-grupo" data-grupo="' . $name . '">';
    echo '<button type="button" class="fp-grupo-tit" aria-expanded="true">'
       . '<i class="' . $icono . '" aria-hidden="true"></i><span class="fp-grupo-nombre">' . htmlspecialchars($titulo) . '</span>'
       . '<span class="fp-chevron" aria-hidden="true"></span></button>';
    echo '<div class="fp-grupo-cuerpo"><p class="fp-ayuda">' . htmlspecialchars($ayuda) . '</p><div class="fp-chips">';
    foreach ($opciones as $o) {
        echo '<label class="fp-chip"><input type="checkbox" name="' . $name . '[]" value="' . htmlspecialchars($o['valor']) . '">';
        echo '<span class="fp-chip-in">';
        if (!empty($o['color'])) echo '<span class="fp-dot" style="background:' . htmlspecialchars($o['color']) . '"></span>';
        echo '<span class="fp-chip-txt">' . htmlspecialchars($o['nombre']) . '</span></span></label>';
    }
    echo '</div></div></section>';
}


$q = "update stats set visitas = visitas + 1";
if(!$preg = $db->query($q)){
	die('Ha ocurrido un error ejecutando la consulta [' . $db->error . ']');
}


?>


<!doctype html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">	
<title>PLAN MAESTRO PARA LA INVERSIÓN - ILUSTRE MUNICIPALIDAD DE SAN JOSÉ DE MAIPO</title>

<link rel="icon" type="image/png" href="favicon.png">



    <!-- Leaflet CSS y JS -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

    <!-- Leaflet MarkerCluster CSS y JS -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.4.1/dist/MarkerCluster.css" />
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.4.1/dist/MarkerCluster.Default.css" />
    
    <script src="https://unpkg.com/leaflet.markercluster@1.4.1/dist/leaflet.markercluster.js"></script>






<script src="https://code.jquery.com/jquery-3.6.1.js" integrity="sha256-3zlB5s2uwoUzrXK3BT7AX3FyvojsraNFxCc2vC/7pNI=" crossorigin="anonymous"></script>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/jquery-confirm/3.3.2/jquery-confirm.min.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery-confirm/3.3.2/jquery-confirm.min.js"></script>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-EVSTQN3/azprG1Anm3QDgpJLIm9Nao0Yz1ztcQTwFspd3yD65VohhpuuCOmLASjC" crossorigin="anonymous">
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js" integrity="sha384-MrcW6ZMFYlzcLA8Nl+NtUVF0sA7MsXsP1UyJoMp4YLEuNSfAP+JcXn/tWtIaxVXM" crossorigin="anonymous"></script>

<script src="https://kit.fontawesome.com/7c2086f90b.js" crossorigin="anonymous"></script>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js" integrity="sha512-GsLlZN/3F2ErC5ifS5QtgpiJtWd43JWSuIgh7mbzZ8zBps+dvLusV+eNQATqgA/HdeKFVgA5v3S/cIrLF7QnIg==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>

<script src="js/Bing.js"></script> 


<link rel="stylesheet" type="text/css" href="js/DataTables/dataTables.searchHighlight.css">

<link rel="stylesheet" type="text/css" href="js/DataTables/datatables.css">
<link rel="stylesheet" type="text/css" href="js/DataTables/buttons.dataTables.min.css">
<link rel="stylesheet" type="text/css" href="js/DataTables/dataTables.searchHighlight.css">
<script type="text/javascript" charset="utf8" src="js/DataTables/datatables.js"></script>
<script type="text/javascript" charset="utf8" src="js/DataTables/jquery.highlight.js"></script>
<script type="text/javascript" charset="utf8" src="js/DataTables/dataTables.searchHighlight.js"></script>







<link rel="stylesheet" href="css/styles-mapa.css">


</head>

<body style="margin:0px !important">


<!-- filtros -->
<div id="box" aria-hidden="true">
  <div class="fp-fondo" onclick="cerrarFiltros();"></div>
  <div class="fp-panel" role="dialog" aria-modal="true" aria-labelledby="fp-titulo">

    <div class="fp-cabecera">
      <div>
        <h2 id="fp-titulo">Filtrar iniciativas</h2>
        <p>Elige tu localidad, un tema o una etapa</p>
      </div>
      <button type="button" class="fp-cerrar" onclick="cerrarFiltros();" aria-label="Cerrar">&times;</button>
    </div>

    <form id="form1" name="form1" class="fp-cuerpo" onsubmit="return false;">
      <?php
      filtro_grupo('Localidad', '¿Qué iniciativas benefician a tu localidad?', 'localidad', $opt_localidad, 'fas fa-map-marker-alt');
      filtro_grupo('Tema', 'El área de la iniciativa. El color es el mismo de los puntos del mapa.', 'sector', $opt_sector, 'fas fa-tags');
      filtro_grupo('Etapa', '¿En qué etapa de su desarrollo está la iniciativa?', 'etapa', $opt_etapa, 'fas fa-stream');
      ?>
      <p class="fp-nota">Puedes marcar varias opciones.</p>
    </form>

    <div class="fp-pie">
      <button type="button" class="fp-btn fp-btn-sec" id="unselectall">Limpiar</button>
      <button type="button" class="fp-btn fp-btn-pri" id="aplicar1" onclick="procesar();">Ver iniciativas</button>
    </div>

  </div>
</div>


<!-- ficha de la iniciativa -->
<div id="panel-ficha" aria-hidden="true">
  <div class="fp-fondo" onclick="cerrarFicha();"></div>
  <div class="fp-panel fp-panel-ficha" role="dialog" aria-modal="true" aria-labelledby="ficha-titulo">
    <div class="fp-cabecera fp-cabecera-ficha">
      <h2 id="ficha-titulo">Ficha de la iniciativa</h2>
      <div class="compartir-caja" id="ficha-compartir">
        <button type="button" class="fp-compartir" onclick="menuCompartir();" aria-haspopup="true" aria-expanded="false" aria-label="Compartir esta iniciativa"><i class="fas fa-share-alt"></i> Compartir</button>
        <div class="compartir-menu" role="menu">
          <a role="menuitem" href="#" data-red="whatsapp"><span class="cm-ico cm-wsp"><i class="fab fa-whatsapp"></i></span>WhatsApp</a>
          <a role="menuitem" href="#" data-red="x"><span class="cm-ico cm-x">𝕏</span>X (Twitter)</a>
          <a role="menuitem" href="#" data-red="facebook"><span class="cm-ico cm-fb"><i class="fab fa-facebook-f"></i></span>Facebook</a>
          <a role="menuitem" href="#" data-red="copiar"><span class="cm-ico cm-link"><i class="fas fa-link"></i></span>Copiar enlace</a>
        </div>
      </div>
      <button type="button" class="fp-cerrar" onclick="cerrarFicha();" aria-label="Cerrar">&times;</button>
    </div>
    <div class="fp-cuerpo" id="ficha-contenido"></div>
  </div>
</div>


<div id="logo_container">
  <img src="img/logo.png" style="width: 120px; filter: drop-shadow(1px 1px 0px #222);">
</div>    




<div id="map_canvas"></div>

<div id="aviso" role="status" aria-live="polite"></div>	



<div id="m1">
  ...
</div>  

<div id="m2">
  <a class="tools" style="text-decoration:none; color:white" href="javascript:;" onclick="road();">Mapa</a> &nbsp; 
  <a class="tools" style="text-decoration:none; color:white" href="javascript:;" onclick="sat();">Satelite</a>&nbsp;
</div>  

<div id="m3">
  <a onclick="avance('', '');" href="javascript:;" style="text-decoration:none; color:white">
    <i class="fas fa-tasks"></i>&nbsp; Estado de avance
  </a>
</div>

<div id="m4">
  <a style="text-decoration:none; color:white" href="javascript:;">
    <i class="fa-regular fa-square-check"></i>&nbsp; Filtrar información<span id="filtros-activos"></span>
  </a>
</div>


<div id="m5">

  <a onclick="s();" style="text-decoration:none; color:white" href="javascript:;">
    <i class="fas fa-info-circle"></i> Simbología
  </a>

  <div id="m5-container">

  <ul>
<?php foreach ($opt_sector as $o) { ?>
  <li style="text-align:left !important; margin-left:-20px; list-style-type:none">
  <div class="square" style="background-color:<?php echo htmlspecialchars($o['color']);?>"></div><?php echo htmlspecialchars($o['nombre']);?>
  </li>
  <?php } ?>
  </ul>

  </div>

</div>




<div id="paneltabla">



  <div id="windowcontrols">  
    <a title="Ver / ocultar la lista de iniciativas" class="tools" href="javascript:;" onclick="restaurar();"><img id="icn" style="height:20px" src="img/list.png"></a>&nbsp;
  </div>  




 <!-- tools tabla --> 

<div  id ="sep30" style="height: 30px; clear:both"></div> 


<!-- tools tabla --> 


<div id="divs">
Mostrando <span id="filas">n</span> iniciativas  
&nbsp;  
  <input type="text" id="buscar" name="buscar" placeholder="Buscar">
  &nbsp;
  <!-- <a onclick="checkarea(); checktipo(); muestra();" style="color:white" href="javascript:;">Ver todos</a> -->
</div>  


<div id="esperar">
  <div class="image-wrapper">
    <img src="img/ajax-loader.svg" alt="Loading..." class="centered-image">
  </div>  
</div> 



  <table id="tabla" class="display" style="width: 100% !important;">
	<tbody>
	<thead>
    	<tr>
          <th class="encabezado" style="width:5% !important;text-align:center">VER</th>        
          <th class="encabezado" style="width:65%;">PROYECTO</th>        
          <th class="encabezado" style="width:10%;">SECTOR</th>                      
          <th class="encabezado" style="width:10%;">ESTADO</th>          
          <th class="encabezado" style="width:10%;">ORIGEN</th>                          
     	</tr>
    </thead>

	</tbody>
</table>



</div> 





<div id="snackbar">Some text some message..</div>











    <div id="cerca" role="button" tabindex="0" title="Ver iniciativas cerca de mí" aria-label="Ver iniciativas cerca de mí"><i class="fas fa-location-arrow"></i></div>

    <div id="zoom-in">
        +
    </div>  
    
    <div id="zoom-out">
        -
    </div> 

    <div id="ayuda" title="¿Cómo usar el mapa?" role="button" tabindex="0" aria-label="¿Cómo usar el mapa?">?</div>

    <div id="acerca">
        <img src="img/info.png" alt="Acerca de" style="width: 28px; padding-top: 3px; cursor: pointer !important;">
    </div>




<!-- busqueda -->
<div id="divsearch">

<input style="display:none" type="text" value="<?php echo $session;?>" name="palab" id="palab">
  
<div class="input-group" style="padding:0px">
        <input type="search" class="form-control" id="searchInput" placeholder="Buscar...">

        <button id="gosearch" type="button" class="btn btn-custom" onclick="muestra();">
            <i class="fas fa-search"></i>
        </button>
        
</div>

</div>
<!-- busqueda -->



<div id="wait">
  <img src="img/loader.svg" alt="Loading..." class="centered-image">
</div>



<input type="hidden" value="<?php echo $session;?>" name="token" id="token">




    <!-- Logos flotantes en la parte inferior -->
    <div class="floating-logos">
        <div class="logos">
            <a href="https://www.gobiernosantiago.cl/" target="_blank" rel="noopener">
                <img src="img/lgore.png" alt="Gobierno Regional Metropolitano de Santiago">
            </a>
            <a href="https://www.coresantiago.cl/" target="_blank" rel="noopener">
                <img src="img/lcore.png" alt="Consejo Regional Metropolitano">
            </a>
            <a href="https://www.sanjosedemaipo.cl/" target="_blank" rel="noopener">
                <img src="img/lsjm.png" alt="Ilustre Municipalidad de San José de Maipo">
            </a>
            <img src="img/lpulso-1.png" alt="Pulso Consultores">
        </div>
    </div>







    

<script src="app.js"></script> 

</body>
</html>



