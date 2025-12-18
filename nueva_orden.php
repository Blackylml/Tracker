<?php
require_once 'config.php';
verificarRol(['admin', 'operaciones']);

$database = new Database();
$conn = $database->getConnection();

$mensaje = '';
$error = '';

if ($_POST) {
    $numero_orden = $_POST['numero_orden'] ?? '';
    $equipo_id = $_POST['equipo_id'] ?? '';
    $fecha_objetivo = $_POST['fecha_objetivo'] ?? '';
    $fecha_inicio_usuario = $_POST['fecha_inicio_usuario'] ?? null;
    
    if (!$numero_orden || !$equipo_id || !$fecha_objetivo) {
        $error = 'Complete todos los campos obligatorios';
    } else {
        $resultado = crearOrdenConObjetivo($conn, $numero_orden, $equipo_id, $fecha_objetivo, $_SESSION['usuario_id'], $fecha_inicio_usuario);
        
        if ($resultado['success']) {
            $mensaje = "Orden creada exitosamente. Objetivo: " . formatearFecha($fecha_objetivo);
            $_POST = []; // Limpiar formulario
        } else {
            $error = $resultado['error'];
        }
    }
}

$equipos = obtenerEquipos($conn);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nueva Orden - Procesos </title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .preview-container {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-radius: 12px;
            padding: 20px;
            margin-top: 20px;
            border: 1px solid #dee2e6;
        }
        .estacion-preview {
            background: white;
            border-radius: 8px;
            padding: 15px;
            margin: 10px 0;
            display: block;
            border-left: 4px solid;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .fecha-calculada {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
            border-radius: 12px;
            padding: 20px;
            margin-top: 15px;
        }
        .alerta-atraso {
            background: linear-gradient(135deg, #dc3545 0%, #fd7e14 100%);
            color: white;
            border-radius: 12px;
            padding: 15px;
            margin-top: 15px;
        }
        .timeline-preview {
            background: white;
            border-radius: 8px;
            padding: 15px;
            margin-top: 15px;
            position: relative;
            height: 200px;
            overflow-x: auto;
        }
        .timeline-bar {
            position: absolute;
            height: 30px;
            border-radius: 4px;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8em;
            font-weight: bold;
        }
        .objetivo-line {
            position: absolute;
            width: 2px;
            height: 100%;
            background: #dc3545;
            z-index: 10;
        }
    </style>
</head>
<body class="bg-light">
    <nav class="navbar navbar-expand-lg navbar-dark" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
        <div class="container-fluid">
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-arrow-left me-2"></i>
                Volver al Dashboard
            </a>
            <span class="navbar-text">
                <i class="fas fa-bullseye me-2"></i>
                Nueva Orden - Procesos 
            </span>
        </div>
    </nav>

    <div class="container mt-4">
        <div class="row justify-content-center">
            <div class="col-md-10">
                <div class="card shadow">
                    <div class="card-header text-center" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white;">
                        <h4 class="mb-0">
                            <i class="fas fa-bullseye me-2"></i>
                            Nueva Orden con Procesos 
                        </h4>
                        <small>Todas las estaciones pueden ejecutarse simultáneamente</small>
                    </div>
                    <div class="card-body">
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

                        <form method="POST" id="formOrden">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="numero_orden" class="form-label">
                                        <i class="fas fa-hashtag text-primary me-1"></i>
                                        Número de Orden *
                                    </label>
                                    <input type="text" class="form-control" id="numero_orden" name="numero_orden" 
                                           value="<?php echo htmlspecialchars($_POST['numero_orden'] ?? ''); ?>" 
                                           placeholder="Ej: ORD-2025-001" required>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="equipo_id" class="form-label">
                                        <i class="fas fa-cog text-info me-1"></i>
                                        Equipo/Parte *
                                    </label>
                                    <select class="form-select" id="equipo_id" name="equipo_id" required onchange="cargarPreview()">
                                        <option value="">Seleccione un equipo</option>
                                        <?php foreach ($equipos as $equipo): ?>
                                            <option value="<?php echo $equipo['id']; ?>" 
                                                    <?php echo (($_POST['equipo_id'] ?? '') == $equipo['id']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($equipo['codigo_equipo'] . ' - ' . $equipo['nombre_equipo']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="fecha_objetivo" class="form-label">
                                        <i class="fas fa-bullseye text-danger me-1"></i>
                                        Fecha Objetivo de Entrega *
                                    </label>
                                    <input type="date" class="form-control" id="fecha_objetivo" name="fecha_objetivo" 
                                           value="<?php echo $_POST['fecha_objetivo'] ?? ''; ?>" 
                                           min="<?php echo date('Y-m-d', strtotime('+1 day')); ?>" 
                                           required onchange="cargarPreview()">
                                    <div class="form-text">
                                        <i class="fas fa-info-circle text-info"></i>
                                        Fecha ABSOLUTA que NO debe moverse
                                    </div>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="fecha_inicio_usuario" class="form-label">
                                        <i class="fas fa-play text-success me-1"></i>
                                        Fecha de Inicio (opcional)
                                    </label>
                                    <input type="date" class="form-control" id="fecha_inicio_usuario" name="fecha_inicio_usuario" 
                                           value="<?php echo $_POST['fecha_inicio_usuario'] ?? ''; ?>" 
                                           onchange="cargarPreview()">
                                    <div class="form-text">
                                        <i class="fas fa-lightbulb text-warning"></i>
                                        Si no se especifica, se calcula automáticamente
                                    </div>
                                </div>
                            </div>

                            <!-- Preview Dinámico -->
                            <div id="preview-container" class="preview-container" style="display: none;">
                                <h6><i class="fas fa-eye me-2"></i>Vista Previa del Plan:</h6>
                                
                                <div class="row">
                                    <div class="col-md-6">
                                        <h6 class="text-muted">Estaciones (Ejecutan en Paralelo):</h6>
                                        <div id="estaciones-list"></div>
                                    </div>
                                    <div class="col-md-6">
                                        <h6 class="text-muted">Timeline Visual:</h6>
                                        <div id="timeline-preview" class="timeline-preview"></div>
                                    </div>
                                </div>
                                
                                <div id="resultado-calculo" style="display: none;">
                                    <div class="fecha-calculada">
                                        <div class="row">
                                            <div class="col-md-4">
                                                <h6><i class="fas fa-play me-2"></i>Fecha de Inicio:</h6>
                                                <div class="h4 mb-1" id="fecha-inicio-display">--</div>
                                                <small id="tipo-inicio">Calculada automáticamente</small>
                                            </div>
                                            <div class="col-md-4">
                                                <h6><i class="fas fa-flag-checkered me-2"></i>Fecha Objetivo:</h6>
                                                <div class="h4 mb-1" id="fecha-objetivo-display">--</div>
                                                <small>Fecha absoluta de entrega</small>
                                            </div>
                                            <div class="col-md-4">
                                                <h6><i class="fas fa-clock me-2"></i>Duración Máxima:</h6>
                                                <div class="h4 mb-1" id="duracion-maxima">-- días</div>
                                                <small>Estación más lenta</small>
                                            </div>
                                        </div>
                                        <div class="row mt-3">
                                            <div class="col-md-6">
                                                <strong>Estado: </strong><span id="estado-plan">--</span>
                                            </div>
                                            <div class="col-md-6">
                                                <strong>Margen: </strong><span id="margen-dias">-- días</span>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div id="alerta-atraso" class="alerta-atraso" style="display: none;">
                                        <h6><i class="fas fa-exclamation-triangle me-2"></i>¡Atención!</h6>
                                        <p class="mb-2">Una o más estaciones no cumplirán el objetivo:</p>
                                        <div id="estaciones-atrasadas"></div>
                                    </div>
                                </div>
                            </div>

                            <div class="d-flex justify-content-between mt-4">
                                <a href="index.php" class="btn btn-secondary">
                                    <i class="fas fa-times me-2"></i>Cancelar
                                </a>
                                <button type="submit" class="btn btn-primary btn-lg">
                                    <i class="fas fa-save me-2"></i>Crear Orden 
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        async function cargarPreview() {
            const equipoId = document.getElementById('equipo_id').value;
            const fechaObjetivo = document.getElementById('fecha_objetivo').value;
            const fechaInicioUsuario = document.getElementById('fecha_inicio_usuario').value;
            
            if (!equipoId || !fechaObjetivo) {
                document.getElementById('preview-container').style.display = 'none';
                return;
            }
            
            try {
                const formData = new URLSearchParams();
                formData.append('equipo_id', equipoId);
                formData.append('fecha_objetivo', fechaObjetivo);
                if (fechaInicioUsuario) {
                    formData.append('fecha_inicio_usuario', fechaInicioUsuario);
                }
                
                const response = await fetch('ajax_preview_paralelo.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: formData
                });
                
                const data = await response.json();
                
                if (data.success) {
                    mostrarPreview(data);
                } else {
                    console.error('Error:', data.message);
                    document.getElementById('preview-container').style.display = 'none';
                }
            } catch (error) {
                console.error('Error de conexión:', error);
                document.getElementById('preview-container').style.display = 'none';
            }
        }
        
        function mostrarPreview(data) {
            const container = document.getElementById('preview-container');
            const estacionesList = document.getElementById('estaciones-list');
            const timelinePreview = document.getElementById('timeline-preview');
            const resultadoCalculo = document.getElementById('resultado-calculo');
            
            // Mostrar estaciones
            estacionesList.innerHTML = '';
            data.estaciones.forEach(estacion => {
                const div = document.createElement('div');
                div.className = 'estacion-preview';
                div.style.borderLeftColor = estacion.color_hex;
                
                const fechaFin = new Date(estacion.fecha_fin_planificada);
                const objetivo = new Date(data.fecha_objetivo);
                const esTardio = fechaFin > objetivo;
                
                div.innerHTML = `
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <strong>${estacion.nombre_estacion}</strong> 
                            <span class="badge bg-secondary">${estacion.dias_estimados} días</span>
                            ${esTardio ? '<span class="badge bg-danger ms-2">Atraso</span>' : '<span class="badge bg-success ms-2">A tiempo</span>'}
                        </div>
                        <small class="text-muted">
                            ${formatearFecha(estacion.fecha_inicio_planificada)} - ${formatearFecha(estacion.fecha_fin_planificada)}
                        </small>
                    </div>
                `;
                estacionesList.appendChild(div);
            });
            
            // Timeline visual
            mostrarTimelinePreview(data);
            
            // Mostrar resultados
            document.getElementById('fecha-inicio-display').textContent = formatearFecha(data.fecha_inicio_efectiva);
            document.getElementById('fecha-objetivo-display').textContent = formatearFecha(data.fecha_objetivo);
            document.getElementById('duracion-maxima').textContent = `${data.duracion_maxima} días`;
            
            // Tipo de inicio
            const tipoInicio = document.getElementById('tipo-inicio');
            if (data.fecha_inicio_usuario) {
                tipoInicio.textContent = 'Fecha personalizada';
                tipoInicio.className = 'text-warning';
            } else {
                tipoInicio.textContent = 'Calculada automáticamente';
                tipoInicio.className = '';
            }
            
            // Estado y margen
            const estadoPlan = document.getElementById('estado-plan');
            const margenDias = document.getElementById('margen-dias');
            
            if (data.margen_dias >= 0) {
                estadoPlan.textContent = 'Cumplirá objetivo';
                estadoPlan.className = 'text-success fw-bold';
                margenDias.textContent = `+${data.margen_dias} días de margen`;
                margenDias.className = 'text-success fw-bold';
                document.getElementById('alerta-atraso').style.display = 'none';
            } else {
                estadoPlan.textContent = 'Riesgo de atraso';
                estadoPlan.className = 'text-danger fw-bold';
                margenDias.textContent = `${data.margen_dias} días de atraso`;
                margenDias.className = 'text-danger fw-bold';
                mostrarEstacionesAtrasadas(data);
            }
            
            container.style.display = 'block';
            resultadoCalculo.style.display = 'block';
        }
        
        function mostrarTimelinePreview(data) {
            const timeline = document.getElementById('timeline-preview');
            timeline.innerHTML = '';
            
            const fechaInicio = new Date(data.fecha_inicio_efectiva);
            const fechaObjetivo = new Date(data.fecha_objetivo);
            const totalDias = Math.ceil((fechaObjetivo - fechaInicio) / (1000 * 60 * 60 * 24)) + 5; // Padding
            
            // Línea de objetivo
            const posObjetivo = ((fechaObjetivo - fechaInicio) / (1000 * 60 * 60 * 24)) / totalDias * 100;
            const lineaObjetivo = document.createElement('div');
            lineaObjetivo.className = 'objetivo-line';
            lineaObjetivo.style.left = `${posObjetivo}%`;
            lineaObjetivo.innerHTML = '<div style="position: absolute; top: -20px; left: -20px; background: #dc3545; color: white; padding: 2px 6px; border-radius: 4px; font-size: 0.7em;">OBJETIVO</div>';
            timeline.appendChild(lineaObjetivo);
            
            // Barras de estaciones
            data.estaciones.forEach((estacion, index) => {
                const inicioEstacion = new Date(estacion.fecha_inicio_planificada);
                const finEstacion = new Date(estacion.fecha_fin_planificada);
                
                const posInicio = ((inicioEstacion - fechaInicio) / (1000 * 60 * 60 * 24)) / totalDias * 100;
                const ancho = ((finEstacion - inicioEstacion) / (1000 * 60 * 60 * 24) + 1) / totalDias * 100;
                
                const barra = document.createElement('div');
                barra.className = 'timeline-bar';
                barra.style.left = `${posInicio}%`;
                barra.style.width = `${ancho}%`;
                barra.style.top = `${30 + (index * 35)}px`;
                barra.style.backgroundColor = estacion.color_hex;
                barra.textContent = estacion.nombre_estacion;
                
                // Verificar si excede objetivo
                if (finEstacion > fechaObjetivo) {
                    barra.style.backgroundColor = '#dc3545';
                    barra.style.animation = 'pulse 2s infinite';
                }
                
                timeline.appendChild(barra);
            });
        }
        
        function mostrarEstacionesAtrasadas(data) {
            const alertaDiv = document.getElementById('alerta-atraso');
            const atrasadasDiv = document.getElementById('estaciones-atrasadas');
            
            const objetivo = new Date(data.fecha_objetivo);
            const atrasadas = data.estaciones.filter(estacion => {
                return new Date(estacion.fecha_fin_planificada) > objetivo;
            });
            
            if (atrasadas.length > 0) {
                atrasadasDiv.innerHTML = '<ul class="mb-0">' + 
                    atrasadas.map(estacion => {
                        const diasAtraso = Math.ceil((new Date(estacion.fecha_fin_planificada) - objetivo) / (1000 * 60 * 60 * 24));
                        return `<li><strong>${estacion.nombre_estacion}</strong>: ${diasAtraso} días de atraso</li>`;
                    }).join('') + 
                '</ul>';
                alertaDiv.style.display = 'block';
            } else {
                alertaDiv.style.display = 'none';
            }
        }
        
        function formatearFecha(fecha) {
            if (!fecha) return '--';
            return new Date(fecha + 'T00:00:00').toLocaleDateString('es-ES', {
                year: 'numeric',
                month: 'short',
                day: 'numeric'
            });
        }
        
        // Validaciones del formulario
        document.getElementById('fecha_inicio_usuario').addEventListener('change', function() {
            const fechaInicio = this.value;
            const fechaObjetivo = document.getElementById('fecha_objetivo').value;
            
            if (fechaInicio && fechaObjetivo && fechaInicio >= fechaObjetivo) {
                alert('La fecha de inicio no puede ser igual o posterior a la fecha objetivo');
                this.value = '';
                return;
            }
            cargarPreview();
        });
        
        document.getElementById('fecha_objetivo').addEventListener('change', function() {
            const fechaObjetivo = this.value;
            const fechaInicio = document.getElementById('fecha_inicio_usuario').value;
            
            if (fechaInicio && fechaObjetivo && fechaInicio >= fechaObjetivo) {
                alert('La fecha objetivo debe ser posterior a la fecha de inicio');
                document.getElementById('fecha_inicio_usuario').value = '';
            }
        });
        
        // Validación antes de enviar
        document.getElementById('formOrden').addEventListener('submit', function(e) {
            const fechaObjetivo = document.getElementById('fecha_objetivo').value;
            const fechaInicio = document.getElementById('fecha_inicio_usuario').value;
            
            if (fechaInicio && fechaInicio >= fechaObjetivo) {
                e.preventDefault();
                alert('La fecha de inicio no puede ser igual o posterior a la fecha objetivo');
                return;
            }
            
            // Confirmar si hay atrasos proyectados
            const margenTexto = document.getElementById('margen-dias').textContent;
            if (margenTexto.includes('atraso')) {
                const confirmar = confirm(
                    'El plan actual proyecta atrasos contra el objetivo.\n\n' +
                    '¿Desea continuar creando la orden de todos modos?'
                );
                if (!confirmar) {
                    e.preventDefault();
                    return;
                }
            }
        });
        
        // Auto-sugerir fecha objetivo
        document.getElementById('equipo_id').addEventListener('change', function() {
            const fechaObjetivoInput = document.getElementById('fecha_objetivo');
            if (!fechaObjetivoInput.value) {
                const sugerida = new Date();
                sugerida.setDate(sugerida.getDate() + 30);
                fechaObjetivoInput.value = sugerida.toISOString().split('T')[0];
            }
            cargarPreview();
        });
        
        // Cargar preview si hay valores
        if (document.getElementById('equipo_id').value && document.getElementById('fecha_objetivo').value) {
            cargarPreview();
        }
        
        // Agregar estilos para animaciones
        const style = document.createElement('style');
        style.textContent = `
            @keyframes pulse {
                0%, 100% { opacity: 1; }
                50% { opacity: 0.7; }
            }
        `;
        document.head.appendChild(style);
    </script>
</body>
</html>