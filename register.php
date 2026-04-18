<?php
// api/trabajadores.php - VERSIÓN COMBINADA: COMPLETA CON SEGURIDAD MEJORADA
session_start();

// Headers de seguridad
header("Content-Type: application/json; charset=UTF-8");
header("X-Content-Type-Options: nosniff");
header("X-Frame-Options: DENY");

// CORS configurado de forma segura
$allowed_origins = ['http://localhost', 'https://scs-group.com'];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowed_origins)) {
    header("Access-Control-Allow-Origin: $origin");
} else {
    header("Access-Control-Allow-Origin: *");
}
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");
header("Access-Control-Allow-Credentials: true");

// Manejar preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once '../config/database.php';

// Configuración de errores
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', '../logs/php_errors.log');

$database = new Database();
$db = $database->getConnection();
$method = $_SERVER['REQUEST_METHOD'];

// ========== FUNCIONES AUXILIARES MEJORADAS ==========

function verificarAutenticacion() {
    if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
        http_response_code(401);
        echo json_encode([
            "success" => false,
            "message" => "No autenticado",
            "code" => "UNAUTHORIZED"
        ]);
        exit();
    }
    return intval($_SESSION['user_id']);
}

function obtenerUsuarioInfo($db, $usuario_id) {
    $query = "SELECT u.*, c.valor_hora, c.valor_minuto, c.estado as estado_trabajo 
              FROM usuarios u 
              LEFT JOIN configuraciones_trabajo c ON u.id = c.usuario_id 
              WHERE u.id = :id AND u.activo = 1";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':id', $usuario_id, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function sanitizarEntrada($input) {
    if (is_array($input)) {
        return array_map('sanitizarEntrada', $input);
    }
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}

function validarEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}

function validarNumero($numero, $min = 0, $max = PHP_INT_MAX) {
    $num = filter_var($numero, FILTER_VALIDATE_FLOAT);
    return ($num !== false && $num >= $min && $num <= $max);
}

// ========== FUNCIONES NUEVAS (del primer código) ==========

function getAllUsersWithDetails($db, $current_user_id, $user_role) {
    $params = [];
    $query = "SELECT 
                u.id,
                u.nombre,
                u.correo,
                u.rol,
                u.activo,
                u.telefono,
                c.valor_hora,
                c.valor_minuto,
                c.estado as config_estado,
                (SELECT su.nombre FROM usuarios su 
                 JOIN trabajador_supervisor ts ON su.id = ts.supervisor_id 
                 WHERE ts.trabajador_id = u.id AND ts.activo = 1 LIMIT 1) as supervisor_nombre,
                (SELECT su.id FROM usuarios su 
                 JOIN trabajador_supervisor ts ON su.id = ts.supervisor_id 
                 WHERE ts.trabajador_id = u.id AND ts.activo = 1 LIMIT 1) as supervisor_id,
                ult.latitud,
                ult.longitud,
                ult.timestamp as ultima_ubicacion,
                (SELECT estado FROM registros_trabajo 
                 WHERE usuario_id = u.id 
                 AND DATE(fecha) = CURDATE() 
                 AND estado IN ('activo', 'pausado') 
                 ORDER BY created_at DESC LIMIT 1) as trabajo_estado
              FROM usuarios u 
              LEFT JOIN configuraciones_trabajo c ON u.id = c.usuario_id 
              LEFT JOIN (
                  SELECT u2.usuario_id, u2.latitud, u2.longitud, u2.timestamp
                  FROM ubicaciones_tiempo_real u2
                  INNER JOIN (
                      SELECT usuario_id, MAX(id) as max_id
                      FROM ubicaciones_tiempo_real
                      WHERE timestamp > DATE_SUB(NOW(), INTERVAL 2 HOUR)
                      GROUP BY usuario_id
                  ) latest ON u2.id = latest.max_id
              ) ult ON u.id = ult.usuario_id 
              WHERE u.activo = 1";
    
    if ($user_role === 'admin') {
        $query .= " AND u.rol IN ('trabajador', 'supervisor', 'admin')";
    } elseif ($user_role === 'supervisor') {
        $query .= " AND (u.id IN (
                      SELECT trabajador_id FROM trabajador_supervisor 
                      WHERE supervisor_id = :supervisor_id AND activo = 1
                     ) OR u.rol IN ('supervisor', 'admin'))";
        $params[':supervisor_id'] = $current_user_id;
    } else {
        $query .= " AND u.id = :user_id";
        $params[':user_id'] = $current_user_id;
    }
    
    $query .= " ORDER BY 
                CASE u.rol 
                    WHEN 'admin' THEN 1
                    WHEN 'supervisor' THEN 2
                    WHEN 'trabajador' THEN 3
                    ELSE 4
                END, u.nombre";
    
    $stmt = $db->prepare($query);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, PDO::PARAM_INT);
    }
    
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function changeWorkerSupervisor($db, $worker_id, $new_supervisor_id) {
    try {
        $db->beginTransaction();
        
        $worker_id = intval($worker_id);
        $new_supervisor_id = intval($new_supervisor_id);
        
        if ($worker_id <= 0 || $new_supervisor_id <= 0) {
            throw new Exception("IDs inválidos");
        }
        
        $checkWorker = "SELECT id FROM usuarios 
                       WHERE id = :worker_id AND rol = 'trabajador' AND activo = 1";
        $stmtWorker = $db->prepare($checkWorker);
        $stmtWorker->bindParam(':worker_id', $worker_id, PDO::PARAM_INT);
        $stmtWorker->execute();
        
        if ($stmtWorker->rowCount() === 0) {
            throw new Exception("El trabajador no existe o no es válido");
        }
        
        $checkSupervisor = "SELECT id FROM usuarios 
                           WHERE id = :supervisor_id AND rol = 'supervisor' AND activo = 1";
        $stmtSupervisor = $db->prepare($checkSupervisor);
        $stmtSupervisor->bindParam(':supervisor_id', $new_supervisor_id, PDO::PARAM_INT);
        $stmtSupervisor->execute();
        
        if ($stmtSupervisor->rowCount() === 0) {
            throw new Exception("El supervisor no existe o no tiene permisos");
        }
        
        $deactivateQuery = "UPDATE trabajador_supervisor 
                           SET activo = 0, updated_at = NOW()
                           WHERE trabajador_id = :worker_id";
        $deactivateStmt = $db->prepare($deactivateQuery);
        $deactivateStmt->bindParam(':worker_id', $worker_id, PDO::PARAM_INT);
        $deactivateStmt->execute();
        
        $checkExisting = "SELECT id FROM trabajador_supervisor 
                         WHERE trabajador_id = :worker_id 
                         AND supervisor_id = :supervisor_id";
        $stmtCheck = $db->prepare($checkExisting);
        $stmtCheck->bindParam(':worker_id', $worker_id, PDO::PARAM_INT);
        $stmtCheck->bindParam(':supervisor_id', $new_supervisor_id, PDO::PARAM_INT);
        $stmtCheck->execute();
        
        if ($stmtCheck->rowCount() > 0) {
            $reactivateQuery = "UPDATE trabajador_supervisor 
                               SET activo = 1, fecha_asignacion = CURDATE(), updated_at = NOW()
                               WHERE trabajador_id = :worker_id 
                               AND supervisor_id = :supervisor_id";
            $reactivateStmt = $db->prepare($reactivateQuery);
            $reactivateStmt->bindParam(':worker_id', $worker_id, PDO::PARAM_INT);
            $reactivateStmt->bindParam(':supervisor_id', $new_supervisor_id, PDO::PARAM_INT);
            $reactivateStmt->execute();
        } else {
            $insertQuery = "INSERT INTO trabajador_supervisor 
                           (trabajador_id, supervisor_id, fecha_asignacion, activo, created_at) 
                           VALUES (:worker_id, :supervisor_id, CURDATE(), 1, NOW())";
            $insertStmt = $db->prepare($insertQuery);
            $insertStmt->bindParam(':worker_id', $worker_id, PDO::PARAM_INT);
            $insertStmt->bindParam(':supervisor_id', $new_supervisor_id, PDO::PARAM_INT);
            $insertStmt->execute();
        }
        
        $db->commit();
        
        return [
            'success' => true,
            'message' => 'Supervisor cambiado exitosamente'
        ];
        
    } catch (Exception $e) {
        $db->rollBack();
        error_log("Error en changeWorkerSupervisor: " . $e->getMessage());
        return [
            'success' => false,
            'message' => 'Error: ' . $e->getMessage()
        ];
    }
}

function createSupervisor($db, $data) {
    try {
        $db->beginTransaction();
        
        if (!isset($data['correo']) || !validarEmail($data['correo'])) {
            throw new Exception("Email inválido");
        }
        
        $checkQuery = "SELECT id FROM usuarios WHERE correo = :correo";
        $checkStmt = $db->prepare($checkQuery);
        $checkStmt->bindParam(':correo', $data['correo']);
        $checkStmt->execute();
        
        if ($checkStmt->rowCount() > 0) {
            throw new Exception("Ya existe un usuario con este email");
        }
        
        $password_temp = substr(str_shuffle('0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ'), 0, 8);
        
        $query = "INSERT INTO usuarios 
                  (nombre, correo, telefono, rol, password, fecha_registro, activo) 
                  VALUES (:nombre, :correo, :telefono, 'supervisor', 
                  :password, NOW(), 1)";
        
        $stmt = $db->prepare($query);
        $password_hash = password_hash($password_temp, PASSWORD_DEFAULT);
        
        $stmt->bindParam(':nombre', $data['nombre']);
        $stmt->bindParam(':correo', $data['correo']);
        $stmt->bindParam(':telefono', $data['telefono'] ?? null);
        $stmt->bindParam(':password', $password_hash);
        
        if (!$stmt->execute()) {
            throw new Exception("Error al crear usuario");
        }
        
        $new_user_id = $db->lastInsertId();
        
        $db->commit();
        
        return [
            'success' => true,
            'user_id' => $new_user_id,
            'temp_password' => $password_temp,
            'message' => 'Supervisor creado exitosamente'
        ];
        
    } catch (Exception $e) {
        $db->rollBack();
        return [
            'success' => false,
            'message' => $e->getMessage()
        ];
    }
}

// ========== FUNCIONES DE PROYECTOS ==========

function getAdminProjects($db) {
    $query = "SELECT p.*, 
                     (SELECT COUNT(*) FROM proyecto_trabajadores pt WHERE pt.proyecto_id = p.id AND pt.activo = 1) as trabajadores_count
              FROM proyectos p 
              WHERE p.estado IN ('pendiente', 'en_progreso') 
              ORDER BY p.created_at DESC";
    $stmt = $db->prepare($query);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getSupervisorProjects($db, $supervisor_id) {
    $query = "SELECT p.*, 
                     (SELECT COUNT(*) FROM proyecto_trabajadores pt 
                      JOIN trabajadores t ON pt.trabajador_id = t.id 
                      JOIN trabajador_supervisor ts ON t.id = ts.trabajador_id 
                      WHERE pt.proyecto_id = p.id AND pt.activo = 1 
                      AND ts.supervisor_id = :supervisor_id) as trabajadores_count
              FROM proyectos p 
              WHERE p.estado IN ('pendiente', 'en_progreso')
              ORDER BY p.created_at DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':supervisor_id', $supervisor_id, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getWorkerProjects($db, $worker_id) {
    $query = "SELECT p.*, pt.fecha_asignacion
              FROM proyecto_trabajadores pt
              JOIN proyectos p ON pt.proyecto_id = p.id
              WHERE pt.trabajador_id = :worker_id AND pt.activo = 1
              ORDER BY pt.fecha_asignacion DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':worker_id', $worker_id, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function createProject($db, $data, $user_id, $user_rol) {
    try {
        $db->beginTransaction();
        
        if ($user_rol !== 'admin' && $user_rol !== 'supervisor') {
            throw new Exception("No tienes permisos para crear proyectos");
        }
        
        $query = "INSERT INTO proyectos 
                  (nombre, descripcion, constructora, direccion, fecha_inicio, fecha_fin, 
                   estado, usuario_creador_id) 
                  VALUES (:nombre, :descripcion, :constructora, :direccion, 
                          :fecha_inicio, :fecha_fin, :estado, :usuario_creador_id)";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':nombre', $data['nombre']);
        $stmt->bindParam(':descripcion', $data['descripcion']);
        $stmt->bindParam(':constructora', $data['constructora']);
        $stmt->bindParam(':direccion', $data['direccion']);
        $stmt->bindParam(':fecha_inicio', $data['fecha_inicio']);
        $stmt->bindParam(':fecha_fin', $data['fecha_fin']);
        $stmt->bindParam(':estado', $data['estado']);
        $stmt->bindParam(':usuario_creador_id', $user_id, PDO::PARAM_INT);
        
        if (!$stmt->execute()) {
            throw new Exception("Error al crear proyecto");
        }
        
        $proyecto_id = $db->lastInsertId();
        
        if (!empty($data['trabajadores'])) {
            foreach ($data['trabajadores'] as $trabajador_id) {
                $trabajador_id = intval($trabajador_id);
                
                if ($user_rol === 'supervisor') {
                    $checkWorker = "SELECT 1 FROM trabajador_supervisor ts
                                   JOIN usuarios u ON ts.trabajador_id = u.id
                                   WHERE ts.trabajador_id = :trabajador_id 
                                   AND ts.supervisor_id = :supervisor_id AND ts.activo = 1";
                    $checkStmt = $db->prepare($checkWorker);
                    $checkStmt->bindParam(':trabajador_id', $trabajador_id, PDO::PARAM_INT);
                    $checkStmt->bindParam(':supervisor_id', $user_id, PDO::PARAM_INT);
                    $checkStmt->execute();
                    
                    if ($checkStmt->rowCount() === 0) {
                        continue;
                    }
                }
                
                $assignQuery = "INSERT INTO proyecto_trabajadores 
                               (proyecto_id, trabajador_id, fecha_asignacion, activo) 
                               VALUES (:proyecto_id, :trabajador_id, CURDATE(), 1)";
                $assignStmt = $db->prepare($assignQuery);
                $assignStmt->bindParam(':proyecto_id', $proyecto_id, PDO::PARAM_INT);
                $assignStmt->bindParam(':trabajador_id', $trabajador_id, PDO::PARAM_INT);
                $assignStmt->execute();
            }
        }
        
        $db->commit();
        
        return [
            'success' => true,
            'proyecto_id' => $proyecto_id,
            'message' => 'Proyecto creado exitosamente'
        ];
        
    } catch (Exception $e) {
        $db->rollBack();
        return [
            'success' => false,
            'message' => $e->getMessage()
        ];
    }
}

// ========== FUNCIONES ORIGINALES MEJORADAS ==========

function obtenerSupervisores($db) {
    $query = "SELECT id, nombre, correo FROM usuarios WHERE rol = 'supervisor' AND activo = 1 ORDER BY nombre";
    $stmt = $db->prepare($query);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function obtenerTrabajadoresSupervisor($db, $supervisor_id) {
    $query = "SELECT u.id, u.nombre, u.correo, u.telefono, c.valor_hora, c.valor_minuto, c.estado,
              (SELECT latitud FROM ubicaciones_tiempo_real 
               WHERE usuario_id = u.id ORDER BY timestamp DESC LIMIT 1) as ultima_latitud,
              (SELECT longitud FROM ubicaciones_tiempo_real 
               WHERE usuario_id = u.id ORDER BY timestamp DESC LIMIT 1) as ultima_longitud,
              (SELECT estado FROM registros_trabajo 
               WHERE usuario_id = u.id AND estado IN ('activo', 'pausado')
               AND DATE(fecha) = CURDATE() LIMIT 1) as estado_sesion
              FROM trabajador_supervisor ts 
              JOIN usuarios u ON ts.trabajador_id = u.id 
              LEFT JOIN configuraciones_trabajo c ON u.id = c.usuario_id 
              WHERE ts.supervisor_id = :supervisor_id AND ts.activo = 1
              ORDER BY u.nombre";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':supervisor_id', $supervisor_id, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getRealTimeLocationsOptimized($db, $current_user_id, $user_role) {
    $locations = [];
    
    try {
        $query = "SELECT 
                    u.id, 
                    u.nombre, 
                    u.correo,
                    u.rol,
                    ult.latitud, 
                    ult.longitud, 
                    ult.timestamp, 
                    ult.precision_metros,
                    r.estado as trabajo_estado,
                    c.estado as config_estado,
                    c.valor_hora,
                    (SELECT su.nombre FROM usuarios su 
                     JOIN trabajador_supervisor ts ON su.id = ts.supervisor_id 
                     WHERE ts.trabajador_id = u.id AND ts.activo = 1 LIMIT 1) as supervisor_nombre
                  FROM usuarios u 
                  LEFT JOIN (
                      SELECT u2.usuario_id, u2.latitud, u2.longitud, u2.timestamp, u2.precision_metros
                      FROM ubicaciones_tiempo_real u2
                      INNER JOIN (
                          SELECT usuario_id, MAX(id) as max_id
                          FROM ubicaciones_tiempo_real
                          WHERE timestamp > DATE_SUB(NOW(), INTERVAL 2 HOUR)
                          GROUP BY usuario_id
                      ) latest ON u2.id = latest.max_id
                  ) ult ON u.id = ult.usuario_id
                  LEFT JOIN registros_trabajo r ON u.id = r.usuario_id 
                  AND r.estado IN ('activo', 'pausado') 
                  AND DATE(r.fecha) = CURDATE()
                  LEFT JOIN configuraciones_trabajo c ON u.id = c.usuario_id 
                  WHERE u.activo = 1";
        
        $params = [];
        
        if ($user_role === 'admin') {
            $query .= " AND u.rol IN ('trabajador', 'supervisor')";
        } elseif ($user_role === 'supervisor') {
            $query .= " AND (u.id IN (
                          SELECT trabajador_id FROM trabajador_supervisor 
                          WHERE supervisor_id = :supervisor_id AND activo = 1
                         ) OR u.rol = 'supervisor')";
            $params[':supervisor_id'] = $current_user_id;
        } elseif ($user_role === 'trabajador') {
            $checkSession = "SELECT estado FROM registros_trabajo 
                            WHERE usuario_id = :user_id 
                            AND estado IN ('activo', 'pausado')
                            AND DATE(fecha) = CURDATE()";
            $checkStmt = $db->prepare($checkSession);
            $checkStmt->bindParam(':user_id', $current_user_id, PDO::PARAM_INT);
            $checkStmt->execute();
            $hasActiveSession = $checkStmt->rowCount() > 0;
            
            if ($hasActiveSession) {
                $query .= " AND u.id = :user_id2";
                $params[':user_id2'] = $current_user_id;
            } else {
                return [];
            }
        } else {
            return [];
        }
        
        $query .= " ORDER BY u.nombre";
        
        $stmt = $db->prepare($query);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, PDO::PARAM_INT);
        }
        
        $stmt->execute();
        $locations = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        return $locations;
        
    } catch (Exception $e) {
        error_log("Error en getRealTimeLocationsOptimized: " . $e->getMessage());
        return [];
    }
}

function createWorkerWithConfig($db, $data) {
    try {
        $db->beginTransaction();
        
        if (!isset($data['correo']) || !validarEmail($data['correo'])) {
            throw new Exception("Email inválido");
        }
        
        $checkQuery = "SELECT id FROM usuarios WHERE correo = :correo";
        $checkStmt = $db->prepare($checkQuery);
        $checkStmt->bindParam(':correo', $data['correo']);
        $checkStmt->execute();
        
        if ($checkStmt->rowCount() > 0) {
            throw new Exception("Ya existe un usuario con este email");
        }
        
        $password_temp = substr(str_shuffle('0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ'), 0, 8);
        
        $query = "INSERT INTO usuarios 
                  (nombre, correo, telefono, rol, password, fecha_registro, activo) 
                  VALUES (:nombre, :correo, :telefono, 'trabajador', 
                  :password, NOW(), 1)";
        
        $stmt = $db->prepare($query);
        $password_hash = password_hash($password_temp, PASSWORD_DEFAULT);
        
        $stmt->bindParam(':nombre', $data['nombre']);
        $stmt->bindParam(':correo', $data['correo']);
        $stmt->bindParam(':telefono', $data['telefono'] ?? null);
        $stmt->bindParam(':password', $password_hash);
        
        if (!$stmt->execute()) {
            throw new Exception("Error al crear usuario");
        }
        
        $new_user_id = $db->lastInsertId();
        
        $configQuery = "INSERT INTO configuraciones_trabajo 
                       (usuario_id, valor_hora, valor_minuto, telefono, direccion, 
                        fecha_contratacion, estado) 
                       VALUES (:usuario_id, :valor_hora, :valor_minuto, 
                       :telefono, :direccion, :fecha_contratacion, :estado)";
        $configStmt = $db->prepare($configQuery);
        
        $valor_hora = isset($data['valor_hora']) ? floatval($data['valor_hora']) : 25.00;
        $valor_minuto = $valor_hora / 60;
        $fecha_contratacion = isset($data['fecha_contratacion']) ? $data['fecha_contratacion'] : date('Y-m-d');
        
        $configStmt->bindParam(':usuario_id', $new_user_id, PDO::PARAM_INT);
        $configStmt->bindParam(':valor_hora', $valor_hora);
        $configStmt->bindParam(':valor_minuto', $valor_minuto);
        $configStmt->bindParam(':telefono', $data['telefono'] ?? null);
        $configStmt->bindParam(':direccion', $data['direccion'] ?? null);
        $configStmt->bindParam(':fecha_contratacion', $fecha_contratacion);
        $configStmt->bindParam(':estado', $data['estado'] ?? 'activo');
        
        if (!$configStmt->execute()) {
            throw new Exception("Error al crear configuración de trabajo");
        }
        
        if (isset($data['supervisor_id']) && !empty($data['supervisor_id'])) {
            $supervisor_id = intval($data['supervisor_id']);
            $assignQuery = "INSERT INTO trabajador_supervisor 
                           (trabajador_id, supervisor_id, fecha_asignacion, activo) 
                           VALUES (:trabajador_id, :supervisor_id, CURDATE(), 1)";
            $assignStmt = $db->prepare($assignQuery);
            $assignStmt->bindParam(':trabajador_id', $new_user_id, PDO::PARAM_INT);
            $assignStmt->bindParam(':supervisor_id', $supervisor_id, PDO::PARAM_INT);
            
            if (!$assignStmt->execute()) {
                throw new Exception("Error al asignar supervisor");
            }
        }
        
        $db->commit();
        
        return [
            'success' => true,
            'user_id' => $new_user_id,
            'temp_password' => $password_temp,
            'message' => 'Trabajador creado exitosamente'
        ];
        
    } catch (Exception $e) {
        $db->rollBack();
        return [
            'success' => false,
            'message' => $e->getMessage()
        ];
    }
}

function deleteWorkerCompletely($db, $worker_id, $user_rol) {
    try {
        $db->beginTransaction();
        
        $worker_id = intval($worker_id);
        
        $checkQuery = "SELECT rol FROM usuarios WHERE id = :id";
        $checkStmt = $db->prepare($checkQuery);
        $checkStmt->bindParam(':id', $worker_id, PDO::PARAM_INT);
        $checkStmt->execute();
        $user_to_delete = $checkStmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user_rol !== 'admin' && $user_to_delete['rol'] === 'admin') {
            throw new Exception("Solo los administradores pueden eliminar a otros administradores");
        }
        
        $checkSession = "SELECT 1 FROM registros_trabajo 
                      WHERE usuario_id = :id AND estado IN ('activo', 'pausado') 
                      AND DATE(fecha) = CURDATE()";
        $checkStmt = $db->prepare($checkSession);
        $checkStmt->bindParam(':id', $worker_id, PDO::PARAM_INT);
        $checkStmt->execute();
        
        if ($checkStmt->rowCount() > 0) {
            throw new Exception("No se puede eliminar usuario con sesión activa");
        }
        
        $deleteLocations = "DELETE FROM ubicaciones_tiempo_real WHERE usuario_id = :id";
        $stmt1 = $db->prepare($deleteLocations);
        $stmt1->bindParam(':id', $worker_id, PDO::PARAM_INT);
        $stmt1->execute();
        
        $deleteRecords = "DELETE FROM registros_trabajo WHERE usuario_id = :id";
        $stmt2 = $db->prepare($deleteRecords);
        $stmt2->bindParam(':id', $worker_id, PDO::PARAM_INT);
        $stmt2->execute();
        
        $deleteAssignments = "DELETE FROM trabajador_supervisor WHERE trabajador_id = :id";
        $stmt3 = $db->prepare($deleteAssignments);
        $stmt3->bindParam(':id', $worker_id, PDO::PARAM_INT);
        $stmt3->execute();
        
        $deleteConfig = "DELETE FROM configuraciones_trabajo WHERE usuario_id = :id";
        $stmt4 = $db->prepare($deleteConfig);
        $stmt4->bindParam(':id', $worker_id, PDO::PARAM_INT);
        $stmt4->execute();
        
        $deleteUser = "DELETE FROM usuarios WHERE id = :id";
        $stmt5 = $db->prepare($deleteUser);
        $stmt5->bindParam(':id', $worker_id, PDO::PARAM_INT);
        $stmt5->execute();
        
        $db->commit();
        
        return [
            'success' => true,
            'message' => 'Trabajador eliminado completamente'
        ];
        
    } catch (Exception $e) {
        $db->rollBack();
        return [
            'success' => false,
            'message' => $e->getMessage()
        ];
    }
}

function crearNotificacionSupervisor($db, $trabajador_id, $tipo, $mensaje, $metadata = null) {
    $trabajador_id = intval($trabajador_id);
    
    $query = "SELECT supervisor_id FROM trabajador_supervisor 
              WHERE trabajador_id = :id AND activo = 1 LIMIT 1";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':id', $trabajador_id, PDO::PARAM_INT);
    $stmt->execute();
    $supervisor = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($supervisor) {
        $metadata_json = $metadata ? json_encode(['registro_id' => intval($metadata)]) : null;
        
        $notifQuery = "INSERT INTO notificaciones 
                      (usuario_id, tipo, mensaje, metadata) 
                      VALUES (:usuario_id, :tipo, :mensaje, :metadata)";
        $notifStmt = $db->prepare($notifQuery);
        $notifStmt->bindParam(':usuario_id', $supervisor['supervisor_id'], PDO::PARAM_INT);
        $notifStmt->bindParam(':tipo', $tipo);
        $notifStmt->bindParam(':mensaje', $mensaje);
        $notifStmt->bindParam(':metadata', $metadata_json);
        $notifStmt->execute();
    }
}

function getWeeklyReport($db, $year, $week, $worker_id = null, $start_day = 'monday') {
    $report = [];
    
    $day_map = [
        'monday' => 1,
        'tuesday' => 2,
        'wednesday' => 3,
        'thursday' => 4,
        'friday' => 5,
        'saturday' => 6,
        'sunday' => 0
    ];
    
    $day_of_week = $day_map[$start_day] ?? 1;
    $year = intval($year);
    $week = intval($week);
    
    $first_day = new DateTime();
    $first_day->setISODate($year, $week);
    
    if ($first_day->format('w') != $day_of_week) {
        $diff = $day_of_week - $first_day->format('w');
        if ($diff > 0) {
            $first_day->modify('+' . $diff . ' days');
        } else {
            $first_day->modify($diff . ' days');
        }
    }
    
    $last_day = clone $first_day;
    $last_day->modify('+6 days');
    
    $fecha_inicio = $first_day->format('Y-m-d');
    $fecha_fin = $last_day->format('Y-m-d');
    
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
    
    $params = [
        ':fecha_inicio' => $fecha_inicio,
        ':fecha_fin' => $fecha_fin,
        ':fecha_inicio2' => $fecha_inicio,
        ':fecha_fin2' => $fecha_fin
    ];
    
    if ($worker_id) {
        $worker_id = intval($worker_id);
        $query .= " AND u.id = :worker_id";
        $params[':worker_id'] = $worker_id;
    }
    
    $query .= " GROUP BY u.id, u.nombre, c.valor_hora
                ORDER BY u.nombre";
    
    $stmt = $db->prepare($query);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    
    $stmt->execute();
    $result = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($result as &$row) {
        $horas_trabajadas = $row['total_minutos'] / 60;
        $valor_hora = $row['valor_hora'] ? floatval($row['valor_hora']) : 25.00;
        
        $row['horas_trabajadas'] = round($horas_trabajadas, 2);
        $row['horas_almuerzo'] = round($row['total_minutos_almuerzo'] / 60, 2);
        $row['salario_base'] = round($horas_trabajadas * $valor_hora, 2);
        $row['extras'] = $row['total_extras'] ? floatval($row['total_extras']) : 0;
        $row['total_pagar'] = round($row['salario_base'] + $row['extras'], 2);
    }
    
    return [
        'success' => true,
        'report' => $result,
        'periodo' => [
            'inicio' => $fecha_inicio,
            'fin' => $fecha_fin,
            'descripcion' => "Semana del {$first_day->format('d/m/Y')} al {$last_day->format('d/m/Y')}"
        ],
        'year' => $year,
        'week' => $week,
        'start_day' => $start_day
    ];
}

function saveExtraPayments($db, $payments, $created_by) {
    try {
        $db->beginTransaction();
        
        $created_by = intval($created_by);
        
        foreach ($payments as $payment) {
            if (!isset($payment['trabajador_id']) || !isset($payment['amount']) || !isset($payment['fecha'])) {
                continue;
            }
            
            $trabajador_id = intval($payment['trabajador_id']);
            $amount = floatval($payment['amount']);
            
            $checkWorker = "SELECT id FROM usuarios WHERE id = :trabajador_id AND rol = 'trabajador'";
            $checkStmt = $db->prepare($checkWorker);
            $checkStmt->bindParam(':trabajador_id', $trabajador_id, PDO::PARAM_INT);
            $checkStmt->execute();
            
            if ($checkStmt->rowCount() === 0) {
                continue;
            }
            
            $query = "INSERT INTO extras_pagos 
                     (trabajador_id, monto, descripcion, fecha, creado_por, creado_en) 
                     VALUES (:trabajador_id, :monto, :descripcion, :fecha, :creado_por, NOW())";
            
            $stmt = $db->prepare($query);
            $stmt->bindParam(':trabajador_id', $trabajador_id, PDO::PARAM_INT);
            $stmt->bindParam(':monto', $amount);
            $stmt->bindParam(':descripcion', $payment['description'] ?? '');
            $stmt->bindParam(':fecha', $payment['fecha']);
            $stmt->bindParam(':creado_por', $created_by, PDO::PARAM_INT);
            
            if (!$stmt->execute()) {
                throw new Exception("Error al guardar pago extra para trabajador ID: " . $trabajador_id);
            }
        }
        
        $db->commit();
        
        return [
            'success' => true,
            'message' => 'Pagos extras guardados exitosamente'
        ];
        
    } catch (Exception $e) {
        $db->rollBack();
        return [
            'success' => false,
            'message' => $e->getMessage()
        ];
    }
}

// ========== FUNCIONES DE JORNADA (del segundo código) ==========

function startDayWork($db, $usuario_id, $data) {
    try {
        if (!isset($data['latitud']) || !isset($data['longitud'])) {
            return ['success' => false, 'message' => 'Datos de ubicación requeridos'];
        }
        
        if (!validarNumero($data['latitud'], -90, 90) || !validarNumero($data['longitud'], -180, 180)) {
            return ['success' => false, 'message' => 'Coordenadas inválidas'];
        }
        
        $checkQuery = "SELECT id FROM registros_trabajo 
                      WHERE usuario_id = :id AND estado IN ('activo', 'pausado') 
                      AND DATE(fecha) = CURDATE()";
        $checkStmt = $db->prepare($checkQuery);
        $checkStmt->bindParam(':id', $usuario_id, PDO::PARAM_INT);
        $checkStmt->execute();
        
        if ($checkStmt->rowCount() > 0) {
            return ['success' => false, 'message' => 'Ya tienes una sesión activa'];
        }
        
        $query = "INSERT INTO registros_trabajo 
                 (usuario_id, fecha, hora_inicio, latitud_inicio, longitud_inicio, 
                  dispositivo_id, estado) 
                 VALUES (:id, CURDATE(), NOW(), :lat, :lng, :device, 'activo')";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':id', $usuario_id, PDO::PARAM_INT);
        $stmt->bindParam(':lat', $data['latitud']);
        $stmt->bindParam(':lng', $data['longitud']);
        $stmt->bindParam(':device', $data['dispositivo_id'] ?? '');
        
        if ($stmt->execute()) {
            $registro_id = $db->lastInsertId();
            
            crearNotificacionSupervisor($db, $usuario_id, 'inicio_trabajo', 
                "El trabajador ha iniciado su turno", $registro_id);
            
            return [
                'success' => true,
                'message' => 'Jornada iniciada correctamente.',
                'registro_id' => $registro_id
            ];
        } else {
            return ['success' => false, 'message' => 'Error al iniciar la jornada'];
        }
        
    } catch (Exception $e) {
        error_log("Error en startDayWork: " . $e->getMessage());
        return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
    }
}

function endDayWork($db, $usuario_id, $data) {
    try {
        if (!isset($data['latitud']) || !isset($data['longitud'])) {
            return ['success' => false, 'message' => 'Datos de ubicación requeridos'];
        }
        
        if (!validarNumero($data['latitud'], -90, 90) || !validarNumero($data['longitud'], -180, 180)) {
            return ['success' => false, 'message' => 'Coordenadas inválidas'];
        }
        
        $query = "UPDATE registros_trabajo 
                 SET hora_fin = NOW(), 
                     latitud_fin = :lat,
                     longitud_fin = :lng,
                     estado = 'completado',
                     minutos_trabajados = TIMESTAMPDIFF(MINUTE, hora_inicio, NOW()) - 
                                         COALESCE(minutos_almuerzo, 0)
                 WHERE usuario_id = :id AND estado IN ('activo', 'pausado') 
                 AND DATE(fecha) = CURDATE()";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':id', $usuario_id, PDO::PARAM_INT);
        $stmt->bindParam(':lat', $data['latitud']);
        $stmt->bindParam(':lng', $data['longitud']);
        
        if ($stmt->execute() && $stmt->rowCount() > 0) {
            crearNotificacionSupervisor($db, $usuario_id, 'fin_trabajo',
                "El trabajador ha finalizado su turno");
            
            return ['success' => true, 'message' => 'Jornada finalizada correctamente.'];
        } else {
            return ['success' => false, 'message' => 'No hay sesión activa para finalizar'];
        }
        
    } catch (Exception $e) {
        error_log("Error en endDayWork: " . $e->getMessage());
        return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
    }
}

function startLunchBreak($db, $usuario_id) {
    try {
        $query = "UPDATE registros_trabajo 
                 SET hora_almuerzo_inicio = NOW(), estado = 'pausado'
                 WHERE usuario_id = :id AND estado = 'activo' 
                 AND DATE(fecha) = CURDATE()";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':id', $usuario_id, PDO::PARAM_INT);
        
        if ($stmt->execute() && $stmt->rowCount() > 0) {
            return ['success' => true, 'message' => 'Almuerzo iniciado.'];
        } else {
            return ['success' => false, 'message' => 'No hay sesión activa o ya estás en pausa'];
        }
        
    } catch (Exception $e) {
        error_log("Error en startLunchBreak: " . $e->getMessage());
        return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
    }
}

function endLunchBreak($db, $usuario_id) {
    try {
        $query = "UPDATE registros_trabajo 
                 SET hora_almuerzo_fin = NOW(), 
                     estado = 'activo',
                     minutos_almuerzo = TIMESTAMPDIFF(MINUTE, hora_almuerzo_inicio, NOW())
                 WHERE usuario_id = :id AND estado = 'pausado' 
                 AND DATE(fecha) = CURDATE()";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(':id', $usuario_id, PDO::PARAM_INT);
        
        if ($stmt->execute() && $stmt->rowCount() > 0) {
            return ['success' => true, 'message' => 'Almuerzo finalizado.'];
        } else {
            return ['success' => false, 'message' => 'No estás en pausa para almuerzo'];
        }
        
    } catch (Exception $e) {
        error_log("Error en endLunchBreak: " . $e->getMessage());
        return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
    }
}

// ========== MANEJADOR DE PETICIONES ==========

try {
    if ($method == 'GET') {
        $usuario_id = verificarAutenticacion();
        $usuario_info = obtenerUsuarioInfo($db, $usuario_id);
        
        if (!$usuario_info) {
            http_response_code(404);
            echo json_encode([
                "success" => false,
                "message" => "Usuario no encontrado"
            ]);
            exit();
        }
        
        $rol_usuario = $usuario_info['rol'];
        $action = $_GET['action'] ?? '';
        
        switch($action) {
            case 'get_all_users_with_details':
                if ($rol_usuario == 'usuario') {
                    http_response_code(403);
                    echo json_encode(["success" => false, "message" => "Acceso denegado"]);
                    break;
                }
                
                $users = getAllUsersWithDetails($db, $usuario_id, $rol_usuario);
                echo json_encode([
                    "success" => true, 
                    "users" => $users,
                    "count" => count($users)
                ]);
                break;
                
            case 'get_available_supervisors':
                $supervisores = obtenerSupervisores($db);
                echo json_encode(["success" => true, "supervisores" => $supervisores]);
                break;
                
            case 'get_admin_projects':
                if ($rol_usuario !== 'admin') {
                    http_response_code(403);
                    echo json_encode(["success" => false, "message" => "Solo administradores"]);
                    break;
                }
                
                $projects = getAdminProjects($db);
                echo json_encode([
                    "success" => true, 
                    "projects" => $projects
                ]);
                break;
                
            case 'get_supervisor_projects':
                if ($rol_usuario !== 'supervisor') {
                    http_response_code(403);
                    echo json_encode(["success" => false, "message" => "Solo supervisores"]);
                    break;
                }
                
                $projects = getSupervisorProjects($db, $usuario_id);
                echo json_encode([
                    "success" => true, 
                    "projects" => $projects
                ]);
                break;
                
            case 'get_worker_projects':
                if ($rol_usuario !== 'trabajador') {
                    http_response_code(403);
                    echo json_encode(["success" => false, "message" => "Solo trabajadores"]);
                    break;
                }
                
                $projects = getWorkerProjects($db, $usuario_id);
                echo json_encode([
                    "success" => true, 
                    "projects" => $projects
                ]);
                break;
                
            case 'get_realtime_locations':
                if ($rol_usuario == 'usuario') {
                    http_response_code(403);
                    echo json_encode(["success" => false, "message" => "Acceso denegado"]);
                    break;
                }
                
                $locations = getRealTimeLocationsOptimized($db, $usuario_id, $rol_usuario);
                echo json_encode([
                    "success" => true, 
                    "locations" => $locations,
                    "count" => count($locations)
                ]);
                break;
                
            case 'get_all_workers':
                if ($rol_usuario !== 'admin') {
                    http_response_code(403);
                    echo json_encode(["success" => false, "message" => "Solo administradores"]);
                    break;
                }
                
                $query = "SELECT u.*, c.valor_hora, c.valor_minuto, c.estado as estado_trabajo,
                         (SELECT nombre FROM usuarios su 
                          JOIN trabajador_supervisor ts ON su.id = ts.supervisor_id 
                          WHERE ts.trabajador_id = u.id AND ts.activo = 1 LIMIT 1) as supervisor_nombre
                         FROM usuarios u 
                         LEFT JOIN configuraciones_trabajo c ON u.id = c.usuario_id 
                         WHERE u.rol = 'trabajador' 
                         ORDER BY u.nombre";
                $stmt = $db->prepare($query);
                $stmt->execute();
                $trabajadores = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                echo json_encode(["success" => true, "trabajadores" => $trabajadores]);
                break;
                
            case 'get_supervisors':
                if ($rol_usuario !== 'admin') {
                    http_response_code(403);
                    echo json_encode(["success" => false, "message" => "Solo administradores"]);
                    break;
                }
                
                $supervisores = obtenerSupervisores($db);
                echo json_encode(["success" => true, "supervisores" => $supervisores]);
                break;
                
            case 'get_supervisor_workers':
                if ($rol_usuario !== 'supervisor' && $rol_usuario !== 'admin') {
                    http_response_code(403);
                    echo json_encode(["success" => false, "message" => "Acceso no autorizado"]);
                    break;
                }
                
                $trabajadores = obtenerTrabajadoresSupervisor($db, $usuario_id);
                echo json_encode(["success" => true, "trabajadores" => $trabajadores]);
                break;
                
            case 'get_worker_stats':
                if ($rol_usuario !== 'admin' && $rol_usuario !== 'supervisor') {
                    http_response_code(403);
                    echo json_encode(["success" => false, "message" => "Acceso no autorizado"]);
                    break;
                }
                
                $stats = [];
                
                if ($rol_usuario === 'admin') {
                    $query = "SELECT COUNT(*) as total FROM usuarios WHERE rol = 'trabajador' AND activo = 1";
                } else {
                    $query = "SELECT COUNT(*) as total FROM trabajador_supervisor 
                             WHERE supervisor_id = :id AND activo = 1";
                }
                $stmt = $db->prepare($query);
                if ($rol_usuario === 'supervisor') {
                    $stmt->bindParam(':id', $usuario_id, PDO::PARAM_INT);
                }
                $stmt->execute();
                $stats['total_trabajadores'] = $stmt->fetch()['total'];
                
                if ($rol_usuario === 'admin') {
                    $query = "SELECT COUNT(DISTINCT r.usuario_id) as activos 
                             FROM registros_trabajo r 
                             JOIN usuarios u ON r.usuario_id = u.id 
                             WHERE r.estado IN ('activo', 'pausado') AND DATE(r.fecha) = CURDATE() 
                             AND u.rol = 'trabajador'";
                } else {
                    $query = "SELECT COUNT(DISTINCT r.usuario_id) as activos 
                             FROM registros_trabajo r 
                             JOIN trabajador_supervisor ts ON r.usuario_id = ts.trabajador_id 
                             WHERE r.estado IN ('activo', 'pausado') AND DATE(r.fecha) = CURDATE() 
                             AND ts.supervisor_id = :id AND ts.activo = 1";
                }
                $stmt = $db->prepare($query);
                if ($rol_usuario === 'supervisor') {
                    $stmt->bindParam(':id', $usuario_id, PDO::PARAM_INT);
                }
                $stmt->execute();
                $stats['activos_ahora'] = $stmt->fetch()['activos'];
                
                echo json_encode(["success" => true, "stats" => $stats]);
                break;
                
            case 'get_worker_details':
                if ($rol_usuario !== 'admin' && $rol_usuario !== 'supervisor') {
                    http_response_code(403);
                    echo json_encode(["success" => false, "message" => "Acceso no autorizado"]);
                    break;
                }
                
                $worker_id = $_GET['worker_id'] ?? 0;
                $worker_id = intval($worker_id);
                
                if ($rol_usuario === 'supervisor') {
                    $checkQuery = "SELECT 1 FROM trabajador_supervisor 
                                  WHERE supervisor_id = :supervisor_id 
                                  AND trabajador_id = :worker_id 
                                  AND activo = 1";
                    $checkStmt = $db->prepare($checkQuery);
                    $checkStmt->bindParam(':supervisor_id', $usuario_id, PDO::PARAM_INT);
                    $checkStmt->bindParam(':worker_id', $worker_id, PDO::PARAM_INT);
                    $checkStmt->execute();
                    
                    if ($checkStmt->rowCount() === 0) {
                        http_response_code(403);
                        echo json_encode(["success" => false, "message" => "No tienes acceso a este trabajador"]);
                        break;
                    }
                }
                
                $query = "SELECT u.*, c.valor_hora, c.valor_minuto, c.estado 
                          FROM usuarios u 
                          LEFT JOIN configuraciones_trabajo c ON u.id = c.usuario_id 
                          WHERE u.id = :id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':id', $worker_id, PDO::PARAM_INT);
                $stmt->execute();
                $worker = $stmt->fetch(PDO::FETCH_ASSOC);
                
                echo json_encode([
                    "success" => true, 
                    "worker" => $worker
                ]);
                break;
                
            case 'get_worker_history':
                if ($rol_usuario !== 'admin' && $rol_usuario !== 'supervisor') {
                    http_response_code(403);
                    echo json_encode(["success" => false, "message" => "Acceso no autorizado"]);
                    break;
                }
                
                $worker_id = $_GET['worker_id'] ?? 0;
                $worker_id = intval($worker_id);
                $limit = $_GET['limit'] ?? 10;
                $limit = intval($limit);
                
                if ($rol_usuario === 'supervisor') {
                    $checkQuery = "SELECT 1 FROM trabajador_supervisor 
                                  WHERE supervisor_id = :supervisor_id 
                                  AND trabajador_id = :worker_id 
                                  AND activo = 1";
                    $checkStmt = $db->prepare($checkQuery);
                    $checkStmt->bindParam(':supervisor_id', $usuario_id, PDO::PARAM_INT);
                    $checkStmt->bindParam(':worker_id', $worker_id, PDO::PARAM_INT);
                    $checkStmt->execute();
                    
                    if ($checkStmt->rowCount() === 0) {
                        http_response_code(403);
                        echo json_encode(["success" => false, "message" => "No tienes acceso a este trabajador"]);
                        break;
                    }
                }
                
                $query = "SELECT r.*, u.nombre as worker_name 
                          FROM registros_trabajo r 
                          JOIN usuarios u ON r.usuario_id = u.id 
                          WHERE r.usuario_id = :id 
                          ORDER BY r.fecha DESC, r.hora_inicio DESC 
                          LIMIT :limit";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':id', $worker_id, PDO::PARAM_INT);
                $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
                $stmt->execute();
                $history = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                $nameQuery = "SELECT nombre FROM usuarios WHERE id = :id";
                $nameStmt = $db->prepare($nameQuery);
                $nameStmt->bindParam(':id', $worker_id, PDO::PARAM_INT);
                $nameStmt->execute();
                $worker_name = $nameStmt->fetch()['nombre'] ?? 'Desconocido';
                
                echo json_encode([
                    "success" => true, 
                    "history" => $history,
                    "worker_name" => $worker_name
                ]);
                break;
                
            case 'get_active_session':
                if ($rol_usuario !== 'trabajador') {
                    echo json_encode(["success" => false, "message" => "Solo para trabajadores"]);
                    break;
                }
                
                $query = "SELECT * FROM registros_trabajo 
                         WHERE usuario_id = :id AND estado IN ('activo', 'pausado') 
                         AND DATE(fecha) = CURDATE() 
                         ORDER BY created_at DESC LIMIT 1";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':id', $usuario_id, PDO::PARAM_INT);
                $stmt->execute();
                $sesion = $stmt->fetch(PDO::FETCH_ASSOC);
                
                echo json_encode(["success" => true, "sesion" => $sesion]);
                break;
                
            case 'get_weekly_report':
                if ($rol_usuario !== 'admin') {
                    http_response_code(403);
                    echo json_encode(["success" => false, "message" => "Solo administradores"]);
                    break;
                }
                
                $year = $_GET['year'] ?? date('Y');
                $week = $_GET['week'] ?? date('W');
                $worker_id = isset($_GET['worker_id']) ? intval($_GET['worker_id']) : null;
                $start_day = $_GET['start_day'] ?? 'monday';
                
                $report = getWeeklyReport($db, $year, $week, $worker_id, $start_day);
                echo json_encode($report);
                break;
                
            default:
                echo json_encode(["success" => false, "message" => "Acción no válida"]);
        }
        
    } elseif ($method == 'POST') {
        $usuario_id = verificarAutenticacion();
        $usuario_info = obtenerUsuarioInfo($db, $usuario_id);
        
        if (!$usuario_info) {
            http_response_code(404);
            echo json_encode([
                "success" => false,
                "message" => "Usuario no encontrado"
            ]);
            exit();
        }
        
        $rol_usuario = $usuario_info['rol'];
        
        // Leer y validar datos
        $json_data = file_get_contents("php://input");
        if (empty($json_data)) {
            // Intentar con $_POST para compatibilidad
            $data = $_POST;
        } else {
            $data = json_decode($json_data, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                http_response_code(400);
                echo json_encode([
                    "success" => false,
                    "message" => "JSON inválido"
                ]);
                exit();
            }
        }
        
        // Sanitizar datos
        $data = sanitizarEntrada($data);
        $action = $data['action'] ?? '';
        
        switch($action) {
            // ========== ACCIONES DE JORNADA ==========
            case 'start_day':
                if ($rol_usuario !== 'trabajador') {
                    echo json_encode(["success" => false, "message" => "Solo trabajadores pueden iniciar jornada"]);
                    break;
                }
                
                $result = startDayWork($db, $usuario_id, $data);
                echo json_encode($result);
                break;
                
            case 'start_lunch':
                if ($rol_usuario !== 'trabajador') {
                    echo json_encode(["success" => false, "message" => "Solo trabajadores pueden iniciar almuerzo"]);
                    break;
                }
                
                $result = startLunchBreak($db, $usuario_id);
                echo json_encode($result);
                break;
                
            case 'end_lunch':
                if ($rol_usuario !== 'trabajador') {
                    echo json_encode(["success" => false, "message" => "Solo trabajadores pueden finalizar almuerzo"]);
                    break;
                }
                
                $result = endLunchBreak($db, $usuario_id);
                echo json_encode($result);
                break;
                
            case 'end_day':
                if ($rol_usuario !== 'trabajador') {
                    echo json_encode(["success" => false, "message" => "Solo trabajadores pueden finalizar jornada"]);
                    break;
                }
                
                $result = endDayWork($db, $usuario_id, $data);
                echo json_encode($result);
                break;
                
            // ========== ACCIONES DE ADMINISTRACIÓN ==========
            case 'change_supervisor':
                if ($rol_usuario !== 'admin') {
                    echo json_encode(["success" => false, "message" => "Solo administradores"]);
                    break;
                }
                
                if (!isset($data['worker_id']) || !isset($data['supervisor_id'])) {
                    echo json_encode(["success" => false, "message" => "Datos incompletos"]);
                    break;
                }
                
                if (!is_numeric($data['worker_id']) || !is_numeric($data['supervisor_id'])) {
                    echo json_encode(["success" => false, "message" => "IDs inválidos"]);
                    break;
                }
                
                $result = changeWorkerSupervisor(
                    $db, 
                    intval($data['worker_id']), 
                    intval($data['supervisor_id'])
                );
                echo json_encode($result);
                break;
                
            case 'create_supervisor':
                if ($rol_usuario !== 'admin') {
                    echo json_encode(["success" => false, "message" => "Solo administradores"]);
                    break;
                }
                
                if (!isset($data['nombre']) || !isset($data['correo'])) {
                    echo json_encode(["success" => false, "message" => "Datos incompletos"]);
                    break;
                }
                
                $result = createSupervisor($db, $data);
                echo json_encode($result);
                break;
                
            case 'create_project':
                if ($rol_usuario !== 'admin' && $rol_usuario !== 'supervisor') {
                    echo json_encode(["success" => false, "message" => "No tienes permisos para crear proyectos"]);
                    break;
                }
                
                if (!isset($data['nombre']) || !isset($data['constructora'])) {
                    echo json_encode(["success" => false, "message" => "Datos incompletos"]);
                    break;
                }
                
                $result = createProject($db, $data, $usuario_id, $rol_usuario);
                echo json_encode($result);
                break;
                
            // ========== ACCIONES DE TRABAJO (mantener compatibilidad) ==========
            case 'start_work':
                if ($rol_usuario !== 'trabajador') {
                    echo json_encode(["success" => false, "message" => "Solo trabajadores"]);
                    break;
                }
                
                $checkQuery = "SELECT id FROM registros_trabajo 
                              WHERE usuario_id = :id AND estado IN ('activo', 'pausado') 
                              AND DATE(fecha) = CURDATE()";
                $checkStmt = $db->prepare($checkQuery);
                $checkStmt->bindParam(':id', $usuario_id, PDO::PARAM_INT);
                $checkStmt->execute();
                
                if ($checkStmt->rowCount() > 0) {
                    echo json_encode(["success" => false, "message" => "Ya tienes sesión activa"]);
                    break;
                }
                
                $query = "INSERT INTO registros_trabajo 
                         (usuario_id, fecha, hora_inicio, latitud_inicio, longitud_inicio, 
                          dispositivo_id, estado) 
                         VALUES (:id, CURDATE(), NOW(), :lat, :lng, :device, 'activo')";
                
                $stmt = $db->prepare($query);
                $stmt->bindParam(':id', $usuario_id, PDO::PARAM_INT);
                $stmt->bindParam(':lat', $data['latitud']);
                $stmt->bindParam(':lng', $data['longitud']);
                $stmt->bindParam(':device', $data['dispositivo_id'] ?? '');
                
                if ($stmt->execute()) {
                    $registro_id = $db->lastInsertId();
                    crearNotificacionSupervisor($db, $usuario_id, 'inicio_trabajo', 
                        "El trabajador ha iniciado su turno", $registro_id);
                    
                    echo json_encode([
                        "success" => true,
                        "message" => "Turno iniciado",
                        "registro_id" => $registro_id
                    ]);
                }
                break;
                
            case 'end_work':
                if ($rol_usuario !== 'trabajador') {
                    echo json_encode(["success" => false, "message" => "Solo trabajadores"]);
                    break;
                }
                
                $query = "UPDATE registros_trabajo 
                         SET hora_fin = NOW(), 
                             latitud_fin = :lat,
                             longitud_fin = :lng,
                             estado = 'completado',
                             minutos_trabajados = TIMESTAMPDIFF(MINUTE, hora_inicio, NOW()) - 
                                                 COALESCE(minutos_almuerzo, 0)
                         WHERE usuario_id = :id AND estado IN ('activo', 'pausado') 
                         AND DATE(fecha) = CURDATE()";
                
                $stmt = $db->prepare($query);
                $stmt->bindParam(':id', $usuario_id, PDO::PARAM_INT);
                $stmt->bindParam(':lat', $data['latitud']);
                $stmt->bindParam(':lng', $data['longitud']);
                
                if ($stmt->execute() && $stmt->rowCount() > 0) {
                    crearNotificacionSupervisor($db, $usuario_id, 'fin_trabajo',
                        "El trabajador ha finalizado su turno");
                    
                    echo json_encode(["success" => true, "message" => "Turno finalizado"]);
                } else {
                    echo json_encode(["success" => false, "message" => "No hay sesión activa"]);
                }
                break;
                
            case 'update_location':
                if ($rol_usuario !== 'trabajador') {
                    echo json_encode(["success" => false, "message" => "Solo trabajadores"]);
                    break;
                }
                
                if (!isset($data['latitud']) || !isset($data['longitud'])) {
                    echo json_encode(["success" => false, "message" => "Datos incompletos"]);
                    break;
                }
                
                $accuracy = $data['precision'] ?? 0;
                
                $checkQuery = "SELECT id FROM ubicaciones_tiempo_real 
                              WHERE usuario_id = :user_id 
                              AND timestamp > DATE_SUB(NOW(), INTERVAL 30 SECOND) 
                              LIMIT 1";
                $checkStmt = $db->prepare($checkQuery);
                $checkStmt->bindParam(':user_id', $usuario_id, PDO::PARAM_INT);
                $checkStmt->execute();
                
                if ($checkStmt->rowCount() > 0) {
                    $existingId = $checkStmt->fetch()['id'];
                    $query = "UPDATE ubicaciones_tiempo_real 
                             SET latitud = :lat, 
                                 longitud = :lng,
                                 precision_metros = :precision,
                                 timestamp = NOW()
                             WHERE id = :id";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':id', $existingId, PDO::PARAM_INT);
                } else {
                    $query = "INSERT INTO ubicaciones_tiempo_real 
                             (usuario_id, latitud, longitud, precision_metros, timestamp, created_at) 
                             VALUES (:user_id, :lat, :lng, :precision, NOW(), NOW())";
                    $stmt = $db->prepare($query);
                }
                
                $stmt->bindParam(':user_id', $usuario_id, PDO::PARAM_INT);
                $stmt->bindParam(':lat', $data['latitud']);
                $stmt->bindParam(':lng', $data['longitud']);
                $stmt->bindParam(':precision', $accuracy);
                
                if ($stmt->execute()) {
                    echo json_encode(["success" => true, "message" => "Ubicación actualizada"]);
                }
                break;
                
            case 'create_worker':
                if ($rol_usuario !== 'admin') {
                    echo json_encode(["success" => false, "message" => "Solo administradores"]);
                    break;
                }
                
                $result = createWorkerWithConfig($db, $data);
                echo json_encode($result);
                break;
                
            case 'delete_worker':
                if ($rol_usuario !== 'admin') {
                    echo json_encode(["success" => false, "message" => "Solo administradores"]);
                    break;
                }
                
                if (!isset($data['worker_id'])) {
                    echo json_encode(["success" => false, "message" => "ID de trabajador requerido"]);
                    break;
                }
                
                $result = deleteWorkerCompletely($db, $data['worker_id'], $rol_usuario);
                echo json_encode($result);
                break;
                
            case 'update_worker':
                if ($rol_usuario !== 'admin') {
                    echo json_encode(["success" => false, "message" => "Solo administradores"]);
                    break;
                }
                
                $query = "UPDATE usuarios 
                          SET correo = :correo, telefono = :telefono 
                          WHERE id = :id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':id', $data['worker_id'], PDO::PARAM_INT);
                $stmt->bindParam(':correo', $data['correo']);
                $stmt->bindParam(':telefono', $data['telefono']);
                $stmt->execute();
                
                $configQuery = "INSERT INTO configuraciones_trabajo 
                               (usuario_id, valor_hora, valor_minuto, estado) 
                               VALUES (:usuario_id, :valor_hora, :valor_minuto, :estado)
                               ON DUPLICATE KEY UPDATE 
                               valor_hora = :valor_hora2, 
                               valor_minuto = :valor_minuto2,
                               estado = :estado2,
                               updated_at = NOW()";
                $configStmt = $db->prepare($configQuery);
                $valor_hora = isset($data['valor_hora']) ? floatval($data['valor_hora']) : 25.00;
                $valor_minuto = $valor_hora / 60;
                $configStmt->bindParam(':usuario_id', $data['worker_id'], PDO::PARAM_INT);
                $configStmt->bindParam(':valor_hora', $valor_hora);
                $configStmt->bindParam(':valor_minuto', $valor_minuto);
                $configStmt->bindParam(':estado', $data['estado']);
                $configStmt->bindParam(':valor_hora2', $valor_hora);
                $configStmt->bindParam(':valor_minuto2', $valor_minuto);
                $configStmt->bindParam(':estado2', $data['estado']);
                
                if ($configStmt->execute()) {
                    echo json_encode([
                        "success" => true,
                        "message" => "Trabajador actualizado correctamente"
                    ]);
                } else {
                    echo json_encode([
                        "success" => false,
                        "message" => "Error al actualizar trabajador"
                    ]);
                }
                break;
                
            case 'save_extra_payments':
                if ($rol_usuario !== 'admin') {
                    echo json_encode(["success" => false, "message" => "Solo administradores"]);
                    break;
                }
                
                if (!isset($data['payments']) || !isset($data['created_by'])) {
                    echo json_encode(["success" => false, "message" => "Datos incompletos"]);
                    break;
                }
                
                $result = saveExtraPayments($db, $data['payments'], $data['created_by']);
                echo json_encode($result);
                break;
                
            default:
                echo json_encode(["success" => false, "message" => "Acción no válida"]);
        }
        
    } else {
        http_response_code(405);
        echo json_encode([
            "success" => false,
            "message" => "Método no permitido"
        ]);
    }
    
} catch (Exception $e) {
    error_log("Error en la API: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Error interno del servidor",
        "error" => (ini_get('display_errors') == 1) ? $e->getMessage() : null
    ]);
}
?>