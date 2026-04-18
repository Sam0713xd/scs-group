<?php
// contact_process.php

session_start();
require_once 'includes/session_init.php';
require_once 'config/database.php'; // Usar tu clase Database

// Usar tu clase Database
$database = new Database();
$pdo = $database->getConnection();

// Verificar si es una solicitud POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: contact.php');
    exit();
}

// Inicializar arrays para errores y datos
$form_errors = [];
$form_data = [];

// Sanitizar y validar datos
$campos_requeridos = ['nombre', 'telefono', 'email', 'servicio'];

foreach ($campos_requeridos as $campo) {
    if (empty($_POST[$campo])) {
        $form_errors[$campo] = "Este campo es requerido.";
    } else {
        // Sanitizar datos
        $form_data[$campo] = trim($_POST[$campo]);
    }
}

// Validar campos específicos
if (isset($form_data['nombre']) && strlen($form_data['nombre']) < 2) {
    $form_errors['nombre'] = "El nombre debe tener al menos 2 caracteres.";
}

if (isset($form_data['telefono']) && !preg_match('/^[\d\s\-\+\(\)]{10,20}$/', $form_data['telefono'])) {
    $form_errors['telefono'] = "Por favor ingrese un número de teléfono válido.";
}

if (isset($form_data['email']) && !filter_var($form_data['email'], FILTER_VALIDATE_EMAIL)) {
    $form_errors['email'] = "Por favor ingrese un email válido.";
}

// Campos opcionales
$campos_opcionales = ['direccion', 'mensaje'];
foreach ($campos_opcionales as $campo) {
    $form_data[$campo] = isset($_POST[$campo]) ? trim($_POST[$campo]) : '';
}

// Si hay errores, redirigir de vuelta al formulario
if (!empty($form_errors)) {
    $_SESSION['form_errors'] = $form_errors;
    
    // Guardar datos ingresados para no perderlos
    $_SESSION['form_data'] = $form_data;
    
    header('Location: contact.php');
    exit();
}

try {
    // Insertar en la base de datos
    $sql = "INSERT INTO solicitudes_servicios (
        nombre, 
        telefono, 
        email, 
        direccion, 
        servicio, 
        mensaje, 
        fecha_solicitud, 
        estado,
        usuario_id
    ) VALUES (?, ?, ?, ?, ?, ?, NOW(), 'pendiente', ?)";
    
    $stmt = $pdo->prepare($sql);
    
    // Obtener ID de usuario si está logueado
    $usuario_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
    
    $stmt->execute([
        $form_data['nombre'],
        $form_data['telefono'],
        $form_data['email'],
        $form_data['direccion'],
        $form_data['servicio'],
        $form_data['mensaje'],
        $usuario_id
    ]);
    
    // Enviar email de confirmación (opcional)
    $this->enviarEmailConfirmacion($form_data);
    
    // Mensaje de éxito
    $_SESSION['success_message'] = "¡Gracias por su solicitud! Nos pondremos en contacto con usted dentro de las próximas 24 horas.";
    
    // Limpiar datos de sesión
    if (isset($_SESSION['form_data'])) {
        unset($_SESSION['form_data']);
    }
    
    // Redirigir a página de confirmación o de vuelta al formulario
    header('Location: contact.php');
    exit();
    
} catch(PDOException $e) {
    error_log("Error al guardar solicitud: " . $e->getMessage());
    
    $_SESSION['error_message'] = "Hubo un error al procesar su solicitud. Por favor, intente nuevamente.";
    $_SESSION['form_data'] = $form_data;
    
    header('Location: contact.php');
    exit();
}

// Función para enviar email de confirmación
function enviarEmailConfirmacion($datos) {
    $para = $datos['email'];
    $asunto = "Confirmación de Solicitud - SCS Group";
    
    $mensaje = "
    <html>
    <head>
        <title>Confirmación de Solicitud</title>
    </head>
    <body>
        <h2>Gracias por contactar a SCS Group</h2>
        <p>Hemos recibido su solicitud de servicio con los siguientes detalles:</p>
        
        <table>
            <tr>
                <td><strong>Nombre:</strong></td>
                <td>{$datos['nombre']}</td>
            </tr>
            <tr>
                <td><strong>Teléfono:</strong></td>
                <td>{$datos['telefono']}</td>
            </tr>
            <tr>
                <td><strong>Servicio solicitado:</strong></td>
                <td>{$datos['servicio']}</td>
            </tr>
        </table>
        
        <p>Nos pondremos en contacto con usted dentro de las próximas 24 horas hábiles.</p>
        
        <hr>
        <p><strong>SCS Group</strong><br>
        1234 Construction Ave<br>
        Indianapolis, IN 46204<br>
        Tel: (123) 456-7890</p>
    </body>
    </html>
    ";
    
    // Cabeceras para email HTML
    $cabeceras = "MIME-Version: 1.0" . "\r\n";
    $cabeceras .= "Content-type:text/html;charset=UTF-8" . "\r\n";
    $cabeceras .= "From: no-reply@scsgroup.com" . "\r\n";
    
    // En desarrollo, solo registrar el intento de envío
    if (ini_get('display_errors')) {
        error_log("Intentando enviar email a: " . $para);
        // No enviar realmente en desarrollo para evitar errores
        // mail($para, $asunto, $mensaje, $cabeceras);
    }
}
?>