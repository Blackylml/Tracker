<?php
require_once 'config.php';
verificarLogin();

header('Content-Type: application/json');

if ($_POST) {
    $equipo_id = $_POST['equipo_id'] ?? '';
    $fecha_objetivo = $_POST['fecha_objetivo'] ?? '';
    
    if (!$equipo_id || !$fecha_objetivo) {
        echo json_encode(['success' => false, 'message' => 'Faltan parámetros']);
        exit;
    }
    
    try {
        $database = new Database();
        $conn = $database->getConnection();
        
        // Obtener estaciones del equipo
        $estaciones = obtenerEstacionesEquipo($conn, $equipo_id);
        
        if (empty($estaciones)) {
            echo json_encode(['success' => false, 'message' => 'No hay estaciones configuradas para este equipo']);
            exit;
        }
        
        // Calcular fechas desde objetivo
        $fechas_calculadas = calcularFechasDesdeObjetivo($fecha_objetivo, $estaciones);
        $fecha_inicio_calculada = reset($fechas_calculadas)['fecha_inicio_planificada'];
        $total_dias = array_sum(array_column($estaciones, 'dias_estimados'));
        
        // Calcular estadísticas
        $hoy = new DateTime();
        $objetivo = new DateTime($fecha_objetivo);
        $inicio_calculado = new DateTime($fecha_inicio_calculada);
        
        $dias_disponibles = $hoy->diff($objetivo)->days;
        $margen_dias = $dias_disponibles - $total_dias;
        $inicio_en_pasado = $inicio_calculado < $hoy;
        
        echo json_encode([
            'success' => true,
            'estaciones' => $fechas_calculadas,
            'fecha_objetivo' => $fecha_objetivo,
            'fecha_inicio_calculada' => $fecha_inicio_calculada,
            'total_dias' => $total_dias,
            'dias_disponibles' => $dias_disponibles,
            'margen_dias' => $margen_dias,
            'inicio_en_pasado' => $inicio_en_pasado,
            'factible' => !$inicio_en_pasado && $margen_dias >= 0
        ]);
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
}
?>