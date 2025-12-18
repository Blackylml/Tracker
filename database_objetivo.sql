-- Base de datos Timeline con Objetivo - Desde cero
CREATE DATABASE IF NOT EXISTS timeline_objetivo;
USE timeline_objetivo;

-- Tabla de usuarios
CREATE TABLE usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    usuario VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    nombre VARCHAR(100) NOT NULL,
    rol ENUM('admin', 'operaciones', 'visualizacion') DEFAULT 'visualizacion',
    activo BOOLEAN DEFAULT TRUE,
    fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Tabla de estaciones de trabajo
CREATE TABLE estaciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre_estacion VARCHAR(100) NOT NULL,
    color_hex VARCHAR(7) DEFAULT '#007bff',
    activo BOOLEAN DEFAULT TRUE,
    fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Tabla de equipos/partes
CREATE TABLE equipos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    codigo_equipo VARCHAR(50) UNIQUE NOT NULL,
    nombre_equipo VARCHAR(100) NOT NULL,
    descripcion TEXT,
    activo BOOLEAN DEFAULT TRUE,
    fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Configuración de estaciones por equipo
CREATE TABLE equipo_estaciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    equipo_id INT NOT NULL,
    estacion_id INT NOT NULL,
    dias_estimados INT NOT NULL,
    orden_secuencia INT NOT NULL,
    FOREIGN KEY (equipo_id) REFERENCES equipos(id) ON DELETE CASCADE,
    FOREIGN KEY (estacion_id) REFERENCES estaciones(id) ON DELETE CASCADE,
    UNIQUE KEY unique_equipo_estacion (equipo_id, estacion_id),
    UNIQUE KEY unique_equipo_orden (equipo_id, orden_secuencia)
);

-- Tabla principal de órdenes CON OBJETIVO
CREATE TABLE ordenes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    numero_orden VARCHAR(50) UNIQUE NOT NULL,
    equipo_id INT NOT NULL,
    fecha_objetivo DATE NOT NULL COMMENT 'Fecha ABSOLUTA de entrega',
    fecha_inicio_calculada DATE NOT NULL COMMENT 'Cuándo debe iniciar para cumplir objetivo',
    estado ENUM('activa', 'completada', 'cancelada') DEFAULT 'activa',
    usuario_creacion INT NOT NULL,
    fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    fecha_actualizacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (equipo_id) REFERENCES equipos(id),
    FOREIGN KEY (usuario_creacion) REFERENCES usuarios(id),
    INDEX idx_fecha_objetivo (fecha_objetivo),
    INDEX idx_estado (estado)
);

-- Progreso de estaciones por orden
CREATE TABLE orden_progreso (
    id INT AUTO_INCREMENT PRIMARY KEY,
    orden_id INT NOT NULL,
    estacion_id INT NOT NULL,
    orden_secuencia INT NOT NULL,
    dias_estimados INT NOT NULL,
    
    -- Fechas planificadas (desde objetivo)
    fecha_inicio_planificada DATE NOT NULL,
    fecha_fin_planificada DATE NOT NULL,
    
    -- Fechas reales
    fecha_inicio_real DATE NULL,
    fecha_fin_real DATE NULL,
    dias_reales INT NULL,
    
    -- Estado
    estado ENUM('pendiente', 'en_proceso', 'completada') DEFAULT 'pendiente',
    progreso_porcentaje INT DEFAULT 0,
    
    -- Tracking
    notas TEXT,
    usuario_actualizacion INT NULL,
    fecha_actualizacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (orden_id) REFERENCES ordenes(id) ON DELETE CASCADE,
    FOREIGN KEY (estacion_id) REFERENCES estaciones(id),
    FOREIGN KEY (usuario_actualizacion) REFERENCES usuarios(id),
    UNIQUE KEY unique_orden_estacion (orden_id, estacion_id),
    INDEX idx_estado (estado),
    INDEX idx_fechas (fecha_inicio_real, fecha_fin_real)
);

-- Sistema de alertas
CREATE TABLE alertas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    orden_id INT NOT NULL,
    estacion_id INT NOT NULL,
    tipo_alerta ENUM('atraso_objetivo', 'inicio_tardio', 'riesgo_objetivo') NOT NULL,
    mensaje TEXT NOT NULL,
    dias_diferencia INT DEFAULT 0,
    leida BOOLEAN DEFAULT FALSE,
    fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (orden_id) REFERENCES ordenes(id) ON DELETE CASCADE,
    FOREIGN KEY (estacion_id) REFERENCES estaciones(id),
    INDEX idx_leida (leida),
    INDEX idx_tipo (tipo_alerta)
);

-- Datos iniciales
INSERT INTO usuarios (usuario, password, nombre, rol) VALUES 
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Administrador', 'admin'),
('operador', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Operador', 'operaciones');

INSERT INTO estaciones (nombre_estacion, color_hex) VALUES 
('Diseño', '#007bff'),
('Fabricación', '#28a745'),
('Ensamble', '#ffc107'),
('Pruebas', '#dc3545'),
('Empaque', '#6f42c1');

INSERT INTO equipos (codigo_equipo, nombre_equipo, descripcion) VALUES 
('EQ-001', 'Equipo Tipo A', 'Descripción del equipo tipo A'),
('EQ-002', 'Equipo Tipo B', 'Descripción del equipo tipo B');

-- Configuración ejemplo para EQ-001
INSERT INTO equipo_estaciones (equipo_id, estacion_id, dias_estimados, orden_secuencia) VALUES 
(1, 1, 3, 1), -- Diseño: 3 días
(1, 2, 5, 2), -- Fabricación: 5 días  
(1, 3, 2, 3), -- Ensamble: 2 días
(1, 4, 1, 4), -- Pruebas: 1 día
(1, 5, 1, 5); -- Empaque: 1 día

-- Configuración ejemplo para EQ-002
INSERT INTO equipo_estaciones (equipo_id, estacion_id, dias_estimados, orden_secuencia) VALUES 
(2, 1, 2, 1), -- Diseño: 2 días
(2, 2, 7, 2), -- Fabricación: 7 días
(2, 3, 3, 3), -- Ensamble: 3 días
(2, 4, 2, 4); -- Pruebas: 2 días

-- Vista para análisis de cumplimiento de objetivos
CREATE VIEW vista_ordenes_objetivo AS
SELECT 
    o.id,
    o.numero_orden,
    o.fecha_objetivo,
    o.fecha_inicio_calculada,
    e.nombre_equipo,
    o.estado,
    
    -- Progreso
    (SELECT COUNT(*) FROM orden_progreso op WHERE op.orden_id = o.id AND op.estado = 'completada') as estaciones_completadas,
    (SELECT COUNT(*) FROM orden_progreso op WHERE op.orden_id = o.id) as total_estaciones,
    
    -- Proyección de finalización
    (SELECT MAX(op.fecha_fin_planificada) FROM orden_progreso op WHERE op.orden_id = o.id) as fecha_fin_proyectada,
    
    -- Estado vs objetivo
    CASE 
        WHEN (SELECT MAX(COALESCE(op.fecha_fin_real, op.fecha_fin_planificada)) FROM orden_progreso op WHERE op.orden_id = o.id) <= o.fecha_objetivo 
        THEN 'EN_TIEMPO'
        ELSE 'EN_RIESGO'
    END as estado_objetivo,
    
    -- Margen en días
    DATEDIFF(o.fecha_objetivo, (SELECT MAX(COALESCE(op.fecha_fin_real, op.fecha_fin_planificada)) FROM orden_progreso op WHERE op.orden_id = o.id)) as margen_dias,
    
    -- Alertas activas
    (SELECT COUNT(*) FROM alertas a WHERE a.orden_id = o.id AND a.leida = 0) as alertas_activas
    
FROM ordenes o
JOIN equipos e ON o.equipo_id = e.id
WHERE o.estado = 'activa';

-- Procedimiento para recalcular fechas desde objetivo
DELIMITER //
CREATE PROCEDURE RecalcularDesdeObjetivo(IN orden_id INT)
BEGIN
    DECLARE fecha_obj DATE;
    DECLARE equipo_id_var INT;
    DECLARE done INT DEFAULT FALSE;
    DECLARE cur_estacion_id INT;
    DECLARE cur_dias_estimados INT;
    DECLARE cur_orden_secuencia INT;
    DECLARE fecha_fin_cursor DATE;
    DECLARE fecha_inicio_cursor DATE;
    
    -- Cursor para estaciones en orden reverso
    DECLARE cur CURSOR FOR 
        SELECT ee.estacion_id, ee.dias_estimados, ee.orden_secuencia
        FROM equipo_estaciones ee
        JOIN ordenes o ON o.equipo_id = ee.equipo_id
        WHERE o.id = orden_id
        ORDER BY ee.orden_secuencia DESC;
    
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;
    
    -- Obtener datos de la orden
    SELECT fecha_objetivo, equipo_id INTO fecha_obj, equipo_id_var
    FROM ordenes WHERE id = orden_id;
    
    SET fecha_fin_cursor = fecha_obj;
    
    -- Procesar estaciones desde la última hacia la primera
    OPEN cur;
    read_loop: LOOP
        FETCH cur INTO cur_estacion_id, cur_dias_estimados, cur_orden_secuencia;
        IF done THEN
            LEAVE read_loop;
        END IF;
        
        -- Calcular fecha inicio restando días (simplificado, sin días hábiles por rendimiento)
        SET fecha_inicio_cursor = DATE_SUB(fecha_fin_cursor, INTERVAL (cur_dias_estimados - 1) DAY);
        
        -- Actualizar o insertar progreso
        INSERT INTO orden_progreso (orden_id, estacion_id, orden_secuencia, dias_estimados, fecha_inicio_planificada, fecha_fin_planificada, estado)
        VALUES (orden_id, cur_estacion_id, cur_orden_secuencia, cur_dias_estimados, fecha_inicio_cursor, fecha_fin_cursor, 'pendiente')
        ON DUPLICATE KEY UPDATE
            fecha_inicio_planificada = fecha_inicio_cursor,
            fecha_fin_planificada = fecha_fin_cursor,
            dias_estimados = cur_dias_estimados,
            orden_secuencia = cur_orden_secuencia;
        
        -- Mover cursor hacia atrás
        SET fecha_fin_cursor = DATE_SUB(fecha_inicio_cursor, INTERVAL 1 DAY);
    END LOOP;
    CLOSE cur;
    
    -- Actualizar fecha de inicio calculada de la orden
    UPDATE ordenes 
    SET fecha_inicio_calculada = (
        SELECT MIN(fecha_inicio_planificada) 
        FROM orden_progreso 
        WHERE orden_id = orden_id
    )
    WHERE id = orden_id;
    
END//
DELIMITER ;

-- Función para obtener estado de salud de objetivo
DELIMITER //
CREATE FUNCTION EstadoSaludObjetivo(orden_id INT) RETURNS VARCHAR(20)
READS SQL DATA
DETERMINISTIC
BEGIN
    DECLARE dias_margen INT;
    DECLARE estado_resultado VARCHAR(20);
    
    SELECT DATEDIFF(fecha_objetivo, (
        SELECT MAX(COALESCE(fecha_fin_real, fecha_fin_planificada)) 
        FROM orden_progreso 
        WHERE orden_progreso.orden_id = orden_id
    )) INTO dias_margen
    FROM ordenes 
    WHERE id = orden_id;
    
    IF dias_margen IS NULL THEN
        SET estado_resultado = 'SIN_DATOS';
    ELSEIF dias_margen < 0 THEN
        SET estado_resultado = 'CRITICO';
    ELSEIF dias_margen <= 3 THEN
        SET estado_resultado = 'ALERTA';
    ELSE
        SET estado_resultado = 'BUENO';
    END IF;
    
    RETURN estado_resultado;
END//
DELIMITER ;