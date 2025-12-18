<?php
/**
 * SCRIPT PARA ACTUALIZAR PORCENTAJES EXISTENTES
 * Ejecutar UNA SOLA VEZ después de actualizar config.php
 */

require_once 'config.php';
verificarRol(['admin', 'operaciones']);

$database = new Database();
$conn = $database->getConnection();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Actualizar Porcentajes</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container mt-4">
        <div class="card">
            <div class="card-header bg-primary text-white">
                <h3 class="mb-0">🔄 Actualización de Porcentajes de Progreso</h3>
            </div>
            <div class="card-body">
                
                <?php
                try {
                    // Obtener estaciones en proceso
                    $query = "SELECT op.id, op.fecha_inicio_real, op.dias_estimados, op.progreso_porcentaje,
                                     o.numero_orden, e.nombre_estacion
                              FROM orden_progreso op
                              JOIN ordenes o ON op.orden_id = o.id
                              JOIN estaciones e ON op.estacion_id = e.id
                              WHERE op.estado = 'en_proceso' 
                              AND op.fecha_inicio_real IS NOT NULL
                              AND o.estado = 'activa'
                              ORDER BY o.numero_orden, e.nombre_estacion";
                    
                    $stmt = $conn->prepare($query);
                    $stmt->execute();
                    $estaciones = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    echo "<div class='alert alert-info'>";
                    echo "<strong>📋 Encontradas " . count($estaciones) . " estaciones en proceso</strong>";
                    echo "</div>";
                    
                    if (empty($estaciones)) {
                        echo "<div class='alert alert-warning'>No hay estaciones en proceso para actualizar</div>";
                    } else {
                        $fecha_actual = new DateTime();
                        $actualizadas = 0;
                        
                        echo "<div class='table-responsive'>";
                        echo "<table class='table table-striped'>";
                        echo "<thead class='table-dark'>";
                        echo "<tr><th>Orden</th><th>Estación</th><th>Inicio Real</th><th>Días</th><th>% Anterior</th><th>% Nuevo</th><th>Estado</th></tr>";
                        echo "</thead><tbody>";
                        
                        foreach ($estaciones as $estacion) {
                            $fecha_inicio = new DateTime($estacion['fecha_inicio_real']);
                            $dias_transcurridos = $fecha_inicio->diff($fecha_actual)->days + 1;
                            
                            // PROGRESO MÁXIMO 100%
                            $porcentaje_anterior = $estacion['progreso_porcentaje'];
                            $porcentaje_nuevo = min(100, round(($dias_transcurridos / $estacion['dias_estimados']) * 100));
                            
                            // Actualizar en base de datos
                            $query_update = "UPDATE orden_progreso SET progreso_porcentaje = ? WHERE id = ?";
                            $stmt_update = $conn->prepare($query_update);
                            $stmt_update->execute([$porcentaje_nuevo, $estacion['id']]);
                            
                            // Calcular estado de atraso
                            $estado_texto = "";
                            $clase_fila = "";
                            
                            if ($dias_transcurridos > $estacion['dias_estimados']) {
                                $dias_atraso = $dias_transcurridos - $estacion['dias_estimados'];
                                $estado_texto = "<span class='badge bg-danger'>{$dias_atraso} día" . ($dias_atraso > 1 ? 's' : '') . " de atraso</span>";
                                $clase_fila = "table-warning";
                            } else {
                                $dias_restantes = $estacion['dias_estimados'] - $dias_transcurridos;
                                if ($dias_restantes > 0) {
                                    $estado_texto = "<span class='badge bg-success'>{$dias_restantes} día" . ($dias_restantes > 1 ? 's' : '') . " restante" . ($dias_restantes > 1 ? 's' : '') . "</span>";
                                } else {
                                    $estado_texto = "<span class='badge bg-warning'>Último día</span>";
                                }
                                $clase_fila = "";
                            }
                            
                            echo "<tr class='{$clase_fila}'>";
                            echo "<td><strong>{$estacion['numero_orden']}</strong></td>";
                            echo "<td>{$estacion['nombre_estacion']}</td>";
                            echo "<td>{$estacion['fecha_inicio_real']}</td>";
                            echo "<td>{$dias_transcurridos} / {$estacion['dias_estimados']}</td>";
                            echo "<td><span class='badge bg-secondary'>{$porcentaje_anterior}%</span></td>";
                            echo "<td><span class='badge bg-primary'>{$porcentaje_nuevo}%</span></td>";
                            echo "<td>{$estado_texto}</td>";
                            echo "</tr>";
                            
                            $actualizadas++;
                        }
                        
                        echo "</tbody></table>";
                        echo "</div>";
                        
                        echo "<div class='alert alert-success mt-3'>";
                        echo "<h5>✅ Actualización Completada</h5>";
                        echo "<p><strong>{$actualizadas} estaciones</strong> han sido actualizadas.</p>";
                        echo "<p><strong>Cambios aplicados:</strong></p>";
                        echo "<ul>";
                        echo "<li>✅ Progreso máximo limitado a <strong>100%</strong></li>";
                        echo "<li>✅ Atrasos se muestran por separado como <strong>'X días de atraso'</strong></li>";
                        echo "<li>✅ Cálculos basados en fecha actual del sistema</li>";
                        echo "</ul>";
                        echo "</div>";
                    }
                    
                } catch (Exception $e) {
                    echo "<div class='alert alert-danger'>";
                    echo "<h5>❌ Error durante la actualización</h5>";
                    echo "<p>" . htmlspecialchars($e->getMessage()) . "</p>";
                    echo "</div>";
                }
                ?>
                
                <div class="text-center mt-4">
                    <a href="index.php" class="btn btn-primary me-2">
                        <i class="fas fa-home"></i> Ir al Dashboard
                    </a>
                    <a href="detalle_orden.php?id=1" class="btn btn-outline-primary">
                        <i class="fas fa-eye"></i> Ver Orden de Prueba
                    </a>
                </div>
                
                <div class="alert alert-warning mt-3">
                    <strong>⚠️ Importante:</strong> Este script debe ejecutarse solo UNA VEZ. 
                    Las futuras actualizaciones se harán automáticamente.
                </div>
                
            </div>
        </div>
    </div>
</body>
</html>