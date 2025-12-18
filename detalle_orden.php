<?php
require_once 'config.php';
verificarLogin();

$orden_id = $_GET['id'] ?? 0;

$database = new Database();
$conn = $database->getConnection();

$detalle = obtenerDetalleOrden($conn, $orden_id);

if (!$detalle) {
    header('Location: index.php');
    exit();
}

$orden = $detalle['orden'];
$progreso = $detalle['progreso'];

// Calcular estado general de la orden vs objetivo
$estado_orden = calcularEstadoOrdenVsObjetivoSimple($orden, $progreso);

// Obtener alertas de esta orden
$query_alertas = "SELECT * FROM alertas WHERE orden_id = ? AND leida = 0 ORDER BY fecha_creacion DESC";
$stmt_alertas = $conn->prepare($query_alertas);
$stmt_alertas->execute([$orden_id]);
$alertas = $stmt_alertas->fetchAll(PDO::FETCH_ASSOC);

// Procesar cambio de fecha de inicio
if ($_POST && isset($_POST['nueva_fecha_inicio'])) {
    $nueva_fecha = $_POST['nueva_fecha_inicio'];
    
    if ($nueva_fecha && $nueva_fecha < $orden['fecha_objetivo']) {
        $resultado = actualizarFechaInicioOrden($conn, $orden_id, $nueva_fecha);
        
        if ($resultado['success']) {
            header("Location: detalle_orden.php?id={$orden_id}&mensaje=fecha_actualizada");
            exit();
        } else {
            $error_fecha = $resultado['error'];
        }
    } else {
        $error_fecha = "La fecha de inicio debe ser anterior a la fecha objetivo";
    }
}

$mensaje_fecha = $_GET['mensaje'] ?? '';
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detalle - <?php echo htmlspecialchars($orden['numero_orden']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .detalle-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            padding: 30px;
            margin-bottom: 30px;
        }
        .estacion-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            transition: transform 0.2s ease;
        }
        .estacion-card:hover {
            transform: translateY(-2px);
        }
        .estado-badge {
            padding: 8px 16px;
            border-radius: 20px;
            font-weight: bold;
            font-size: 0.85em;
        }
        .estado-badge.completada_a_tiempo {
            background: #d1ecf1;
            color: #0c5460;
        }
        .estado-badge.completada_tardio {
            background: #f8d7da;
            color: #721c24;
        }
        .estado-badge.en_proceso_a_tiempo {
            background: #fff3cd;
            color: #856404;
        }
        .estado-badge.en_proceso_tardio {
            background: #f8d7da;
            color: #721c24;
        }
        .estado-badge.pendiente_a_tiempo {
            background: #e9ecef;
            color: #495057;
        }
        .estado-badge.pendiente_riesgo {
            background: #fff3cd;
            color: #856404;
        }
        .progreso-visual {
            height: 8px;
            background: #e9ecef;
            border-radius: 4px;
            overflow: hidden;
        }
        .progreso-fill {
            height: 100%;
            transition: width 0.3s ease;
        }
        .alerta-critical {
            border-left: 4px solid #dc3545;
            background: linear-gradient(90deg, #f8d7da 0%, #ffffff 100%);
        }
        .estado-orden-card {
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .estado-orden-card.en_tiempo {
            background: linear-gradient(135deg, #d4edda 0%, #ffffff 100%);
            border-left: 4px solid #28a745;
        }
        .estado-orden-card.en_riesgo {
            background: linear-gradient(135deg, #f8d7da 0%, #ffffff 100%);
            border-left: 4px solid #dc3545;
        }
        .timeline-mini {
            height: 60px;
            background: #f8f9fa;
            border-radius: 8px;
            margin: 10px 0;
            position: relative;
            overflow: hidden;
        }
        .timeline-segment {
            height: 30px;
            position: absolute;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.7em;
            font-weight: bold;
            color: white;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.3);
            border-radius: 4px;
            border: 2px solid rgba(255,255,255,0.3);
        }
        .fecha-inicio-card {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .parallel-indicator {
            background: #007bff;
            color: white;
            border-radius: 50%;
            width: 25px;
            height: 25px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8em;
            font-weight: bold;
            margin-left: 10px;
        }
        .atraso-badge {
            background: #dc3545;
            color: white;
            padding: 6px 12px;
            border-radius: 15px;
            font-size: 0.85em;
            font-weight: bold;
            margin-left: 10px;
        }
        .atraso-badge.completada {
            background: #fd7e14; /* Naranja para completadas con atraso */
        }
        .adelanto-badge {
            background: #28a745;
            color: white;
            padding: 6px 12px;
            border-radius: 15px;
            font-size: 0.85em;
            font-weight: bold;
            margin-left: 10px;
        }
        .progreso-info {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 15px;
            margin-top: 15px;
            border-left: 4px solid #007bff;
        }
    </style>
</head>
<body class="bg-light">
    <nav class="navbar navbar-expand-lg navbar-dark" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
        <div class="container-fluid">
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-arrow-left me-2"></i>
                Dashboard
            </a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="timeline.php">
                    <i class="fas fa-chart-gantt me-1"></i>Timeline
                </a>
                <?php if (in_array($_SESSION['usuario_rol'], ['admin', 'operaciones'])): ?>
                    <a class="nav-link" href="actualizar_progreso.php?id=<?php echo $orden_id; ?>">
                        <i class="fas fa-edit me-1"></i>Actualizar
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <!-- Header de la orden -->
        <div class="detalle-header">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h2 class="mb-2">
                        <i class="fas fa-clipboard-list me-3"></i>
                        <?php echo htmlspecialchars($orden['numero_orden']); ?>
                        <span class="parallel-indicator" title="Procesos Paralelos">∥</span>
                    </h2>
                    <p class="mb-1 opacity-75">
                        <i class="fas fa-cog me-2"></i>
                        <?php echo htmlspecialchars($orden['nombre_equipo']); ?>
                    </p>
                    <p class="mb-0 opacity-75">
                        <i class="fas fa-user me-2"></i>
                        Creado por: <?php echo htmlspecialchars($orden['creado_por']); ?>
                    </p>
                </div>
                <div class="col-md-4 text-end">
                    <div class="mb-2">
                        <span class="badge bg-light text-dark p-3">
                            <i class="fas fa-bullseye text-danger me-2"></i>
                            Objetivo: <?php echo formatearFecha($orden['fecha_objetivo']); ?>
                        </span>
                    </div>
                    <div>
                        <small class="opacity-75">
                            <i class="fas fa-info-circle me-1"></i>
                            Todas las estaciones ejecutan en paralelo
                        </small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Mensajes -->
        <?php if ($mensaje_fecha == 'fecha_actualizada'): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="fas fa-check-circle me-2"></i>
                Fecha de inicio actualizada exitosamente. Las estaciones han sido recalculadas.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (isset($error_fecha)): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <?php echo htmlspecialchars($error_fecha); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Configuración de Fecha de Inicio -->
        <div class="fecha-inicio-card">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <h6><i class="fas fa-play me-2"></i>Fecha de Inicio:</h6>
                    <div class="h4 mb-1">
                        <?php echo formatearFecha($orden['fecha_inicio_usuario'] ?: $orden['fecha_inicio_calculada']); ?>
                    </div>
                    <small>
                        <?php if ($orden['fecha_inicio_usuario']): ?>
                            <i class="fas fa-user-edit me-1"></i>Personalizada por usuario
                        <?php else: ?>
                            <i class="fas fa-calculator me-1"></i>Calculada automáticamente
                        <?php endif; ?>
                    </small>
                </div>
                <div class="col-md-6">
                    <?php if (in_array($_SESSION['usuario_rol'], ['admin', 'operaciones'])): ?>
                        <form method="POST" class="d-flex align-items-end gap-2">
                            <div class="flex-grow-1">
                                <label for="nueva_fecha_inicio" class="form-label text-white">
                                    <small>Cambiar fecha de inicio:</small>
                                </label>
                                <input type="date" class="form-control" name="nueva_fecha_inicio" 
                                       value="<?php echo $orden['fecha_inicio_usuario'] ?: $orden['fecha_inicio_calculada']; ?>"
                                       max="<?php echo date('Y-m-d', strtotime($orden['fecha_objetivo'] . ' -1 day')); ?>"
                                       required>
                            </div>
                            <button type="submit" class="btn btn-light">
                                <i class="fas fa-save"></i> Actualizar
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Estado general de la orden -->
        <div class="estado-orden-card <?php echo $estado_orden['estado']; ?>">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h5 class="mb-1">
                        <i class="fas fa-<?php echo $estado_orden['estado'] == 'en_tiempo' ? 'check-circle' : 'exclamation-triangle'; ?> me-2"></i>
                        Estado vs Objetivo
                    </h5>
                    <p class="mb-0 text-muted"><?php echo $estado_orden['mensaje']; ?></p>
                </div>
                <div class="col-md-4 text-end">
                    <?php if ($estado_orden['margen_dias'] !== null): ?>
                        <div class="h3 mb-1 <?php echo $estado_orden['margen_dias'] >= 0 ? 'text-success' : 'text-danger'; ?>">
                            <?php echo $estado_orden['margen_dias'] >= 0 ? '+' : ''; ?><?php echo $estado_orden['margen_dias']; ?> días
                        </div>
                        <small class="text-muted">
                            <?php echo $estado_orden['margen_dias'] >= 0 ? 'Margen disponible' : 'Atraso proyectado'; ?>
                        </small>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Alertas -->
        <?php if (!empty($alertas)): ?>
            <div class="row mb-4">
                <div class="col-12">
                    <div class="alert alert-danger alerta-critical">
                        <h6><i class="fas fa-exclamation-triangle me-2"></i>Alertas Activas</h6>
                        <?php foreach ($alertas as $alerta): ?>
                            <div class="mb-2">
                                <strong><?php echo htmlspecialchars($alerta['mensaje']); ?></strong>
                                <br><small class="text-muted">
                                    Generada: <?php echo formatearFecha($alerta['fecha_creacion'], 'd/m/Y H:i'); ?>
                                </small>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Progreso general -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card">
                    <div class="card-body text-center">
                        <h4 class="text-primary"><?php 
                            $completadas = array_filter($progreso, function($p) { return $p['estado'] == 'completada'; });
                            echo count($completadas);
                        ?> / <?php echo count($progreso); ?></h4>
                        <p class="text-muted mb-0">Estaciones Completadas</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card">
                    <div class="card-body text-center">
                        <?php 
                        $fecha_inicio_efectiva = $orden['fecha_inicio_usuario'] ?: $orden['fecha_inicio_calculada'];
                        $objetivo = new DateTime($orden['fecha_objetivo']);
                        $inicio_efectivo_dt = new DateTime($fecha_inicio_efectiva);
                        $dias_disponibles = $inicio_efectivo_dt->diff($objetivo)->days;
                        ?>
                        <h4 class="text-info"><?php echo $dias_disponibles; ?></h4>
                        <p class="text-muted mb-0">Días Disponibles</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card">
                    <div class="card-body text-center">
                        <?php 
                        $max_dias_estimados = max(array_column($progreso, 'dias_estimados'));
                        $color_duracion = $max_dias_estimados <= $dias_disponibles ? 'success' : 'danger';
                        ?>
                        <h4 class="text-<?php echo $color_duracion; ?>"><?php echo $max_dias_estimados; ?></h4>
                        <p class="text-muted mb-0">Días Estación Más Lenta</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card">
                    <div class="card-body text-center">
                        <?php 
                        $hoy = new DateTime();
                        $dias_restantes = $hoy->diff($objetivo)->days;
                        $color = $dias_restantes > 7 ? 'success' : ($dias_restantes > 3 ? 'warning' : 'danger');
                        ?>
                        <h4 class="text-<?php echo $color; ?>"><?php echo $dias_restantes; ?></h4>
                        <p class="text-muted mb-0">Días al Objetivo</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Timeline mini -->
        <div class="card mb-4">
            <div class="card-header">
                <h6 class="mb-0">
                    <i class="fas fa-chart-bar me-2"></i>
                    Timeline de Procesos 
                </h6>
            </div>
            <div class="card-body">
                <div class="timeline-mini">
                    <?php
                    $fecha_inicio_dt = new DateTime($fecha_inicio_efectiva);
                    $fecha_objetivo_dt = new DateTime($orden['fecha_objetivo']);
                    $total_timeline_dias = $fecha_inicio_dt->diff($fecha_objetivo_dt)->days + 1;
                    
                    // Mostrar cada estación en paralelo
                    foreach ($progreso as $index => $estacion) {
                        $estado_detalle = obtenerEstadoEstacionSimple($estacion, $orden['fecha_objetivo']);
                        
                        // Calcular posición desde inicio
                        $inicio_estacion = new DateTime($estacion['fecha_inicio_planificada']);
                        $fin_estacion = new DateTime($estacion['fecha_fin_planificada']);
                        
                        $pos_inicio = ($inicio_estacion->diff($fecha_inicio_dt)->days / $total_timeline_dias) * 100;
                        $ancho = (($fin_estacion->diff($inicio_estacion)->days + 1) / $total_timeline_dias) * 100;
                        
                        $bg_color = $estacion['color_hex'];
                        if ($estado_detalle['tipo'] == 'completada_tardio' || $estado_detalle['tipo'] == 'en_proceso_tardio') {
                            $bg_color = '#dc3545';
                        } elseif ($estado_detalle['tipo'] == 'completada_a_tiempo') {
                            $bg_color = '#28a745';
                        }
                        
                        $top_position = 5 + ($index * 12); // Apilar verticalmente
                        
                        echo "<div class='timeline-segment' style='left: {$pos_inicio}%; width: {$ancho}%; top: {$top_position}px; background: {$bg_color}; height: 10px;' title='{$estacion['nombre_estacion']} - {$estado_detalle['mensaje']}'>";
                        if ($ancho > 15) {
                            echo "<small>" . htmlspecialchars($estacion['nombre_estacion']) . "</small>";
                        }
                        echo "</div>";
                    }
                    ?>
                </div>
                <div class="d-flex justify-content-between mt-2">
                    <small class="text-muted">
                        <i class="fas fa-play me-1"></i>
                        Inicio: <?php echo formatearFecha($fecha_inicio_efectiva); ?>
                    </small>
                    <small class="text-muted">
                        <i class="fas fa-bullseye me-1"></i>
                        Objetivo: <?php echo formatearFecha($orden['fecha_objetivo']); ?>
                    </small>
                </div>
            </div>
        </div>

        <!-- Detalle de estaciones -->
        <div class="row">
            <div class="col-12">
                <h5 class="mb-3">
                    <i class="fas fa-layer-group me-2"></i>
                    Estaciones
                    <small class="text-muted">(Todas inician simultáneamente)</small>
                </h5>
            </div>
        </div>

        <?php foreach ($progreso as $index => $estacion): ?>
            <?php 
            $estado_detalle = obtenerEstadoEstacionSimple($estacion, $orden['fecha_objetivo']);
            $info_atraso = null;
            if ($estacion['estado'] == 'en_proceso' && $estacion['fecha_inicio_real']) {
                $info_atraso = obtenerInfoAtraso($estacion);
            }
            ?>
            <div class="estacion-card card">
                <div class="card-header" style="background-color: <?php echo $estacion['color_hex']; ?>20; border-left: 4px solid <?php echo $estacion['color_hex']; ?>;">
                    <div class="row align-items-center">
                        <div class="col-md-8">
                            <h6 class="mb-1">
                                <span class="parallel-indicator" title="Proceso Paralelo">∥</span>
                                <?php echo htmlspecialchars($estacion['nombre_estacion']); ?>
                                
                                <!-- MOSTRAR ATRASO CLARAMENTE - PARA TODAS LAS ESTACIONES -->
                                <?php 
                                // Para estaciones en proceso
                                if ($info_atraso && $info_atraso['tiene_atraso']): ?>
                                    <span class="atraso-badge">
                                        <i class="fas fa-exclamation-triangle me-1"></i>
                                        <?php echo $info_atraso['dias_atraso']; ?> día<?php echo $info_atraso['dias_atraso'] > 1 ? 's' : ''; ?> de atraso
                                    </span>
                                <?php 
                                // Para estaciones completadas con atraso
                                elseif ($estacion['estado'] == 'completada' && $estacion['dias_reales'] > $estacion['dias_estimados']): 
                                    $dias_atraso_completada = $estacion['dias_reales'] - $estacion['dias_estimados'];
                                ?>
                                    <span class="atraso-badge completada">
                                        <i class="fas fa-clock me-1"></i>
                                        Completada con <?php echo $dias_atraso_completada; ?> día<?php echo $dias_atraso_completada > 1 ? 's' : ''; ?> de atraso
                                    </span>
                                <?php 
                                // Para estaciones completadas antes de tiempo
                                elseif ($estacion['estado'] == 'completada' && $estacion['dias_reales'] < $estacion['dias_estimados']): 
                                    $dias_adelanto = $estacion['dias_estimados'] - $estacion['dias_reales'];
                                ?>
                                    <span class="adelanto-badge">
                                        <i class="fas fa-rocket me-1"></i>
                                        <?php echo $dias_adelanto; ?> día<?php echo $dias_adelanto > 1 ? 's' : ''; ?> adelantada
                                    </span>
                                <?php 
                                // Para estaciones completadas exactamente a tiempo
                                elseif ($estacion['estado'] == 'completada' && $estacion['dias_reales'] == $estacion['dias_estimados']): ?>
                                    <span class="badge bg-info text-white" style="padding: 6px 12px; border-radius: 15px; font-size: 0.85em; font-weight: bold; margin-left: 10px;">
                                        <i class="fas fa-check me-1"></i>
                                        Exactamente en tiempo
                                    </span>
                                <?php endif; ?>
                            </h6>
                            <span class="estado-badge <?php echo $estado_detalle['tipo']; ?>">
                                <?php echo $estado_detalle['mensaje']; ?>
                            </span>
                        </div>
                        <div class="col-md-4 text-end">
                            <div class="progreso-visual mb-2">
                                <div class="progreso-fill" 
                                     style="width: <?php echo $estacion['progreso_porcentaje']; ?>%; background-color: <?php echo $estacion['color_hex']; ?>;">
                                </div>
                            </div>
                            <small class="text-muted"><?php echo $estacion['progreso_porcentaje']; ?>% completado</small>
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <h6 class="text-muted mb-2">Planificación (Paralela):</h6>
                            <p class="mb-1">
                                <i class="fas fa-calendar text-info me-2"></i>
                                <strong>Inicio:</strong> <?php echo formatearFecha($estacion['fecha_inicio_planificada']); ?>
                                <small class="text-success">(Simultáneo con otras)</small>
                            </p>
                            <p class="mb-1">
                                <i class="fas fa-calendar-check text-success me-2"></i>
                                <strong>Fin:</strong> <?php echo formatearFecha($estacion['fecha_fin_planificada']); ?>
                                <?php 
                                $fin_planificada = new DateTime($estacion['fecha_fin_planificada']);
                                $objetivo = new DateTime($orden['fecha_objetivo']);
                                if ($fin_planificada > $objetivo): 
                                    $dias_exceso = $fin_planificada->diff($objetivo)->days;
                                ?>
                                    <span class="badge bg-warning ms-2">+<?php echo $dias_exceso; ?> días vs objetivo</span>
                                <?php endif; ?>
                            </p>
                            <p class="mb-0">
                                <i class="fas fa-clock text-warning me-2"></i>
                                <strong>Duración:</strong> <?php echo $estacion['dias_estimados']; ?> días
                            </p>
                        </div>
                        <div class="col-md-6">
                            <h6 class="text-muted mb-2">Ejecución Real:</h6>
                            <?php if ($estacion['fecha_inicio_real']): ?>
                                <p class="mb-1">
                                    <i class="fas fa-play text-primary me-2"></i>
                                    <strong>Iniciado:</strong> <?php echo formatearFecha($estacion['fecha_inicio_real']); ?>
                                    <?php
                                    $inicio_planificado = new DateTime($estacion['fecha_inicio_planificada']);
                                    $inicio_real = new DateTime($estacion['fecha_inicio_real']);
                                    $diff_inicio = $inicio_planificado->diff($inicio_real)->days;
                                    if ($inicio_real != $inicio_planificado):
                                    ?>
                                        <span class="badge bg-<?php echo $inicio_real > $inicio_planificado ? 'warning' : 'info'; ?> ms-2">
                                            <?php echo $inicio_real > $inicio_planificado ? '+' : '-'; ?><?php echo $diff_inicio; ?> días
                                        </span>
                                    <?php endif; ?>
                                </p>
                            <?php endif; ?>
                            
                            <?php if ($estacion['fecha_fin_real']): ?>
                                <p class="mb-1">
                                    <i class="fas fa-flag-checkered text-success me-2"></i>
                                    <strong>Completado:</strong> <?php echo formatearFecha($estacion['fecha_fin_real']); ?>
                                    <span class="badge bg-info ms-2"><?php echo $estacion['dias_reales']; ?> días</span>
                                </p>
                                
                                <!-- Comparar contra objetivo -->
                                <?php 
                                $fin_real = new DateTime($estacion['fecha_fin_real']);
                                $objetivo_dt = new DateTime($orden['fecha_objetivo']);
                                if ($fin_real <= $objetivo_dt): 
                                    $dias_antes = $objetivo_dt->diff($fin_real)->days;
                                ?>
                                    <p class="mb-0">
                                        <i class="fas fa-check-circle text-success me-2"></i>
                                        <strong>vs Objetivo:</strong>
                                        <span class="badge bg-success ms-2">
                                            <?php echo $dias_antes; ?> días antes del objetivo
                                        </span>
                                    </p>
                                <?php else: 
                                    $dias_despues = $fin_real->diff($objetivo_dt)->days;
                                ?>
                                    <p class="mb-0">
                                        <i class="fas fa-exclamation-triangle text-danger me-2"></i>
                                        <strong>vs Objetivo:</strong>
                                        <span class="badge bg-danger ms-2">
                                            <?php echo $dias_despues; ?> días después del objetivo
                                        </span>
                                    </p>
                                <?php endif; ?>
                                
                                <?php 
                                $diferencia = $estacion['dias_reales'] - $estacion['dias_estimados'];
                                if ($diferencia != 0): 
                                ?>
                                    <p class="mb-0 mt-1">
                                        <i class="fas fa-chart-line me-2"></i>
                                        <strong>Eficiencia:</strong>
                                        <span class="badge bg-<?php echo $diferencia > 0 ? 'warning' : 'success'; ?> ms-2">
                                            <?php echo $diferencia > 0 ? '+' : ''; ?><?php echo $diferencia; ?> días vs estimado
                                        </span>
                                    </p>
                                <?php endif; ?>
                                
                            <?php elseif ($estacion['estado'] == 'en_proceso' && $estacion['fecha_inicio_real']): ?>
                                <?php
                                $inicio_real = new DateTime($estacion['fecha_inicio_real']);
                                $hoy = new DateTime();
                                $dias_transcurridos = $inicio_real->diff($hoy)->days + 1;
                                $fecha_fin_esperada = clone $inicio_real;
                                $fecha_fin_esperada->add(new DateInterval('P' . $estacion['dias_estimados'] . 'D'));
                                ?>
                                
                                <!-- INFORMACIÓN DETALLADA DE PROGRESO Y ATRASO -->
                                <div class="progreso-info">
                                    <h6 class="text-primary mb-2">
                                        <i class="fas fa-info-circle me-2"></i>
                                        Información de Progreso
                                    </h6>
                                    
                                    <div class="row">
                                        <div class="col-md-6">
                                            <p class="mb-1">
                                                <strong>Progreso:</strong> <?php echo $dias_transcurridos; ?> / <?php echo $estacion['dias_estimados']; ?> días
                                            </p>
                                            <p class="mb-1">
                                                <strong>Fin esperado:</strong> <?php echo formatearFecha($fecha_fin_esperada->format('Y-m-d')); ?>
                                            </p>
                                        </div>
                                        <div class="col-md-6">
                                            <?php if ($info_atraso && $info_atraso['tiene_atraso']): ?>
                                                <div class="alert alert-danger p-2 mb-1">
                                                    <i class="fas fa-exclamation-triangle me-1"></i>
                                                    <strong><?php echo $info_atraso['mensaje']; ?></strong>
                                                </div>
                                                <small class="text-danger">
                                                    Ha trabajado <?php echo $info_atraso['dias_transcurridos']; ?> días de <?php echo $estacion['dias_estimados']; ?> estimados
                                                </small>
                                            <?php else: ?>
                                                <div class="alert alert-success p-2 mb-1">
                                                    <i class="fas fa-clock me-1"></i>
                                                    <strong><?php echo $info_atraso['mensaje']; ?></strong>
                                                </div>
                                                <small class="text-success">
                                                    Progreso normal: <?php echo $info_atraso['dias_transcurridos']; ?> de <?php echo $estacion['dias_estimados']; ?> días
                                                </small>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Comparar fin esperado contra objetivo -->
                                <?php 
                                $objetivo_dt = new DateTime($orden['fecha_objetivo']);
                                if ($fecha_fin_esperada <= $objetivo_dt): 
                                    $margen = $objetivo_dt->diff($fecha_fin_esperada)->days;
                                ?>
                                    <p class="mb-0">
                                        <i class="fas fa-thumbs-up text-success me-2"></i>
                                        <strong>vs Objetivo:</strong>
                                        <span class="badge bg-success ms-2">
                                            <?php echo $margen; ?> días de margen
                                        </span>
                                    </p>
                                <?php else: 
                                    $atraso = $fecha_fin_esperada->diff($objetivo_dt)->days;
                                ?>
                                    <p class="mb-0">
                                        <i class="fas fa-exclamation-triangle text-danger me-2"></i>
                                        <strong>vs Objetivo:</strong>
                                        <span class="badge bg-danger ms-2">
                                            <?php echo $atraso; ?> días de atraso proyectado
                                        </span>
                                    </p>
                                <?php endif; ?>
                                
                            <?php else: ?>
                                <!-- Pendiente: mostrar proyección -->
                                <?php 
                                $fin_planificada = new DateTime($estacion['fecha_fin_planificada']);
                                $objetivo_dt = new DateTime($orden['fecha_objetivo']);
                                ?>
                                <p class="mb-1">
                                    <i class="fas fa-clock text-secondary me-2"></i>
                                    <strong>Estado:</strong> Pendiente de inicio
                                </p>
                                <p class="mb-0">
                                    <i class="fas fa-bullseye text-info me-2"></i>
                                    <strong>vs Objetivo:</strong>
                                    <?php if ($fin_planificada <= $objetivo_dt): 
                                        $margen = $objetivo_dt->diff($fin_planificada)->days;
                                    ?>
                                        <span class="badge bg-success ms-2">
                                            <?php echo $margen; ?> días de margen planificados
                                        </span>
                                    <?php else: 
                                        $exceso = $fin_planificada->diff($objetivo_dt)->days;
                                    ?>
                                        <span class="badge bg-warning ms-2">
                                            <?php echo $exceso; ?> días de exceso planificados
                                        </span>
                                    <?php endif; ?>
                                </p>
                            <?php endif; ?>
                            
                            <?php if ($estacion['notas']): ?>
                                <div class="mt-2">
                                    <small class="text-muted">
                                        <i class="fas fa-sticky-note me-1"></i>
                                        <strong>Notas:</strong> <?php echo htmlspecialchars($estacion['notas']); ?>
                                    </small>
                                </div>
                            <?php endif; ?>
                            
                            <?php if ($estacion['actualizado_por']): ?>
                                <div class="mt-2">
                                    <small class="text-muted">
                                        <i class="fas fa-user me-1"></i>
                                        Actualizado por: <?php echo htmlspecialchars($estacion['actualizado_por']); ?>
                                    </small>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>

        <!-- Acciones -->
        <div class="row mt-4">
            <div class="col-12 text-center">
                <a href="index.php" class="btn btn-secondary me-2">
                    <i class="fas fa-arrow-left me-2"></i>Volver al Dashboard
                </a>
                <a href="timeline.php" class="btn btn-outline-primary me-2">
                    <i class="fas fa-chart-gantt me-2"></i>Ver Timeline
                </a>
                <?php if (in_array($_SESSION['usuario_rol'], ['admin', 'operaciones'])): ?>
                    <a href="actualizar_progreso.php?id=<?php echo $orden_id; ?>" class="btn btn-primary">
                        <i class="fas fa-edit me-2"></i>Actualizar Progreso
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Animaciones de entrada
        document.addEventListener('DOMContentLoaded', function() {
            const cards = document.querySelectorAll('.estacion-card');
            cards.forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                setTimeout(() => {
                    card.style.transition = 'opacity 0.5s ease, transform 0.5s ease';
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, index * 150);
            });
        });

        // Validación del formulario de fecha
        document.querySelector('form').addEventListener('submit', function(e) {
            const nuevaFecha = document.querySelector('input[name="nueva_fecha_inicio"]').value;
            const fechaObjetivo = '<?php echo $orden['fecha_objetivo']; ?>';
            
            if (nuevaFecha >= fechaObjetivo) {
                e.preventDefault();
                alert('La fecha de inicio no puede ser igual o posterior a la fecha objetivo');
                return;
            }
            
            const confirmar = confirm(
                'Al cambiar la fecha de inicio, todas las estaciones serán recalculadas.\n' +
                '¿Está seguro de continuar?'
            );
            
            if (!confirmar) {
                e.preventDefault();
            }
        });

        // Auto-refresh cada 2 minutos para órdenes en proceso
        setInterval(function() {
            // Solo refrescar si hay estaciones en proceso
            const enProceso = document.querySelectorAll('.estado-badge.en_proceso_a_tiempo, .estado-badge.en_proceso_tardio');
            if (enProceso.length > 0) {
                location.reload();
            }
        }, 120000);
    </script>
</body>
</html>