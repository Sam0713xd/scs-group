<?php
// includes/functions.php

// Función para sanitizar inputs
function sanitizeInput($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

// Función para validar email
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}

// Función para validar teléfono (formato simple)
function validatePhone($phone) {
    return preg_match('/^[\d\s\-\+\(\)]{10,20}$/', $phone);
}

// Función para generar mensajes de alerta
function showAlert($type, $message) {
    $class = '';
    switch($type) {
        case 'success':
            $class = 'alert-success';
            break;
        case 'error':
            $class = 'alert-danger';
            break;
        case 'warning':
            $class = 'alert-warning';
            break;
        case 'info':
            $class = 'alert-info';
            break;
    }
    
    return '<div class="alert ' . $class . ' alert-dismissible fade show" role="alert">
                ' . htmlspecialchars($message) . '
                <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>';
}

// Función para verificar permisos de usuario
function hasPermission($requiredRole) {
    if (!isset($_SESSION['user_rol'])) {
        return false;
    }
    
    $rolesHierarchy = [
        'admin' => 3,
        'supervisor' => 2,
        'usuario' => 1
    ];
    
    $userRole = $_SESSION['user_rol'] ?? '';
    $requiredLevel = $rolesHierarchy[$requiredRole] ?? 0;
    $userLevel = $rolesHierarchy[$userRole] ?? 0;
    
    return $userLevel >= $requiredLevel;
}
?>