// ************************************************************
// Autor: Marcelo Jiménez
// Fulltrust Software
// https://www.fulltrust.net
// Fecha última actualización: 2026-10-24
// ************************************************************

var max = true;
var min = true;
var url = '';
var howmany = 0;
var totalMapa = null;      // iniciativas en el mapa sin filtros
var peticionMapa = null;   // carga del mapa en curso
var iniciativas = {};       // id => { codigo, nombre, lat, lng } de las iniciativas cargadas
var enlaceRevisado = false; // el enlace directo (?i=P008) se procesa solo en la primera carga
var fichaActual = null;     // id de la iniciativa abierta en el panel
var usargps = false;
var w_avance = "";
var dlg = '';




function ColorLuminance(hex, lum) {
    // validate hex string
    hex = String(hex).replace(/[^0-9a-f]/gi, '');
    if (hex.length < 6) {
        hex = hex[0]+hex[0]+hex[1]+hex[1]+hex[2]+hex[2];
    }
    lum = lum || 0;
    // convert to decimal and change luminosity
    var rgb = "#", c, i;
    for (i = 0; i < 3; i++) {
        c = parseInt(hex.substr(i*2,2), 16);
        c = Math.round(Math.min(Math.max(0, c + (c * lum)), 255)).toString(16);
        rgb += ("00"+c).substr(c.length);
    }
    return rgb;
}

// muestra los proyectos
function muestra(sector, proceso, origen, estado) {
    layerGroup.clearLayers();

    $("#wait").show();

    var busca = $('#searchInput').val();

    // filtros marcados en el panel (localidad[], etapa[], sector[], brecha[], atributo[])
    var filtros = $('#form1').find('input[type=checkbox]:checked').serialize();

    howmany = 0;
    $('#m1').text('Cargando...');

    // si había una carga anterior en curso, se cancela para que no se mezclen sus resultados
    if (peticionMapa) peticionMapa.abort();
    var hayFiltros = filtros !== '' || (busca || '') !== '';

    peticionMapa = $.ajax({
        url: "datos.php?" + filtros + '&search=' + encodeURIComponent(busca || '') + "&token=" + $('#token').val(),
        type: 'GET',
        dataType: 'json',
        success: function (data) {

            j = 0;

            layerGroup.clearLayers();
            var n = (data && data.aaData) ? data.aaData.length : 0;
            if (!hayFiltros) totalMapa = n;
            howmany = n;
            // sin filtros: "35 iniciativas"; con filtros: "2 de 35 iniciativas"
            var conTotal = hayFiltros && totalMapa !== null;
            var ref = conTotal ? totalMapa : n;
            $('#m1').text((conTotal ? n + ' de ' + totalMapa : n) + (ref === 1 ? ' iniciativa' : ' iniciativas'));

            if (data && data.aaData) {
                for (var i = 0; i < data.aaData.length; i++) {

                    var id = data.aaData[i].id;
                    var lat = data.aaData[i].lat;
                    var lng = data.aaData[i].lng;
                    var nom = data.aaData[i].nombre;
                    var sector_id = data.aaData[i].sector_id;
                    var sector_descripcion = data.aaData[i].sector_descripcion || data.aaData[i].sector || '';
                    var color = data.aaData[i].sector_color || '#3388ff';
                    iniciativas[id] = {
                        codigo: data.aaData[i].codigo || '',
                        nombre: nom,
                        lat: parseFloat(lat) || (data.aaData[i].ubicaciones[0] || {}).lat,
                        lng: parseFloat(lng) || (data.aaData[i].ubicaciones[0] || {}).lng
                    };
                    var cuantos = 1;

                    // Ubicación principal
                    if (lat != null && lng != null && lat != '' && lng != '' && lat != '0' && lng != '0') 
                        agregar(id, lat, lng, nom, sector_id, color, cuantos, sector_descripcion, '');

                    // Ubicaciones adicionales: mismo color y la misma ficha que la iniciativa
                    var ubics = data.aaData[i].ubicaciones || [];
                    for (var k = 0; k < ubics.length; k++) {
                        agregar(id, ubics[k].lat, ubics[k].lng, nom, sector_id, color, cuantos, sector_descripcion, ubics[k].descripcion || '');
                    }

                }
            }
            // encuadra el mapa para que se vean todas las iniciativas mostradas
            if (n > 0) {
                var limites = layerGroup.getBounds();
                if (limites.isValid()) map.fitBounds(limites, { padding: [50, 50], maxZoom: 15 });
            }

            $("#wait").hide();
            if (!enlaceRevisado) { enlaceRevisado = true; abrirEnlaceDirecto(); }
        },
        error: function(xhr, status, error) {
            if (status === 'abort') return;   // carga reemplazada por una más nueva
            console.error("Error en la petición AJAX:");
            console.error("Status:", status);
            console.error("Error:", error);
            console.error("Response:", xhr.responseText);
            alert("Error al cargar los datos. Revisa la consola para más detalles.");
            $("#wait").hide();
        }
    });

}


// ubicacion: descripción de la ubicación adicional ('' = ubicación principal)
function agregar(id, lat, lng, nom, sector_id, color, cuantos, sector_descripcion, ubicacion){

    var icono = L.icon({ iconUrl: 'pins/c.png', iconSize: [48, 48] });    

    //console.log(cod + '-' + ubi + '-' + color);
        

//    try{

    var clr=''+color;
    var strk=clr;
    
    var originalColor = color;
    var oscurecido ='#ffffff'; // 
    strk = oscurecido;


    //var r = (cuantos * 2) + 10;
    var r = 30;

var marker = L.circleMarker([lat, lng], {
    color: strk,
    fillColor: clr,
    weight: 2,
    fillOpacity: 0.8,
    radius: 10,
    meters: 1,
    // datos de la iniciativa, usados por la lista de iniciativas de un grupo
    iniciativa: { id: id, nombre: nom, color: clr, sector: sector_descripcion, ubicacion: ubicacion }
}).addTo(layerGroup);

        




        var iniciativa = "iniciativa";
        if (cuantos > 1){
            var iniciativa = "iniciativas";
        }

        tooltip = "<b>" + nom +  "</b><br>";
        if (ubicacion) {
            tooltip = tooltip + "Ubicación: " + $('<div>').text(ubicacion).html() + "<br>";
        }
        tooltip = tooltip + "Sector: " + sector_descripcion + "<br>";
        tooltip = tooltip + '<span class="mas_info">'+"Click para más información"+ '</span>';

        marker.bindPopup(tooltip);
        marker.on('mouseover', function (e) {
            this.openPopup();
        });
        marker.on('mouseout', function (e) {
            this.closePopup();
        });
        marker.on('click', function (e) {
            L.DomEvent.stopPropagation(e);
            ver(id);
        });

//    } catch {
//    }

}





 // inicializa el mapa
 //$( document ).ready(function() {   


var map = L.map('map_canvas', {
    zoomControl: false,
    center: [-33.6405925,-70.3550152], // Specify the center coordinates of your map
    zoom: 12, // Specify the initial zoom level
    maxZoom: 18, // Specify the maximum zoom level
    minZoom: 5 // Specify the minimum zoom level
});

var maxBounds = L.latLngBounds(L.latLng(-90, -180), L.latLng(90, 180));
map.setMaxBounds(maxBounds);



L.control.scale({
    position: 'bottomright',
    metric: true,
    imperial: false
}).addTo(map);

// Agrega una clase al control
document.querySelector('.leaflet-control-scale').style.bottom = '180px';
document.querySelector('.leaflet-control-scale').style.right = '5px';


// grupos
var layerGroup = L.markerClusterGroup({
	spiderfyOnMaxZoom: false,   // en su lugar se muestra la lista de iniciativas del grupo
	showCoverageOnHover: true,
	zoomToBoundsOnClick: false, // el clic en un grupo se maneja en 'clusterclick'
	disableClusteringAtZoom: 20, // Adjust zoom level as needed
	//maxClusterRadius: 150 // Ungroup clusters at 50 meters apart
    spiderLegPolylineOptions: { weight: 1.5, color: '#222', opacity: 0.5 },
});
map.addLayer(layerGroup);


// ------------------------------------------------------------
// Clic en un grupo (círculo naranjo con número):
// - si el grupo se puede separar acercando el mapa, se acerca (comportamiento normal);
// - si sus puntos están tan juntos que no se separan ni con el zoom máximo,
//   se muestra una lista con las iniciativas que contiene, para abrir cada ficha.
// ------------------------------------------------------------
function grupoNoSeSepara(cluster) {
    var b = cluster.getBounds();
    var zMax = map.getMaxZoom();
    var ne = map.project(b.getNorthEast(), zMax);
    var sw = map.project(b.getSouthWest(), zMax);
    var radio = layerGroup.options.maxClusterRadius;
    if (typeof radio !== 'number') radio = 80;
    // ya estamos en el zoom máximo, o ni con el zoom máximo los puntos quedan separados
    return map.getZoom() >= zMax || ne.distanceTo(sw) < radio;
}

function escaparHtml(t) {
    return $('<div>').text(t == null ? '' : String(t)).html();
}

function listaIniciativasGrupo(cluster) {
    // una entrada por iniciativa (una iniciativa puede tener varios puntos en el grupo)
    var porId = {}, orden = [];
    cluster.getAllChildMarkers().forEach(function (m) {
        var d = m.options.iniciativa;
        if (!d) return;
        if (!porId[d.id]) { porId[d.id] = { d: d, ubicaciones: [] }; orden.push(d.id); }
        if (d.ubicacion) porId[d.id].ubicaciones.push(d.ubicacion);
    });
    orden.sort(function (a, b) { return String(porId[a].d.nombre).localeCompare(String(porId[b].d.nombre), 'es'); });

    var n = orden.length;
    var html = '<div class="grupo-lista">'
             + '<div class="grupo-lista-titulo">' + n + (n === 1 ? ' iniciativa' : ' iniciativas') + ' en este lugar</div>'
             + '<ul>';
    orden.forEach(function (id) {
        var it = porId[id], d = it.d;
        var detalle = escaparHtml(d.sector);
        if (it.ubicaciones.length) detalle += ' · Ubicación: ' + escaparHtml(it.ubicaciones.join(', '));
        html += '<li><a href="javascript:;" class="grupo-lista-item" data-id="' + escaparHtml(id) + '">'
              + '<span class="grupo-lista-punto" style="background:' + escaparHtml(d.color) + '"></span>'
              + '<span class="grupo-lista-texto"><span class="grupo-lista-nombre">' + escaparHtml(d.nombre) + '</span>'
              + '<span class="grupo-lista-detalle">' + detalle + '</span></span></a></li>';
    });
    html += '</ul><div class="grupo-lista-pie">Haz clic en una iniciativa para ver su ficha</div></div>';
    return html;
}

layerGroup.on('clusterclick', function (e) {
    var cluster = e.layer;
    if (!grupoNoSeSepara(cluster)) {
        cluster.zoomToBounds({ padding: [30, 30] });
        return;
    }
    L.popup({ className: 'grupo-popup', maxWidth: 320, minWidth: 240, autoPanPadding: [20, 20] })
        .setLatLng(cluster.getLatLng())
        .setContent(listaIniciativasGrupo(cluster))
        .openOn(map);
});

// clic en una iniciativa de la lista: cierra la lista y abre la ficha
$(document).on('click', '.grupo-lista-item', function () {
    map.closePopup();
    ver($(this).data('id'));
});





osm = new L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
});
map.addLayer(osm);

muestra();
restaurar();

//});  



function clearBaseLayers() {
    if (map.hasLayer(osm)) {
        map.removeLayer(osm);
    }
    if (typeof esri !== 'undefined' && map.hasLayer(esri)) {
        map.removeLayer(esri);
    }
}

function road() {
    clearBaseLayers()

    // Remove any existing attribution
    osm = new L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
    });
    map.addLayer(osm);
}

function sat() {
    clearBaseLayers()

    // Add satellite tile layer (Esri World Imagery)
    esri = new L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
        attribution: 'Tiles &copy; Esri | Source: Esri, i-cubed, USDA, USGS, AEX, GeoEye, Getmapping, Aerogrid, IGN, IGP, UPR-EGP, and the GIS User Community'
    });
    map.addLayer(esri);
}


function opciones(){
	$('#box').toggle();
};







function tabla(url) {


	console.log(url);

$('#tabla').DataTable({
			
	destroy: true,
	pagingType: 'full_numbers',
	processing: true,
	serverSide: false,
	ajax: {
			url: url,
	},
	
	paging: true,
	searching: false,
	autoWidth: true,
	select: false, 
	lengthMenu: [[10, 25, 50, 100, -1], [10, 25, 50, 100, 'Todos']],				

	language: {
			//"url": "js/DataTables/es-ES.json",
			infoFiltered: "",
			processing: '<div style="text-align:center">Cargando el listado. Espere un momento...<br><br><i class="fa fa-spinner fa-pulse fa-3x fa-fw"></i><span class="sr-only">Cargando...</span></div>',							
		"sProcessing":     "Procesando...",
		"sLengthMenu":     "Mostrar _MENU_ registros",
		"sZeroRecords":    "No se encontraron resultados",
		"sEmptyTable":     "NingÃºn dato disponible en esta tabla",
		"sInfo":           "Mostrando registros del _START_ al _END_ de un total de _TOTAL_ registros",
		"sInfoEmpty":      "Mostrando registros del 0 al 0 de un total de 0 registros",
		"sInfoFiltered":   "(filtrado de un total de _MAX_ registros)",
		"sInfoPostFix":    "",
		"sSearch":         "Buscar:",
		"sUrl":            "",
		"sInfoThousands":  ",",
		"sLoadingRecords": "Cargando...",
		"oPaginate": {
			"sFirst":    "Primero",
			"sLast":     "Ãšltimo",
			"sNext":     "Siguiente",
			"sPrevious": "Anterior"
		},
		"oAria": {
			"sSortAscending":  ": Activar para ordenar la columna de manera ascendente",
			"sSortDescending": ": Activar para ordenar la columna de manera descendente"
		}					
				
				
	},
	order: [[3, 'asc']],
	initComplete: function() {
		console.log('init');
	},
	
	searchHighlight: true,				
	
	columnDefs: [

	// Columna 0: Botón ver
	{ data: 'id', 
		render: function ( data, type, row ) { 
			return '<center><a style="color:white" href="javascript:;" onclick="ver('+row.id+');"><i class="fas fa-info-circle fa-2x"></i></a></center>';
		},
		targets: 0
	},

	// Columna 1: Nombre del proyecto
	{ data: 'nombre', 
		render: function ( data, type, row ) {  
			var cadena = '<b>' + (row.nombre || '') + '</b>';
			if (row.codigo_idi) cadena += ' <small style="color:#aaa">IDI: ' + row.codigo_idi + '</small>';
			return cadena;
		},
		targets: 1
	},

	// Columna 2: Sector (ahora varchar directo, sin JOIN)
	{ data: 'sector', 
		render: function ( data, type, row ) {  
			var txt = data || '';
			if (row.subsector) txt += '<br><small style="color:#aaa">' + row.subsector + '</small>';
			return txt;
		},
		targets: 2
	},

	// Columna 3: Etapa (ahora varchar directo, sin JOIN)
	{ data: 'etapa', 
		render: function ( data, type, row ) { return data || ''; },
		targets: 3
	},

	// Columna 4: Proceso (proyectos.actividad_actual)
	{ data: 'procesos_descripcion', 
		render: function ( data, type, row ) { return data || ''; },
		targets: 4
	},

	],
	
	});

}


// ------------------------------------------------------------
// Ficha de la iniciativa: se abre en un panel lateral, igual que los filtros
// ------------------------------------------------------------
var fichaPeticion = null;

function ver(id){
    abrirPanelLateral('Ficha de la iniciativa', 'verproyecto.php', { proyectos_id: id }, 'Cargando la ficha...');
    fichaActual = id;
    $('#ficha-compartir').show();
    // la dirección del navegador queda apuntando a la iniciativa (sirve para compartirla o guardarla)
    var ini = iniciativas[id];
    if (ini && ini.codigo && window.history && history.replaceState) {
        history.replaceState(null, '', '?i=' + encodeURIComponent(ini.codigo));
    }
}

// Enlace directo: plansanjosedemaipo.cl/?i=P008 abre el mapa con esa iniciativa
function abrirEnlaceDirecto(){
    var cod = new URLSearchParams(window.location.search).get('i');
    if (!cod) return;
    cod = cod.trim().toUpperCase();
    for (var id in iniciativas) {
        var ini = iniciativas[id];
        if (String(ini.codigo).toUpperCase() === cod || String(id) === cod) {
            if (ini.lat && ini.lng) map.setView([ini.lat, ini.lng], 15);
            ver(id);
            return;
        }
    }
    aviso('No encontramos la iniciativa ' + cod + ' en el mapa.');
}

function urlIniciativa(id){
    var ini = iniciativas[id] || {};
    return window.location.origin + window.location.pathname + '?i=' + encodeURIComponent(ini.codigo || id);
}

// Botón "Compartir" de la ficha: menú con WhatsApp, X, Facebook y copiar enlace
function menuCompartir(){
    var $c = $('#ficha-compartir').toggleClass('abierto');
    $c.find('.fp-compartir').attr('aria-expanded', $c.hasClass('abierto'));
}
function cerrarMenuCompartir(){
    $('#ficha-compartir').removeClass('abierto').find('.fp-compartir').attr('aria-expanded', 'false');
}
$(document).on('click', function (e) {
    if (!$(e.target).closest('#ficha-compartir').length) cerrarMenuCompartir();
});
$(document).on('click', '.compartir-menu a', function (e) {
    e.preventDefault();
    if (!fichaActual) return;
    var ini = iniciativas[fichaActual] || {};
    var url = urlIniciativa(fichaActual);
    var titulo = ini.nombre || 'Iniciativa del Plan Maestro de Inversión de San José de Maipo';
    var texto = titulo + ' | Plan Maestro de Inversión de San José de Maipo';
    var destino = {
        whatsapp: 'https://wa.me/?text=' + encodeURIComponent(texto + '\n' + url),
        x:        'https://twitter.com/intent/tweet?text=' + encodeURIComponent(texto) + '&url=' + encodeURIComponent(url),
        facebook: 'https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(url)
    }[$(this).data('red')];
    cerrarMenuCompartir();
    if (destino) { window.open(destino, '_blank', 'noopener'); return; }
    copiarTexto(url);
});

function copiarTexto(texto){
    function respaldo() {
        // para navegadores o conexiones sin acceso al portapapeles
        var $t = $('<textarea readonly>').val(texto).css({ position: 'fixed', top: '-1000px' }).appendTo('body');
        $t[0].select();
        var ok = false;
        try { ok = document.execCommand('copy'); } catch (err) {}
        $t.remove();
        if (ok) aviso('Enlace copiado. Pégalo donde quieras compartirlo.');
        else window.prompt('Copia este enlace:', texto);
    }
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(texto).then(function () {
            aviso('Enlace copiado. Pégalo donde quieras compartirlo.');
        }, respaldo);
    } else {
        respaldo();
    }
}

// Mensaje breve en la parte inferior de la pantalla
var avisoTimer = null;
function aviso(texto){
    clearTimeout(avisoTimer);
    $('#aviso').text(texto).addClass('visible');
    avisoTimer = setTimeout(function () { $('#aviso').removeClass('visible'); }, 3500);
}

// Botón "Cerca de mí": centra el mapa en la ubicación de la persona
var capaUbicacion = null;
function cercaDeMi(){
    if (!window.isSecureContext) {
        aviso('Tu ubicación solo se puede usar si el sitio se abre con https://');
        return;
    }
    if (!navigator.geolocation) { sinUbicacion('Tu navegador no permite obtener la ubicación.'); return; }
    $('#cerca').addClass('buscando');
    aviso('Buscando tu ubicación...');

    function exito(pos) {
        $('#cerca').removeClass('buscando');
        var lat = pos.coords.latitude, lng = pos.coords.longitude;
        if (capaUbicacion) map.removeLayer(capaUbicacion);
        capaUbicacion = L.layerGroup([
            L.circle([lat, lng], { radius: Math.min(pos.coords.accuracy || 0, 1000), color: '#1a73e8', weight: 1, fillOpacity: 0.1, interactive: false }),
            L.circleMarker([lat, lng], { radius: 8, color: '#ffffff', weight: 3, fillColor: '#1a73e8', fillOpacity: 1 }).bindTooltip('Estás aquí')
        ]).addTo(map);
        map.setView([lat, lng], 14);
        var enComuna = lat > -34.1 && lat < -33.3 && lng > -70.6 && lng < -69.7;
        aviso(enComuna ? 'Estás aquí. Toca un punto cercano para ver su ficha.'
                       : 'Estás fuera de la comuna de San José de Maipo, por eso no verás iniciativas cerca.');
    }

    function falla(err) {
        $('#cerca').removeClass('buscando');
        if (err && err.code === 1) {
            sinUbicacion('El navegador no tiene permiso para usar tu ubicación. Puedes activarlo en el ícono junto a la dirección del sitio.');
        } else if (err && err.code === 3) {
            sinUbicacion('Tu ubicación está tardando demasiado en encontrarse.');
        } else {
            sinUbicacion('Este navegador o equipo no pudo calcular tu ubicación.');
        }
    }

    // primero la ubicación rápida (red wifi); si falla, se intenta con GPS
    navigator.geolocation.getCurrentPosition(exito, function (err) {
        if (err && err.code === 1) { falla(err); return; }
        navigator.geolocation.getCurrentPosition(exito, falla, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
    }, { enableHighAccuracy: false, timeout: 8000, maximumAge: 300000 });
}

// Si no se obtiene la ubicación, se ofrece elegir la localidad en los filtros
function sinUbicacion(motivo){
    aviso(motivo + ' Elige tu localidad en los filtros.');
    setTimeout(function () {
        abrirFiltros();
        var $g = $('#form1 .fp-grupo[data-grupo="localidad"]').removeClass('cerrado');
        $('#form1').scrollTop(0);
    }, 1200);
}
$(document).on('click', '#cerca', cercaDeMi);
$(document).on('keydown', '#cerca', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); cercaDeMi(); } });

// Abre el panel lateral derecho y carga en él el contenido de una página
function abrirPanelLateral(titulo, url, datos, textoCarga){
    cerrarFiltros();
    $('#ficha-titulo').text(titulo);
    $('#panel-ficha').attr('aria-hidden', 'false').addClass('abierto');
    $('body').addClass('fp-sin-scroll');

    var $c = $('#ficha-contenido');
    $c.html('<div class="ficha-cargando"><i class="fa fa-spinner fa-pulse"></i> ' + (textoCarga || 'Cargando...') + '</div>').scrollTop(0);

    if (fichaPeticion) fichaPeticion.abort();
    fichaPeticion = $.get(url, $.extend({}, datos, { x: Math.random() }))
        .done(function (html) {
            $c.html(html).scrollTop(0);
        })
        .fail(function (xhr, status) {
            if (status === 'abort') return;
            $c.html('<div class="ficha-cargando">No se pudo cargar la información. Inténtalo nuevamente.</div>');
        });
}

// Botón "?": guía rápida para la comunidad
function ayuda(){
    abrirPanelLateral('¿Cómo usar el mapa?', 'ayuda.php', {}, 'Cargando...');
    fichaActual = null;
    $('#ficha-compartir').hide();
}
$(document).on('click', '#ayuda', ayuda);
$(document).on('keydown', '#ayuda', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); ayuda(); } });

function cerrarFicha() {
    if (fichaPeticion) fichaPeticion.abort();
    fichaActual = null;
    if (window.history && history.replaceState && window.location.search) history.replaceState(null, '', window.location.pathname);
    $('#panel-ficha').attr('aria-hidden', 'true').removeClass('abierto');
    if (!$('#box').hasClass('abierto')) $('body').removeClass('fp-sin-scroll');
}

function acerca(){

    var x = Math.random();
	$.confirm({
		title: '',
		type: 'default', // Remove 'blue' to avoid predefined styles
		boxWidth: '1200px',
		typeAnimated: true,
		closeIcon: true,
		useBootstrap: false,
		buttons: {
			info: {
				text: 'Continuar',
				btnClass: 'btn-custom', // Use a custom class
				action: function () {
				}
			}
		},
		content: 'url:acerca.php?x='+x
	});


}




function checkarea(){
	$("#form1 input[name='sector[]']").prop( "checked" , true );	
}		



function restaurar(){

    if(min){

        $("#paneltabla").animate({
            height: "50px",
            width: "250px"
        }, 200);

        $('#paneltabla').css('pointer-events', 'none');
        $('#paneltabla').css('opacity', '0.7');
        $('#paneltabla').css('background-color', 'rgba(0, 0, 0, 0.5)');


        min = false;

    } else {

        $("#paneltabla").animate({
            height: "70vh",
            width: "450px"
        }, 200);

        $('#paneltabla').css('pointer-events', 'all');
        $('#paneltabla').css('opacity', '1');
        $('#paneltabla').css('background-color', 'rgba(0, 0, 0, 0.8)');

        min = true;

    }


}









    var marker;
    var gpslat;
    var gpslng;



    map.on('click', function(e) {

    var coord = e.latlng;
    gpslat = coord.lat;
    gpslng = coord.lng;
    //console.log( gpslat + " " + gpslng );
  
    if (!usargps){
      //muestra el punto en la locación en que se hizo click
      //addo(gpslat, gpslng);
    }
  
  
    $.get('https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat='+gpslat+'&lon='+gpslng, function(data){
      
      var calle = data.address.road;
      if (typeof calle == 'undefined'){
        calle = '';
      }
      var numero = data.address.house_number;
      if (typeof numero == 'undefined'){
        numero = '';
      }    
      var ciudad = data.address.city;
      if (typeof ciudad == 'undefined'){
        ciudad = '';
      } else {
        ciudad = ', '+data.address.city;
      }   
      
      var x = document.getElementById("snackbar");
      x.innerHTML = calle+' '+numero+ciudad;
      x.className = "show";
      
    
      // After 3 seconds, remove the show class from DIV
      setTimeout(function(){ x.className = x.className.replace("show", ""); }, 3000);
      
    });
  
    
  
    });




    // Simbología: se abre con el alto justo para su contenido
    // (y con barra de desplazamiento si no cabe en la pantalla)
    function s(){
        var $m = $("#m5"), el = $m[0];
        if (!$m.hasClass('abierto')) {
            var ancho = 260;
            var alto0 = $m.css('height'), ancho0 = $m.css('width');
            $m.css({ width: ancho + 'px', height: 'auto' });
            var alto = el.scrollHeight;
            var maximo = window.innerHeight - el.getBoundingClientRect().top - 20;
            $m.css({ width: ancho0, height: alto0 });
            $m.addClass('abierto').stop().animate({ height: Math.min(alto, maximo) + 'px', width: ancho + 'px' }, 200, function () {
                $m.css('overflow-y', alto > maximo ? 'auto' : 'hidden');
            });
        } else {
            $m.removeClass('abierto').css('overflow-y', 'hidden').stop().animate({ height: '30px', width: '160px' }, 200);
        }
    };






      function avance(sector, proceso) {
        var x = Math.random();
        var w_avance = $.confirm({
            title: '',
            type: 'default', // Remove 'blue' to avoid predefined styles
            boxWidth: '95%',
            typeAnimated: true,
            closeIcon: true,
            useBootstrap: false,
            buttons: {
                info: {
                    text: 'Continuar',
                    btnClass: 'btn-custom', // Use a custom class
                    action: function () {}
                }
            },
            content: 'url:avance.php?sector=' + sector + '&proceso=' + proceso + "&x=" + x
        });
    }
         






    function darkenColor(hexColor, percent) {
        // Convert hex to RGB
        var r = parseInt(hexColor.slice(1, 3), 16);
        var g = parseInt(hexColor.slice(3, 5), 16);
        var b = parseInt(hexColor.slice(5, 7), 16);
    
        // Calculate HSL values
        var hsl = rgbToHsl(r, g, b);
    
        // Decrease lightness by the specified percent
        hsl[2] *= 1 - percent;
    
        // Convert HSL back to RGB
        var rgb = hslToRgb(hsl[0], hsl[1], hsl[2]);
    
        // Convert RGB to hex
        var darkHexColor = rgbToHex(rgb[0], rgb[1], rgb[2]);
    
        return darkHexColor;
    }
    
    function rgbToHsl(r, g, b) {
        r /= 255;
        g /= 255;
        b /= 255;
        var max = Math.max(r, g, b),
            min = Math.min(r, g, b);
        var h, s, l = (max + min) / 2;
    
        if (max === min) {
            h = s = 0;
        } else {
            var d = max - min;
            s = l > 0.5 ? d / (2 - max - min) : d / (max + min);
            switch (max) {
                case r: h = (g - b) / d + (g < b ? 6 : 0); break;
                case g: h = (b - r) / d + 2; break;
                case b: h = (r - g) / d + 4; break;
            }
            h /= 6;
        }
    
        return [h, s, l];
    }
    
    function hslToRgb(h, s, l) {
        var r, g, b;
    
        if (s === 0) {
            r = g = b = l; // achromatic
        } else {
            var hue2rgb = function (p, q, t) {
                if (t < 0) t += 1;
                if (t > 1) t -= 1;
                if (t < 1 / 6) return p + (q - p) * 6 * t;
                if (t < 1 / 2) return q;
                if (t < 2 / 3) return p + (q - p) * (2 / 3 - t) * 6;
                return p;
            };
    
            var q = l < 0.5 ? l * (1 + s) : l + s - l * s;
            var p = 2 * l - q;
            r = hue2rgb(p, q, h + 1 / 3);
            g = hue2rgb(p, q, h);
            b = hue2rgb(p, q, h - 1 / 3);
        }
    
        return [Math.round(r * 255), Math.round(g * 255), Math.round(b * 255)];
    }
    
    function rgbToHex(r, g, b) {
        return "#" + ((1 << 24) | (r << 16) | (g << 8) | b).toString(16).slice(1);
    }
    




    function cierra() {
        dlg.close();
    }






    // zoom
    $('#zoom-in').on('click', function () {
        map.zoomIn();
    });

    $('#zoom-out').on('click', function () {
        map.zoomOut();
    });    

    $('#acerca').on('click', function () {
        acerca();
    });    




    $(document).ready(function() {
        // Show "acerca" if more than one hour has passed since last time
        var lastAcerca = localStorage.getItem('acercaLastShown');
        var now = Date.now();
        if (!lastAcerca || now - parseInt(lastAcerca, 10) > 3600000) { // 1 hour = 3600000 ms
            //acerca();
            localStorage.setItem('acercaLastShown', now.toString());
        }
    });



$('#m4').on('click', function () {
    abrirFiltros();
});


// ------------------------------------------------------------
// Panel de filtros
// ------------------------------------------------------------
var fpTimer = null, fpPeticion = null;

function abrirFiltros() {
    $('#box').attr('aria-hidden', 'false').addClass('abierto');
    $('body').addClass('fp-sin-scroll');
    actualizarFiltros();
}

function cerrarFiltros() {
    $('#box').attr('aria-hidden', 'true').removeClass('abierto');
    $('body').removeClass('fp-sin-scroll');
}

// Conteo en vivo del botón "Ver N iniciativas"
function actualizarFiltros() {
    var total = $('#form1 input:checked').length;
    $('#unselectall').prop('disabled', total === 0);

    clearTimeout(fpTimer);
    fpTimer = setTimeout(function () {
        if (fpPeticion) fpPeticion.abort();
        var $b = $('#aplicar1').addClass('cargando');
        fpPeticion = $.getJSON('datos.php?' + $('#form1').find('input:checked').serialize()
                + '&search=' + encodeURIComponent($('#searchInput').val() || '') + '&token=' + $('#token').val())
            .done(function (d) {
                var n = (d && d.aaData) ? d.aaData.length : 0;
                $b.prop('disabled', n === 0)
                  .text(n === 0 ? 'Sin iniciativas con estos filtros' : 'Ver ' + n + (n === 1 ? ' iniciativa' : ' iniciativas'));
            })
            .always(function () { $b.removeClass('cargando'); });
    }, 150);
}

$(document).on('change', '#form1 input[type=checkbox]', actualizarFiltros);

// abrir / cerrar un grupo
$(document).on('click', '.fp-grupo-tit', function () {
    var $g = $(this).closest('.fp-grupo').toggleClass('cerrado');
    $(this).attr('aria-expanded', !$g.hasClass('cerrado'));
});

// cerrar con la tecla Esc
$(document).on('keydown', function (e) {
    if (e.key !== 'Escape') return;
    if ($('#panel-ficha').hasClass('abierto')) cerrarFicha();
    else if ($('#box').hasClass('abierto')) cerrarFiltros();
});

// Limpiar: desmarca todas las opciones
$("#unselectall").click(function(){
    $("#form1 input[type='checkbox']").prop("checked", false);
    actualizarFiltros();
});

// Aplicar filtros
function procesar() {
    cerrarFiltros();

    // sector y proceso se mantienen como variables globales (los usa la ventana de avance)
    sector = $("#form1 input[name='sector[]']:checked").map(function () { return this.value; }).get().join(',');
    proceso = '';

    // indicador de filtros activos en el botón "Filtrar información"
    var n = $("#form1 input[type='checkbox']:checked").length;
    $('#filtros-activos').toggleClass('activo', n > 0).attr('title', n ? 'Hay filtros aplicados' : '');

    muestra();
}