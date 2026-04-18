<?php
// api/reportes.php - VERSIÓN MEJORADA
session_start();
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST");
header("Access-Control-Allow-Headers: Content-Type");

require_once '../config/database.php';

 $database = new Database();
 $db = $database->getConnection();
 $method = $_SERVER['REQUEST_METHOD'];

// Verificar autenticación
function verificarAutenticacion() {
    if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode([
            "success" => false,
            "message" => "No autenticado"
        ]);
        exit();
    }
    return $_SESSION['user_id'];
}

// Verificar que sea admin
function verificarAdmin($rol) {
    if ($rol !== 'admin') {
        http_response_code(403);
        echo json_encode(["success" => false, "message" => "Solo administradores"]);
        exit();
    }
}

// Obtener reporte semanal de trabajadores mejorado
function getWeeklyReport($db, $fecha_inicio, $fecha_fin, $worker_id = null) {
    $report = [];
    
    // Construir query base
    $query = "SELECT 
                u.id as worker_id,
                u.nombre as worker_name,
                c.valor_hora,
                COALESCE(SUM(r.minutos_trabajados), 0) as total_minutos,
                COALESCE(SUM(r.minutos_almuerzo), 0) as total_minutos_almuerzo,
                (SELECT SUM(monto) FROM extras_pagos 
                 WHERE trabajador_id = u.id 
                 AND fecha BETWEEN :fecha_inicio AND :fecha_fin) as total_extras
              FROM usuarios u 
              LEFT JOIN configuraciones_trabajo c ON u.id = c.usuario_id 
              LEFT JOIN registros_trabajo r ON u.id = r.usuario_id 
                AND r.fecha BETWEEN :fecha_inicio2 AND :fecha_fin2
                AND r.estado = 'completado'
              WHERE u.rol = 'trabajador' AND u.activo = 1";
    
    // Filtrar por trabajador específico si se proporciona
    if ($worker_id) {
        $query .= " AND u.id = :worker_id";
    }
    
    $query .= " GROUP BY u.id, u.nombre, c.valor_hora
                ORDER BY u.nombre";
    
    $stmt = $db->prepare($query);
    $stmt->bindParam(':fecha_inicio', $fecha_inicio);
    $stmt->bindParam(':fecha_fin', $fecha_fin);
    $stmt->bindParam(':fecha_inicio2', $fecha_inicio);
    $stmt->bindParam(':fecha_fin2', $fecha_fin);
    
    if ($worker_id) {
        $stmt->bindParam(':worker_id', $worker_id);
    }
    
    $stmt->execute();
    $result = $stmt->fetchAll();
    
    // Calcular montos
    foreach ($result as &$row) {
        $horas_trabajadas = $row['total_minutos'] / 60;
        $valor_hora = $row['valor_hora'] ?: 25.00; // Valor por defecto
        
        $row['horas_trabajadas'] = round($horas_trabajadas, 2);
        $row['horas_almuerzo'] = round($row['total_minutos_almuerzo'] / 60, 2);
        $row['salario_base'] = round($horas_trabajadas * $valor_hora, 2);
        $row['extras'] = $row['total_extras'] ?: 0;
        $row['total_pagar'] = round($row['salario_base'] + $row['extras'], 2);
    }
    
    return $result;
}

// Agregar extra a trabajador
function addExtraToWorker($db, $data) {
    try {
        $query = "INSERT INTO extras_pagos 
                  (trabajador_id, monto, descripcion, fecha, creado_por, creado_en) 
                  VALUES (:trabajador_id, :monto, :descripcion, :fecha, :creado_por, NOW())";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':trabajador_id', $data['trabajador_id']);
        $stmt->bindParam(':monto', $data['monto']);
        $stmt->bindParam(':descripcion', $data['descripcion']);
        $stmt->bindParam(':fecha', $data['fecha']);
        $stmt->bindParam(':creado_por', $data['creado_por']);
        
        if ($stmt->execute()) {
            return [
                'success' => true,
                'message' => 'Extra agregado correctamente',
                'id' => $db->lastInsertId()
            ];
        } else {
            return [
                'success' => false,
                'message' => 'Error al agregar extra'
            ];
        }
    } catch (Exception $e) {
        return [
            'success' => false,
            'message' => $e->getMessage()
        ];
    }
}

// Obtener extras de un trabajador
function getWorkerExtras($db, $worker_id, $fecha_inicio = null, $fecha_fin = null) {
    $query = "SELECT ep.*, u.nombre as creador_nombre 
              FROM extras_pagos ep
              LEFT JOIN usuarios u ON ep.creado_por = u.id
              WHERE ep.trabajador_id = :worker_id";
    
    if ($fecha_inicio && $fecha_fin) {
        $query .= " AND ep.fecha BETWEEN :fecha_inicio AND :fecha_fin";
    }
    
    $query .= " ORDER BY ep.fecha DESC, ep.creado_en DESC";
    
    $stmt = $db->prepare($query);
    $stmt->bindParam(':worker_id', $worker_id);
    
    if ($fecha_inicio && $fecha_fin) {
        $stmt->bindParam(':fecha_inicio', $fecha_inicio);
        $stmt->bindParam(':fecha_fin', $fecha_fin);
    }
    
    $stmt->execute();
    return $stmt->fetchAll();
}

// Obtener reporte diario mejorado
function getDailyReport($db, $fecha, $worker_id = null) {
    $report = [];
    
    // Construir query base
    $query = "SELECT 
                u.id as worker_id,
                u.nombre as worker_name,
                c.valor_hora,
                r.fecha,
                r.minutos_trabajados,
                r.minutos_almuerzo,
                r.hora_inicio,
                r.hora_fin,
                (SELECT SUM(monto) FROM extras_pagos 
                 WHERE trabajador_id = u.id 
                 AND fecha = :fecha) as total_extras
              FROM usuarios u 
              LEFT JOIN configuraciones_trabajo c ON u.id = c.usuario_id 
              LEFT JOIN registros_trabajo r ON u.id = r.usuario_id 
                AND r.fecha = :fecha
                AND r.estado = 'completado'
              WHERE u.rol = 'trabajador' AND u.activo = 1";
    
    // Filtrar por trabajador específico si se proporciona
    if ($worker_id) {
        $query .= " AND u.id = :worker_id";
    }
    
    $query .= " ORDER BY u.nombre";
    
    $stmt = $db->prepare($query);
    $stmt->bindParam(':fecha', $fecha);
    
    if ($worker_id) {
        $stmt->bindParam(':worker_id', $worker_id);
    }
    
    $stmt->execute();
    $result = $stmt->fetchAll();
    
    // Calcular montos
    foreach ($result as &$row) {
        $horas_trabajadas = ($row['minutos_trabajados'] ?: 0) / 60;
        $valor_hora = $row['valor_hora'] ?: 25.00; // Valor por defecto
        
        $row['horas_trabajadas'] = round($horas_trabajadas, 2);
        $row['horas_almuerzo'] = round(($row['minutos_almuerzo'] ?: 0) / 60, 2);
        $row['salario_base'] = round($horas_trabajadas * $valor_hora, 2);
        $row['extras'] = $row['total_extras'] ?: 0;
        $row['total_pagar'] = round($row['salario_base'] + $row['extras'], 2);
    }
    
    return $result;
}

// Manejar solicitudes GET
if ($method == 'GET') {
    $usuario_id = verificarAutenticacion();
    $action = $_GET['action'] ?? '';
    
    // Obtener rol del usuario
    $query = "SELECT rol FROM usuarios WHERE id = :id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':id', $usuario_id);
    $stmt->execute();
    $usuario = $stmt->fetch();
    $rol_usuario = $usuario['rol'];
    
    switch($action) {
        case 'get_weekly_report':
            verificarAdmin($rol_usuario);
            
            $fecha_inicio = $_GET['fecha_inicio'] ?? date('Y-m-d', strtotime('-7 days'));
            $fecha_fin = $_GET['fecha_fin'] ?? date('Y-m-d');
            $worker_id = $_GET['worker_id'] ?? null;
            
            $report = getWeeklyReport($db, $fecha_inicio, $fecha_fin, $worker_id);
            
            echo json_encode([
                "success" => true,
                "report" => $report,
                "periodo" => [
                    "inicio" => $fecha_inicio,
                    "fin" => $fecha_fin
                ]
            ]);
            break;
            
        case 'get_daily_report':
            verificarAdmin($rol_usuario);
            
            $fecha = $_GET['fecha'] ?? date('Y-m-d');
            $worker_id = $_GET['worker_id'] ?? null;
            
            $report = getDailyReport($db, $fecha, $worker_id);
            
            echo json_encode([
                "success" => true,
                "report" => $report,
                "fecha" => $fecha
            ]);
            break;
            
        case 'get_worker_extras':
            verificarAdmin($rol_usuario);
            
            $worker_id = $_GET['worker_id'] ?? 0;
            $fecha_inicio = $_GET['fecha_inicio'] ?? null;
            $fecha_fin = $_GET['fecha_fin'] ?? null;
            
            $extras = getWorkerExtras($db, $worker_id, $fecha_inicio, $fecha_fin);
            
            echo json_encode([
                "success" => true,
                "extras" => $extras
            ]);
            break;
            
        case 'get_all_workers_for_report':
            verificarAdmin($rol_usuario);
            
            $query = "SELECT u.id, u.nombre, u.correo, c.valor_hora 
                      FROM usuarios u 
                      LEFT JOIN configuraciones_trabajo c ON u.id = c.usuario_id 
                      WHERE u.rol = 'trabajador' AND u.activo = 1
                      ORDER BY u.nombre";
            
            $stmt = $db->prepare($query);
            $stmt->execute();
            $workers = $stmt->fetchAll();
            
            echo json_encode([
                "success" => true,
                "workers" => $workers
            ]);
            break;
            
        default:
            echo json_encode(["success" => false, "message" => "Acción no válida"]);
    }
}

// Manejar solicitudes POST
elseif ($method == 'POST') {
    $usuario_id = verificarAutenticacion();
    $data = json_decode(file_get_contents("php://input"), true);
    $action = $data['action'] ?? '';
    
    // Obtener rol del usuario
    $query = "SELECT rol FROM usuarios WHERE id = :id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':id', $usuario_id);
    $stmt->execute();
    $usuario = $stmt->fetch();
    $rol_usuario = $usuario['rol'];
    
    switch($action) {
        case 'add_extra':
            verificarAdmin($rol_usuario);
            
            if (!isset($data['trabajador_id']) || !isset($data['monto'])) {
                echo json_encode(["success" => false, "message" => "Datos incompletos"]);
                break;
            }
            
            $extraData = [
                'trabajador_id' => $data['trabajador_id'],
                'monto' => $data['monto'],
                'descripcion' => $data['descripcion'] ?? 'Extra no especificado',
                'fecha' => $data['fecha'] ?? date('Y-m-d'),
                'creado_por' => $usuario_id
            ];
            
            $result = addExtraToWorker($db, $extraData);
            echo json_encode($result);
            break;
            
        case 'export_weekly_excel':
            verificarAdmin($rol_usuario);
            
            $fecha_inicio = $data['fecha_inicio'] ?? date('Y-m-d', strtotime('-7 days'));
            $fecha_fin = $data['fecha_fin'] ?? date('Y-m-d');
            $worker_id = $data['worker_id'] ?? null;
            $format = $data['format'] ?? 'standard'; // 'standard' o 'detailed'
            
            $report = getWeeklyReport($db, $fecha_inicio, $fecha_fin, $worker_id);
            
            if ($format === 'detailed') {
                // Formato detallado con días separados
                $detailedReport = [];
                
                foreach ($report as $worker) {
                    $workerId = $worker['worker_id'];
                    
                    // Obtener registros diarios para este trabajador
                    $dailyQuery = "SELECT 
                                    r.fecha,
                                    r.minutos_trabajados,
                                    r.minutos_almuerzo,
                                    (SELECT SUM(monto) FROM extras_pagos 
                                     WHERE trabajador_id = :worker_id 
                                     AND fecha = r.fecha) as daily_extras
                                  FROM registros_trabajo r
                                  WHERE r.usuario_id = :worker_id
                                    AND r.fecha BETWEEN :fecha_inicio AND :fecha_fin
                                    AND r.estado = 'completado'
                                  ORDER BY r.fecha";
                    
                    $dailyStmt = $db->prepare($dailyQuery);
                    $dailyStmt->bindParam(':worker_id', $workerId);
                    $dailyStmt->bindParam(':fecha_inicio', $fecha_inicio);
                    $dailyStmt->bindParam(':fecha_fin', $fecha_fin);
                    $dailyStmt->execute();
                    $dailyRecords = $dailyStmt->fetchAll();
                    
                    // Procesar cada día
                    foreach ($dailyRecords as $day) {
                        $horas_trabajadas = ($day['minutos_trabajados'] ?: 0) / 60;
                        $valor_hora = $worker['valor_hora'] ?: 25.00;
                        $horas_almuerzo = ($day['minutos_almuerzo'] ?: 0) / 60;
                        $salario_base = round($horas_trabajadas * $valor_hora, 2);
                        $extras = $day['daily_extras'] ?: 0;
                        
                        $detailedReport[] = [
                            'Trabajador' => $worker['worker_name'],
                            'Fecha' => $day['fecha'],
                            'Horas Trabajadas' => $horas_trabajadas,
                            'Horas Almuerzo' => $horas_almuerzo,
                            'Valor Hora' => $valor_hora,
                            'Salario Base' => $salario_base,
                            'Extras' => $extras,
                            'Total Día' => round($salario_base + $extras, 2)
                        ];
                    }
                }
                
                echo json_encode([
                    "success" => true,
                    "data" => $detailedReport,
                    "filename" => "reporte_semanal_detallado_" . date('Y-m-d') . ".xlsx"
                ]);
            } else {
                // Formato estándar (resumen semanal)
                echo json_encode([
                    "success" => true,
                    "data" => $report,
                    "filename" => "reporte_semanal_" . date('Y-m-d') . ".xlsx"
                ]);
            }
            break;
            
        default:
            echo json_encode(["success" => false, "message" => "Acción no válida"]);
    }
}
?>