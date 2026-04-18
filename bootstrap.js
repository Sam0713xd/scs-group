<?php
/**
 * Sistema de Autenticación - Adaptado a estructura SCS Group
 */

require_once __DIR__ . '/session_init.php';
require_once __DIR__ . '/permissions.php';

/**
 * Verificar si el usuario ha iniciado sesión
 */
function requireLogin() {
    if (!isLoggedIn()) {
        $_SESSION['error'] = "Debes iniciar sesión para acceder a esta página";
        header("Location: ../login/");
        exit();
    }
}

/**
 * Verificar si el usuario ha iniciado sesión
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Redirigir según el rol del usuario
 */
function redirectByRole() {
    $user = getCurrentUser();
    if (!$user) {
        header("Location: ../login/");
        exit();
    }
    
    switch ($user['rol']) {
        case 'admin':
            header("Location: pages/private/admin.php");
            break;
        case 'supervisor':
            header("Location: pages/private/dashboard.php");
            break;
        case 'trabajador':
            header("Location: pages/private/workers.php");
            break;
        default:
            header("Location: pages/private/dashboard.php");
            break;
    }
    exit();
}

/**
 * Verificar si la sesión actual es válida
 */
function validateSession() {
    if (!isLoggedIn()) {
        return false;
    }
    
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM user_sessions 
            WHERE user_id = ? AND session_id = ?
        ");
        $stmt->execute([$_SESSION['user_id'], session_id()]);
        
        return $stmt->fetchColumn() > 0;
    } catch (PDOException $e) {
        // Si la tabla no existe, asumimos que la sesión es válida
        return true;
    }
}

/**
 * Regenerar el ID de sesión para prevenir fijación de sesión
 */
function regenerateSession() {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
        
        // Actualizar ID de sesión en la base de datos si existe la tabla
        if (isset($_SESSION['user_id'])) {
            global $pdo;
            try {
                $stmt = $pdo->prepare("
                    UPDATE user_sessions SET session_id = ? 
                    WHERE user_id = ? AND session_id = ?
                ");
                $stmt->execute([session_id(), $_SESSION['user_id'], session_id()]);
            } catch (PDOException $e) {
                // Ignorar si la tabla no existe
            }
        }
    }
}

/**
 * Verificar si el usuario tiene permisos para acceder a una página específica
 */
function requireRole($role) {
    $user = getCurrentUser();
    if (!$user || $user['rol'] !== $role) {
        $_SESSION['error'] = "Acceso denegado";
        header("Location: ../pages/private/dashboard.php");
        exit();
    }
}

/**
 * Verificar si el usuario tiene uno de los roles especificados
 */
function requireAnyRole($roles) {
    $user = getCurrentUser();
    if (!$user || !in_array($user['rol'], $roles)) {
        $_SESSION['error'] = "Acceso denegado";
        header("Location: ../pages/private/dashboard.php");
        exit();
    }
}

/**
 * Verificar si el usuario tiene un nivel de rol mínimo
 */
function requireMinRoleLevel($minLevel) {
    $user = getCurrentUser();
    if (!$user || getRoleLevel($user['rol']) < $minLevel) {
        $_SESSION['error'] = "Acceso denegado";
        header("Location: ../pages/private/dashboard.php");
        exit();
    }
}

/**
 * Obtener información del usuario actual
 */
function getCurrentUser() {
    if (isset($_SESSION['user_id'])) {
        return getUserById($_SESSION['user_id']);
    }
    return null;
}

/**
 * Obtener información de un usuario por ID
 */
function getUserById($userId) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id = ? AND activo = 1");
        $stmt->execute([$userId]);
        return $stmt->fetch();
    } catch (PDOException $e) {
        return null;
    }
}

/**
 * Verificar las credenciales de un usuario
 */
function verifyUserCredentials($email, $password) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE correo = ? AND activo = 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($password, $user['password'])) {
            return $user;
        }
    } catch (PDOException $e) {
        // Manejar error
    }
    
    return false;
}

/**
 * Iniciar sesión de usuario
 */
function loginUser($user) {
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user_role'] = $user['rol'];
    $_SESSION['user_name'] = $user['nombre'];
    
    // Registrar sesión en la base de datos si la tabla existe
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            INSERT INTO user_sessions (user_id, session_id, ip_address, user_agent, created_at) 
            VALUES (?, ?, ?, ?, NOW())
        ");
        $stmt->execute([
            $user['id'],
            session_id(),
            $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ]);
    } catch (PDOException $e) {
        // Ignorar si la tabla no existe
    }
    
    return true;
}

/**
 * Cerrar sesión de usuario
 */
function logoutUser() {
    // Eliminar sesión de la base de datos si existe la tabla
    if (isset($_SESSION['user_id'])) {
        global $pdo;
        try {
            $stmt = $pdo->prepare("DELETE FROM user_sessions WHERE session_id = ?");
            $stmt->execute([session_id()]);
        } catch (PDOException $e) {
            // Ignorar si la tabla no existe
        }
    }
    
    // Destruir sesión
    session_unset();
    session_destroy();
    
    return true;
}
?>