<?php
// ************************************************************
// Seguimiento de la cartera de iniciativas
// Indicadores de Proceso, Economía y Resultados Finales
// ************************************************************

@session_start();
include_once("../conf/db.php");
include('functions.php');

function h($v) {
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

// Los datos de cada gráfico se cargan por AJAX desde su propia API:
//   api/seguimiento_etapas.php             -> Iniciativas por etapa actual
//   api/seguimiento_avance_financiero.php  -> Avance financiero (% gastado)
//   api/seguimiento_costo_unitario.php     -> M$ gastados por unidad del indicador
//   api/seguimiento_meta_fisica.php        -> Avance según meta física
//   api/seguimiento_brechas.php            -> Avance de brechas (sin filtros)
// Cada API define sus propios filtros.
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo h($row_param["parametros_titulo"] ?? 'Seguimiento'); ?></title>
<link rel="icon" type="image/png" href="../favicon.png">
<script src="js/jquery-3.5.1.min.js"></script>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.2/css/all.min.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.5.1/dist/chart.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<link rel="stylesheet" href="css/styles.css"/>

<style>
/* Paleta del sistema (Panel de Control y ficha de iniciativa) */
:root {
    --seg-tinta:   #023047;
    --seg-azul:    #1a5276;
    --seg-texto:   #495057;
    --seg-suave:   #6c757d;
    --seg-linea:   #dee2e6;
    --seg-fondo:   #f4f8fc;
    --seg-acento:  #4a8ecd;
    --seg-acento2: #b8cfe8;
    --seg-ambar:   #f0a500;
}

.seg-wrap { max-width: 1180px; }

/* Encabezado de sección: azul plano, texto blanco, acento ámbar */
.ficha-seccion {
    display: flex;
    align-items: center;
    gap: 12px;
    background: var(--seg-azul);
    color: #fff;
    border-left: 6px solid var(--seg-ambar);
    border-radius: 8px;
    padding: 11px 16px;
    margin: 8px 0 22px;
    box-shadow: 0 2px 8px rgba(2, 48, 71, .15);
}
.ficha-seccion-icono {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    border-radius: 50%;
    background: rgba(255, 255, 255, .16);
    color: #fff;
    font-size: 15px;
    flex-shrink: 0;
}
.ficha-seccion-titulo {
    font-size: 16px;
    font-weight: 700;
    letter-spacing: 1px;
    text-transform: uppercase;
    color: #fff;
}
.seg-bloque { margin-bottom: 56px; }

/* Tarjeta */
.seg-card {
    background: #fff;
    border: 1px solid var(--seg-linea);
    border-radius: 10px;
    padding: 22px 24px;
}
.seg-card-cab {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 16px;
    flex-wrap: wrap;
    margin-bottom: 18px;
}
.seg-card-titulo { font-size: 16px; font-weight: 600; color: var(--seg-tinta); margin: 0; }
.seg-card-sub    { font-size: 13px; color: var(--seg-suave); margin: 2px 0 0; }

/* Filtros */
.seg-filtros {
    background: var(--seg-fondo);
    border: 1px solid var(--seg-linea);
    border-radius: 8px;
    padding: 14px 16px;
    margin-bottom: 20px;
}
.seg-filtros label {
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: .6px;
    color: var(--seg-suave);
    margin-bottom: 4px;
}
.seg-filtros .form-select { font-size: 13px; border-color: var(--seg-linea); }
.seg-filtros .form-select:focus { border-color: var(--seg-acento); box-shadow: none; }
.seg-filtros .form-select.activo { border-color: var(--seg-acento); color: var(--seg-tinta); font-weight: 500; }

/* Botones discretos */
.btn-seg {
    font-size: 13px;
    border: 1px solid var(--seg-linea);
    background: #fff;
    color: var(--seg-texto);
    border-radius: 6px;
    padding: 6px 12px;
}
.btn-seg:hover { border-color: var(--seg-acento); color: var(--seg-tinta); background: #fff; }
.btn-seg i { color: var(--seg-acento); }

/* Cifras resumen */
.seg-kpi {
    border-radius: 8px;
    border-left: 4px solid var(--kpi-color);
    background: var(--kpi-fondo);
    padding: 12px 16px;
    height: 100%;
}
.seg-kpi-etiqueta {
    font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .5px;
    color: var(--seg-suave); margin-bottom: 4px;
}
.seg-kpi-valor { font-size: 26px; font-weight: 700; color: var(--seg-tinta); line-height: 1.15; }
.seg-kpi-1 { --kpi-color: #4a8ecd; --kpi-fondo: #e8f4f8; }
.seg-kpi-2 { --kpi-color: #4a8f5e; --kpi-fondo: #e8f5e9; }
.seg-kpi-3 { --kpi-color: #d17a4f; --kpi-fondo: #fff3e0; }
.seg-punto { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 8px; vertical-align: middle; }

/* Tabla de datos */
.seg-tabla { font-size: 13px; margin: 0; }
.seg-tabla th {
    font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .5px;
    color: var(--seg-suave); border-bottom: 1px solid var(--seg-linea) !important; background: transparent;
}
.seg-tabla td { color: var(--seg-texto); border-color: var(--seg-linea); vertical-align: middle; }
.seg-tabla tfoot td { font-weight: 600; color: var(--seg-tinta); border-top: 1px solid var(--seg-acento2); }
.seg-mini-barra { height: 6px; background: var(--seg-fondo); border-radius: 3px; overflow: hidden; min-width: 60px; }
.seg-mini-barra span { display: block; height: 100%; border-radius: 3px; }

.seg-card { transition: opacity .15s; }
.seg-cargando { opacity: .55; pointer-events: none; }

.seg-subtitulo {
    font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .5px;
    color: var(--seg-suave); margin-bottom: 8px;
}
.seg-leyenda { display: flex; gap: 18px; flex-wrap: wrap; font-size: 12px; color: var(--seg-texto); margin-top: 6px; }
.seg-ref { color: #adb5bd !important; font-style: italic; }

/* Tablas destacadas: encabezados con fondo y totales marcados */
.seg-tabla-titulo {
    font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: .6px;
    color: var(--seg-tinta);
    border-left: 4px solid var(--seg-ambar);
    padding: 2px 0 2px 10px;
    margin-bottom: 10px;
}
.seg-tabla-dest thead th {
    background: #eaf0fb !important;
    color: var(--seg-tinta) !important;
    font-weight: 700;
    border-bottom: 2px solid var(--seg-acento2) !important;
    vertical-align: bottom;
    padding-top: 10px; padding-bottom: 10px;
}
.seg-tabla-dest tfoot td {
    background: #eaf0fb;
    color: var(--seg-tinta);
    font-weight: 700;
    border-top: 2px solid var(--seg-acento2);
}

.seg-aviso {
    background: var(--seg-fondo); border: 1px solid var(--seg-linea); border-left: 4px solid var(--seg-acento);
    border-radius: 8px; padding: 14px 16px; font-size: 13px; color: var(--seg-texto);
}

/* Índice horizontal de secciones */
html { scroll-behavior: smooth; }
.seg-bloque, .seg-card { scroll-margin-top: 80px; }
.seg-indice {
    display: flex;
    flex-wrap: wrap;
    gap: 10px 14px;
    background: #fff;
    border: 1px solid var(--seg-linea);
    border-radius: 10px;
    padding: 10px 14px;
    margin-bottom: 28px;
}
.seg-indice-grupo {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    padding-right: 14px;
    border-right: 1px solid var(--seg-linea);
}
.seg-indice-grupo:last-child { border-right: 0; padding-right: 0; }
.seg-indice a {
    font-size: 12.5px;
    color: var(--seg-texto);
    text-decoration: none;
    padding: 4px 10px;
    border-radius: 14px;
    transition: background .15s, color .15s;
}
.seg-indice a:hover { background: var(--seg-fondo); color: var(--seg-tinta); }
.seg-indice a.seg-indice-sec {
    background: var(--seg-azul);
    color: #fff;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: .5px;
    font-size: 11.5px;
}
.seg-indice a.seg-indice-sec:hover { background: var(--seg-tinta); color: #fff; }
.seg-indice a.seg-indice-sec i { font-size: 11px; margin-right: 3px; }

.seg-vacio { padding: 60px 10px; text-align: center; color: var(--seg-suave); font-size: 14px; }

/* Secciones pendientes */
.seg-pendiente {
    border: 1px dashed var(--seg-acento2);
    border-radius: 10px;
    padding: 28px;
    text-align: center;
    color: var(--seg-suave);
    font-size: 14px;
}
</style>
</head>
<body>

<?php include("header.php");?>

<div id="wrapper">
    <div id="sidebar-wrapper">
        <?php include("sidebar.php");?>
    </div>

    <div id="page-content-wrapper">
        <div class="container-fluid p-4">

            <div class="row top-info-div">
                <div class="col">
                    <h5>SEGUIMIENTO</h5>
                </div>
                <div class="col text-end">
                    <button id="btnPdf" type="button" class="btn btn-secondary btn-sm" onclick="exportarPDF()">
                        <i class="fas fa-file-pdf"></i>&nbsp; Exportar PDF
                    </button>
                </div>
            </div>

            <div class="container seg-wrap mt-3">

                <!-- Índice de secciones (no sale en el PDF) -->
                <nav class="seg-indice" aria-label="Índice de secciones" data-html2canvas-ignore="true">
                    <div class="seg-indice-grupo">
                        <a href="#secProceso" class="seg-indice-sec"><i class="fas fa-diagram-project"></i> Proceso</a>
                        <a href="#cardEtapas">Iniciativas por etapa</a>
                        <a href="#cardAvance">Avance financiero</a>
                    </div>
                    <div class="seg-indice-grupo">
                        <a href="#secEconomia" class="seg-indice-sec"><i class="fas fa-coins"></i> Economía</a>
                        <a href="#cardCostoUnit">M$ por unidad del indicador</a>
                    </div>
                    <div class="seg-indice-grupo">
                        <a href="#secResultados" class="seg-indice-sec"><i class="fas fa-flag-checkered"></i> Resultados finales</a>
                        <a href="#cardMeta">Meta física</a>
                        <a href="#cardBrechas">Brechas</a>
                    </div>
                </nav>

                <!-- ============================================================
                     INDICADORES DE PROCESO
                     ============================================================ -->
                <div class="seg-bloque" id="secProceso">
                    <div class="ficha-seccion">
                        <span class="ficha-seccion-icono"><i class="fas fa-diagram-project"></i></span>
                        <span class="ficha-seccion-titulo">Indicadores de Proceso</span>
                    </div>

                    <div class="seg-card" id="cardEtapas">
                        <div class="seg-card-cab">
                            <div>
                                <h6 class="seg-card-titulo">Iniciativas por etapa actual</h6>
                                <p class="seg-card-sub">Cantidad y porcentaje de iniciativas según la etapa en que se encuentran.</p>
                            </div>
                            <button type="button" class="btn btn-seg" data-html2canvas-ignore="true" onclick="graficoEtapas.exportar()" title="Exportar a Excel">
                                <i class="fas fa-file-excel"></i>&nbsp; Exportar a Excel
                            </button>
                        </div>

                        <!-- Filtros -->
                        <div class="seg-filtros">
                            <div class="row g-3 align-items-end">
                                <div class="col-lg-3 col-md-6">
                                    <label for="f_instrumento">Instrumento de origen</label>
                                    <select id="f_instrumento" class="form-select form-select-sm seg-filtro" data-filtro="instrumento"></select>
                                </div>
                                <div class="col-lg-3 col-md-6">
                                    <label for="f_sector">Sector</label>
                                    <select id="f_sector" class="form-select form-select-sm seg-filtro" data-filtro="sector"></select>
                                </div>
                                <div class="col-lg-3 col-md-6">
                                    <label for="f_subsector">Subsector</label>
                                    <select id="f_subsector" class="form-select form-select-sm seg-filtro" data-filtro="subsector"></select>
                                </div>
                                <div class="col-lg-3 col-md-6">
                                    <label for="f_brecha">Brecha principal</label>
                                    <select id="f_brecha" class="form-select form-select-sm seg-filtro" data-filtro="brecha"></select>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mt-3 flex-wrap gap-2">
                                <small class="seg-resumen-filtros text-muted"></small>
                                <button type="button" class="btn btn-seg btn-sm seg-limpiar" data-html2canvas-ignore="true" style="display:none;">
                                    <i class="fas fa-xmark"></i>&nbsp; Limpiar filtros
                                </button>
                            </div>
                        </div>

                        <!-- Cifras -->
                        <div class="row g-3 mb-4">
                            <div class="col-md-4">
                                <div class="seg-kpi seg-kpi-1">
                                    <div class="seg-kpi-etiqueta">Iniciativas</div>
                                    <div class="seg-kpi-valor" id="kpiTotal">0</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="seg-kpi seg-kpi-2">
                                    <div class="seg-kpi-etiqueta">Etapa con más iniciativas</div>
                                    <div class="seg-kpi-valor" id="kpiEtapaMayor">-</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="seg-kpi seg-kpi-3">
                                    <div class="seg-kpi-etiqueta">En ejecución o ejecutadas</div>
                                    <div class="seg-kpi-valor" id="kpiEjecucion">0%</div>
                                </div>
                            </div>
                        </div>

                        <div class="row g-4">
                            <div class="col-lg-7">
                                <div style="position:relative; height:340px;">
                                    <canvas id="graficoEtapas"></canvas>
                                    <div id="graficoVacio" class="seg-vacio" style="display:none; position:absolute; inset:0;">
                                        No hay iniciativas para los filtros seleccionados.
                                    </div>
                                </div>
                            </div>
                            <div class="col-lg-5">
                                <div class="table-responsive">
                                    <table class="table seg-tabla">
                                        <thead>
                                            <tr>
                                                <th>Etapa</th>
                                                <th class="text-end">N°</th>
                                                <th class="text-end">%</th>
                                                <th style="width:30%"></th>
                                            </tr>
                                        </thead>
                                        <tbody id="tablaEtapas"></tbody>
                                        <tfoot id="tablaEtapasPie"></tfoot>
                                    </table>
                                </div>
                            </div>
                        </div>

                    </div>

                    <!-- Avance financiero -->
                    <div class="seg-card mt-4" id="cardAvance">
                        <div class="seg-card-cab">
                            <div>
                                <h6 class="seg-card-titulo">Avance financiero</h6>
                                <p class="seg-card-sub">Porcentaje gastado (gasto total ÷ costo total) según la etapa actual de las iniciativas, en M$.</p>
                            </div>
                            <button type="button" class="btn btn-seg" data-html2canvas-ignore="true" onclick="graficoAvance.exportar()" title="Exportar a Excel">
                                <i class="fas fa-file-excel"></i>&nbsp; Exportar a Excel
                            </button>
                        </div>

                        <!-- Filtros -->
                        <div class="seg-filtros">
                            <div class="row g-3 align-items-end">
                                <div class="col-lg-3 col-md-6">
                                    <label for="f2_instrumento">Instrumento de origen</label>
                                    <select id="f2_instrumento" class="form-select form-select-sm seg-filtro" data-filtro="instrumento"></select>
                                </div>
                                <div class="col-lg-3 col-md-6">
                                    <label for="f2_sector">Sector</label>
                                    <select id="f2_sector" class="form-select form-select-sm seg-filtro" data-filtro="sector"></select>
                                </div>
                                <div class="col-lg-3 col-md-6">
                                    <label for="f2_subsector">Subsector</label>
                                    <select id="f2_subsector" class="form-select form-select-sm seg-filtro" data-filtro="subsector"></select>
                                </div>
                                <div class="col-lg-3 col-md-6">
                                    <label for="f2_brecha">Brecha principal</label>
                                    <select id="f2_brecha" class="form-select form-select-sm seg-filtro" data-filtro="brecha"></select>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mt-3 flex-wrap gap-2">
                                <small class="seg-resumen-filtros text-muted"></small>
                                <button type="button" class="btn btn-seg btn-sm seg-limpiar" data-html2canvas-ignore="true" style="display:none;">
                                    <i class="fas fa-xmark"></i>&nbsp; Limpiar filtros
                                </button>
                            </div>
                        </div>

                        <!-- Cifras -->
                        <div class="row g-3 mb-2">
                            <div class="col-md-4">
                                <div class="seg-kpi seg-kpi-1">
                                    <div class="seg-kpi-etiqueta">Costo total (M$)</div>
                                    <div class="seg-kpi-valor" id="kpiCosto">0</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="seg-kpi seg-kpi-2">
                                    <div class="seg-kpi-etiqueta">Gasto efectivo (M$)</div>
                                    <div class="seg-kpi-valor" id="kpiGasto">0</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="seg-kpi seg-kpi-3">
                                    <div class="seg-kpi-etiqueta">Avance financiero</div>
                                    <div class="seg-kpi-valor" id="kpiAvance">0%</div>
                                </div>
                            </div>
                        </div>
                        <p class="text-muted mb-4" style="font-size:12px;" id="avanceNota"></p>

                        <div class="row g-4">
                            <div class="col-lg-6">
                                <div id="graficoAvanceCont" style="position:relative; height:340px;">
                                    <canvas id="graficoAvance"></canvas>
                                    <div id="graficoAvanceVacio" class="seg-vacio" style="display:none; position:absolute; inset:0;"></div>
                                </div>
                            </div>
                            <div class="col-lg-6">
                                <div class="table-responsive">
                                    <table class="table seg-tabla">
                                        <thead>
                                            <tr>
                                                <th>Etapa</th>
                                                <th class="text-end">N°</th>
                                                <th class="text-end">Costo M$</th>
                                                <th class="text-end">Gasto M$</th>
                                                <th class="text-end">% gastado</th>
                                            </tr>
                                        </thead>
                                        <tbody id="tablaAvance"></tbody>
                                        <tfoot id="tablaAvancePie"></tfoot>
                                    </table>
                                </div>
                            </div>
                        </div>

                    </div>

                </div>

                <!-- ============================================================
                     INDICADORES DE ECONOMÍA
                     ============================================================ -->
                <div class="seg-bloque" id="secEconomia">
                    <div class="ficha-seccion">
                        <span class="ficha-seccion-icono"><i class="fas fa-coins"></i></span>
                        <span class="ficha-seccion-titulo">Indicadores de Economía</span>
                    </div>
                    <!-- M$ gastados por unidad del indicador -->
                    <div class="seg-card" id="cardCostoUnit">
                        <div class="seg-card-cab">
                            <div>
                                <h6 class="seg-card-titulo">M$ gastados por unidad del indicador</h6>
                                <p class="seg-card-sub">Gasto de ejecución por cada unidad realizada de la meta física, por indicador.</p>
                            </div>
                            <button type="button" class="btn btn-seg" data-html2canvas-ignore="true" onclick="graficoCostoUnit.exportar()" title="Exportar a Excel">
                                <i class="fas fa-file-excel"></i>&nbsp; Exportar a Excel
                            </button>
                        </div>

                        <!-- Filtros -->
                        <div class="seg-filtros">
                            <div class="row g-3 align-items-end">
                                <div class="col-lg-3 col-md-6">
                                    <label for="f3_instrumento">Instrumento de origen</label>
                                    <select id="f3_instrumento" class="form-select form-select-sm seg-filtro" data-filtro="instrumento"></select>
                                </div>
                                <div class="col-lg-3 col-md-6">
                                    <label for="f3_sector">Sector</label>
                                    <select id="f3_sector" class="form-select form-select-sm seg-filtro" data-filtro="sector"></select>
                                </div>
                                <div class="col-lg-3 col-md-6">
                                    <label for="f3_subsector">Subsector</label>
                                    <select id="f3_subsector" class="form-select form-select-sm seg-filtro" data-filtro="subsector"></select>
                                </div>
                                <div class="col-lg-3 col-md-6">
                                    <label for="f3_brecha">Brecha principal</label>
                                    <select id="f3_brecha" class="form-select form-select-sm seg-filtro" data-filtro="brecha"></select>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mt-3 flex-wrap gap-2">
                                <small class="seg-resumen-filtros text-muted"></small>
                                <button type="button" class="btn btn-seg btn-sm seg-limpiar" data-html2canvas-ignore="true" style="display:none;">
                                    <i class="fas fa-xmark"></i>&nbsp; Limpiar filtros
                                </button>
                            </div>
                        </div>

                        <!-- Cifras -->
                        <div class="row g-3 mb-4">
                            <div class="col-md-4">
                                <div class="seg-kpi seg-kpi-1">
                                    <div class="seg-kpi-etiqueta">Iniciativas con indicador</div>
                                    <div class="seg-kpi-valor" id="kpiCuMeta">0</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="seg-kpi seg-kpi-2">
                                    <div class="seg-kpi-etiqueta">Con cantidad realizada y gasto</div>
                                    <div class="seg-kpi-valor" id="kpiCuAvance">0</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="seg-kpi seg-kpi-3">
                                    <div class="seg-kpi-etiqueta">Gasto de ejecución considerado (M$)</div>
                                    <div class="seg-kpi-valor" id="kpiCuGasto">0</div>
                                </div>
                            </div>
                        </div>

                        <!-- Gráfico "Valor unitario por indicador: ficha y realizado" (OCULTO).
                             Para mostrarlo de nuevo, quitar style="display:none" de este div. -->
                        <div id="bloqueGraficoCu" style="display:none">
                        <!-- Gráfico: una unidad de medida a la vez (no se pueden mezclar m², km, arranques) -->
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                            <div class="seg-subtitulo mb-0">Valor unitario por indicador: ficha y realizado</div>
                            <div class="d-flex align-items-center gap-2">
                                <label for="cuUnidad" class="seg-subtitulo mb-0">Unidad de medida</label>
                                <select id="cuUnidad" class="form-select form-select-sm" style="width:auto; min-width:160px; font-size:13px;"></select>
                            </div>
                        </div>
                        <div id="graficoCuCont" style="position:relative; height:240px;">
                            <canvas id="graficoCu"></canvas>
                            <div id="graficoCuVacio" class="seg-vacio" style="display:none; position:absolute; inset:0;"></div>
                        </div>
                        </div>

                        <!-- Tabla por indicador -->
                        <div class="table-responsive mt-4">
                            <table class="table seg-tabla seg-tabla-dest">
                                <thead>
                                    <tr>
                                        <th>Indicador</th>
                                        <th>Unidad</th>
                                        <th class="text-end">Iniciativas</th>
                                        <th class="text-end">Valor unidad ejecución M$ (ficha)</th>
                                        <th class="text-end">M$ por unidad realizada</th>
                                    </tr>
                                </thead>
                                <tbody id="tablaCu"></tbody>
                                <tfoot id="tablaCuPie"></tfoot>
                            </table>
                        </div>
                        <small class="text-muted d-block" style="font-size:11px;">
                            Los valores unitarios no se suman en el total, porque los indicadores tienen distintas unidades (m², km, arranques…).
                        </small>

                    </div>
                </div>

                <!-- ============================================================
                     INDICADORES DE RESULTADOS FINALES
                     ============================================================ -->
                <div class="seg-bloque" id="secResultados">
                    <div class="ficha-seccion">
                        <span class="ficha-seccion-icono"><i class="fas fa-flag-checkered"></i></span>
                        <span class="ficha-seccion-titulo">Indicadores de Resultados Finales</span>
                    </div>
                    <!-- Avance según meta física -->
                    <div class="seg-card" id="cardMeta">
                        <div class="seg-card-cab">
                            <div>
                                <h6 class="seg-card-titulo">Avance según meta física</h6>
                                <p class="seg-card-sub">Cantidad realizada sobre cantidad proyectada, por indicador.</p>
                            </div>
                            <button type="button" class="btn btn-seg" data-html2canvas-ignore="true" onclick="graficoMeta.exportar()" title="Exportar a Excel">
                                <i class="fas fa-file-excel"></i>&nbsp; Exportar a Excel
                            </button>
                        </div>

                        <!-- Filtros -->
                        <div class="seg-filtros">
                            <div class="row g-3 align-items-end">
                                <div class="col-lg-3 col-md-6">
                                    <label for="f4_instrumento">Instrumento de origen</label>
                                    <select id="f4_instrumento" class="form-select form-select-sm seg-filtro" data-filtro="instrumento"></select>
                                </div>
                                <div class="col-lg-3 col-md-6">
                                    <label for="f4_sector">Sector</label>
                                    <select id="f4_sector" class="form-select form-select-sm seg-filtro" data-filtro="sector"></select>
                                </div>
                                <div class="col-lg-3 col-md-6">
                                    <label for="f4_subsector">Subsector</label>
                                    <select id="f4_subsector" class="form-select form-select-sm seg-filtro" data-filtro="subsector"></select>
                                </div>
                                <div class="col-lg-3 col-md-6">
                                    <label for="f4_brecha">Brecha principal</label>
                                    <select id="f4_brecha" class="form-select form-select-sm seg-filtro" data-filtro="brecha"></select>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mt-3 flex-wrap gap-2">
                                <small class="seg-resumen-filtros text-muted"></small>
                                <button type="button" class="btn btn-seg btn-sm seg-limpiar" data-html2canvas-ignore="true" style="display:none;">
                                    <i class="fas fa-xmark"></i>&nbsp; Limpiar filtros
                                </button>
                            </div>
                        </div>

                        <!-- Cifras -->
                        <div class="row g-3 mb-4">
                            <div class="col-md-4">
                                <div class="seg-kpi seg-kpi-1">
                                    <div class="seg-kpi-etiqueta">Indicadores con meta proyectada</div>
                                    <div class="seg-kpi-valor" id="kpiMetaInd">0</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="seg-kpi seg-kpi-2">
                                    <div class="seg-kpi-etiqueta">Avance promedio de los indicadores</div>
                                    <div class="seg-kpi-valor" id="kpiMetaProm">-</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="seg-kpi seg-kpi-3">
                                    <div class="seg-kpi-etiqueta">Indicadores con meta cumplida</div>
                                    <div class="seg-kpi-valor" id="kpiMetaCumpl">0</div>
                                </div>
                            </div>
                        </div>

                        <!-- Tabla por indicador -->
                        <div class="table-responsive">
                            <table class="table seg-tabla seg-tabla-dest">
                                <thead>
                                    <tr>
                                        <th>Indicador</th>
                                        <th>Unidad</th>
                                        <th class="text-end">Iniciativas</th>
                                        <th class="text-end">Cantidad proyectada</th>
                                        <th class="text-end">Cantidad realizada</th>
                                        <th class="text-end">% meta física</th>
                                        <th style="width:14%"></th>
                                    </tr>
                                </thead>
                                <tbody id="tablaMeta"></tbody>
                                <tfoot id="tablaMetaPie"></tfoot>
                            </table>
                        </div>
                        <small class="text-muted d-block" style="font-size:11px;">
                            En el total no se suman las cantidades, porque los indicadores tienen distintas unidades (m², km, arranques…).
                        </small>

                    </div>

                    <!-- Avance de brechas -->
                    <div class="seg-card mt-4" id="cardBrechas">
                        <div class="seg-card-cab">
                            <div>
                                <h6 class="seg-card-titulo">Avance de brechas</h6>
                                <p class="seg-card-sub">Cuánto se ha cerrado cada brecha del territorio entre su situación base y su referencia, según la última medición.</p>
                            </div>
                            <button type="button" class="btn btn-seg" data-html2canvas-ignore="true" onclick="graficoBrechas.exportar()" title="Exportar a Excel">
                                <i class="fas fa-file-excel"></i>&nbsp; Exportar a Excel
                            </button>
                        </div>

                        <!-- Cifras -->
                        <div class="row g-3 mb-4">
                            <div class="col-md-4">
                                <div class="seg-kpi seg-kpi-1">
                                    <div class="seg-kpi-etiqueta">Variables de brecha</div>
                                    <div class="seg-kpi-valor" id="kpiBrVar">0</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="seg-kpi seg-kpi-2">
                                    <div class="seg-kpi-etiqueta">Numéricas con referencia</div>
                                    <div class="seg-kpi-valor" id="kpiBrNum">0</div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="seg-kpi seg-kpi-3">
                                    <div class="seg-kpi-etiqueta">Con medición actual</div>
                                    <div class="seg-kpi-valor" id="kpiBrMed">0</div>
                                </div>
                            </div>
                        </div>

                        <!-- Gráfico -->
                        <div class="seg-subtitulo">% de cierre de la brecha</div>
                        <div id="graficoBrCont" style="position:relative; height:200px;">
                            <canvas id="graficoBr"></canvas>
                            <div id="graficoBrVacio" class="seg-aviso" style="display:none;"></div>
                        </div>
                        <small class="text-muted d-block mt-2" style="font-size:11px;">
                            % de cierre = (situación base - medición actual) ÷ (situación base - referencia). 0% = igual que en la situación base; 100% = se alcanzó la referencia; negativo = la brecha empeoró.<br>
                            Se grafican las variables numéricas que tienen situación base, referencia y medición actual. Las variables cualitativas se informan en la tabla.
                        </small>

                        <!-- Tabla -->
                        <div class="table-responsive mt-4">
                            <table class="table seg-tabla seg-tabla-dest">
                                <thead>
                                    <tr>
                                        <th>Variable</th>
                                        <th>Unidad</th>
                                        <th class="text-end">Situación base</th>
                                        <th class="text-end">Referencia</th>
                                        <th class="text-end">Medición actual</th>
                                        <th class="text-end">% cierre</th>
                                    </tr>
                                </thead>
                                <tbody id="tablaBr"></tbody>
                                <tfoot id="tablaBrPie"></tfoot>
                            </table>
                        </div>
                        <small class="text-muted d-block" style="font-size:11px;">
                            Las brechas son del territorio y no de las iniciativas, por eso esta tarjeta no tiene filtros.
                        </small>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>

<?php include("footer.php");?>

<script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.6/dist/umd/popper.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.min.js"></script>
<script src="app.js"></script>

<script>
// ============================================================
// Utilidades comunes a todos los gráficos de seguimiento
// ============================================================
const SEG_ETIQUETAS = {
    instrumento: 'Instrumento de origen',
    sector:      'Sector',
    subsector:   'Subsector',
    brecha:      'Brecha principal'
};
const SEG_FUENTE = '"Segoe UI", Roboto, Arial, sans-serif';
const SEG_COLOR  = { tinta: '#023047', texto: '#495057', suave: '#6c757d', grilla: '#eef1f5', linea: '#dee2e6', sinDato: '#adb5bd' };

// Colores suaves del Panel de Control (index.php), en un orden que acompaña
// el avance del ciclo: tonos fríos al inicio, cálidos en estudios/diseño, verdes en ejecución.
const SEG_PALETA = ['#7ca5b8', '#5a6d8f', '#9b8ca8', '#e8a87c', '#d17a4f', '#6fb98f', '#4a8f5e',
                    '#2e5266', '#c9a227', '#3f8f8f', '#d97777', '#4f6d7a'];
function segColor(i) { return SEG_PALETA[i % SEG_PALETA.length]; }
// Mismo color, más claro (para barras en 0)
function segClaro(hex, alfa) { return hex + Math.round((alfa === undefined ? .35 : alfa) * 255).toString(16).padStart(2, '0'); }

function segPct(n, total, dec) {
    if (!total) return '0%';
    return (n / total * 100).toFixed(dec === undefined ? 1 : dec).replace('.', ',') + '%';
}
function segEsc(t) {
    return String(t ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
}
function segDividir(label, max) {
    if (!label || label.length <= max) return label;
    const out = []; let act = '';
    label.split(' ').forEach(p => {
        if ((act + ' ' + p).trim().length <= max) act = (act + ' ' + p).trim();
        else { if (act) out.push(act); act = p; }
    });
    if (act) out.push(act);
    return out;
}

// ------------------------------------------------------------
// SegGrafico: maneja filtros, llamada a la API y exportación
// de una tarjeta. Cada gráfico nuevo solo define su API,
// cómo dibujarse (render) y qué exportar (excel).
//
//   cfg.card    selector de la tarjeta (contiene los .seg-filtro)
//   cfg.url     API del gráfico
//   cfg.render  function(datos)       dibuja gráfico/tabla/cifras
//   cfg.error   function(mensaje)     muestra un error
//   cfg.excel   function(datos)       { titulo, archivo, hoja, encabezado, filas, colPct }
// ------------------------------------------------------------
function SegGrafico(cfg) {
    this.cfg   = cfg;
    this.$card = $(cfg.card);
    this.xhr   = null;
    this.datos = null;
    this.nombresFiltro = {};

    const self = this;
    this.$card.on('change', '.seg-filtro', function () { self.cargar(); });
    this.$card.on('click', '.seg-limpiar', function () {
        self.$card.find('.seg-filtro').val('');
        self.cargar();
    });
}

SegGrafico.prototype.filtros = function () {
    const f = {};
    this.$card.find('.seg-filtro').each(function () {
        const v = $(this).val();
        if (v !== null && v !== '') f[$(this).data('filtro')] = v;
    });
    return f;
};

SegGrafico.prototype.cargar = function () {
    const self = this;
    if (this.xhr) this.xhr.abort();   // si cambian rápido los filtros, solo vale la última consulta

    const params = Object.assign({ token: $('#sid').val() || '' }, this.filtros());
    this.$card.addClass('seg-cargando');

    this.xhr = $.getJSON(this.cfg.url, params)
        .done(function (d) {
            if (!d || d.error) { self.cfg.error((d && d.error) || 'No se pudieron cargar los datos.'); return; }
            self.datos = d;
            self.poblarFiltros(d.filtros || {});
            self.cfg.render(d);
        })
        .fail(function (x, estado) {
            if (estado === 'abort') return;
            const msg = (x.responseJSON && x.responseJSON.error) || 'No se pudieron cargar los datos.';
            console.error('Seguimiento:', self.cfg.url, x.status, msg);
            self.cfg.error(msg);
        })
        .always(function (_, estado) {
            if (estado !== 'abort') self.$card.removeClass('seg-cargando');
        });
};

SegGrafico.prototype.poblarFiltros = function (opciones) {
    const self = this;
    const f = this.filtros();
    this.nombresFiltro = {};

    this.$card.find('.seg-filtro').each(function () {
        const $s = $(this), nombre = $s.data('filtro'), actual = f[nombre] || '';
        let html = '<option value="">Todos</option>';
        (opciones[nombre] || []).forEach(o => {
            const sel = String(o.v) === actual;
            if (sel) self.nombresFiltro[nombre] = o.t;
            html += '<option value="' + segEsc(o.v) + '"' + (sel ? ' selected' : '') + '>' +
                    segEsc(o.t) + ' (' + o.n + ')</option>';
        });
        $s.html(html).toggleClass('activo', actual !== '');
    });

    const activos = Object.keys(f);
    this.$card.find('.seg-limpiar').toggle(activos.length > 0);
    this.$card.find('.seg-resumen-filtros').text(activos.length
        ? 'Filtrando por: ' + activos.map(n => SEG_ETIQUETAS[n] + ' = ' + (this.nombresFiltro[n] || f[n])).join(' · ')
        : 'Mostrando todas las iniciativas vigentes.');
};

SegGrafico.prototype.exportar = function () {
    if (!this.datos) { alert('No hay datos disponibles para exportar'); return; }
    const x = this.cfg.excel(this.datos);
    const f = this.filtros();

    // Una o varias tablas en la misma hoja: x.secciones = [{titulo, encabezado, filas, colPct}]
    const secciones = x.secciones || [{ encabezado: x.encabezado, filas: x.filas, colPct: x.colPct }];

    const filas = [[x.titulo], ['Fecha', new Date().toLocaleDateString('es-CL')]];
    if (this.$card.find('.seg-filtro').length) filas.push([], ['Filtros aplicados']);
    this.$card.find('.seg-filtro').each((_, el) => {
        const n = $(el).data('filtro');
        filas.push([SEG_ETIQUETAS[n] || n, f[n] ? (this.nombresFiltro[n] || f[n]) : 'Todos']);
    });

    const pctRangos = [];   // [{desde, hasta, cols}]
    let anchoMax = 2;
    secciones.forEach(sec => {
        filas.push([]);
        if (sec.titulo) filas.push([sec.titulo]);
        filas.push(sec.encabezado);
        const desde = filas.length;
        sec.filas.forEach(r => filas.push(r));
        if (sec.colPct !== undefined) pctRangos.push({ desde, hasta: filas.length, cols: [].concat(sec.colPct) });
        anchoMax = Math.max(anchoMax, sec.encabezado.length);
    });

    const ws = XLSX.utils.aoa_to_sheet(filas);
    pctRangos.forEach(r => {
        for (let i = r.desde; i < r.hasta; i++) {
            r.cols.forEach(c => {
                const ref = XLSX.utils.encode_cell({ r: i, c: c });
                if (ws[ref] && typeof ws[ref].v === 'number') ws[ref].z = '0.0%';
            });
        }
    });
    ws['!cols'] = Array.from({ length: anchoMax }, (_, i) => ({ wch: i === 0 ? 30 : 20 }));

    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, x.hoja);
    XLSX.writeFile(wb, x.archivo + '.xlsx');
};


// ============================================================
// INDICADORES DE PROCESO - Iniciativas por etapa actual
// API: api/seguimiento_etapas.php
// ============================================================
let chartEtapas = null;

const pluginEtiquetasColumnas = {
    id: 'etiquetasColumnas',
    afterDatasetsDraw(chart) {
        const { ctx } = chart;
        const datos = chart.data.datasets[0].data;
        const total = datos.reduce((a, b) => a + b, 0);
        ctx.save();
        ctx.textAlign = 'center';
        ctx.textBaseline = 'bottom';
        chart.getDatasetMeta(0).data.forEach((barra, i) => {
            const { x, y } = barra.getProps(['x', 'y'], true);
            ctx.font = '600 13px ' + SEG_FUENTE;
            ctx.fillStyle = SEG_COLOR.tinta;
            ctx.fillText(datos[i], x, y - 18);
            ctx.font = '12px ' + SEG_FUENTE;
            ctx.fillStyle = SEG_COLOR.suave;
            ctx.fillText(segPct(datos[i], total), x, y - 4);
        });
        ctx.restore();
    }
};

function etapasRender(d) {
    const filas = d.filas || [];
    const etiquetas = filas.map(r => r.etapa);
    const valores   = filas.map(r => r.n);
    const base      = filas.map((r, i) => r.cod === null ? SEG_COLOR.sinDato : segColor(i));
    const colores   = base.map((c, i) => valores[i] > 0 ? c : segClaro(c));

    // Gráfico
    $('#graficoVacio').text('No hay iniciativas para los filtros seleccionados.').toggle(d.total === 0);
    $('#graficoEtapas').css('visibility', d.total === 0 ? 'hidden' : 'visible');

    if (chartEtapas) {
        chartEtapas.data.labels = etiquetas;
        chartEtapas.data.datasets[0].data = valores;
        chartEtapas.data.datasets[0].backgroundColor = colores;
        chartEtapas.update();
    } else {
        chartEtapas = new Chart(document.getElementById('graficoEtapas'), {
            type: 'bar',
            data: { labels: etiquetas, datasets: [{ data: valores, backgroundColor: colores, borderRadius: 4, maxBarThickness: 64 }] },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                layout: { padding: { top: 38 } },
                animation: { duration: 350 },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: SEG_COLOR.tinta,
                        padding: 10,
                        displayColors: false,
                        callbacks: {
                            label: (c) => {
                                const t = c.dataset.data.reduce((a, b) => a + b, 0);
                                return c.raw + ' iniciativas (' + segPct(c.raw, t) + ')';
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { precision: 0, color: SEG_COLOR.suave, font: { size: 11 } },
                        grid: { color: SEG_COLOR.grilla },
                        border: { display: false }
                    },
                    x: {
                        grid: { display: false },
                        border: { color: SEG_COLOR.linea },
                        ticks: {
                            autoSkip: false,
                            maxRotation: 0,
                            color: SEG_COLOR.texto,
                            font: { size: 12 },
                            callback: function (v, i) { return segDividir(this.chart.data.labels[i], 14); }
                        }
                    }
                }
            },
            plugins: [pluginEtiquetasColumnas]
        });
    }

    // Tabla
    const max = Math.max(1, ...valores);
    $('#tablaEtapas').html(filas.map((r, i) => `
        <tr>
            <td><span class="seg-punto" style="background:${base[i]}"></span>${segEsc(r.etapa)}</td>
            <td class="text-end fw-semibold" style="color:${SEG_COLOR.tinta}">${r.n}</td>
            <td class="text-end">${segPct(r.n, d.total)}</td>
            <td><div class="seg-mini-barra"><span style="width:${(r.n / max * 100).toFixed(1)}%; background:${base[i]}"></span></div></td>
        </tr>`).join(''));
    $('#tablaEtapasPie').html(`<tr><td>Total</td><td class="text-end">${d.total}</td><td class="text-end">${d.total ? '100%' : '0%'}</td><td></td></tr>`);

    // Cifras
    $('#kpiTotal').text(d.total);
    const mayor = filas.reduce((m, r) => (r.n > (m ? m.n : 0) ? r : m), null);
    $('#kpiEtapaMayor').text(mayor ? mayor.etapa : '-');
    const ejec = filas.filter(r => /^ejecu/i.test(r.etapa)).reduce((a, r) => a + r.n, 0);
    $('#kpiEjecucion').text(segPct(ejec, d.total));
}

function etapasError(msg) {
    $('#graficoEtapas').css('visibility', 'hidden');
    $('#graficoVacio').text(msg).show();
    $('#tablaEtapas, #tablaEtapasPie').html('');
    $('#kpiTotal').text('-'); $('#kpiEtapaMayor').text('-'); $('#kpiEjecucion').text('-');
}

const graficoEtapas = new SegGrafico({
    card:   '#cardEtapas',
    url:    'api/seguimiento_etapas.php',
    render: etapasRender,
    error:  etapasError,
    excel:  function (d) {
        return {
            titulo:     'Iniciativas por etapa actual',
            archivo:    'seguimiento-iniciativas-por-etapa',
            hoja:       'Por etapa',
            encabezado: ['Etapa', 'Cantidad de iniciativas', 'Porcentaje'],
            filas: d.filas.map(r => [r.etapa, r.n, d.total ? +(r.n / d.total).toFixed(4) : 0])
                          .concat([['Total', d.total, d.total ? 1 : 0]]),
            colPct: 2
        };
    }
});


// ============================================================
// INDICADORES DE PROCESO - Avance financiero (% gastado) por etapa actual
// API: api/seguimiento_avance_financiero.php
//   % gastado = gasto_total / suma_costo_total * 100
// ============================================================
let chartAvance = null;

const AVANCE_TOTAL = '#1a5276';
const AVANCE_PISTA = '#eef1f5';
// Mismo color de cada etapa que en el gráfico "Iniciativas por etapa actual"
function avanceColor(r, i) {
    if (r.etapa === 'Total') return AVANCE_TOTAL;
    return r.cod === null ? SEG_COLOR.sinDato : segColor(i);
}

function segMonto(n) {
    return (n || 0).toLocaleString('es-CL', { maximumFractionDigits: 0 });
}
// % gastado; muestra "<0,1%" cuando hay gasto pero es muy pequeño
function avancePct(gasto, costo) {
    if (!costo) return '-';
    const p = gasto / costo * 100;
    if (p > 0 && p < 0.1) return '<0,1%';
    return p.toFixed(1).replace('.', ',') + '%';
}

const pluginEtiquetasAvance = {
    id: 'etiquetasAvance',
    afterDatasetsDraw(chart) {
        const { ctx } = chart;
        const info = chart.$avance || [];
        ctx.save();
        ctx.textBaseline = 'middle';
        ctx.textAlign = 'left';
        chart.getDatasetMeta(0).data.forEach((barra, i) => {
            if (!info[i]) return;
            const { x, y } = barra.getProps(['x', 'y'], true);
            ctx.font = '600 12px ' + SEG_FUENTE;
            ctx.fillStyle = SEG_COLOR.tinta;
            ctx.fillText(info[i], x + 6, y);
        });
        ctx.restore();
    }
};

function avanceRender(d) {
    const filas = d.filas.concat([{ cod: 0, etapa: 'Total', n: d.total.n, costo: d.total.costo, gasto: d.total.gasto }]);
    const pcts  = filas.map(r => r.costo > 0 ? Math.min(100, r.gasto / r.costo * 100) : 0);
    const textos = filas.map(r => avancePct(r.gasto, r.costo));
    const colores = filas.map(avanceColor);
    $('#graficoAvanceCont').css('height', Math.max(220, filas.length * 38 + 40) + 'px');

    // Cifras
    $('#kpiCosto').text(segMonto(d.total.costo));
    $('#kpiGasto').text(segMonto(d.total.gasto));
    $('#kpiAvance').text(avancePct(d.total.gasto, d.total.costo));
    $('#avanceNota').text(d.total.n
        ? d.con_costo + ' de ' + d.total.n + (d.total.n === 1 ? ' iniciativa' : ' iniciativas') +
          (d.con_costo === 1 ? ' tiene' : ' tienen') + ' costo registrado; ' +
          d.con_gasto + (d.con_gasto === 1 ? ' tiene' : ' tienen') + ' gasto efectivo.'
        : '');

    // Gráfico: barra del % gastado sobre una pista que representa el 100% del costo
    const vacio = d.total.costo <= 0;
    $('#graficoAvanceVacio').text(d.total.n ? 'Las iniciativas filtradas no tienen costo registrado.' : 'No hay iniciativas para los filtros seleccionados.').toggle(vacio);
    $('#graficoAvance').css('visibility', vacio ? 'hidden' : 'visible');

    if (chartAvance) {
        chartAvance.data.labels = filas.map(r => r.etapa);
        chartAvance.data.datasets[0].data = pcts;
        chartAvance.data.datasets[0].backgroundColor = colores;
        chartAvance.data.datasets[1].data = pcts.map(p => 100 - p);
        chartAvance.$avance = textos;
        chartAvance.$filas = filas;
        chartAvance.update();
    } else {
        chartAvance = new Chart(document.getElementById('graficoAvance'), {
            type: 'bar',
            data: {
                labels: filas.map(r => r.etapa),
                datasets: [
                    { label: 'Gastado',    data: pcts, backgroundColor: colores, borderRadius: 4, borderSkipped: false, barPercentage: 0.7, categoryPercentage: 0.9 },
                    { label: 'Por gastar', data: pcts.map(p => 100 - p), backgroundColor: AVANCE_PISTA, borderRadius: 4, borderSkipped: false, barPercentage: 0.7, categoryPercentage: 0.9 }
                ]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                animation: { duration: 350 },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: SEG_COLOR.tinta,
                        padding: 10,
                        displayColors: false,
                        filter: (item) => item.datasetIndex === 0,
                        callbacks: {
                            label: (c) => {
                                const r = c.chart.$filas[c.dataIndex];
                                return [
                                    r.n + (r.n === 1 ? ' iniciativa' : ' iniciativas'),
                                    'Gastado: ' + avancePct(r.gasto, r.costo),
                                    'Gasto M$ ' + segMonto(r.gasto) + ' de M$ ' + segMonto(r.costo)
                                ];
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        stacked: true,
                        min: 0, max: 100,
                        ticks: { callback: v => v + '%', color: SEG_COLOR.suave, font: { size: 11 } },
                        grid: { color: SEG_COLOR.grilla },
                        border: { display: false }
                    },
                    y: {
                        stacked: true,
                        grid: { display: false },
                        border: { color: SEG_COLOR.linea },
                        ticks: {
                            autoSkip: false,
                            color: SEG_COLOR.texto,
                            font: (c) => ({ size: 12, weight: c.chart.data.labels[c.index] === 'Total' ? '700' : '400' }),
                            callback: function (v, i) { return segDividir(this.chart.data.labels[i], 22); }
                        }
                    }
                }
            },
            plugins: [pluginEtiquetasAvance]
        });
        chartAvance.$avance = textos;
        chartAvance.$filas = filas;
        chartAvance.update();
    }

    // Tabla
    $('#tablaAvance').html(d.filas.map((r, i) => `
        <tr>
            <td><span class="seg-punto" style="background:${avanceColor(r, i)}"></span>${segEsc(r.etapa)}</td>
            <td class="text-end">${r.n}</td>
            <td class="text-end">${segMonto(r.costo)}</td>
            <td class="text-end">${segMonto(r.gasto)}</td>
            <td class="text-end fw-semibold" style="color:${SEG_COLOR.tinta}">${avancePct(r.gasto, r.costo)}</td>
        </tr>`).join(''));
    $('#tablaAvancePie').html(`<tr><td>Total</td><td class="text-end">${d.total.n}</td><td class="text-end">${segMonto(d.total.costo)}</td><td class="text-end">${segMonto(d.total.gasto)}</td><td class="text-end">${avancePct(d.total.gasto, d.total.costo)}</td></tr>`);
}

function avanceError(msg) {
    $('#graficoAvance').css('visibility', 'hidden');
    $('#graficoAvanceVacio').text(msg).show();
    $('#tablaAvance, #tablaAvancePie').html('');
    $('#kpiCosto, #kpiGasto, #kpiAvance').text('-');
    $('#avanceNota').text('');
}

const graficoAvance = new SegGrafico({
    card:   '#cardAvance',
    url:    'api/seguimiento_avance_financiero.php',
    render: avanceRender,
    error:  avanceError,
    excel:  function (d) {
        const fila = r => [r.etapa, r.n, r.costo, r.gasto, r.costo > 0 ? +(r.gasto / r.costo).toFixed(6) : ''];
        return {
            titulo:     'Avance financiero (% gastado) por etapa actual',
            archivo:    'seguimiento-avance-financiero',
            hoja:       'Avance financiero',
            encabezado: ['Etapa actual', 'N° iniciativas', 'Costo total M$', 'Gasto total M$', '% gastado'],
            filas: d.filas.map(fila).concat([fila({ etapa: 'Total', n: d.total.n, costo: d.total.costo, gasto: d.total.gasto })]),
            colPct: 4
        };
    }
});


// ============================================================
// INDICADORES DE ECONOMÍA - M$ gastados por unidad del indicador
// API: api/seguimiento_costo_unitario.php
//   M$ por unidad = gasto_ejecucion / cantidad_realizada, por indicador
// ============================================================
let chartCu = null;
let cuDatos = null;
const CU_COLOR = '#4a8ecd';

function cuNum(n, dec) {
    if (n === null || n === undefined) return '-';
    return Number(n).toLocaleString('es-CL', { minimumFractionDigits: 0, maximumFractionDigits: dec === undefined ? 2 : dec });
}

const CU_COLOR_FICHA = '#b8cfe8';

// Etiqueta de valor al final de cada barra (ambas series)
const pluginEtiquetasCu = {
    id: 'etiquetasCu',
    afterDatasetsDraw(chart) {
        const { ctx } = chart;
        ctx.save();
        ctx.textBaseline = 'middle';
        ctx.textAlign = 'left';
        chart.data.datasets.forEach((ds, k) => {
            const meta = chart.getDatasetMeta(k);
            if (meta.hidden) return;
            ctx.font = (k === 1 ? '600 ' : '') + '11px ' + SEG_FUENTE;
            ctx.fillStyle = k === 1 ? SEG_COLOR.tinta : SEG_COLOR.suave;
            meta.data.forEach((barra, i) => {
                const v = ds.data[i];
                if (v === null || v === undefined) return;
                const { x, y } = barra.getProps(['x', 'y'], true);
                ctx.fillText(cuNum(v), x + 5, y);
            });
        });
        ctx.restore();
    }
};

// Unidades que tienen al menos un indicador con avance
function cuUnidadesConDatos(d) {
    const u = [];
    d.indicadores.forEach(r => { if (r.m_unit !== null && !u.includes(r.unidad)) u.push(r.unidad); });
    return u;
}

function cuPoblarUnidades(d) {
    const $s = $('#cuUnidad');
    const actual = $s.val();
    const unidades = cuUnidadesConDatos(d);
    $s.html(unidades.length
        ? unidades.map(u => '<option value="' + segEsc(u) + '">' + segEsc(u) + '</option>').join('')
        : '<option value="">(sin datos)</option>');
    if (actual && unidades.includes(actual)) $s.val(actual);
    $s.prop('disabled', unidades.length === 0);
}

function cuDibujarGrafico() {
    const d = cuDatos;
    const unidad = $('#cuUnidad').val();
    const filas = d ? d.indicadores.filter(r => r.m_unit !== null && r.unidad === unidad).sort((x, y) => y.m_unit - x.m_unit) : [];
    const vacio = filas.length === 0;

    $('#graficoCuVacio').text(d && d.total.n
        ? 'Aún no hay iniciativas con cantidad realizada y gasto de ejecución registrados.'
        : 'No hay iniciativas para los filtros seleccionados.').toggle(vacio);
    $('#graficoCu').css('visibility', vacio ? 'hidden' : 'visible');
    $('#graficoCuCont').css('height', Math.max(220, filas.length * 56 + 80) + 'px');

    const etiquetas = filas.map(r => r.indicador);
    const ficha     = filas.map(r => r.plan_unit === null ? null : +r.plan_unit.toFixed(2));
    const real      = filas.map(r => +r.m_unit.toFixed(2));

    if (chartCu) {
        chartCu.data.labels = etiquetas;
        chartCu.data.datasets[0].data = ficha;
        chartCu.data.datasets[1].data = real;
        chartCu.$filas = filas;
        chartCu.update();
        return;
    }
    chartCu = new Chart(document.getElementById('graficoCu'), {
        type: 'bar',
        data: {
            labels: etiquetas,
            datasets: [
                { label: 'Valor unidad ejecución (ficha)', data: ficha, backgroundColor: CU_COLOR_FICHA, borderRadius: 3, maxBarThickness: 16 },
                { label: 'M$ por unidad realizada',        data: real,  backgroundColor: CU_COLOR,       borderRadius: 3, maxBarThickness: 16 }
            ]
        },
        options: {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            layout: { padding: { right: 80 } },
            animation: { duration: 350 },
            plugins: {
                legend: {
                    display: true, position: 'bottom',
                    labels: { boxWidth: 12, boxHeight: 12, color: SEG_COLOR.texto, font: { size: 12 } }
                },
                tooltip: {
                    backgroundColor: SEG_COLOR.tinta,
                    padding: 10,
                    callbacks: {
                        title: (items) => items[0].chart.$filas[items[0].dataIndex].indicador,
                        label: (c) => ' ' + c.dataset.label + ': M$ ' + cuNum(c.raw) + ' / ' + c.chart.$filas[c.dataIndex].unidad,
                        afterBody: (items) => {
                            const r = items[0].chart.$filas[items[0].dataIndex];
                            return ['', 'M$ gastados: ' + cuNum(r.gasto, 0), 'Cantidad realizada: ' + cuNum(r.realizada) + ' ' + r.unidad];
                        }
                    }
                }
            },
            scales: {
                x: {
                    beginAtZero: true,
                    ticks: { color: SEG_COLOR.suave, font: { size: 11 }, callback: v => cuNum(v, 0) },
                    grid: { color: SEG_COLOR.grilla },
                    border: { display: false }
                },
                y: {
                    grid: { display: false },
                    border: { color: SEG_COLOR.linea },
                    ticks: {
                        autoSkip: false, color: SEG_COLOR.texto, font: { size: 12 },
                        callback: function (v, i) { return segDividir(this.chart.data.labels[i], 34); }
                    }
                }
            }
        },
        plugins: [pluginEtiquetasCu]
    });
    chartCu.$filas = filas;
}

function cuRender(d) {
    cuDatos = d;
    const t = d.total;
    $('#kpiCuMeta').text(t.con_meta + ' de ' + t.n);
    $('#kpiCuAvance').text(t.con_avance + ' de ' + t.n);
    $('#kpiCuGasto').text(cuNum(t.gasto, 0));

    cuPoblarUnidades(d);
    cuDibujarGrafico();

    // Tabla por indicador
    $('#tablaCu').html(d.indicadores.length ? d.indicadores.map(r => `
        <tr>
            <td>${segEsc(r.indicador)}</td>
            <td class="text-nowrap">${segEsc(r.unidad)}</td>
            <td class="text-end">${r.n}</td>
            <td class="text-end">${cuNum(r.plan_unit)}</td>
            <td class="text-end fw-semibold" style="color:${SEG_COLOR.tinta}">${cuNum(r.m_unit)}</td>
        </tr>`).join('') : '<tr><td colspan="5" class="text-muted">Sin datos.</td></tr>');
    $('#tablaCuPie').html(`
        <tr>
            <td>Total</td><td></td>
            <td class="text-end">${d.total.n}</td>
            <td class="text-end">-</td><td class="text-end">-</td>
        </tr>`);
}

function cuError(msg) {
    cuDatos = null;
    $('#graficoCu').css('visibility', 'hidden');
    $('#graficoCuVacio').text(msg).show();
    $('#tablaCu, #tablaCuPie').html('');
    $('#kpiCuMeta, #kpiCuAvance, #kpiCuGasto').text('-');
}

$(document).on('change', '#cuUnidad', cuDibujarGrafico);

const graficoCostoUnit = new SegGrafico({
    card:   '#cardCostoUnit',
    url:    'api/seguimiento_costo_unitario.php',
    render: cuRender,
    error:  cuError,
    excel:  function (d) {
        const r4 = v => (v === null || v === undefined) ? '' : +(+v).toFixed(4);
        return {
            titulo:  'M$ gastados por unidad del indicador',
            archivo: 'seguimiento-m-por-unidad-indicador',
            hoja:    'M$ por unidad',
            secciones: [
                {
                    encabezado: ['Indicador', 'Unidad de medida', 'Iniciativas',
                                 'Valor unidad ejecución M$ (ficha)', 'M$ por unidad realizada'],
                    filas: d.indicadores.map(r => [r.indicador, r.unidad, r.n, r4(r.plan_unit), r4(r.m_unit)])
                               .concat([['Total', '', d.total.n, '', '']])
                }
            ]
        };
    }
});


// ============================================================
// INDICADORES DE RESULTADOS FINALES - Avance según meta física
// API: api/seguimiento_meta_fisica.php
//   % meta física = cantidad realizada / cantidad proyectada, por indicador
// ============================================================
const META_BAJO = '#e8a87c', META_MEDIO = '#4a8ecd', META_OK = '#4a8f5e';

function metaColor(p) { return p >= 1 ? META_OK : (p >= 0.5 ? META_MEDIO : META_BAJO); }
function metaPct(p)   { return (p === null || p === undefined) ? '-' : (p * 100).toFixed(1).replace('.', ',') + '%'; }

function metaRender(d) {
    const t = d.total;
    $('#kpiMetaInd').text(t.indicadores);
    $('#kpiMetaProm').text(metaPct(t.promedio));
    $('#kpiMetaCumpl').text(t.cumplidos + ' de ' + t.indicadores);

    // Tabla por indicador
    $('#tablaMeta').html(d.indicadores.length ? d.indicadores.map(r => `
        <tr>
            <td>${segEsc(r.indicador)}</td>
            <td class="text-nowrap">${segEsc(r.unidad)}</td>
            <td class="text-end">${r.n}</td>
            <td class="text-end">${cuNum(r.proyectada)}</td>
            <td class="text-end">${cuNum(r.realizada)}</td>
            <td class="text-end fw-semibold" style="color:${SEG_COLOR.tinta}">${metaPct(r.pct)}</td>
            <td>${r.pct === null ? '' : `<div class="seg-mini-barra"><span style="width:${Math.min(100, r.pct * 100).toFixed(1)}%; background:${metaColor(r.pct)}"></span></div>`}</td>
        </tr>`).join('') : '<tr><td colspan="7" class="text-muted">Sin datos.</td></tr>');
    $('#tablaMetaPie').html(`
        <tr>
            <td>Total: ${t.indicadores} ${t.indicadores === 1 ? 'indicador' : 'indicadores'} con meta</td><td></td>
            <td class="text-end">${t.iniciativas}</td>
            <td class="text-end">-</td><td class="text-end">-</td>
            <td class="text-end">${metaPct(t.promedio)}</td>
            <td style="font-weight:400; font-size:11px;">promedio</td>
        </tr>`);
}

function metaError(msg) {
    $('#tablaMeta').html('<tr><td colspan="7" class="text-muted">' + segEsc(msg) + '</td></tr>');
    $('#tablaMetaPie').html('');
    $('#kpiMetaInd, #kpiMetaProm, #kpiMetaCumpl').text('-');
}

const graficoMeta = new SegGrafico({
    card:   '#cardMeta',
    url:    'api/seguimiento_meta_fisica.php',
    render: metaRender,
    error:  metaError,
    excel:  function (d) {
        const r4 = v => (v === null || v === undefined) ? '' : +(+v).toFixed(4);
        return {
            titulo:  'Avance según meta física, por indicador',
            archivo: 'seguimiento-avance-meta-fisica',
            hoja:    'Meta física',
            secciones: [{
                encabezado: ['Indicador', 'Unidad de medida', 'Iniciativas', 'Cantidad proyectada', 'Cantidad realizada', '% meta física'],
                filas: d.indicadores.map(r => [r.indicador, r.unidad, r.n, r4(r.proyectada), r4(r.realizada), r4(r.pct)])
                           .concat([['Total (' + d.total.indicadores + ' indicadores con meta)', '', d.total.iniciativas, '', '', r4(d.total.promedio)]]),
                colPct: 5
            }]
        };
    }
});


// ============================================================
// INDICADORES DE RESULTADOS FINALES - Avance de brechas
// API: api/seguimiento_brechas.php (tabla brechas, sin filtros)
//   % cierre = (base - medición actual) / (base - referencia)
// ============================================================
let chartBr = null;

// Valor con su formato: porcentajes guardados como fracción (0.31 -> 31%), texto tal cual
function brValor(num, texto, esPct) {
    if (num === null || num === undefined) return texto ? segEsc(texto) : '-';
    if (esPct) return (num * 100).toLocaleString('es-CL', { maximumFractionDigits: 1 }) + '%';
    return cuNum(num);
}
function brValorPlano(num, texto, esPct) {
    if (num === null || num === undefined) return texto || '';
    return esPct ? +(num * 100).toFixed(4) + '%' : num;
}
function brCierre(c) { return (c === null || c === undefined) ? '-' : (c * 100).toFixed(1).replace('.', ',') + '%'; }
function brColor(c)  { return c < 0 ? '#d97777' : (c >= 1 ? META_OK : (c >= 0.5 ? META_MEDIO : META_BAJO)); }

const pluginEtiquetasBr = {
    id: 'etiquetasBr',
    afterDatasetsDraw(chart) {
        const { ctx } = chart;
        const filas = chart.$filas || [];
        ctx.save();
        ctx.textBaseline = 'middle';
        ctx.font = '600 11px ' + SEG_FUENTE;
        ctx.fillStyle = SEG_COLOR.tinta;
        chart.getDatasetMeta(0).data.forEach((barra, i) => {
            if (!filas[i]) return;
            const { x, y, base } = barra.getProps(['x', 'y', 'base'], true);
            const neg = filas[i].cierre < 0;
            ctx.textAlign = neg ? 'right' : 'left';
            ctx.fillText(brCierre(filas[i].cierre), neg ? Math.min(x, base) - 5 : Math.max(x, base) + 5, y);
        });
        ctx.restore();
    }
};

function brechasRender(d) {
    const t = d.total;
    $('#kpiBrVar').text(t.variables);
    $('#kpiBrNum').text(t.cuantitativas + ' de ' + t.variables);
    $('#kpiBrMed').text(t.con_medicion + ' de ' + t.variables);

    // Gráfico: solo variables con base, referencia y medición numéricas
    const filas = d.filas.filter(r => r.graficable);
    if (!filas.length) {
        const msg = 'El gráfico se mostrará a medida que se registren las mediciones actuales (t) de las variables.';
        $('#graficoBrVacio').text(msg).show();
        $('#graficoBr').hide();
        $('#graficoBrCont').css('height', 'auto');
    } else {
        $('#graficoBrVacio').hide();
        $('#graficoBr').show();
        $('#graficoBrCont').css('height', Math.max(160, filas.length * 34 + 50) + 'px');

        const valores = filas.map(r => +(r.cierre * 100).toFixed(2));
        const minX = Math.max(-100, Math.min(0, Math.floor(Math.min(...valores) / 10) * 10));
        const maxX = Math.max(100, Math.ceil(Math.max(...valores) / 10) * 10);
        if (chartBr) {
            chartBr.data.labels = filas.map(r => r.variable);
            chartBr.data.datasets[0].data = valores;
            chartBr.data.datasets[0].backgroundColor = filas.map(r => brColor(r.cierre));
            chartBr.options.scales.x.min = minX;
            chartBr.options.scales.x.max = maxX;
            chartBr.$filas = filas;
            chartBr.update();
        } else {
            chartBr = new Chart(document.getElementById('graficoBr'), {
                type: 'bar',
                data: { labels: filas.map(r => r.variable), datasets: [{ data: valores, backgroundColor: filas.map(r => brColor(r.cierre)), borderRadius: 3, borderSkipped: false, maxBarThickness: 18 }] },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    layout: { padding: { left: 40, right: 52 } },
                    animation: { duration: 350 },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: SEG_COLOR.tinta, padding: 10, displayColors: false,
                            callbacks: {
                                title: (items) => items[0].chart.$filas[items[0].dataIndex].variable,
                                label: (c) => {
                                    const r = c.chart.$filas[c.dataIndex];
                                    return [
                                        'Cierre: ' + brCierre(r.cierre),
                                        'Base: ' + brValorPlano(r.base_num, r.base, r.es_pct) + '  ·  Actual: ' + brValorPlano(r.medicion_num, r.medicion, r.es_pct) + '  ·  Referencia: ' + brValorPlano(r.ref_num, r.referencia, r.es_pct)
                                    ];
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            min: minX, max: maxX,
                            ticks: { callback: v => v + '%', color: SEG_COLOR.suave, font: { size: 11 } },
                            grid: { color: (c) => c.tick.value === 0 ? '#adb5bd' : SEG_COLOR.grilla },
                            border: { display: false }
                        },
                        y: { grid: { display: false }, border: { display: false }, ticks: { autoSkip: false, color: SEG_COLOR.texto, font: { size: 11 } } }
                    }
                },
                plugins: [pluginEtiquetasBr]
            });
            chartBr.$filas = filas;
        }
    }

    // Tabla
    const chico = (txt) => txt ? `<div style="font-size:11px;color:${SEG_COLOR.suave};font-weight:400">${segEsc(txt)}</div>` : '';
    $('#tablaBr').html(d.filas.map(r => {
        return `
        <tr>
            <td style="min-width:220px">${segEsc(r.variable)}${chico(r.definicion)}</td>
            <td style="font-size:12px">${segEsc(r.unidad || '-')}</td>
            <td class="text-end">${brValor(r.base_num, r.base, r.es_pct)}${chico(r.periodo_base)}</td>
            <td class="text-end">${brValor(r.ref_num, r.referencia, r.es_pct)}${chico(r.caracter_referencia)}</td>
            <td class="text-end">${brValor(r.medicion_num, r.medicion, r.es_pct)}${chico(r.fecha_medicion)}</td>
            <td class="text-end fw-semibold" style="color:${SEG_COLOR.tinta}">${brCierre(r.cierre)}</td>
        </tr>`;
    }).join(''));
    $('#tablaBrPie').html(`
        <tr>
            <td>Total: ${t.variables} variables</td><td></td>
            <td class="text-end" colspan="4">${t.cuantitativas} numéricas con referencia · ${t.con_medicion} con medición actual · ${t.graficables} con % de cierre</td>
        </tr>`);
}

function brechasError(msg) {
    $('#graficoBr').hide();
    $('#graficoBrVacio').text(msg).show();
    $('#tablaBr, #tablaBrPie').html('');
    $('#kpiBrVar, #kpiBrNum, #kpiBrMed').text('-');
}

const graficoBrechas = new SegGrafico({
    card:   '#cardBrechas',
    url:    'api/seguimiento_brechas.php',
    render: brechasRender,
    error:  brechasError,
    excel:  function (d) {
        return {
            titulo:  'Avance de brechas',
            archivo: 'seguimiento-avance-brechas',
            hoja:    'Brechas',
            secciones: [{
                encabezado: ['Variable', 'Definición', 'Unidad / escala', 'Situación base', 'Período base',
                             'Referencia', 'Carácter de la referencia', 'Medición actual', 'Fecha medición', '% cierre'],
                filas: d.filas.map(r => [r.variable, r.definicion, r.unidad,
                                         brValorPlano(r.base_num, r.base, r.es_pct), r.periodo_base,
                                         brValorPlano(r.ref_num, r.referencia, r.es_pct), r.caracter_referencia,
                                         brValorPlano(r.medicion_num, r.medicion, r.es_pct), r.fecha_medicion,
                                         r.cierre === null ? '' : +r.cierre.toFixed(4)]),
                colPct: 9
            }]
        };
    }
});


// ============================================================
// Exportar toda la página a PDF (carta vertical)
// Cada tarjeta se captura por separado para no cortarla entre
// páginas; solo se divide si es más alta que una página.
// Los botones (Excel, Limpiar) no salen en el PDF.
// ============================================================
async function exportarPDF() {
    const $btn = $('#btnPdf');
    const original = $btn.html();
    $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>&nbsp; Generando...');

    try {
        const { jsPDF } = window.jspdf;
        const doc = new jsPDF({ orientation: 'portrait', unit: 'in', format: 'letter' });

        const M = 0.5, W = 8.5, H = 11;
        const anchoUtil = W - M * 2;          // 7,5 in
        const arriba    = M + 0.35;           // espacio para el encabezado
        const abajo     = H - M;
        const separacion = 0.18;
        const hoy = new Date().toLocaleDateString('es-CL');

        function encabezado() {
            doc.setFontSize(9);
            doc.setTextColor(110);
            doc.text('Seguimiento de iniciativas', M, M + 0.1);
            doc.text('Generado el ' + hoy, W - M, M + 0.1, { align: 'right' });
            doc.setDrawColor(220);
            doc.line(M, M + 0.2, W - M, M + 0.2);
        }

        // Bloques en orden: título de sección + sus tarjetas
        const bloques = [];
        $('.seg-wrap .seg-bloque').each(function () {
            const titulo = $(this).children('.ficha-seccion')[0];
            if (titulo) bloques.push({ el: titulo, esTitulo: true });
            $(this).find('.seg-card').each(function () { bloques.push({ el: this, esTitulo: false }); });
        });

        encabezado();
        let y = arriba;
        let tituloPendiente = null;   // el título de sección se dibuja junto con su primera tarjeta

        function dibujar(canvas, pxPorIn) {
            // Dibuja una imagen; si es más alta que lo que queda, la divide entre páginas
            let desdePx = 0;
            while (desdePx < canvas.height) {
                const disponiblePx = Math.floor((abajo - y) * pxPorIn);
                const altoPx = Math.min(disponiblePx, canvas.height - desdePx);

                const trozo = document.createElement('canvas');
                trozo.width = canvas.width;
                trozo.height = altoPx;
                trozo.getContext('2d').drawImage(canvas, 0, desdePx, canvas.width, altoPx, 0, 0, canvas.width, altoPx);
                doc.addImage(trozo.toDataURL('image/jpeg', 0.92), 'JPEG', M, y, anchoUtil, altoPx / pxPorIn);

                desdePx += altoPx;
                y += altoPx / pxPorIn;
                if (desdePx < canvas.height) { doc.addPage(); encabezado(); y = arriba; }
            }
        }

        for (const b of bloques) {
            const canvas  = await html2canvas(b.el, { scale: 2, useCORS: true, backgroundColor: '#ffffff' });
            const pxPorIn = canvas.width / anchoUtil;
            const altoIn  = canvas.height / pxPorIn;

            if (b.esTitulo) { tituloPendiente = { canvas, pxPorIn, altoIn }; continue; }

            // Espacio que necesita la tarjeta (con su título, si lo tiene) para empezar en esta página
            const altoTitulo = tituloPendiente ? tituloPendiente.altoIn + 0.08 : 0;
            const necesario  = altoTitulo + Math.min(altoIn, abajo - arriba - altoTitulo);
            if (y > arriba && y + necesario > abajo) {
                doc.addPage(); encabezado(); y = arriba;
            }

            if (tituloPendiente) {
                dibujar(tituloPendiente.canvas, tituloPendiente.pxPorIn);
                y += 0.08;
                tituloPendiente = null;
            }
            dibujar(canvas, pxPorIn);
            y += separacion;
        }

        // Números de página
        const total = doc.getNumberOfPages();
        for (let i = 1; i <= total; i++) {
            doc.setPage(i);
            doc.setFontSize(8);
            doc.setTextColor(150);
            doc.text('Página ' + i + ' de ' + total, W / 2, H - 0.25, { align: 'center' });
        }

        doc.save('seguimiento-' + hoy.replace(/\//g, '-') + '.pdf');
    } catch (e) {
        console.error('Error al generar el PDF:', e);
        alert('No se pudo generar el PDF.');
    } finally {
        $btn.prop('disabled', false).html(original);
    }
}


// ============================================================
// Inicio
// ============================================================
$(function () {
    graficoEtapas.cargar();
    graficoAvance.cargar();
    graficoCostoUnit.cargar();
    graficoMeta.cargar();
    graficoBrechas.cargar();
});

</script>
</body>
</html>
