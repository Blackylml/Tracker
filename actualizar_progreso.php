<?php
require_once 'config.php';
verificarRol(['admin', 'operaciones']);

$orden_id = $_GET['id'] ?? 0;
$mensaje = '';
$error = '';

$database = new Database();
$conn = $database->getConnection();

$detalle = obtenerDetalleOrden($conn, $orden_id);

if (!$detalle) {
    header('Location: index.php');
    exit();
}

$orden = $detalle['orden'];
$progreso = $detalle['progreso'];

// Procesar actualizaciones
if ($_POST) {
    $accion = $_POST['accion'] ?? '';
    $estacion_id = $_POST['estacion_id'] ?? '';
    $fecha = $_POST['fecha'] ?? date('Y-m-d');
    $notas = $_POST['notas'] ?? '';
    
    if ($accion && $estacion_id) {
        $resultado = actualizarProgresoEstacion($conn, $orden_id, $estacion_id, $accion, $fecha, $notas, $_SESSION['usuario_id']);
        
        if ($resultado['success']) {
            $mensaje = "Progreso actualizado exitosamente";
            // Recargar datos
            $detalle = obtenerDetalleOrden($conn, $orden_id);
            $progreso = $detalle['progreso'];
        } else {
            $error = $resultado['error'];
        }
    } else {
        $error = "Datos incompletos para actualizar";
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Actualizar Progreso - <?php echo htmlspecialchars($orden['numero_orden']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .progress-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
        }
        .estacion-update-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            transition: all 0.3s ease;
        }
        .estacion-update-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 25px rgba(0,0,0,0.15);
        }
        .action-buttons {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 15px;
        }
        .btn-accion {
            margin: 5px;
            min-width: 120px;
        }
        .estado-actual {
            padding: 8px 15px;
            border-radius: 20px;
            font-weight: bold;
            display: inline-block;
        }
        .estado-actual.pendiente {
            background: #e9ecef;
            color: #495057;
        }
        .estado-actual.en_proceso {
            background: #fff3cd;
            color: #856404;
        }
        .estado-actual.completada {
            background: #d4edda;
            color: #155724;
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
            margin-right: 10px;
        }
        .objetivo-info {
            background: linear-gradient(135deg, #dc3545 0%, #fd7e14 100%);
            color: white;
            border-radius: 8px;
            padding: 10px 15px;
            margin-bottom: 15px;
        }
    </style>
</head>
<body class="bg-light">
    <nav class="navbar navbar-expand-lg navbar-dark" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
        <div class="container-fluid">
            <a class="navbar-brand" href="detalle_orden.php?id=<?php echo $orden_id; ?>">
                <i class="fas fa-arrow-left me-2"></i>
                Detalle de Orden
            </a>
            <span class="navbar-text">
                <i class="fas fa-edit me-2"></i>
                Actualizar Progreso 
            </span>
        </div>
    </nav>

    <div class="container mt-4">
        <!-- Header -->
        <div class="progress-header">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h3 class="mb-2">
                        <i class="fas fa-tasks me-3"></i>
                        Actualizar Progreso 
                        <span class="parallel-indicator" title="Procesos Paralelos">∥</span>
                    </h3>
                    <p class="mb-1 opacity-75">
                        Orden: <strong><?php echo htmlspecialchars($orden['numero_orden']); ?></strong>
                    </p>
                    <p class="mb-0 opacity-75">
                        Equipo: <?php echo htmlspecialchars($orden['nombre_equipo']); ?>
                    </p>
                </div>
                <div class="col-md-4 text-end">
                    <div class="badge bg-light text-dark p-3">
                        <i class="fas fa-bullseye text-danger me-2"></i>
                        Objetivo: <?php echo formatearFecha($orden['fecha_objetivo']); ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Info de Procesos Paralelos -->
        <div class="objetivo-info">
            <div class="d-flex align-items-center">
                <i class="fas fa-info-circle me-2"></i>
                <div>
                    <strong>Procesos:</strong> Todas las estaciones pueden ejecutarse simultáneamente.
                    Solo importa que terminen antes del <strong><?php echo formatearFecha($orden['fecha_objetivo']); ?></strong>
                </div>
            </div>
        </div>

        <!-- Mensajes -->
        <?php if ($mensaje): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo htmlspecialchars($mensaje); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <?php echo htmlspecialchars($error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Estaciones -->
        <?php foreach ($progreso as $estacion): ?>
            <?php 
            $estado_detalle = obtenerEstadoEstacionSimple($estacion, $orden['fecha_objetivo']);
            ?>
            <div class="estacion-update-card card">
                <div class="card-header" style="background-color: <?php echo $estacion['color_hex']; ?>20; border-left: 4px solid <?php echo $estacion['color_hex']; ?>;">
                    <div class="row align-items-center">
                        <div class="col-md-8">
                            <h5 class="mb-1">
                                <span class="parallel-indicator" title="Proceso Paralelo">∥</span>
                                <?php echo htmlspecialchars($estacion['nombre_estacion']); ?>
                            </h5>
                            <span class="estado-actual <?php echo $estacion['estado']; ?>">
                                <?php 
                                $estados = [
                                    'pendiente' => 'Pendiente',
                                    'en_proceso' => 'En Proceso',
                                    'completada' => 'Completada'
                                ];
                                echo $estados[$estacion['estado']];
                                ?>
                            </span>
                            <small class="text-muted ms-2">
                                vs Objetivo: 
                                <?php if ($estado_detalle['dias_diferencia'] > 0): ?>
                                    <span class="badge bg-danger">+<?php echo $estado_detalle['dias_diferencia']; ?> días</span>
                                <?php else: ?>
                                    <span class="badge bg-success">A tiempo</span>
                                <?php endif; ?>
                            </small>
                        </div>
                        <div class="col-md-4 text-end">
                            <small class="text-muted">
                                Planificado: <?php echo formatearFecha($estacion['fecha_inicio_planificada']); ?> - 
                                <?php echo formatearFecha($estacion['fecha_fin_planificada']); ?>
                            </small>
                            <br><small class="text-info">
                                <?php echo $estacion['dias_estimados']; ?> días estimados
                            </small>
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-8">
                            <!-- Información actual -->
                            <div class="mb-3">
                                <h6 class="text-muted">Estado Actual:</h6>
                                <?php if ($estacion['fecha_inicio_real']): ?>
                                    <p class="mb-1">
                                        <i class="fas fa-play text-success me-2"></i>
                                        <strong>Iniciado:</strong> <?php echo formatearFecha($estacion['fecha_inicio_real']); ?>
                                    </p>
                                <?php endif; ?>
                                
                                <?php if ($estacion['fecha_fin_real']): ?>
                                    <p class="mb-1">
                                        <i class="fas fa-flag-checkered text-success me-2"></i>
                                        <strong>Completado:</strong> <?php echo formatearFecha($estacion['fecha_fin_real']); ?>
                                        <span class="badge bg-info ms-2"><?php echo $estacion['dias_reales']; ?> días</span>
                                    </p>
                                    
                                    <!-- Mostrar comparación vs objetivo -->
                                    <?php 
                                    $fin_real = new DateTime($estacion['fecha_fin_real']);
                                    $objetivo_dt = new DateTime($orden['fecha_objetivo']);
                                    if ($fin_real <= $objetivo_dt): 
                                        $dias_antes = $objetivo_dt->diff($fin_real)->days;
                                    ?>
                                        <p class="mb-1">
                                            <i class="fas fa-check-circle text-success me-2"></i>
                                            <strong>vs Objetivo:</strong> 
                                            <span class="badge bg-success"><?php echo $dias_antes; ?> días antes</span>
                                        </p>
                                    <?php else: 
                                        $dias_despues = $fin_real->diff($objetivo_dt)->days;
                                    ?>
                                        <p class="mb-1">
                                            <i class="fas fa-exclamation-triangle text-danger me-2"></i>
                                            <strong>vs Objetivo:</strong> 
                                            <span class="badge bg-danger"><?php echo $dias_despues; ?> días después</span>
                                        </p>
                                    <?php endif; ?>
                                <?php endif; ?>
                                
                                <?php if ($estacion['notas']): ?>
                                    <p class="mb-1">
                                        <i class="fas fa-sticky-note text-warning me-2"></i>
                                        <strong>Notas:</strong> <?php echo htmlspecialchars($estacion['notas']); ?>
                                    </p>
                                <?php endif; ?>
                                
                                <!-- Mostrar progreso si está en proceso -->
                                <?php if ($estacion['estado'] == 'en_proceso'): ?>
                                    <div class="progress mt-2" style="height: 10px;">
                                        <div class="progress-bar" 
                                             style="width: <?php echo $estacion['progreso_porcentaje']; ?>%; background-color: <?php echo $estacion['color_hex']; ?>;">
                                        </div>
                                    </div>
                                    <small class="text-muted"><?php echo $estacion['progreso_porcentaje']; ?>% completado</small>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <!-- Acciones disponibles -->
                            <div class="action-buttons">
                                <h6 class="text-muted mb-3">Acciones Disponibles:</h6>
                                
                                <?php if ($estacion['estado'] == 'pendiente'): ?>
                                    <button class="btn btn-success btn-accion" 
                                            onclick="mostrarFormulario(<?php echo $estacion['estacion_id']; ?>, 'iniciar')">
                                        <i class="fas fa-play me-2"></i>Iniciar
                                    </button>
                                    <div class="mt-2">
                                        <small class="text-muted">
                                            <i class="fas fa-info-circle me-1"></i>
                                            Puede iniciar en cualquier momento
                                        </small>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if ($estacion['estado'] == 'en_proceso'): ?>
                                    <button class="btn btn-primary btn-accion" 
                                            onclick="mostrarFormulario(<?php echo $estacion['estacion_id']; ?>, 'completar')">
                                        <i class="fas fa-check me-2"></i>Completar
                                    </button>
                                    
                                    <?php if ($estacion['fecha_inicio_real']): ?>
                                        <?php 
                                        $inicio_real = new DateTime($estacion['fecha_inicio_real']);
                                        $fin_esperado = clone $inicio_real;
                                        $fin_esperado->add(new DateInterval('P' . $estacion['dias_estimados'] . 'D'));
                                        ?>
                                        <div class="mt-2">
                                            <small class="text-info">
                                                <i class="fas fa-clock me-1"></i>
                                                Fin esperado: <?php echo formatearFecha($fin_esperado->format('Y-m-d')); ?>
                                            </small>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                                
                                <?php if ($estacion['estado'] == 'completada'): ?>
                                    <div class="text-center">
                                        <i class="fas fa-check-circle text-success fa-2x"></i>
                                        <br><small class="text-muted">Completada</small>
                                        <br><small class="<?php echo $estado_detalle['color'] == 'success' ? 'text-success' : 'text-danger'; ?>">
                                            <?php echo $estado_detalle['mensaje']; ?>
                                        </small>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>

        <!-- Botones de navegación -->
        <div class="text-center mt-4">
            <a href="detalle_orden.php?id=<?php echo $orden_id; ?>" class="btn btn-secondary me-2">
                <i class="fas fa-eye me-2"></i>Ver Detalle
            </a>
            <a href="index.php" class="btn btn-outline-primary">
                <i class="fas fa-home me-2"></i>Dashboard
            </a>
        </div>
    </div>

    <!-- Modal para actualizar progreso -->
    <div class="modal fade" id="modalActualizar" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title" id="modalTitle">Actualizar Progreso</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="estacion_id" id="modalEstacionId">
                        <input type="hidden" name="accion" id="modalAccion">
                        
                        <div class="mb-3">
                            <label for="modalFecha" class="form-label">Fecha:</label>
                            <input type="date" class="form-control" name="fecha" id="modalFecha" 
                                   value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="modalNotas" class="form-label">Notas (opcional):</label>
                            <textarea class="form-control" name="notas" id="modalNotas" rows="3" 
                                      placeholder="Comentarios adicionales..."></textarea>
                        </div>
                        
                        <div id="modalMensajeAccion" class="alert alert-info">
                            <!-- Mensaje dinámico -->
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary" id="modalBtnConfirmar">Confirmar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function mostrarFormulario(estacionId, accion) {
            document.getElementById('modalEstacionId').value = estacionId;
            document.getElementById('modalAccion').value = accion;
            
            const modal = new bootstrap.Modal(document.getElementById('modalActualizar'));
            const title = document.getElementById('modalTitle');
            const mensaje = document.getElementById('modalMensajeAccion');
            const btnConfirmar = document.getElementById('modalBtnConfirmar');
            
            if (accion === 'iniciar') {
                title.textContent = 'Iniciar Estación';
                mensaje.innerHTML = '<i class="fas fa-play me-2"></i>Se marcará la estación como <strong>En Proceso</strong>.<br><small class="text-muted">Recuerda: En procesos , puede iniciar independientemente de otras estaciones.</small>';
                btnConfirmar.innerHTML = '<i class="fas fa-play me-2"></i>Iniciar';
                btnConfirmar.className = 'btn btn-success';
            } else if (accion === 'completar') {
                title.textContent = 'Completar Estación';
                mensaje.innerHTML = '<i class="fas fa-check me-2"></i>Se marcará la estación como <strong>Completada</strong> y se calculará el tiempo real utilizado.<br><small class="text-muted">Se evaluará automáticamente el cumplimiento vs objetivo.</small>';
                btnConfirmar.innerHTML = '<i class="fas fa-check me-2"></i>Completar';
                btnConfirmar.className = 'btn btn-primary';
            }
            
            modal.show();
        }

        // Validación de fechas
        document.getElementById('modalFecha').addEventListener('change', function() {
            const fechaSeleccionada = new Date(this.value);
            const hoy = new Date();
            hoy.setHours(0, 0, 0, 0);
            
            if (fechaSeleccionada > hoy) {
                if (!confirm('Has seleccionado una fecha futura. ¿Estás seguro?')) {
                    this.value = new Date().toISOString().split('T')[0];
                }
            }
        });

        // Animaciones
        document.addEventListener('DOMContentLoaded', function() {
            const cards = document.querySelectorAll('.estacion-update-card');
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
    </script>
</body>
</html>