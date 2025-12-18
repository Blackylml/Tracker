<?php
require_once 'config.php';
verificarLogin();
//index.php
$database = new Database();
$conn = $database->getConnection();

// Obtener estadísticas
$stats = obtenerEstadisticasObjetivos($conn);
$ordenes = obtenerOrdenesActivas($conn);
$alertas = obtenerAlertasActivas($conn);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Timeline con Objetivo - Dashboard</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .dashboard-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            padding: 30px;
            margin-bottom: 30px;
        }
        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            border-left: 4px solid;
            margin-bottom: 20px;
            transition: transform 0.2s ease;
        }
        .stat-card:hover {
            transform: translateY(-2px);
        }
        .stat-card.success { border-left-color: #28a745; }
        .stat-card.danger { border-left-color: #dc3545; }
        .stat-card.info { border-left-color: #17a2b8; }
        .stat-card.warning { border-left-color: #ffc107; }
        
        .orden-card {
            border-radius: 12px;
            margin-bottom: 15px;
            border-left: 4px solid;
            transition: all 0.3s ease;
        }
        .orden-card:hover {
            transform: translateX(5px);
        }
        .orden-card.en-tiempo { border-left-color: #28a745; }
        .orden-card.en-riesgo { border-left-color: #dc3545; }
        
        .alerta-item {
            border-left: 4px solid #dc3545;
            background: #f8d7da;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 10px;
        }
        
        .objetivo-indicator {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            display: inline-block;
            margin-right: 8px;
        }
        .objetivo-indicator.en-tiempo { background: #28a745; }
        .objetivo-indicator.en-riesgo { background: #dc3545; }
    </style>
</head>
<body class="bg-light">
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
        <div class="container-fluid">
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-bullseye me-2"></i>
                Timeline con Objetivo
            </a>
            
            <div class="navbar-nav ms-auto d-flex flex-row">
                <?php if (count($alertas) > 0): ?>
                    <a class="nav-link me-3" href="alertas.php">
                        <i class="fas fa-bell text-warning"></i>
                        <span class="badge bg-danger"><?php echo count($alertas); ?></span>
                    </a>
                <?php endif; ?>
                
                <a class="nav-link me-3" href="timeline.php">
                    <i class="fas fa-chart-gantt"></i> Timeline
                </a>
                
                <?php if (in_array($_SESSION['usuario_rol'], ['admin', 'operaciones'])): ?>
                    <a class="nav-link me-3" href="nueva_orden.php">
                        <i class="fas fa-plus"></i> Nueva Orden
                    </a>
                <?php endif; ?>
                
                <div class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                        <i class="fas fa-user"></i> <?php echo $_SESSION['usuario_nombre']; ?>
                    </a>
                    <ul class="dropdown-menu">
                        <li><span class="dropdown-item-text">Rol: <?php echo ucfirst($_SESSION['usuario_rol']); ?></span></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="logout.php">Cerrar Sesión</a></li>
                    </ul>
                </div>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <!-- Header del Dashboard -->
        <div class="dashboard-header">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h2 class="mb-3">
                        <i class="fas fa-tachometer-alt me-3"></i>
                        Dashboard de Objetivos
                    </h2>
                    <p class="mb-0 opacity-75">
                        Sistema de gestión de órdenes basado en fechas objetivo absolutas.
                        Monitoreo en tiempo real del cumplimiento de entregas.
                    </p>
                </div>
                <div class="col-md-4 text-end">
                    <div class="h4 mb-1"><?php echo date('d/m/Y'); ?></div>
                    <div class="opacity-75">Hoy</div>
                </div>
            </div>
        </div>

        <!-- Estadísticas Principales -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="stat-card info">
                    <div class="d-flex align-items-center">
                        <div class="flex-shrink-0">
                            <i class="fas fa-clipboard-list fa-2x text-info"></i>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h3 class="mb-1"><?php echo $stats['total_ordenes'] ?? 0; ?></h3>
                            <p class="mb-0 text-muted">Órdenes Activas</p>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="stat-card success">
                    <div class="d-flex align-items-center">
                        <div class="flex-shrink-0">
                            <i class="fas fa-check-circle fa-2x text-success"></i>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h3 class="mb-1"><?php echo $stats['en_tiempo'] ?? 0; ?></h3>
                            <p class="mb-0 text-muted">En Tiempo vs Objetivo</p>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="stat-card danger">
                    <div class="d-flex align-items-center">
                        <div class="flex-shrink-0">
                            <i class="fas fa-exclamation-triangle fa-2x text-danger"></i>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h3 class="mb-1"><?php echo $stats['en_riesgo'] ?? 0; ?></h3>
                            <p class="mb-0 text-muted">En Riesgo de Objetivo</p>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-3">
                <div class="stat-card warning">
                    <div class="d-flex align-items-center">
                        <div class="flex-shrink-0">
                            <i class="fas fa-bell fa-2x text-warning"></i>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h3 class="mb-1"><?php echo count($alertas); ?></h3>
                            <p class="mb-0 text-muted">Alertas Activas</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Órdenes Activas -->
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">
                            <i class="fas fa-list me-2"></i>
                            Órdenes Activas por Objetivo
                        </h5>
                        <a href="timeline.php" class="btn btn-sm btn-primary">
                            <i class="fas fa-chart-gantt me-1"></i>Ver Timeline
                        </a>
                    </div>
                    <div class="card-body">
                        <?php if (empty($ordenes)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                <h6 class="text-muted">No hay órdenes activas</h6>
                                <?php if (in_array($_SESSION['usuario_rol'], ['admin', 'operaciones'])): ?>
                                    <a href="nueva_orden.php" class="btn btn-primary">
                                        <i class="fas fa-plus me-2"></i>Crear Primera Orden
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <?php foreach ($ordenes as $orden): ?>
                                <div class="orden-card card mb-3 <?php echo str_replace('_', '-', strtolower($orden['estado_objetivo'])); ?>">
                                    <div class="card-body">
                                        <div class="row align-items-center">
                                            <div class="col-md-6">
                                                <h6 class="mb-1">
                                                    <span class="objetivo-indicator <?php echo str_replace('_', '-', strtolower($orden['estado_objetivo'])); ?>"></span>
                                                    <?php echo htmlspecialchars($orden['numero_orden']); ?>
                                                </h6>
                                                <small class="text-muted">
                                                    <i class="fas fa-cog me-1"></i>
                                                    <?php echo htmlspecialchars($orden['nombre_equipo']); ?>
                                                </small>
                                            </div>
                                            <div class="col-md-3">
                                                <small class="text-muted d-block">Objetivo:</small>
                                                <strong><?php echo formatearFecha($orden['fecha_objetivo']); ?></strong>
                                                <?php if ($orden['margen_dias'] !== null): ?>
                                                    <br><small class="<?php echo $orden['margen_dias'] >= 0 ? 'text-success' : 'text-danger'; ?>">
                                                        <?php echo $orden['margen_dias'] >= 0 ? '+' : ''; ?><?php echo $orden['margen_dias']; ?> días
                                                    </small>
                                                <?php endif; ?>
                                            </div>
                                            <div class="col-md-2">
                                                <div class="progress" style="height: 6px;">
                                                    <?php 
                                                    $progreso = $orden['total_estaciones'] > 0 ? 
                                                        round(($orden['estaciones_completadas'] / $orden['total_estaciones']) * 100) : 0;
                                                    ?>
                                                    <div class="progress-bar bg-<?php echo $orden['estado_objetivo'] == 'EN_TIEMPO' ? 'success' : 'danger'; ?>" 
                                                         style="width: <?php echo $progreso; ?>%"></div>
                                                </div>
                                                <small class="text-muted"><?php echo $progreso; ?>% completado</small>
                                            </div>
                                            <div class="col-md-1">
                                                <div class="dropdown">
                                                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown">
                                                        <i class="fas fa-ellipsis-v"></i>
                                                    </button>
                                                    <ul class="dropdown-menu">
                                                        <li><a class="dropdown-item" href="detalle_orden.php?id=<?php echo $orden['id']; ?>">
                                                            <i class="fas fa-eye me-2"></i>Ver Detalle
                                                        </a></li>
                                                        <?php if (in_array($_SESSION['usuario_rol'], ['admin', 'operaciones'])): ?>
                                                            <li><a class="dropdown-item" href="actualizar_progreso.php?id=<?php echo $orden['id']; ?>">
                                                                <i class="fas fa-edit me-2"></i>Actualizar
                                                            </a></li>
                                                        <?php endif; ?>
                                                    </ul>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Alertas Activas -->
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">
                            <i class="fas fa-bell me-2"></i>
                            Alertas Críticas
                        </h5>
                        <?php if (count($alertas) > 0): ?>
                            <span class="badge bg-danger"><?php echo count($alertas); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <?php if (empty($alertas)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-check-circle fa-3x text-success mb-3"></i>
                                <h6 class="text-success">¡Sin alertas!</h6>
                                <p class="text-muted small">Todas las órdenes van según lo planificado</p>
                            </div>
                        <?php else: ?>
                            <?php foreach (array_slice($alertas, 0, 5) as $alerta): ?>
                                <div class="alerta-item">
                                    <h6 class="mb-1">
                                        <i class="fas fa-exclamation-triangle me-2"></i>
                                        <?php echo htmlspecialchars($alerta['numero_orden']); ?>
                                    </h6>
                                    <p class="mb-1 small"><?php echo htmlspecialchars($alerta['mensaje']); ?></p>
                                    <small class="text-muted">
                                        <i class="fas fa-clock me-1"></i>
                                        <?php echo formatearFecha($alerta['fecha_creacion'], 'd/m H:i'); ?>
                                    </small>
                                </div>
                            <?php endforeach; ?>
                            
                            <?php if (count($alertas) > 5): ?>
                                <div class="text-center mt-3">
                                    <a href="alertas.php" class="btn btn-sm btn-outline-danger">
                                        Ver todas las alertas (<?php echo count($alertas); ?>)
                                    </a>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Acciones Rápidas -->
                <?php if (in_array($_SESSION['usuario_rol'], ['admin', 'operaciones'])): ?>
                    <div class="card mt-4">
                        <div class="card-header">
                            <h5 class="mb-0">
                                <i class="fas fa-bolt me-2"></i>
                                Acciones Rápidas
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="d-grid gap-2">
                                <a href="nueva_orden.php" class="btn btn-primary">
                                    <i class="fas fa-plus me-2"></i>Nueva Orden
                                </a>
                                <a href="timeline.php" class="btn btn-outline-primary">
                                    <i class="fas fa-chart-gantt me-2"></i>Ver Timeline
                                </a>
                                <?php if ($_SESSION['usuario_rol'] == 'admin'): ?>
                                    <a href="admin.php" class="btn btn-outline-secondary">
                                        <i class="fas fa-cog me-2"></i>Administración
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-actualizar cada 60 segundos
        setInterval(function() {
            location.reload();
        }, 60000);
        
        // Animaciones de entrada
        document.addEventListener('DOMContentLoaded', function() {
            const cards = document.querySelectorAll('.stat-card, .orden-card');
            cards.forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                setTimeout(() => {
                    card.style.transition = 'opacity 0.5s ease, transform 0.5s ease';
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, index * 100);
            });
        });
    </script>
</body>
</html>