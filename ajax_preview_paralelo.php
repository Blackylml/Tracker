<?php
require_once 'config.php';
verificarLogin();

header('Content-Type: application/json');

if ($_POST) {
    $equipo_id = $_POST['equipo_id'] ?? '';
    $fecha_objetivo = $_POST['fecha_objetivo'] ?? '';
    $fecha_inicio_usuario = $_POST['fecha_inicio_usuario'] ?? null;
    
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
        
        // Validar fecha de inicio vs objetivo
        if ($fecha_inicio_usuario && $fecha_inicio_usuario >= $fecha_objetivo) {
            echo json_encode(['success' => false, 'message' => 'La fecha de inicio no puede ser igual o posterior a la fecha objetivo']);
            exit;
        }
        
        // Calcular fechas paralelas
        $calculo = calcularFechasParalelas($fecha_objetivo, $estaciones, $fecha_inicio_usuario);
        
        // Determinar fecha de inicio efectiva
        $fecha_inicio_efectiva = $fecha_inicio_usuario ?: $calculo['fecha_inicio_calculada'];
        
        // Encontrar duración máxima (estación cuello de botella)
        $duracion_maxima = max(array_column($estaciones, 'dias_estimados'));
        
        // Calcular margen general (usando la estación más lenta)
        $fecha_obj = new DateTime($fecha_objetivo);
        $fecha_fin_maxima = new DateTime($fecha_inicio_efectiva);
        $fecha_fin_maxima->add(new DateInterval('P' . $duracion_maxima . 'D'));
        
        $margen_dias = $fecha_obj->diff($fecha_fin_maxima)->days;
        if ($fecha_fin_maxima > $fecha_obj) {
            $margen_dias = -$margen_dias;
        }
        
        // Verificar qué estaciones tendrán atraso
        $estaciones_con_estado = [];
        foreach ($calculo['progreso'] as $progreso) {
            $fecha_fin_estacion = new DateTime($progreso['fecha_fin_planificada']);
            $tiene_atraso = $fecha_fin_estacion > $fecha_obj;
            $dias_atraso = 0;
            
            if ($tiene_atraso) {
                $dias_atraso = $fecha_fin_estacion->diff($fecha_obj)->days;
            }
            
            $estaciones_con_estado[] = array_merge($progreso, [
                'tiene_atraso' => $tiene_atraso,
                'dias_atraso' => $dias_atraso
            ]);
        }
        
        echo json_encode([
            'success' => true,
            'estaciones' => $estaciones_con_estado,
            'fecha_objetivo' => $fecha_objetivo,
            'fecha_inicio_calculada' => $calculo['fecha_inicio_calculada'],
            'fecha_inicio_usuario' => $fecha_inicio_usuario,
            'fecha_inicio_efectiva' => $fecha_inicio_efectiva,
            'duracion_maxima' => $duracion_maxima,
            'margen_dias' => $margen_dias,
            'cumple_objetivo' => $margen_dias >= 0,
            'fecha_fin_maxima' => $fecha_fin_maxima->format('Y-m-d')
        ]);
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Método no permitido']);
}
?>