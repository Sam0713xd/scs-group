<?php
// auth/register.php - Adaptado a tu estructura de tabla usuarios
session_start();

require_once '../config/database.php';

$error = '';
$success = '';
$form_data = [
    'nombre' => '',
    'correo' => '',
    'telefono' => ''
];

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $form_data['nombre'] = trim($_POST['nombre'] ?? '');
    $form_data['correo'] = trim($_POST['correo'] ?? '');
    $form_data['telefono'] = trim($_POST['telefono'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    // Validaciones
    if (empty($form_data['nombre']) || empty($form_data['correo']) || empty($password)) {
        $error = "El nombre, correo y contraseña son obligatorios.";
    } elseif (!filter_var($form_data['correo'], FILTER_VALIDATE_EMAIL)) {
        $error = "Correo electrónico no válido.";
    } elseif (strlen($password) < 6) {
        $error = "La contraseña debe tener al menos 6 caracteres.";
    } elseif ($password !== $confirm_password) {
        $error = "Las contraseñas no coinciden.";
    } else {
        try {
            $database = new Database();
            $db = $database->getConnection();
            
            // Verificar si el correo ya existe
            $query = "SELECT id FROM usuarios WHERE correo = :correo";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':correo', $form_data['correo']);
            $stmt->execute();
            
            if ($stmt->rowCount() > 0) {
                $error = "Este correo ya está registrado. ¿Olvidaste tu contraseña?";
            } else {
                // Hash de la contraseña
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                
                // Insertar nuevo usuario con tu estructura exacta
                $query = "INSERT INTO usuarios 
                          (nombre, correo, password, rol, telefono, activo) 
                          VALUES (:nombre, :correo, :password, 'usuario', :telefono, 1)";
                
                $stmt = $db->prepare($query);
                $stmt->bindParam(':nombre', $form_data['nombre']);
                $stmt->bindParam(':correo', $form_data['correo']);
                $stmt->bindParam(':password', $hashed_password);
                
                // Si no se proporciona teléfono, enviar NULL
                $telefono = !empty($form_data['telefono']) ? $form_data['telefono'] : null;
                $stmt->bindParam(':telefono', $telefono);
                
                if ($stmt->execute()) {
                    // Registro exitoso - redirigir al login
                    $_SESSION['registro_exitoso'] = "¡Cuenta creada exitosamente! Ahora puedes iniciar sesión.";
                    header("Location: ../index.php");
                    exit();
                } else {
                    $error = "Error al registrar. Intenta nuevamente.";
                    error_log("Error en registro: " . print_r($stmt->errorInfo(), true));
                }
            }
        } catch (PDOException $e) {
            $error = "Error de base de datos. Por favor intenta más tarde.";
            error_log("PDO Error en registro: " . $e->getMessage());
        } catch (Exception $e) {
            $error = "Error en el sistema. Intenta más tarde.";
            error_log("General Error en registro: " . $e->getMessage());
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registro - SCS Group</title>
    <link rel="stylesheet" href="../css/bootstrap.css">
    
    <style>
        :root {
            --primary-color: #3498db;
            --secondary-color: #2c3e50;
            --success-color: #042e35;
        }
        
        body {
            background: linear-gradient(135deg, var(--secondary-color) 0%, var(--primary-color) 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .register-container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.2);
            width: 100%;
            max-width: 500px;
            overflow: hidden;
            animation: slideUp 0.5s ease-out;
        }
        
        @keyframes slideUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .register-header {
            background: linear-gradient(135deg, var(--success-color) 0%, #02323f 100%);
            color: white;
            padding: 30px;
            text-align: center;
        }
        
        .register-header h1 {
            font-size: 28px;
            font-weight: 700;
            margin: 0;
        }
        
        .register-header p {
            opacity: 0.9;
            margin: 10px 0 0 0;
        }
        
        .register-body {
            padding: 40px;
        }
        
        .form-control {
            border-radius: 10px;
            padding: 15px 20px;
            border: 2px solid #e0e0e0;
            margin-bottom: 20px;
            font-size: 16px;
            transition: all 0.3s;
        }
        
        .form-control:focus {
            border-color: var(--success-color);
            box-shadow: 0 0 0 3px rgba(53, 198, 255, 0.77);
            outline: none;
        }
        
        .btn-register {
            background: linear-gradient(135deg, var(--success-color) 0%, #0c7289 100%);
            border: none;
            color: white;
            padding: 15px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 18px;
            width: 100%;
            transition: all 0.3s;
            cursor: pointer;
        }
        
        .btn-register:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(109, 232, 241, 0.85);
        }
        
        .btn-register:active {
            transform: translateY(-1px);
        }
        
        .alert {
            border-radius: 10px;
            border: none;
            margin-bottom: 20px;
            padding: 15px;
        }
        
        .alert-success {
            background: linear-gradient(135deg, #e8f5e9 0%, #71c7f3 100%);
            color: #2e7d32;
            border-left: 5px solid var(--success-color);
        }
        
        .alert-danger {
            background: linear-gradient(135deg, #ffebee 0%, #ffcdd2 100%);
            color: #c62828;
            border-left: 5px solid #f44336;
        }
        
        .password-strength {
            margin-top: -15px;
            margin-bottom: 20px;
        }
        
        .strength-bar {
            height: 5px;
            background: #eee;
            border-radius: 3px;
            margin-top: 5px;
            overflow: hidden;
        }
        
        .strength-fill {
            height: 100%;
            width: 0%;
            background: #eee;
            transition: all 0.3s;
        }
        
        .strength-text {
            font-size: 12px;
            margin-top: 5px;
            color: #666;
        }
        
        .requirements {
            font-size: 12px;
            margin-top: 10px;
        }
        
        .requirement {
            margin-bottom: 5px;
            transition: color 0.3s;
        }
        
        .requirement.valid {
            color: var(--success-color);
        }
        
        .requirement.invalid {
            color: #f44336;
        }
        
        .back-link {
            display: block;
            text-align: center;
            margin-top: 20px;
            color: var(--primary-color);
            text-decoration: none;
        }
        
        .back-link:hover {
            text-decoration: underline;
        }
        
        .form-text {
            font-size: 12px;
            color: #6c757d;
            margin-top: -15px;
            margin-bottom: 15px;
        }
    </style>
</head>
<body>
    <div class="register-container">
        <div class="register-header">
            <h1>Crear Cuenta</h1>
            <p>Únete a SCS Group</p>
        </div>
        
        <div class="register-body">
            <?php if ($error): ?>
                <div class="alert alert-danger">
                    <strong>⚠ Error:</strong> <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert alert-success">
                    <strong>✓ ¡Éxito!</strong> <?php echo htmlspecialchars($success); ?>
                    <p class="mb-0 mt-2"><small>Redirigiendo al login en 3 segundos...</small></p>
                </div>
            <?php endif; ?>
            
            <form method="POST" action="" id="registerForm">
                <div class="form-group">
                    <input type="text" name="nombre" class="form-control" 
                           placeholder="Nombre completo *" required
                           value="<?php echo htmlspecialchars($form_data['nombre']); ?>"
                           autocomplete="name">
                </div>
                
                <div class="form-group">
                    <input type="email" name="correo" class="form-control" 
                           placeholder="Correo electrónico *" required
                           value="<?php echo htmlspecialchars($form_data['correo']); ?>"
                           autocomplete="email">
                </div>
                
                <div class="form-group">
                    <input type="tel" name="telefono" class="form-control" 
                           placeholder="Teléfono (opcional)" 
                           value="<?php echo htmlspecialchars($form_data['telefono']); ?>"
                           autocomplete="tel">
                    <div class="form-text">Ejemplo: 3001234567</div>
                </div>
                
                <div class="form-group">
                    <input type="password" name="password" id="password" class="form-control" 
                           placeholder="Contraseña (mínimo 6 caracteres) *" required
                           autocomplete="new-password">
                    
                    <div class="password-strength">
                        <div class="strength-bar">
                            <div class="strength-fill" id="strengthFill"></div>
                        </div>
                        <div class="strength-text" id="strengthText">Seguridad de la contraseña</div>
                    </div>
                    
                    <div class="requirements">
                        <div class="requirement" id="lengthReq">✓ Al menos 6 caracteres</div>
                        <div class="requirement" id="letterReq">✓ Al menos una letra</div>
                        <div class="requirement" id="numberReq">✓ Al menos un número</div>
                    </div>
                </div>
                
                <div class="form-group">
                    <input type="password" name="confirm_password" id="confirm_password" class="form-control" 
                           placeholder="Confirmar contraseña *" required
                           autocomplete="new-password">
                    <div id="passwordMatch" class="mt-2" style="font-size: 12px;"></div>
                </div>
                
                <div class="form-check mb-4">
                    <input type="checkbox" class="form-check-input" id="terms" name="terms" required>
                    <label class="form-check-label" for="terms" style="font-size: 14px;">
                        Acepto los <a href="#" style="color: var(--primary-color);">términos y condiciones</a> *
                    </label>
                </div>
                
                <button type="submit" class="btn btn-register" id="registerButton">
                    <span id="buttonText">Registrarse</span>
                    <span id="loadingSpinner" style="display: none;">⌛ Creando cuenta...</span>
                </button>
                
                <a href="../index.php" class="back-link">¿Ya tienes cuenta? Inicia sesión</a>
            </form>
        </div>
    </div>

    <!-- Scripts -->
    <script src="../js/jquery-3.4.1.min.js"></script>
    <script>
        $(document).ready(function() {
            // Validación de fortaleza de contraseña
            $('#password').on('input', function() {
                const password = $(this).val();
                let strength = 0;
                let text = '';
                let color = '#eee';
                
                // Validar longitud
                const hasLength = password.length >= 6;
                $('#lengthReq').toggleClass('valid', hasLength).toggleClass('invalid', !hasLength && password.length > 0);
                
                // Validar letras
                const hasLetter = /[a-zA-Z]/.test(password);
                $('#letterReq').toggleClass('valid', hasLetter).toggleClass('invalid', !hasLetter && password.length > 0);
                
                // Validar números
                const hasNumber = /\d/.test(password);
                $('#numberReq').toggleClass('valid', hasNumber).toggleClass('invalid', !hasNumber && password.length > 0);
                
                // Calcular fortaleza
                if (password.length >= 8 && hasLetter && hasNumber) {
                    strength = 100;
                    text = 'Fuerte';
                    color = '#72a7ec';
                } else if (password.length >= 6 && (hasLetter || hasNumber)) {
                    strength = 66;
                    text = 'Media';
                    color = '#f39c12';
                } else if (password.length > 0) {
                    strength = 33;
                    text = 'Débil';
                    color = '#e74c3c';
                } else {
                    strength = 0;
                    text = 'Seguridad de la contraseña';
                    color = '#eee';
                }
                
                $('#strengthFill').css({
                    'width': strength + '%',
                    'background-color': color
                });
                $('#strengthText').text(text).css('color', color);
            });
            
            // Verificar coincidencia de contraseñas
            $('#confirm_password').on('input', function() {
                const password = $('#password').val();
                const confirm = $(this).val();
                const matchDiv = $('#passwordMatch');
                
                if (confirm.length === 0) {
                    matchDiv.text('').css('color', '');
                } else if (password === confirm) {
                    matchDiv.text('✓ Las contraseñas coinciden').css('color', '#85f4ee');
                } else {
                    matchDiv.text('✗ Las contraseñas no coinciden').css('color', '#e74c3c');
                }
            });
            
            // Validación del formulario
            $('#registerForm').on('submit', function(e) {
                const password = $('#password').val();
                const confirm = $('#confirm_password').val();
                const terms = $('#terms').is(':checked');
                
                // Validar términos
                if (!terms) {
                    e.preventDefault();
                    alert('Debes aceptar los términos y condiciones.');
                    return false;
                }
                
                // Validar coincidencia de contraseñas
                if (password !== confirm) {
                    e.preventDefault();
                    alert('Las contraseñas no coinciden.');
                    return false;
                }
                
                // Validar fortaleza mínima
                if (password.length < 6) {
                    e.preventDefault();
                    alert('La contraseña debe tener al menos 6 caracteres.');
                    return false;
                }
                
                // Mostrar estado de carga
                $('#buttonText').hide();
                $('#loadingSpinner').show();
                $('#registerButton').prop('disabled', true);
                
                return true;
            });
            
            // Enfocar el primer campo
            $('input[name="nombre"]').focus();
        });
    </script>
</body>
</html>