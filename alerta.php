<?php
require_once 'config.php';
verificarLogin();

$database = new Database();
$conn = $database->getConnection();

// Procesar marcado como leída
if (isset($_POST['marcar_leida'])) {
    $alerta_id = $_POST['alerta_id'] ?? 0;
    if ($alerta_id) {
        $query = "UPDATE alertas SET leida = 1 WHERE id = ?";
        $stmt = $conn->prepare($query);
        $stmt->execute([$alerta_id]);
    }
}

// Marcar todas como leídas
if (isset($_POST['marcar_todas_leidas'])) {
    $query = "UPDATE alertas SET leida = 1 WHERE leida = 0";
    $stmt = $conn->prepare($query);
    $stmt->execute();
}

// Obtener alertas
$query = "SELECT a.*, o.numero_orden, e.nombre_estacion, eq.nombre_equipo
          FROM alertas a
          JOIN ordenes o ON a.orden_id = o.id
          JOIN estaciones e ON a.estacion_id = e.id
          JOIN equipos eq ON o.equipo_id = eq.id
          ORDER BY a.leida ASC, a.fecha_creacion DESC";
$stmt = $conn->prepare($query);
$stmt->execute();
$alertas = $stmt->fetchAll(PDO::FETCH_ASSOC);

$alertas_no_leidas = array_filter($alertas, function($a) { return !$a['leida']; });
$alertas_leidas = array_filter($alertas, function($a) { return $a['leida']; });
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Centro de Alertas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .alertas-header {
            background: linear-gradient(135deg, #dc3545 0%, #fd7e14 100%);
            color: white;
            border-radius: 15px;
            padding: 30px;
            margin-bottom: 30px;
        }
        .alerta-card {
            border: none;
            border-radius: 12px;
            margin-bottom: 15px;
            transition: all 0.3s ease;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .alerta-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 20px rgba(0,0,0,0.15);
        }
        .alerta-card.no-leida {
            border-left: 4px solid #dc3545;
            background: linear-gradient(90deg, #f8d7da 0%, #ffffff 100%);
        }
        .alerta-card.leida {
            border-left: 4px solid #6c757d;
            background: #f8f9fa;
            opacity: 0.8;
        }
        .tipo-badge {
            padding: 6px 12px;
            border-radius: 15px;
            font-size: 0.8em;
            font-weight: bold;
        }
        .tipo-badge.atraso_objetivo {
            background: #dc3545;
            color: white;
        }
        .tipo-badge.inicio_tardio {
            background: #fd7e14;
            color: white;
        }
        .tipo-badge.riesgo_objetivo {
            background: #ffc107;
            color: #212529;
        }
        .urgencia-indicator {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            display: inline-block;
            margin-right: 8px;
        }
        .urgencia-alta { background: #dc3545; }
        .urgencia-media { background: #ffc107; }
        .urgencia-baja { background: #28a745; }
        
        .stats-row {
            background: white;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .tipo-badge.atraso_en_proceso {
    background: #dc3545;
    color: white;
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
            <span class="navbar-text">
                <i class="fas fa-bell me-2"></i>
                Centro de Alertas
                <?php if (count($alertas_no_leidas) > 0): ?>
                    <span class="badge bg-danger ms-2"><?php echo count($alertas_no_leidas); ?></span>
                <?php endif; ?>
            </span>
        </div>
    </nav>

    <div class="container mt-4">
        <!-- Header -->
        <div class="alertas-header">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h2 class="mb-2">
                        <i class="fas fa-bell me-3"></i>
                        Centro de Alertas
                    </h2>
                    <p class="mb-0 opacity-75">
                        Monitoreo en tiempo real de atrasos y riesgos en el cumplimiento de objetivos
                    </p>
                </div>
                <div class="col-md-4 text-end">
                    <?php if (count($alertas_no_leidas) > 0): ?>
                        <form method="POST" style="display: inline;">
                            <button type="submit" name="marcar_todas_leidas" class="btn btn-light">
                                <i class="fas fa-check-double me-2"></i>
                                Marcar Todas como Leídas
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Estadísticas -->
        <div class="stats-row">
            <div class="row">
                <div class="col-md-3 text-center">
                    <h3 class="text-danger"><?php echo count($alertas_no_leidas); ?></h3>
                    <p class="text-muted mb-0">Alertas Activas</p>
                </div>
                <div class="col-md-3 text-center">
                    <h3 class="text-warning"><?php 
                        echo count(array_filter($alertas_no_leidas, function($a) { 
                            return $a['tipo_alerta'] == 'atraso_objetivo'; 
                        })); 
                    ?></h3>
                    <p class="text-muted mb-0">Atrasos Objetivo</p>
                </div>
                <div class="col-md-3 text-center">
                    <h3 class="text-info"><?php 
                        echo count(array_filter($alertas_no_leidas, function($a) { 
                            return $a['tipo_alerta'] == 'inicio_tardio'; 
                        })); 
                    ?></h3>
                    <p class="text-muted mb-0">Inicios Tardíos</p>
                </div>
                <div class="col-md-3 text-center">
                    <h3 class="text-secondary"><?php echo count($alertas_leidas); ?></h3>
                    <p class="text-muted mb-0">Alertas Archivadas</p>
                </div>
                <div class="col-md-3 text-center">
    <h3 class="text-danger"><?php 
        echo count(array_filter($alertas_no_leidas, function($a) { 
            return $a['tipo_alerta'] == 'atraso_en_proceso'; 
        })); 
    ?></h3>
    <p class="text-muted mb-0">Atrasos en Proceso</p>
</div>
            </div>
        </div>

        <!-- Alertas No Leídas -->
        <?php if (!empty($alertas_no_leidas)): ?>
            <div class="mb-4">
                <h5 class="mb-3">
                    <i class="fas fa-exclamation-triangle text-danger me-2"></i>
                    Alertas Activas (<?php echo count($alertas_no_leidas); ?>)
                </h5>
                
                <?php foreach ($alertas_no_leidas as $alerta): ?>
                    <div class="alerta-card card no-leida">
                        <div class="card-body">
                            <div class="row align-items-center">
                                <div class="col-md-1 text-center">
                                    <?php 
                                    $urgencia = 'media';
                                    if ($alerta['dias_diferencia'] > 7) $urgencia = 'alta';
                                    elseif ($alerta['dias_diferencia'] <= 3) $urgencia = 'baja';
                                    ?>
                                    <div class="urgencia-indicator urgencia-<?php echo $urgencia; ?>" 
                                         title="Urgencia <?php echo $urgencia; ?>"></div>
                                </div>
                                <div class="col-md-7">
                                    <div class="mb-2">
                                        <span class="tipo-badge <?php echo $alerta['tipo_alerta']; ?>">
                                            <?php 
                                           $tipos = [
    'atraso_objetivo' => 'Atraso vs Objetivo',
    'atraso_en_proceso' => 'Atraso en Proceso',
    'inicio_tardio' => 'Inicio Tardío',
    'riesgo_objetivo' => 'Riesgo de Objetivo'
];
                                            echo $tipos[$alerta['tipo_alerta']];
                                            ?>
                                        </span>
                                        <span class="badge bg-secondary ms-2"><?php echo $alerta['dias_diferencia']; ?> días</span>
                                    </div>
                                    <h6 class="mb-1">
                                        <a href="detalle_orden.php?id=<?php echo $alerta['orden_id']; ?>" class="text-decoration-none">
                                            <?php echo htmlspecialchars($alerta['numero_orden']); ?>
                                        </a>
                                    </h6>
                                    <p class="mb-1 text-dark"><?php echo htmlspecialchars($alerta['mensaje']); ?></p>
                                    <small class="text-muted">
                                        <i class="fas fa-cog me-1"></i><?php echo htmlspecialchars($alerta['nombre_equipo']); ?> |
                                        <i class="fas fa-map-marker-alt me-1"></i><?php echo htmlspecialchars($alerta['nombre_estacion']); ?>
                                    </small>
                                </div>
                                <div class="col-md-3 text-end">
                                    <small class="text-muted d-block mb-2">
                                        <i class="fas fa-clock me-1"></i>
                                        <?php echo formatearFecha($alerta['fecha_creacion'], 'd/m/Y H:i'); ?>
                                    </small>
                                    <div class="btn-group" role="group">
                                        <a href="detalle_orden.php?id=<?php echo $alerta['orden_id']; ?>" 
                                           class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="alerta_id" value="<?php echo $alerta['id']; ?>">
                                            <button type="submit" name="marcar_leida" class="btn btn-sm btn-outline-success" 
                                                    title="Marcar como leída">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="text-center py-5">
                <i class="fas fa-check-circle fa-4x text-success mb-3"></i>
                <h4 class="text-success">¡Excelente!</h4>
                <p class="text-muted">No hay alertas activas. Todas las órdenes van según lo planificado.</p>
                <a href="index.php" class="btn btn-primary">
                    <i class="fas fa-home me-2"></i>Volver al Dashboard
                </a>
            </div>
        <?php endif; ?>

        <!-- Alertas Archivadas -->
        <?php if (!empty($alertas_leidas)): ?>
            <div class="mb-4">
                <h5 class="mb-3">
                    <i class="fas fa-archive text-secondary me-2"></i>
                    Alertas Archivadas (<?php echo count($alertas_leidas); ?>)
                    <button class="btn btn-sm btn-outline-secondary ms-2" type="button" data-bs-toggle="collapse" 
                            data-bs-target="#alertasArchivadas">
                        <i class="fas fa-eye"></i> Mostrar/Ocultar
                    </button>
                </h5>
                
                <div class="collapse" id="alertasArchivadas">
                    <?php foreach (array_slice($alertas_leidas, 0, 10) as $alerta): ?>
                        <div class="alerta-card card leida">
                            <div class="card-body">
                                <div class="row align-items-center">
                                    <div class="col-md-8">
                                        <div class="mb-2">
                                            <span class="badge bg-secondary">Archivada</span>
                                            <span class="tipo-badge <?php echo $alerta['tipo_alerta']; ?>">
                                                <?php 
                                                $tipos = [
                                                    'atraso_objetivo' => 'Atraso vs Objetivo',
                                                    'inicio_tardio' => 'Inicio Tardío',
                                                    'riesgo_objetivo' => 'Riesgo de Objetivo'
                                                ];
                                                echo $tipos[$alerta['tipo_alerta']];
                                                ?>
                                            </span>
                                        </div>
                                        <h6 class="mb-1">
                                            <a href="detalle_orden.php?id=<?php echo $alerta['orden_id']; ?>" class="text-decoration-none text-muted">
                                                <?php echo htmlspecialchars($alerta['numero_orden']); ?>
                                            </a>
                                        </h6>
                                        <p class="mb-1 text-muted"><?php echo htmlspecialchars($alerta['mensaje']); ?></p>
                                        <small class="text-muted">
                                            <i class="fas fa-cog me-1"></i><?php echo htmlspecialchars($alerta['nombre_equipo']); ?> |
                                            <i class="fas fa-map-marker-alt me-1"></i><?php echo htmlspecialchars($alerta['nombre_estacion']); ?>
                                        </small>
                                    </div>
                                    <div class="col-md-4 text-end">
                                        <small class="text-muted">
                                            <i class="fas fa-clock me-1"></i>
                                            <?php echo formatearFecha($alerta['fecha_creacion'], 'd/m/Y H:i'); ?>
                                        </small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    
                    <?php if (count($alertas_leidas) > 10): ?>
                        <div class="text-center mt-3">
                            <p class="text-muted">
                                Mostrando las 10 más recientes de <?php echo count($alertas_leidas); ?> alertas archivadas
                            </p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Acciones -->
        <div class="text-center mt-4">
            <a href="index.php" class="btn btn-primary me-2">
                <i class="fas fa-home me-2"></i>Dashboard
            </a>
            <a href="timeline.php" class="btn btn-outline-primary">
                <i class="fas fa-chart-gantt me-2"></i>Timeline
            </a>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-refresh cada 3 minutos
        setInterval(function() {
            location.reload();
        }, 180000);

        // Animaciones de entrada
        document.addEventListener('DOMContentLoaded', function() {
            const cards = document.querySelectorAll('.alerta-card');
            cards.forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateX(-20px)';
                setTimeout(() => {
                    card.style.transition = 'opacity 0.5s ease, transform 0.5s ease';
                    card.style.opacity = '1';
                    card.style.transform = 'translateX(0)';
                }, index * 100);
            });
        });

        // Confirmación para marcar todas como leídas
        document.querySelector('button[name="marcar_todas_leidas"]')?.addEventListener('click', function(e) {
            if (!confirm('¿Estás seguro de marcar todas las alertas como leídas?')) {
                e.preventDefault();
            }
        });
    </script>
</body>
</html>