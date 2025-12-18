<?php
// config.php - Sistema Timeline con Procesos Paralelos
session_start();

// Configuración de la base de datos
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'timeline_objetivo2');
define('DB_USER', 'root');
define('DB_PASS', 'fami123.');

// Configuración general
define('TIMEZONE', 'America/Mexico_City');
date_default_timezone_set(TIMEZONE);

class Database {
    private $host = DB_HOST;
    private $db_name = DB_NAME;
    private $username = DB_USER;
    private $password = DB_PASS;
    public $conn;

    public function getConnection() {
        $this->conn = null;
        try {
            $this->conn = new PDO("mysql:host=" . $this->host . ";dbname=" . $this->db_name . ";charset=utf8", 
                                  $this->username, $this->password);
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } catch(PDOException $exception) {
            echo "Error de conexión: " . $exception->getMessage();
        }
        return $this->conn;
    }
}

function verificarLogin() {
    if (!isset($_SESSION['usuario_id'])) {
        header('Location: login.php');
        exit();
    }
}

function verificarRol($rolesPermitidos) {
    verificarLogin();
    if (!in_array($_SESSION['usuario_rol'], $rolesPermitidos)) {
        header('Location: index.php');
        exit();
    }
}

function obtenerEquipos($conn) {
    $query = "SELECT * FROM equipos WHERE activo = 1 ORDER BY nombre_equipo";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function obtenerEstaciones($conn) {
    $query = "SELECT * FROM estaciones WHERE activo = 1 ORDER BY nombre_estacion";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function obtenerEstacionesEquipo($conn, $equipo_id) {
    $query = "SELECT ee.*, e.nombre_estacion, e.color_hex 
              FROM equipo_estaciones ee 
              JOIN estaciones e ON ee.estacion_id = e.id 
              WHERE ee.equipo_id = ? 
              ORDER BY e.nombre_estacion";
    $stmt = $conn->prepare($query);
    $stmt->execute([$equipo_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// NUEVA FUNCIÓN: Calcular fechas para procesos PARALELOS
function calcularFechasParalelas($fecha_objetivo, $estaciones, $fecha_inicio_usuario = null) {
    $progreso = [];
    
    // Encontrar la estación con más días (cuello de botella)
    $max_dias = max(array_column($estaciones, 'dias_estimados'));
    
    // Calcular fecha de inicio óptima
    if ($fecha_inicio_usuario) {
        $fecha_inicio = new DateTime($fecha_inicio_usuario);
    } else {
        $fecha_inicio = new DateTime($fecha_objetivo);
        $fecha_inicio->sub(new DateInterval('P' . $max_dias . 'D'));
    }
    
    // Todas las estaciones inician en paralelo desde la misma fecha
    foreach ($estaciones as $estacion) {
        $fecha_fin_estacion = clone $fecha_inicio;
        $fecha_fin_estacion->add(new DateInterval('P' . $estacion['dias_estimados'] . 'D'));
        
        $progreso[] = [
            'estacion_id' => $estacion['estacion_id'],
            'nombre_estacion' => $estacion['nombre_estacion'],
            'color_hex' => $estacion['color_hex'],
            'dias_estimados' => $estacion['dias_estimados'],
            'fecha_inicio_planificada' => $fecha_inicio->format('Y-m-d'),
            'fecha_fin_planificada' => $fecha_fin_estacion->format('Y-m-d')
        ];
    }
    
    return [
        'progreso' => $progreso,
        'fecha_inicio_calculada' => $fecha_inicio->format('Y-m-d'),
        'fecha_fin_maxima' => date('Y-m-d', strtotime($fecha_inicio->format('Y-m-d') . ' +' . $max_dias . ' days'))
    ];
}

function crearOrdenConObjetivo($conn, $numero_orden, $equipo_id, $fecha_objetivo, $usuario_id, $fecha_inicio_usuario = null) {
    try {
        $conn->beginTransaction();
        
        // Verificar orden única
        $query_check = "SELECT id FROM ordenes WHERE numero_orden = ?";
        $stmt_check = $conn->prepare($query_check);
        $stmt_check->execute([$numero_orden]);
        if ($stmt_check->rowCount() > 0) {
            throw new Exception('El número de orden ya existe');
        }
        
        // Validar fecha de inicio vs objetivo
        if ($fecha_inicio_usuario && $fecha_inicio_usuario >= $fecha_objetivo) {
            throw new Exception('La fecha de inicio no puede ser igual o posterior a la fecha objetivo');
        }
        
        // Obtener estaciones del equipo
        $estaciones = obtenerEstacionesEquipo($conn, $equipo_id);
        if (empty($estaciones)) {
            throw new Exception('El equipo no tiene estaciones configuradas');
        }
        
        // Calcular fechas para procesos paralelos
        $calculo = calcularFechasParalelas($fecha_objetivo, $estaciones, $fecha_inicio_usuario);
        
        // Crear orden
        $query_orden = "INSERT INTO ordenes (numero_orden, equipo_id, fecha_objetivo, fecha_inicio_calculada, fecha_inicio_usuario, usuario_creacion) 
                        VALUES (?, ?, ?, ?, ?, ?)";
        $stmt_orden = $conn->prepare($query_orden);
        $stmt_orden->execute([$numero_orden, $equipo_id, $fecha_objetivo, $calculo['fecha_inicio_calculada'], $fecha_inicio_usuario, $usuario_id]);
        
        $orden_id = $conn->lastInsertId();
        
        // Insertar progreso de estaciones (TODAS EN PARALELO)
        foreach ($calculo['progreso'] as $progreso) {
            $query_progreso = "INSERT INTO orden_progreso 
                              (orden_id, estacion_id, dias_estimados, fecha_inicio_planificada, fecha_fin_planificada) 
                              VALUES (?, ?, ?, ?, ?)";
            $stmt_progreso = $conn->prepare($query_progreso);
            $stmt_progreso->execute([
                $orden_id,
                $progreso['estacion_id'],
                $progreso['dias_estimados'],
                $progreso['fecha_inicio_planificada'],
                $progreso['fecha_fin_planificada']
            ]);
        }
        
        $conn->commit();
        return ['success' => true, 'orden_id' => $orden_id];
        
    } catch (Exception $e) {
        $conn->rollBack();
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

function actualizarProgresoEstacion($conn, $orden_id, $estacion_id, $accion, $fecha = null, $notas = '', $usuario_id = null) {
    try {
        $fecha_accion = $fecha ?? date('Y-m-d');
        
        $conn->beginTransaction();
        
        if ($accion == 'iniciar') {
            $query = "UPDATE orden_progreso SET 
                      estado = 'en_proceso', 
                      fecha_inicio_real = ?, 
                      progreso_porcentaje = ROUND((1 / dias_estimados) * 100),
                      notas = ?,
                      usuario_actualizacion = ?
                      WHERE orden_id = ? AND estacion_id = ?";
            $stmt = $conn->prepare($query);
            $stmt->execute([$fecha_accion, $notas, $usuario_id, $orden_id, $estacion_id]);
            
        } elseif ($accion == 'completar') {
            // Obtener fecha inicio
            $query_inicio = "SELECT fecha_inicio_real, dias_estimados FROM orden_progreso WHERE orden_id = ? AND estacion_id = ?";
            $stmt_inicio = $conn->prepare($query_inicio);
            $stmt_inicio->execute([$orden_id, $estacion_id]);
            $datos = $stmt_inicio->fetch(PDO::FETCH_ASSOC);
            
            $fecha_inicio = $datos['fecha_inicio_real'] ?? $fecha_accion;
            $dias_reales = (new DateTime($fecha_inicio))->diff(new DateTime($fecha_accion))->days + 1;
            
            $query = "UPDATE orden_progreso SET 
                      estado = 'completada', 
                      fecha_fin_real = ?, 
                      dias_reales = ?,
                      progreso_porcentaje = 100,
                      notas = ?,
                      usuario_actualizacion = ?
                      WHERE orden_id = ? AND estacion_id = ?";
            $stmt = $conn->prepare($query);
            $stmt->execute([$fecha_accion, $dias_reales, $notas, $usuario_id, $orden_id, $estacion_id]);
        }
        
        // Actualizar porcentajes de estaciones en proceso
        actualizarPorcentajesEnProceso($conn, $orden_id);
        
        // Generar alertas SOLO contra objetivo
        generarAlertasObjetivo($conn, $orden_id);
        
        $conn->commit();
        return ['success' => true];
        
    } catch (Exception $e) {
        $conn->rollBack();
        return ['success' => false, 'error' => $e->getMessage()];
    }
}


function actualizarPorcentajesEnProceso($conn, $orden_id) {
    // Usar fecha actual del sistema
    $fecha_actual = new DateTime();
    
    $query = "SELECT id, fecha_inicio_real, dias_estimados 
              FROM orden_progreso 
              WHERE orden_id = ? AND estado = 'en_proceso' AND fecha_inicio_real IS NOT NULL";
    $stmt = $conn->prepare($query);
    $stmt->execute([$orden_id]);
    $estaciones = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($estaciones as $estacion) {
        $fecha_inicio = new DateTime($estacion['fecha_inicio_real']);
        $dias_transcurridos = $fecha_inicio->diff($fecha_actual)->days + 1;
        
        // PROGRESO MÁXIMO 100% - Los atrasos se muestran por separado
        $porcentaje = min(100, round(($dias_transcurridos / $estacion['dias_estimados']) * 100));
        
        $query_update = "UPDATE orden_progreso SET progreso_porcentaje = ? WHERE id = ?";
        $stmt_update = $conn->prepare($query_update);
        $stmt_update->execute([$porcentaje, $estacion['id']]);
    }
}
function obtenerInfoAtraso($estacion) {
    if ($estacion['estado'] !== 'en_proceso' || !$estacion['fecha_inicio_real']) {
        return ['tiene_atraso' => false, 'dias_atraso' => 0, 'mensaje' => ''];
    }
    
    $fecha_actual = new DateTime();
    $fecha_inicio = new DateTime($estacion['fecha_inicio_real']);
    $dias_transcurridos = $fecha_inicio->diff($fecha_actual)->days + 1;
    $dias_estimados = $estacion['dias_estimados'];
    
    if ($dias_transcurridos > $dias_estimados) {
        $dias_atraso = $dias_transcurridos - $dias_estimados;
        return [
            'tiene_atraso' => true,
            'dias_atraso' => $dias_atraso,
            'dias_transcurridos' => $dias_transcurridos,
            'mensaje' => "Lleva {$dias_atraso} día" . ($dias_atraso > 1 ? 's' : '') . " de atraso"
        ];
    } else {
        $dias_restantes = $dias_estimados - $dias_transcurridos;
        return [
            'tiene_atraso' => false,
            'dias_atraso' => 0,
            'dias_transcurridos' => $dias_transcurridos,
            'dias_restantes' => $dias_restantes,
            'mensaje' => $dias_restantes > 0 ? 
                "Le quedan {$dias_restantes} día" . ($dias_restantes > 1 ? 's' : '') : 
                "Último día - debe completarse hoy"
        ];
    }
}

// NUEVA FUNCIÓN: Generar alertas SOLO contra objetivo
function generarAlertasObjetivo($conn, $orden_id) {
    // Limpiar alertas anteriores
    $query_clean = "DELETE FROM alertas WHERE orden_id = ?";
    $stmt_clean = $conn->prepare($query_clean);
    $stmt_clean->execute([$orden_id]);
    
    // Obtener datos de la orden
    $query_orden = "SELECT fecha_objetivo FROM ordenes WHERE id = ?";
    $stmt_orden = $conn->prepare($query_orden);
    $stmt_orden->execute([$orden_id]);
    $orden = $stmt_orden->fetch(PDO::FETCH_ASSOC);
    
    if (!$orden) return;
    
    $fecha_objetivo = new DateTime($orden['fecha_objetivo']);
    
    // Verificar cada estación contra el objetivo
    $query = "SELECT op.*, e.nombre_estacion, o.numero_orden
              FROM orden_progreso op
              JOIN estaciones e ON op.estacion_id = e.id
              JOIN ordenes o ON op.orden_id = o.id
              WHERE op.orden_id = ?";
    $stmt = $conn->prepare($query);
    $stmt->execute([$orden_id]);
    $estaciones = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($estaciones as $estacion) {
        $fecha_fin_proyectada = null;
        
        if ($estacion['fecha_fin_real']) {
            // Ya completada
            $fecha_fin_proyectada = new DateTime($estacion['fecha_fin_real']);
        } elseif ($estacion['estado'] == 'en_proceso' && $estacion['fecha_inicio_real']) {
            // En proceso: calcular fin esperado
            $fecha_inicio_real = new DateTime($estacion['fecha_inicio_real']);
            $fecha_fin_proyectada = clone $fecha_inicio_real;
            $fecha_fin_proyectada->add(new DateInterval('P' . $estacion['dias_estimados'] . 'D'));
        } else {
            // Pendiente: usar fecha planificada
            $fecha_fin_proyectada = new DateTime($estacion['fecha_fin_planificada']);
        }
        
        // Comparar contra objetivo
        if ($fecha_fin_proyectada > $fecha_objetivo) {
            $dias_diferencia = $fecha_fin_proyectada->diff($fecha_objetivo)->days;
            $tipo_alerta = 'atraso_objetivo';
            $mensaje = "Estación '{$estacion['nombre_estacion']}' terminará {$dias_diferencia} días después del objetivo";
            
            $query_alerta = "INSERT INTO alertas (orden_id, estacion_id, tipo_alerta, dias_diferencia, mensaje) 
                            VALUES (?, ?, ?, ?, ?)";
            $stmt_alerta = $conn->prepare($query_alerta);
            $stmt_alerta->execute([$orden_id, $estacion['estacion_id'], $tipo_alerta, $dias_diferencia, $mensaje]);
        }
    }
}

function obtenerOrdenesActivas($conn) {
    $query = "SELECT * FROM vista_ordenes_objetivo ORDER BY fecha_objetivo ASC";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function obtenerDetalleOrden($conn, $orden_id) {
    // Primero actualizar porcentajes
    actualizarPorcentajesEnProceso($conn, $orden_id);
    
    $query_orden = "SELECT o.*, e.nombre_equipo, u.nombre as creado_por
                    FROM ordenes o
                    JOIN equipos e ON o.equipo_id = e.id
                    JOIN usuarios u ON o.usuario_creacion = u.id
                    WHERE o.id = ?";
    $stmt_orden = $conn->prepare($query_orden);
    $stmt_orden->execute([$orden_id]);
    $orden = $stmt_orden->fetch(PDO::FETCH_ASSOC);
    
    if (!$orden) return null;
    
    $query_progreso = "SELECT op.*, e.nombre_estacion, e.color_hex,
                              u.nombre as actualizado_por
                       FROM orden_progreso op
                       JOIN estaciones e ON op.estacion_id = e.id
                       LEFT JOIN usuarios u ON op.usuario_actualizacion = u.id
                       WHERE op.orden_id = ?
                       ORDER BY e.nombre_estacion";
    $stmt_progreso = $conn->prepare($query_progreso);
    $stmt_progreso->execute([$orden_id]);
    $progreso = $stmt_progreso->fetchAll(PDO::FETCH_ASSOC);
    
    return [
        'orden' => $orden,
        'progreso' => $progreso
    ];
}

function formatearFecha($fecha, $formato = 'd/m/Y') {
    if (!$fecha) return '';
    return (new DateTime($fecha))->format($formato);
}

function obtenerEstadisticasObjetivos($conn) {
    $query = "SELECT 
                COUNT(*) as total_ordenes,
                SUM(CASE WHEN estado_objetivo = 'EN_TIEMPO' THEN 1 ELSE 0 END) as en_tiempo,
                SUM(CASE WHEN estado_objetivo = 'EN_RIESGO' THEN 1 ELSE 0 END) as en_riesgo,
                AVG(margen_dias) as margen_promedio
              FROM vista_ordenes_objetivo";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function obtenerAlertasActivas($conn) {
    $query = "SELECT a.*, o.numero_orden, e.nombre_estacion
              FROM alertas a
              JOIN ordenes o ON a.orden_id = o.id
              JOIN estaciones e ON a.estacion_id = e.id
              WHERE a.leida = 0
              ORDER BY a.fecha_creacion DESC";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function obtenerEstadoEstacionSimple($estacion, $fecha_objetivo) {
    $objetivo = new DateTime($fecha_objetivo);
    $estado_detalle = [];
    
    if ($estacion['estado'] == 'completada') {
        $fecha_fin_real = new DateTime($estacion['fecha_fin_real']);
        
        if ($fecha_fin_real <= $objetivo) {
            $dias_antes = $objetivo->diff($fecha_fin_real)->days;
            $estado_detalle = [
                'tipo' => 'completada_a_tiempo',
                'mensaje' => $dias_antes > 0 ? "Completada {$dias_antes} días antes del objetivo" : 'Completada a tiempo',
                'color' => 'success',
                'dias_diferencia' => 0
            ];
        } else {
            $dias_atraso = $fecha_fin_real->diff($objetivo)->days;
            $estado_detalle = [
                'tipo' => 'completada_tardio',
                'mensaje' => "Completada {$dias_atraso} días después del objetivo",
                'color' => 'danger',
                'dias_diferencia' => $dias_atraso
            ];
        }
        
    } elseif ($estacion['estado'] == 'en_proceso' && $estacion['fecha_inicio_real']) {
        $fecha_inicio_real = new DateTime($estacion['fecha_inicio_real']);
        $fecha_fin_esperada = clone $fecha_inicio_real;
        $fecha_fin_esperada->add(new DateInterval('P' . ($estacion['dias_estimados'] - 1) . 'D'));
        
        // Obtener información de atraso interno
        $info_atraso = obtenerInfoAtraso($estacion);
        
        if ($fecha_fin_esperada <= $objetivo) {
            $estado_detalle = [
                'tipo' => 'en_proceso_a_tiempo',
                'mensaje' => 'En proceso - cumplirá objetivo',
                'color' => 'warning',
                'dias_diferencia' => 0,
                'info_atraso' => $info_atraso
            ];
        } else {
            $dias_atraso_objetivo = $fecha_fin_esperada->diff($objetivo)->days;
            $estado_detalle = [
                'tipo' => 'en_proceso_tardio',
                'mensaje' => "En proceso - {$dias_atraso_objetivo} días de retraso vs objetivo",
                'color' => 'danger',
                'dias_diferencia' => $dias_atraso_objetivo,
                'info_atraso' => $info_atraso
            ];
        }
        
    } elseif ($estacion['estado'] == 'pendiente') {
        $fecha_fin_planificada = new DateTime($estacion['fecha_fin_planificada']);
        
        if ($fecha_fin_planificada <= $objetivo) {
            $estado_detalle = [
                'tipo' => 'pendiente_a_tiempo',
                'mensaje' => 'Pendiente - cumplirá objetivo si inicia según plan',
                'color' => 'secondary',
                'dias_diferencia' => 0
            ];
        } else {
            $dias_atraso = $fecha_fin_planificada->diff($objetivo)->days;
            $estado_detalle = [
                'tipo' => 'pendiente_riesgo',
                'mensaje' => "Pendiente - riesgo de {$dias_atraso} días de atraso",
                'color' => 'warning',
                'dias_diferencia' => $dias_atraso
            ];
        }
    }
    
    return $estado_detalle;
}
// NUEVA FUNCIÓN: Calcular estado general de la orden vs objetivo (simplificado)
function calcularEstadoOrdenVsObjetivoSimple($orden, $progreso) {
    $fecha_objetivo = new DateTime($orden['fecha_objetivo']);
    
    // Encontrar la fecha de finalización más tardía
    $fecha_fin_maxima = null;
    
    foreach ($progreso as $estacion) {
        $fecha_fin = null;
        
        if ($estacion['fecha_fin_real']) {
            // Ya completada
            $fecha_fin = new DateTime($estacion['fecha_fin_real']);
        } elseif ($estacion['estado'] == 'en_proceso' && $estacion['fecha_inicio_real']) {
            // En proceso: calcular fin esperado
            $fecha_inicio_real = new DateTime($estacion['fecha_inicio_real']);
            $fecha_fin = clone $fecha_inicio_real;
            $fecha_fin->add(new DateInterval('P' . $estacion['dias_estimados'] . 'D'));
        } else {
            // Pendiente: usar fecha planificada
            $fecha_fin = new DateTime($estacion['fecha_fin_planificada']);
        }
        
        if (!$fecha_fin_maxima || $fecha_fin > $fecha_fin_maxima) {
            $fecha_fin_maxima = $fecha_fin;
        }
    }
    
    if (!$fecha_fin_maxima) {
        return [
            'estado' => 'sin_datos',
            'mensaje' => 'Sin datos suficientes',
            'margen_dias' => null
        ];
    }
    
    $margen_dias = $fecha_objetivo->diff($fecha_fin_maxima)->days;
    if ($fecha_fin_maxima > $fecha_objetivo) {
        $margen_dias = -$margen_dias;
    }
    
    if ($margen_dias >= 0) {
        return [
            'estado' => 'en_tiempo',
            'mensaje' => "En tiempo - {$margen_dias} días de margen",
            'margen_dias' => $margen_dias
        ];
    } else {
        return [
            'estado' => 'en_riesgo',
            'mensaje' => "En riesgo - " . abs($margen_dias) . " días de atraso proyectado",
            'margen_dias' => $margen_dias
        ];
    }
}
function actualizarTodosLosPorcentajes($conn) {
    // Obtener todas las órdenes activas con estaciones en proceso
    $query = "SELECT DISTINCT orden_id FROM orden_progreso WHERE estado = 'en_proceso'";
    $stmt = $conn->prepare($query);
    $stmt->execute();
    $ordenes = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    foreach ($ordenes as $orden_id) {
        actualizarPorcentajesEnProceso($conn, $orden_id);
    }
}
// NUEVA FUNCIÓN: Actualizar fecha de inicio de orden
function actualizarFechaInicioOrden($conn, $orden_id, $nueva_fecha_inicio) {
    try {
        $conn->beginTransaction();
        
        // Validar que la nueva fecha no sea posterior al objetivo
        $query_objetivo = "SELECT fecha_objetivo FROM ordenes WHERE id = ?";
        $stmt_objetivo = $conn->prepare($query_objetivo);
        $stmt_objetivo->execute([$orden_id]);
        $fecha_objetivo = $stmt_objetivo->fetchColumn();
        
        if ($nueva_fecha_inicio >= $fecha_objetivo) {
            throw new Exception('La fecha de inicio no puede ser igual o posterior a la fecha objetivo');
        }
        
        // Actualizar fecha de inicio de usuario en la orden
        $query_orden = "UPDATE ordenes SET fecha_inicio_usuario = ? WHERE id = ?";
        $stmt_orden = $conn->prepare($query_orden);
        $stmt_orden->execute([$nueva_fecha_inicio, $orden_id]);
        
        // Recalcular todas las estaciones para que inicien desde la nueva fecha
        $query_estaciones = "UPDATE orden_progreso op
                            JOIN equipo_estaciones ee ON ee.estacion_id = op.estacion_id
                            JOIN ordenes o ON o.equipo_id = ee.equipo_id
                            SET op.fecha_inicio_planificada = ?,
                                op.fecha_fin_planificada = DATE_ADD(?, INTERVAL ee.dias_estimados DAY)
                            WHERE op.orden_id = ? AND o.id = ?";
        $stmt_estaciones = $conn->prepare($query_estaciones);
        $stmt_estaciones->execute([$nueva_fecha_inicio, $nueva_fecha_inicio, $orden_id, $orden_id]);
        
        // Regenerar alertas
        generarAlertasObjetivo($conn, $orden_id);
        
        $conn->commit();
        return ['success' => true];
        
    } catch (Exception $e) {
        $conn->rollBack();
        return ['success' => false, 'error' => $e->getMessage()];
    }
}
?>