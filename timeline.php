<?php
require_once 'config.php';
verificarLogin();

$database = new Database();
$conn = $database->getConnection();

// OPTIMIZACIÓN ULTRA 1: CONSULTA MÍNIMA SIMPLIFICADA
$query = "SELECT 
    o.id, o.numero_orden, o.fecha_objetivo, o.fecha_inicio_calculada, o.fecha_inicio_usuario,
    e.nombre_equipo,
    COUNT(op.id) as total_estaciones,
    SUM(CASE WHEN op.estado = 'completada' THEN 1 ELSE 0 END) as completadas,
    MIN(COALESCE(op.fecha_inicio_real, op.fecha_inicio_planificada)) as fecha_inicio_min,
    MAX(COALESCE(op.fecha_fin_real, op.fecha_fin_planificada)) as fecha_fin_max
FROM ordenes o
JOIN equipos e ON o.equipo_id = e.id
LEFT JOIN orden_progreso op ON o.id = op.orden_id
WHERE o.estado = 'activa'
GROUP BY o.id, o.numero_orden, o.fecha_objetivo, o.fecha_inicio_calculada, o.fecha_inicio_usuario, e.nombre_equipo
ORDER BY o.fecha_objetivo ASC
LIMIT 20"; // Limitar a 20 órdenes máximo

$stmt = $conn->prepare($query);
$stmt->execute();
$ordenes_resumen = $stmt->fetchAll(PDO::FETCH_ASSOC);

// OPTIMIZACIÓN ULTRA 2: SOLO OBTENER PROGRESO SI ES NECESARIO
$progreso_cache = [];
$show_detailed_view = count($ordenes_resumen) <= 5; // Solo mostrar detalle con pocas órdenes

if ($show_detailed_view && !empty($ordenes_resumen)) {
    $orden_ids = array_column($ordenes_resumen, 'id');
    $placeholders = str_repeat('?,', count($orden_ids) - 1) . '?';
    
    $query_progreso = "SELECT 
        op.orden_id, op.estacion_id, op.dias_estimados, op.estado, op.progreso_porcentaje,
        op.fecha_inicio_planificada, op.fecha_fin_planificada, 
        op.fecha_inicio_real, op.fecha_fin_real, op.dias_reales,
        e.nombre_estacion, e.color_hex
    FROM orden_progreso op
    JOIN estaciones e ON op.estacion_id = e.id
    WHERE op.orden_id IN ($placeholders)
    ORDER BY op.orden_id, e.nombre_estacion";
    
    $stmt_progreso = $conn->prepare($query_progreso);
    $stmt_progreso->execute($orden_ids);
    $progreso_resultados = $stmt_progreso->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($progreso_resultados as $p) {
        $progreso_cache[$p['orden_id']][] = $p;
    }
}

// OPTIMIZACIÓN ULTRA 3: CÁLCULOS SIMPLIFICADOS Y CACHEADOS
function calcularEstadoRapido($orden) {
    $objetivo = new DateTime($orden['fecha_objetivo']);
    $fin_max = new DateTime($orden['fecha_fin_max']);
    
    $margen = $objetivo->diff($fin_max)->days;
    if ($fin_max > $objetivo) $margen = -$margen;
    
    return [
        'estado' => $margen >= 0 ? 'en_tiempo' : 'en_riesgo',
        'margen_dias' => $margen,
        'porcentaje' => $orden['total_estaciones'] > 0 ? round(($orden['completadas'] / $orden['total_estaciones']) * 100) : 0
    ];
}

// OPTIMIZACIÓN ULTRA 4: PRE-CALCULAR SOLO LO NECESARIO
$fecha_global_min = null;
$fecha_global_max = null;

if ($show_detailed_view && !empty($ordenes_resumen)) {
    $todas_las_fechas = [];
    foreach ($ordenes_resumen as $orden) {
        $todas_las_fechas[] = $orden['fecha_inicio_min'];
        $todas_las_fechas[] = $orden['fecha_fin_max'];
        $todas_las_fechas[] = $orden['fecha_objetivo'];
    }
    
    $todas_las_fechas = array_filter($todas_las_fechas);
    if (!empty($todas_las_fechas)) {
        sort($todas_las_fechas);
        $fecha_global_min = new DateTime($todas_las_fechas[0]);
        $fecha_global_max = new DateTime(end($todas_las_fechas));
        
        $fecha_global_min->modify('-1 day');
        $fecha_global_max->modify('+1 day');
        $total_dias_global = $fecha_global_min->diff($fecha_global_max)->days + 1;
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Timeline - Procesos Paralelos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="styles.css">
    <style>
        /* Aplicar el mismo estilo del dashboard */
        body {
            background-color: #f8f9fa !important;
        }
        
        .dashboard-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            padding: 30px;
            margin-bottom: 30px;
        }
        
        /* Timeline container con el mismo estilo que las cards del index */
        .timeline-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            overflow-x: auto;
            margin-bottom: 20px;
        }
        
        .timeline-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px 30px;
            border-radius: 12px 12px 0 0;
        }
        
        .timeline-row {
            border-bottom: 1px solid #e9ecef;
            padding: 20px 30px;
            min-height: auto;
            transition: all 0.3s ease;
        }
        
        .timeline-row:hover {
            background-color: #f8f9fa;
            transform: translateX(5px);
        }
        
        .timeline-chart {
            position: relative;
            height: 180px;
            margin: 15px 0;
            min-width: 800px;
            background: #f8f9fa;
            border-radius: 8px;
            padding: 10px;
        }
        
        .gantt-bar {
            position: absolute;
            height: 24px;
            border-radius: 8px;
            color: white;
            font-size: 0.75em;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0 8px;
            transition: all 0.3s ease;
            cursor: pointer;
            box-shadow: 0 2px 8px rgba(0,0,0,0.15);
        }
        
        .gantt-bar:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }
        
        .objetivo-line {
            position: absolute;
            width: 3px;
            height: 100%;
            background: linear-gradient(180deg, #dc3545 0%, #c82333 100%);
            z-index: 10;
            border-radius: 2px;
            box-shadow: 0 0 10px rgba(220, 53, 69, 0.3);
        }
        
        .inicio-line {
            position: absolute;
            width: 3px;
            height: 100%;
            background: linear-gradient(180deg, #28a745 0%, #20c997 100%);
            z-index: 10;
            border-radius: 2px;
            box-shadow: 0 0 10px rgba(40, 167, 69, 0.3);
        }
        
        .scale-container {
            position: relative;
            height: 40px;
            min-width: 800px;
            background: linear-gradient(90deg, #f8f9fa 0%, #e9ecef 100%);
            padding: 10px 30px;
            border-bottom: 1px solid #dee2e6;
        }
        
        .scale-marker {
            position: absolute;
            font-size: 0.8em;
            color: #495057;
            font-weight: 500;
        }
        
        /* Cards de información con el mismo estilo del index */
        .orden-info {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            border-left: 4px solid;
            transition: all 0.3s ease;
        }
        
        .orden-info.en-tiempo {
            border-left-color: #28a745;
        }
        
        .orden-info.en-riesgo {
            border-left-color: #dc3545;
        }
        
        .orden-info:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0,0,0,0.15);
        }
        
        .progress-bar-custom {
            height: 10px;
            background: #e9ecef;
            border-radius: 50px;
            margin: 10px 0;
            overflow: hidden;
        }
        
        .progress-fill {
            height: 100%;
            border-radius: 50px;
            transition: width 0.8s ease;
            position: relative;
            overflow: hidden;
        }
        
        .progress-fill::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.4), transparent);
            animation: progress-shine 2s infinite;
        }
        
        @keyframes progress-shine {
            0% { left: -100%; }
            100% { left: 100%; }
        }
        
        /* Cards simplificadas con el estilo del index */
        .card-orden-simple {
            background: white;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            border-left: 4px solid;
            transition: all 0.3s ease;
        }
        
        .card-orden-simple:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0,0,0,0.15);
        }
        
        .card-orden-simple.en-tiempo {
            border-left-color: #28a745;
        }
        
        .card-orden-simple.en-riesgo {
            border-left-color: #dc3545;
        }
        
        /* Indicadores de estado como en el index */
        .objetivo-indicator {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            display: inline-block;
            margin-right: 8px;
            box-shadow: 0 0 10px rgba(0,0,0,0.2);
        }
        
        .objetivo-indicator.en-tiempo { 
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
        }
        
        .objetivo-indicator.en-riesgo { 
            background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);
        }
        
        /* Alert mejorado */
        .alert {
            border: none;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            border-left: 4px solid #17a2b8;
        }
        
        /* Botones con el mismo estilo */
        .btn {
            border-radius: 8px;
            font-weight: 500;
            padding: 10px 20px;
            transition: all 0.3s ease;
        }
        
        .btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
        }
        
        .btn-outline-primary {
            border: 2px solid #667eea;
            color: #667eea;
        }
        
        .btn-outline-primary:hover {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-color: #667eea;
            color: white;
        }
        
        /* Estadísticas rápidas */
        .stat-mini {
            background: white;
            border-radius: 10px;
            padding: 15px;
            text-align: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            border-left: 3px solid;
            margin-bottom: 10px;
        }
        
        .stat-mini.success { border-left-color: #28a745; }
        .stat-mini.danger { border-left-color: #dc3545; }
        .stat-mini.info { border-left-color: #17a2b8; }
        
        /* Responsive */
        @media (max-width: 768px) {
            .dashboard-header {
                padding: 20px;
                text-align: center;
            }
            
            .timeline-chart {
                height: 120px;
            }
            
            .gantt-bar {
                font-size: 0.6em;
                height: 18px;
            }
        }
        
        /* Animaciones de entrada como en el index */
        .fade-in {
            opacity: 0;
            transform: translateY(20px);
            animation: fadeInUp 0.6s ease forwards;
        }
        
        @keyframes fadeInUp {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
    </style>
</head>
<body class="bg-light">
    <!-- Navbar con el mismo estilo del index -->
    <nav class="navbar navbar-expand-lg navbar-dark" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
        <div class="container-fluid">
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-arrow-left me-2"></i>
                Dashboard
            </a>
            <span class="navbar-text">
                <i class="fas fa-chart-gantt me-2"></i>
                Timeline - Procesos Paralelos
            </span>
        </div>
    </nav>

    <div class="container-fluid mt-4">
        <!-- Header del Dashboard con el mismo estilo -->
       
        <!-- Información de performance mejorada -->
        <?php if (count($ordenes_resumen) > 5): ?>
            <div class="alert alert-info fade-in">
                <div class="d-flex align-items-center">
                    <i class="fas fa-info-circle fa-2x me-3"></i>
                    <div>
                        <h6 class="mb-1"><strong>Vista Simplificada Activada</strong></h6>
                        <p class="mb-0">Mostrando <?php echo count($ordenes_resumen); ?> órdenes en modo optimizado. Para ver el timeline detallado, reduzca a 5 órdenes o menos.</p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Timeline -->
        <div class="timeline-container fade-in">
            <div class="timeline-header">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h4 class="mb-1">
                            <i class="fas fa-chart-gantt me-2"></i>
                            Monitoreo de Objetivos
                        </h4>
                        <p class="mb-0 opacity-75">
                            Seguimiento en tiempo real del cumplimiento de fechas objetivo
                        </p>
                    </div>
                    <div class="text-end">
                        <div class="h5 mb-1"><?php echo count($ordenes_resumen); ?></div>
                        <div class="opacity-75">Órdenes Activas</div>
                    </div>
                </div>
            </div>

            <?php if (empty($ordenes_resumen)): ?>
                <div class="timeline-row text-center py-5">
                    <i class="fas fa-inbox fa-4x text-muted mb-4"></i>
                    <h5 class="text-muted mb-3">No hay órdenes activas</h5>
                    <p class="text-muted mb-4">Comienza creando tu primera orden para ver el timeline</p>
                    <a href="nueva_orden.php" class="btn btn-primary btn-lg">
                        <i class="fas fa-plus me-2"></i>Crear Primera Orden
                    </a>
                </div>
            <?php elseif (!$show_detailed_view): ?>
                <!-- VISTA SIMPLIFICADA MEJORADA -->
                <div class="p-4">
                    <div class="row">
                        <?php foreach ($ordenes_resumen as $index => $orden): ?>
                            <?php $estado = calcularEstadoRapido($orden); ?>
                            <div class="col-md-6 col-lg-4 mb-3">
                                <div class="card-orden-simple <?php echo $estado['estado']; ?> fade-in" style="animation-delay: <?php echo $index * 0.1; ?>s;">
                                    <div class="d-flex justify-content-between align-items-start mb-3">
                                        <h6 class="mb-1">
                                            <span class="objetivo-indicator <?php echo $estado['estado']; ?>"></span>
                                            <?php echo htmlspecialchars($orden['numero_orden']); ?>
                                        </h6>
                                        <span class="badge bg-<?php echo $estado['estado'] == 'en_tiempo' ? 'success' : 'danger'; ?>">
                                            <?php echo $estado['estado'] == 'en_tiempo' ? 'EN TIEMPO' : 'EN RIESGO'; ?>
                                        </span>
                                    </div>
                                    
                                    <small class="text-muted d-block mb-3">
                                        <i class="fas fa-cog me-1"></i>
                                        <?php echo htmlspecialchars($orden['nombre_equipo']); ?>
                                    </small>
                                    
                                    <div class="row text-center mb-3">
                                        <div class="col-4">
                                            <div class="h5 mb-1 <?php echo $estado['porcentaje'] > 75 ? 'text-success' : ($estado['porcentaje'] > 50 ? 'text-warning' : 'text-danger'); ?>">
                                                <?php echo $estado['porcentaje']; ?>%
                                            </div>
                                            <small class="text-muted">Progreso</small>
                                        </div>
                                        <div class="col-4">
                                            <div class="h5 mb-1 text-info"><?php echo $orden['completadas']; ?>/<?php echo $orden['total_estaciones']; ?></div>
                                            <small class="text-muted">Estaciones</small>
                                        </div>
                                        <div class="col-4">
                                            <div class="h5 mb-1 <?php echo $estado['margen_dias'] >= 0 ? 'text-success' : 'text-danger'; ?>">
                                                <?php echo $estado['margen_dias'] >= 0 ? '+' : ''; ?><?php echo $estado['margen_dias']; ?>d
                                            </div>
                                            <small class="text-muted">Margen</small>
                                        </div>
                                    </div>
                                    
                                    <div class="progress-bar-custom">
                                        <div class="progress-fill bg-<?php echo $estado['estado'] == 'en_tiempo' ? 'success' : 'danger'; ?>" 
                                             style="width: <?php echo $estado['porcentaje']; ?>%"></div>
                                    </div>
                                    
                                    <div class="d-flex justify-content-between align-items-center mt-3">
                                        <small class="text-muted">
                                            <i class="fas fa-target me-1"></i>
                                            <?php echo formatearFecha($orden['fecha_objetivo']); ?>
                                        </small>
                                        <a href="detalle_orden.php?id=<?php echo $orden['id']; ?>" class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-eye me-1"></i>Detalle
                                        </a>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php else: ?>
                <!-- VISTA DETALLADA MEJORADA -->
                <?php if ($fecha_global_min && $fecha_global_max): ?>
                    <!-- Escala de tiempo mejorada -->
                    <div class="scale-container">
                        <?php
                        $step = max(7, floor($total_dias_global / 10)); // Máximo 10 marcadores
                        $fecha_actual = clone $fecha_global_min;
                        $counter = 0;
                        
                        while ($fecha_actual <= $fecha_global_max && $counter < 10) {
                            if ($counter % $step == 0) {
                                $pos = ($fecha_actual->diff($fecha_global_min)->days / $total_dias_global) * 100;
                                echo "<div class='scale-marker' style='left: {$pos}%;'>" . $fecha_actual->format('d/m') . "</div>";
                                $counter++;
                            }
                            $fecha_actual->modify('+1 day');
                        }
                        ?>
                    </div>
                <?php endif; ?>

                <?php foreach ($ordenes_resumen as $index => $orden): ?>
                    <?php 
                    $estado = calcularEstadoRapido($orden);
                    $progreso = $progreso_cache[$orden['id']] ?? [];
                    ?>
                    
                    <div class="timeline-row fade-in" style="animation-delay: <?php echo $index * 0.2; ?>s;">
                        <div class="row">
                            <div class="col-md-3">
                                <div class="orden-info <?php echo $estado['estado']; ?>">
                                    <div class="d-flex justify-content-between align-items-center mb-3">
                                        <span class="badge bg-<?php echo $estado['estado'] == 'en_tiempo' ? 'success' : 'danger'; ?>">
                                            <?php echo $estado['estado'] == 'en_tiempo' ? 'EN TIEMPO' : 'EN RIESGO'; ?>
                                        </span>
                                        <span class="objetivo-indicator <?php echo $estado['estado']; ?>"></span>
                                    </div>
                                    
                                    <h6 class="mb-2"><?php echo htmlspecialchars($orden['numero_orden']); ?></h6>
                                    <small class="text-muted d-block mb-3">
                                        <i class="fas fa-cog me-1"></i>
                                        <?php echo htmlspecialchars($orden['nombre_equipo']); ?>
                                    </small>
                                    
                                    <div class="mb-3">
                                        <small class="text-muted d-block">
                                            <i class="fas fa-target me-1"></i>
                                            Objetivo: <?php echo formatearFecha($orden['fecha_objetivo']); ?>
                                        </small>
                                    </div>
                                    
                                    <div class="text-center mb-3">
                                        <div class="h4 mb-1 <?php echo $estado['margen_dias'] >= 0 ? 'text-success' : 'text-danger'; ?>">
                                            <?php echo $estado['margen_dias'] >= 0 ? '+' : ''; ?><?php echo $estado['margen_dias']; ?> días
                                        </div>
                                        <small class="text-muted">Margen vs Objetivo</small>
                                    </div>
                                    
                                    <div class="progress-bar-custom">
                                        <div class="progress-fill bg-<?php echo $estado['estado'] == 'en_tiempo' ? 'success' : 'danger'; ?>" 
                                             style="width: <?php echo $estado['porcentaje']; ?>%"></div>
                                    </div>
                                    
                                    <div class="d-flex justify-content-between align-items-center mb-3">
                                        <small class="text-muted"><?php echo $estado['porcentaje']; ?>% completado</small>
                                        <small class="text-muted"><?php echo $orden['completadas']; ?>/<?php echo $orden['total_estaciones']; ?> estaciones</small>
                                    </div>
                                    
                                    <a href="detalle_orden.php?id=<?php echo $orden['id']; ?>" class="btn btn-outline-primary w-100">
                                        <i class="fas fa-eye me-1"></i> Ver Detalle Completo
                                    </a>
                                </div>
                            </div>
                            <div class="col-md-9">
                                <div class="timeline-chart">
                                    <?php 
                                    // Líneas de referencia mejoradas
                                    $inicio_efectivo = $orden['fecha_inicio_usuario'] ?: $orden['fecha_inicio_calculada'];
                                    $fecha_inicio = new DateTime($inicio_efectivo);
                                    $pos_inicio = ($fecha_inicio->diff($fecha_global_min)->days / $total_dias_global) * 100;
                                    
                                    echo "<div class='inicio-line' style='left: {$pos_inicio}%;' title='Inicio: " . $fecha_inicio->format('d/m/Y') . "'></div>";
                                    
                                    $fecha_obj = new DateTime($orden['fecha_objetivo']);
                                    $pos_objetivo = ($fecha_obj->diff($fecha_global_min)->days / $total_dias_global) * 100;
                                    echo "<div class='objetivo-line' style='left: {$pos_objetivo}%;' title='Objetivo: " . $fecha_obj->format('d/m/Y') . "'></div>";
                                    
                                    // Barras mejoradas con colores del tema
                                    foreach ($progreso as $index => $p) {
                                        if ($p['fecha_inicio_real'] && $p['fecha_fin_real']) {
                                            $inicio = new DateTime($p['fecha_inicio_real']);
                                            $fin = new DateTime($p['fecha_fin_real']);
                                        } elseif ($p['fecha_inicio_real'] && $p['estado'] == 'en_proceso') {
                                            $inicio = new DateTime($p['fecha_inicio_real']);
                                            $fin = clone $inicio;
                                            $fin->add(new DateInterval('P' . $p['dias_estimados'] . 'D'));
                                        } else {
                                            $inicio = new DateTime($p['fecha_inicio_planificada']);
                                            $fin = new DateTime($p['fecha_fin_planificada']);
                                        }
                                        
                                        $pos_inicio_estacion = ($inicio->diff($fecha_global_min)->days / $total_dias_global) * 100;
                                        $ancho = max(($fin->diff($inicio)->days + 1) / $total_dias_global * 100, 5);
                                        $top_offset = 40 + ($index * 30);
                                        
                                        // Colores mejorados siguiendo el tema
                                        $color = $p['color_hex'];
                                        $estado_class = '';
                                        
                                        if ($p['estado'] == 'completada') {
                                            $fin_real = new DateTime($p['fecha_fin_real']);
                                            $objetivo_dt = new DateTime($orden['fecha_objetivo']);
                                            if ($fin_real > $objetivo_dt) {
                                                $color = 'linear-gradient(135deg, #dc3545 0%, #c82333 100%)';
                                                $estado_class = 'border: 2px solid #dc3545;';
                                            } else {
                                                $color = 'linear-gradient(135deg, #28a745 0%, #20c997 100%)';
                                                $estado_class = 'border: 2px solid #28a745;';
                                            }
                                        } elseif ($p['estado'] == 'en_proceso') {
                                            $color = 'linear-gradient(135deg, #667eea 0%, #764ba2 100%)';
                                            $estado_class = 'border: 2px solid #667eea; animation: pulseGlow 2s infinite;';
                                        } else {
                                            $color = 'linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%)';
                                            $estado_class = 'border: 2px solid #dee2e6; color: #495057;';
                                        }
                                        ?>
                                        <div class="gantt-bar" 
                                             style="left: <?php echo $pos_inicio_estacion; ?>%; 
                                                    width: <?php echo $ancho; ?>%; 
                                                    top: <?php echo $top_offset; ?>px;
                                                    background: <?php echo $color; ?>;
                                                    <?php echo $estado_class; ?>"
                                             title="<?php echo htmlspecialchars($p['nombre_estacion']); ?> - <?php echo ucfirst($p['estado']); ?> (<?php echo $p['progreso_porcentaje']; ?>%)">
                                            <span style="font-weight: 500;"><?php echo htmlspecialchars($p['nombre_estacion']); ?></span>
                                        </div>
                                        <?php
                                    }
                                    ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        
        <!-- Acciones rápidas como en el index -->
        <div class="row mt-4">
            <div class="col-md-8">
                <div class="text-center">
                    <a href="nueva_orden.php" class="btn btn-primary btn-lg me-3">
                        <i class="fas fa-plus me-2"></i>Nueva Orden Paralela
                    </a>
                    <a href="index.php" class="btn btn-outline-primary btn-lg">
                        <i class="fas fa-tachometer-alt me-2"></i>Volver al Dashboard
                    </a>
                </div>
            </div>
            
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Animación de entrada escalonada como en el index
            const cards = document.querySelectorAll('.fade-in');
            cards.forEach((card, index) => {
                card.style.animationDelay = (index * 0.1) + 's';
            });
            
            // Tooltips mejorados
            const tooltipElements = document.querySelectorAll('[title]');
            tooltipElements.forEach(el => {
                new bootstrap.Tooltip(el, {
                    delay: { show: 500, hide: 100 },
                    placement: 'top'
                });
            });
            
            // Auto-actualizar cada 60 segundos como en el index
            setInterval(function() {
                // Solo actualizar si no hay modales abiertos
                if (!document.querySelector('.modal.show')) {
                    location.reload();
                }
            }, 60000);
            
            // Performance measurement
            if (performance.mark) {
                performance.mark('timeline-loaded');
                console.log('Timeline cargado en:', performance.now(), 'ms');
            }
            
            // Agregar efectos hover adicionales
            document.querySelectorAll('.gantt-bar').forEach(bar => {
                bar.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-2px) scale(1.02)';
                    this.style.zIndex = '100';
                });
                
                bar.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0) scale(1)';
                    this.style.zIndex = 'auto';
                });
            });
        });
        
        // Agregar animación de pulso para elementos en proceso
        const style = document.createElement('style');
        style.textContent = `
            @keyframes pulseGlow {
                0% {
                    box-shadow: 0 2px 8px rgba(102, 126, 234, 0.4);
                }
                50% {
                    box-shadow: 0 4px 20px rgba(102, 126, 234, 0.6);
                }
                100% {
                    box-shadow: 0 2px 8px rgba(102, 126, 234, 0.4);
                }
            }
        `;
        document.head.appendChild(style);
    </script>
</body>
</html>