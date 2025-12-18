<?php
require_once 'config.php';
verificarRol(['admin']);

$database = new Database();
$conn = $database->getConnection();

$mensaje = '';
$error = '';

// Procesar formularios
if ($_POST) {
    $accion = $_POST['accion'] ?? '';
    
    switch ($accion) {
        case 'crear_equipo':
            $codigo = $_POST['codigo_equipo'] ?? '';
            $nombre = $_POST['nombre_equipo'] ?? '';
            $descripcion = $_POST['descripcion'] ?? '';
            
            if ($codigo && $nombre) {
                try {
                    $query = "INSERT INTO equipos (codigo_equipo, nombre_equipo, descripcion) VALUES (?, ?, ?)";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$codigo, $nombre, $descripcion]);
                    $mensaje = "Equipo creado exitosamente";
                } catch (Exception $e) {
                    $error = "Error: " . $e->getMessage();
                }
            } else {
                $error = "Complete los campos obligatorios";
            }
            break;
            
        case 'crear_estacion':
            $nombre = $_POST['nombre_estacion'] ?? '';
            $color = $_POST['color_hex'] ?? '#007bff';
            
            if ($nombre) {
                try {
                    $query = "INSERT INTO estaciones (nombre_estacion, color_hex) VALUES (?, ?)";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$nombre, $color]);
                    $mensaje = "Estación creada exitosamente";
                } catch (Exception $e) {
                    $error = "Error: " . $e->getMessage();
                }
            } else {
                $error = "Complete el nombre de la estación";
            }
            break;
            
        case 'configurar_equipo':
            $equipo_id = $_POST['equipo_id'] ?? '';
            $estaciones_config = $_POST['estaciones'] ?? [];
            
            if ($equipo_id && !empty($estaciones_config)) {
                try {
                    $conn->beginTransaction();
                    
                    // Limpiar configuración anterior
                    $query = "DELETE FROM equipo_estaciones WHERE equipo_id = ?";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$equipo_id]);
                    
                    // Insertar nueva configuración
                    $orden = 1;
                    foreach ($estaciones_config as $config) {
                        if (isset($config['estacion_id']) && isset($config['dias_estimados']) && $config['dias_estimados'] > 0) {
                            $query = "INSERT INTO equipo_estaciones (equipo_id, estacion_id, dias_estimados, orden_secuencia) VALUES (?, ?, ?, ?)";
                            $stmt = $conn->prepare($query);
                            $stmt->execute([$equipo_id, $config['estacion_id'], $config['dias_estimados'], $orden]);
                            $orden++;
                        }
                    }
                    
                    $conn->commit();
                    $mensaje = "Configuración del equipo actualizada exitosamente";
                } catch (Exception $e) {
                    $conn->rollBack();
                    $error = "Error: " . $e->getMessage();
                }
            } else {
                $error = "Seleccione un equipo y configure al menos una estación";
            }
            break;
            
        case 'crear_usuario':
            $usuario = $_POST['usuario'] ?? '';
            $nombre = $_POST['nombre'] ?? '';
            $rol = $_POST['rol'] ?? 'visualizacion';
            $password = password_hash('password', PASSWORD_DEFAULT);
            
            if ($usuario && $nombre) {
                try {
                    $query = "INSERT INTO usuarios (usuario, password, nombre, rol) VALUES (?, ?, ?, ?)";
                    $stmt = $conn->prepare($query);
                    $stmt->execute([$usuario, $password, $nombre, $rol]);
                    $mensaje = "Usuario creado exitosamente (password: password)";
                } catch (Exception $e) {
                    $error = "Error: " . $e->getMessage();
                }
            } else {
                $error = "Complete los campos obligatorios";
            }
            break;
    }
}

// Obtener datos para mostrar
$equipos = obtenerEquipos($conn);
$estaciones = obtenerEstaciones($conn);

$query_usuarios = "SELECT * FROM usuarios WHERE activo = 1 ORDER BY nombre";
$stmt_usuarios = $conn->prepare($query_usuarios);
$stmt_usuarios->execute();
$usuarios = $stmt_usuarios->fetchAll(PDO::FETCH_ASSOC);

// Obtener configuraciones de equipos
$configs_equipos = [];
foreach ($equipos as $equipo) {
    $configs_equipos[$equipo['id']] = obtenerEstacionesEquipo($conn, $equipo['id']);
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administración del Sistema</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .admin-header {
            background: linear-gradient(135deg, #343a40 0%, #495057 100%);
            color: white;
            border-radius: 15px;
            padding: 30px;
            margin-bottom: 30px;
        }
        .admin-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }
        .admin-card .card-header {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-bottom: 2px solid #dee2e6;
            font-weight: bold;
        }
        .color-preview {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            border: 2px solid #fff;
            box-shadow: 0 2px 4px rgba(0,0,0,0.2);
        }
        .config-item {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 10px;
            border-left: 4px solid #007bff;
        }
        .estacion-config {
            background: white;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 10px;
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
                <i class="fas fa-cogs me-2"></i>
                Administración del Sistema
            </span>
        </div>
    </nav>

    <div class="container mt-4">
        <!-- Header -->
        <div class="admin-header">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h2 class="mb-2">
                        <i class="fas fa-tools me-3"></i>
                        Panel de Administración
                    </h2>
                    <p class="mb-0 opacity-75">
                        Configuración de equipos, estaciones, usuarios y parámetros del sistema
                    </p>
                </div>
                <div class="col-md-4 text-end">
                    <div class="badge bg-light text-dark p-3">
                        <i class="fas fa-user-cog me-2"></i>
                        Administrador: <?php echo $_SESSION['usuario_nombre']; ?>
                    </div>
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

        <div class="row">
            <!-- Gestión de Equipos -->
            <div class="col-md-6">
                <div class="admin-card card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-cog me-2"></i>
                            Gestión de Equipos
                        </h5>
                    </div>
                    <div class="card-body">
                        <!-- Crear Equipo -->
                        <form method="POST" class="mb-4">
                            <input type="hidden" name="accion" value="crear_equipo">
                            <h6 class="text-muted mb-3">Crear Nuevo Equipo:</h6>
                            <div class="mb-3">
                                <label class="form-label">Código del Equipo:</label>
                                <input type="text" class="form-control" name="codigo_equipo" placeholder="EQ-003" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Nombre del Equipo:</label>
                                <input type="text" class="form-control" name="nombre_equipo" placeholder="Equipo Tipo C" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Descripción:</label>
                                <textarea class="form-control" name="descripcion" rows="2" placeholder="Descripción del equipo..."></textarea>
                            </div>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-plus me-2"></i>Crear Equipo
                            </button>
                        </form>

                        <!-- Lista de Equipos -->
                        <h6 class="text-muted mb-3">Equipos Existentes:</h6>
                        <?php foreach ($equipos as $equipo): ?>
                            <div class="config-item">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <strong><?php echo htmlspecialchars($equipo['codigo_equipo']); ?></strong>
                                        <br><small class="text-muted"><?php echo htmlspecialchars($equipo['nombre_equipo']); ?></small>
                                        <br><small class="text-info">
                                            Estaciones: <?php echo count($configs_equipos[$equipo['id']]); ?>
                                        </small>
                                    </div>
                                    <button class="btn btn-sm btn-outline-primary" onclick="configurarEquipo(<?php echo $equipo['id']; ?>)">
                                        <i class="fas fa-cog"></i> Configurar
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Gestión de Estaciones -->
            <div class="col-md-6">
                <div class="admin-card card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-map-marker-alt me-2"></i>
                            Gestión de Estaciones
                        </h5>
                    </div>
                    <div class="card-body">
                        <!-- Crear Estación -->
                        <form method="POST" class="mb-4">
                            <input type="hidden" name="accion" value="crear_estacion">
                            <h6 class="text-muted mb-3">Crear Nueva Estación:</h6>
                            <div class="mb-3">
                                <label class="form-label">Nombre de la Estación:</label>
                                <input type="text" class="form-control" name="nombre_estacion" placeholder="Control de Calidad" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Color Identificativo:</label>
                                <div class="input-group">
                                    <input type="color" class="form-control form-control-color" name="color_hex" value="#007bff">
                                    <input type="text" class="form-control" id="colorText" value="#007bff" readonly>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-success">
                                <i class="fas fa-plus me-2"></i>Crear Estación
                            </button>
                        </form>

                        <!-- Lista de Estaciones -->
                        <h6 class="text-muted mb-3">Estaciones Existentes:</h6>
                        <?php foreach ($estaciones as $estacion): ?>
                            <div class="config-item">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div class="d-flex align-items-center">
                                        <div class="color-preview me-3" style="background-color: <?php echo $estacion['color_hex']; ?>"></div>
                                        <div>
                                            <strong><?php echo htmlspecialchars($estacion['nombre_estacion']); ?></strong>
                                            <br><small class="text-muted"><?php echo $estacion['color_hex']; ?></small>
                                        </div>
                                    </div>
                                    <span class="badge bg-secondary">ID: <?php echo $estacion['id']; ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Gestión de Usuarios -->
        <div class="row">
            <div class="col-md-12">
                <div class="admin-card card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-users me-2"></i>
                            Gestión de Usuarios
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-4">
                                <!-- Crear Usuario -->
                                <form method="POST">
                                    <input type="hidden" name="accion" value="crear_usuario">
                                    <h6 class="text-muted mb-3">Crear Nuevo Usuario:</h6>
                                    <div class="mb-3">
                                        <label class="form-label">Usuario:</label>
                                        <input type="text" class="form-control" name="usuario" placeholder="jdoe" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Nombre Completo:</label>
                                        <input type="text" class="form-control" name="nombre" placeholder="Juan Doe" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Rol:</label>
                                        <select class="form-select" name="rol">
                                            <option value="visualizacion">Visualización</option>
                                            <option value="operaciones">Operaciones</option>
                                            <option value="admin">Administrador</option>
                                        </select>
                                    </div>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-user-plus me-2"></i>Crear Usuario
                                    </button>
                                    <small class="form-text text-muted">Password por defecto: "password"</small>
                                </form>
                            </div>
                            <div class="col-md-8">
                                <!-- Lista de Usuarios -->
                                <h6 class="text-muted mb-3">Usuarios del Sistema:</h6>
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Usuario</th>
                                                <th>Nombre</th>
                                                <th>Rol</th>
                                                <th>Fecha Creación</th>
                                                <th>Estado</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($usuarios as $usuario): ?>
                                                <tr>
                                                    <td><strong><?php echo htmlspecialchars($usuario['usuario']); ?></strong></td>
                                                    <td><?php echo htmlspecialchars($usuario['nombre']); ?></td>
                                                    <td>
                                                        <span class="badge bg-<?php 
                                                            echo $usuario['rol'] == 'admin' ? 'danger' : 
                                                                ($usuario['rol'] == 'operaciones' ? 'warning' : 'info'); 
                                                        ?>">
                                                            <?php echo ucfirst($usuario['rol']); ?>
                                                        </span>
                                                    </td>
                                                    <td><?php echo formatearFecha($usuario['fecha_creacion'], 'd/m/Y'); ?></td>
                                                    <td>
                                                        <span class="badge bg-success">Activo</span>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Volver -->
        <div class="text-center mt-4">
            <a href="index.php" class="btn btn-secondary btn-lg">
                <i class="fas fa-home me-2"></i>Volver al Dashboard
            </a>
        </div>
    </div>

    <!-- Modal para Configurar Equipo -->
    <div class="modal fade" id="modalConfigurarEquipo" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Configurar Estaciones del Equipo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="accion" value="configurar_equipo">
                        <input type="hidden" name="equipo_id" id="modalEquipoId">
                        
                        <div id="estacionesConfig">
                            <!-- Se llenan dinámicamente -->
                        </div>
                        
                        <button type="button" class="btn btn-outline-primary" onclick="agregarEstacion()">
                            <i class="fas fa-plus me-2"></i>Agregar Estación
                        </button>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i>Guardar Configuración
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Datos para JavaScript
        const estaciones = <?php echo json_encode($estaciones); ?>;
        const configsEquipos = <?php echo json_encode($configs_equipos); ?>;
        
        // Sincronizar color picker con texto
        document.querySelector('input[type="color"]').addEventListener('change', function() {
            document.getElementById('colorText').value = this.value;
        });
        
        function configurarEquipo(equipoId) {
            document.getElementById('modalEquipoId').value = equipoId;
            const configActual = configsEquipos[equipoId] || [];
            
            const container = document.getElementById('estacionesConfig');
            container.innerHTML = '';
            
            if (configActual.length > 0) {
                configActual.forEach((config, index) => {
                    agregarEstacionExistente(config, index);
                });
            } else {
                agregarEstacion();
            }
            
            new bootstrap.Modal(document.getElementById('modalConfigurarEquipo')).show();
        }
        
        function agregarEstacion() {
            const container = document.getElementById('estacionesConfig');
            const index = container.children.length;
            
            const div = document.createElement('div');
            div.className = 'estacion-config';
            div.innerHTML = `
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <label class="form-label">Estación:</label>
                        <select class="form-select" name="estaciones[${index}][estacion_id]" required>
                            <option value="">Seleccionar estación</option>
                            ${estaciones.map(e => `<option value="${e.id}">${e.nombre_estacion}</option>`).join('')}
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Días Estimados:</label>
                        <input type="number" class="form-control" name="estaciones[${index}][dias_estimados]" 
                               min="1" placeholder="5" required>
                    </div>
                    <div class="col-md-2">
                        <button type="button" class="btn btn-outline-danger" onclick="this.parentElement.parentElement.parentElement.remove()">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                </div>
            `;
            container.appendChild(div);
        }
        
        function agregarEstacionExistente(config, index) {
            const container = document.getElementById('estacionesConfig');
            
            const div = document.createElement('div');
            div.className = 'estacion-config';
            div.innerHTML = `
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <label class="form-label">Estación:</label>
                        <select class="form-select" name="estaciones[${index}][estacion_id]" required>
                            <option value="">Seleccionar estación</option>
                            ${estaciones.map(e => `<option value="${e.id}" ${e.id == config.estacion_id ? 'selected' : ''}>${e.nombre_estacion}</option>`).join('')}
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Días Estimados:</label>
                        <input type="number" class="form-control" name="estaciones[${index}][dias_estimados]" 
                               min="1" value="${config.dias_estimados}" required>
                    </div>
                    <div class="col-md-2">
                        <button type="button" class="btn btn-outline-danger" onclick="this.parentElement.parentElement.parentElement.remove()">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                </div>
            `;
            container.appendChild(div);
        }
    </script>
</body>
</html>