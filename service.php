<?php
// admin.php - VERSIÓN CORREGIDA CON PDO
require_once '../../includes/session_init.php'; // Carga las funciones de sesión

// Verificar si el usuario está autenticado y es administrador
// Usamos la variable de sesión estandarizada 'user_id' y 'user_rol'
if (!isset($_SESSION['user_id']) || $_SESSION['user_rol'] !== 'admin') {
    header("Location: index.php");
    exit();
}

// Usamos la conexión PDO estándar
require_once '../../config/database.php';
$database = new Database();
$db = $database->getConnection();

// Obtener todos los usuarios
$usuarios = [];
$query = "SELECT id, nombre, correo, rol, fecha_registro FROM usuarios ORDER BY fecha_registro DESC";
$stmt = $db->prepare($query);
$stmt->execute();

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $usuarios[] = $row;
}

// Procesar cambio de rol
if (isset($_POST['cambiar_rol'])) {
    $usuario_id = $_POST['usuario_id'];
    $nuevo_rol = $_POST['nuevo_rol'];
    
    $query = "UPDATE usuarios SET rol = :rol WHERE id = :id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':rol', $nuevo_rol);
    $stmt->bindParam(':id', $usuario_id);
    
    if ($stmt->execute()) {
        $mensaje = "Rol actualizado correctamente";
        header("Location: admin.php?msg=" . urlencode($mensaje));
        exit();
    } else {
        $error = "Error al actualizar el rol.";
    }
}

// Procesar eliminación de usuario
if (isset($_POST['eliminar_usuario'])) {
    $usuario_id = $_POST['usuario_id'];
    
    if ($usuario_id != $_SESSION['user_id']) {
        $query = "DELETE FROM usuarios WHERE id = :id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':id', $usuario_id);
        
        if ($stmt->execute()) {
            $mensaje = "Usuario eliminado correctamente";
            header("Location: admin.php?msg=" . urlencode($mensaje));
            exit();
        } else {
            $error = "Error al eliminar el usuario.";
        }
    } else {
        $error = "No puedes eliminarte a ti mismo";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Administración - SCS Group</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            background-color: #f5f7fa;
            color: #333;
            line-height: 1.6;
            padding: 20px;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
        }
        
        header {
            background: linear-gradient(135deg, #1e3c72, #2a5298);
            color: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 30px;
        }
        
        .header-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
        }
        
        h1 {
            font-size: 2rem;
            margin-bottom: 10px;
        }
        
        .user-info {
            text-align: right;
        }
        
        .alert {
            padding: 15px;
            border-radius: 6px;
            margin-bottom: 20px;
            font-weight: 500;
        }
        
        .alert-success {
            background-color: #d5f4e6;
            color: #27ae60;
            border: 1px solid #c3e6cb;
        }
        
        .alert-error {
            background-color: #fadbd8;
            color: #e74c3c;
            border: 1px solid #f5c6cb;
        }
        
        .nav-links {
            display: flex;
            gap: 20px;
            margin-top: 20px;
            flex-wrap: wrap;
        }
        
        .nav-links a {
            color: white;
            text-decoration: none;
            padding: 8px 16px;
            border-radius: 4px;
            background-color: rgba(255, 255, 255, 0.1);
            transition: background-color 0.3s;
        }
        
        .nav-links a:hover {
            background-color: rgba(255, 255, 255, 0.2);
        }
        
        .users-table {
            background-color: white;
            border-radius: 10px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            margin-bottom: 30px;
            overflow-x: auto;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        
        th, td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        
        th {
            background-color: #f8f9fa;
            font-weight: 600;
            color: #2c3e50;
        }
        
        tr:hover {
            background-color: #f9f9f9;
        }
        
        .btn {
            padding: 8px 15px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 500;
            transition: background-color 0.3s;
            display: inline-block;
            text-decoration: none;
            text-align: center;
            font-size: 0.9rem;
        }
        
        .btn-primary {
            background-color: #3498db;
            color: white;
        }
        
        .btn-primary:hover {
            background-color: #2980b9;
        }
        
        .btn-danger {
            background-color: #e74c3c;
            color: white;
        }
        
        .btn-danger:hover {
            background-color: #c0392b;
        }
        
        .btn-warning {
            background-color: #f39c12;
            color: white;
        }
        
        .btn-warning:hover {
            background-color: #d68910;
        }
        
        .btn-success {
            background-color: #27ae60;
            color: white;
        }
        
        .btn-success:hover {
            background-color: #219653;
        }
        
        .action-buttons {
            display: flex;
            gap: 5px;
            flex-wrap: wrap;
        }
        
        .role-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .role-admin {
            background-color: #e8f4fc;
            color: #3498db;
        }
        
        .role-user {
            background-color: #d5f4e6;
            color: #27ae60;
        }
        
        .form-inline {
            display: inline;
        }
        
        select {
            padding: 6px 10px;
            border-radius: 4px;
            border: 1px solid #ddd;
            font-size: 0.9rem;
        }
    </style>
</head>
<body>
    <div class="container">
        <header>
            <div class="header-info">
                <div>
                    <h1><i class="fas fa-user-shield"></i> Panel de Administración</h1>
                    <p>Bienvenido, <?php echo $_SESSION['user_nombre']; ?></p>
                </div>
                <div class="user-info">
                    <p><strong>Rol:</strong> <?php echo $_SESSION['user_rol']; ?></p>
                    <p><strong>Correo:</strong> <?php echo $_SESSION['user_correo']; ?></p>
                </div>
            </div>
            
            <div class="nav-links">
                <a href="index.html"><i class="fas fa-home"></i> Inicio</a>
                <a href="workers.html"><i class="fas fa-users"></i> Trabajadores</a>
                <a href="calendar.html"><i class="fas fa-calendar"></i> Calendario</a>
                <a href="logout.php" style="background-color: #e74c3c;"><i class="fas fa-sign-out-alt"></i> Cerrar sesión</a>
            </div>
        </header>
        
        <?php if (isset($_GET['msg'])): ?>
            <div class="alert alert-success">
                <?php echo htmlspecialchars($_GET['msg']); ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($error)): ?>
            <div class="alert alert-error">
                <?php echo $error; ?>
            </div>
        <?php endif; ?>
        
        <div class="users-table">
            <h2><i class="fas fa-users"></i> Gestión de Usuarios</h2>
            <p>Total de usuarios registrados: <?php echo count($usuarios); ?></p>
            
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nombre</th>
                        <th>Correo</th>
                        <th>Rol</th>
                        <th>Fecha de Registro</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($usuarios) > 0): ?>
                        <?php foreach ($usuarios as $usuario): ?>
                            <tr>
                                <td><?php echo $usuario['id']; ?></td>
                                <td><?php echo htmlspecialchars($usuario['nombre']); ?></td>
                                <td><?php echo htmlspecialchars($usuario['correo']); ?></td>
                                <td>
                                    <span class="role-badge role-<?php echo $usuario['rol']; ?>">
                                        <?php echo $usuario['rol']; ?>
                                    </span>
                                </td>
                                <td><?php echo date('d/m/Y H:i', strtotime($usuario['fecha_registro'])); ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <!-- Formulario para cambiar rol -->
                                        <form method="POST" action="" class="form-inline">
                                            <input type="hidden" name="usuario_id" value="<?php echo $usuario['id']; ?>">
                                            <select name="nuevo_rol" required>
                                                <option value="usuario" <?php echo $usuario['rol'] == 'usuario' ? 'selected' : ''; ?>>Usuario</option>
                                                <option value="admin" <?php echo $usuario['rol'] == 'admin' ? 'selected' : ''; ?>>Administrador</option>
                                            </select>
                                            <button type="submit" name="cambiar_rol" class="btn btn-primary">Cambiar Rol</button>
                                        </form>
                                        
                                        <!-- Botón para eliminar usuario -->
                                        <?php if ($usuario['id'] != $_SESSION['user_id']): ?>
                                            <form method="POST" action="" class="form-inline" onsubmit="return confirm('¿Estás seguro de eliminar este usuario?');">
                                                <input type="hidden" name="usuario_id" value="<?php echo $usuario['id']; ?>">
                                                <button type="submit" name="eliminar_usuario" class="btn btn-danger">Eliminar</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" style="text-align: center; padding: 30px;">
                                <p>No hay usuarios registrados.</p>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <div style="background-color: white; border-radius: 10px; padding: 25px; box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);">
            <h2><i class="fas fa-chart-bar"></i> Estadísticas</h2>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-top: 20px;">
                <div style="background-color: #f8f9fa; padding: 20px; border-radius: 8px; text-align: center; border-top: 4px solid #3498db;">
                    <h3 style="font-size: 2rem; margin: 10px 0; color: #2c3e50;"><?php echo count($usuarios); ?></h3>
                    <p style="color: #666; font-size: 0.9rem;">Usuarios Totales</p>
                </div>
                <div style="background-color: #f8f9fa; padding: 20px; border-radius: 8px; text-align: center; border-top: 4px solid #27ae60;">
                    <h3 style="font-size: 2rem; margin: 10px 0; color: #2c3e50;"><?php echo count(array_filter($usuarios, fn($u) => $u['rol'] === 'admin')); ?></h3>
                    <p style="color: #666; font-size: 0.9rem;">Administradores</p>
                </div>
                <div style="background-color: #f8f9fa; padding: 20px; border-radius: 8px; text-align: center; border-top: 4px solid #f39c12;">
                    <h3 style="font-size: 2rem; margin: 10px 0; color: #2c3e50;"><?php echo count(array_filter($usuarios, fn($u) => $u['rol'] === 'usuario')); ?></h3>
                    <p style="color: #666; font-size: 0.9rem;">Usuarios Normales</p>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/js/all.min.js"></script>
</body>
</html>