<?php
// C:\xampp\htdocs\scs-group\profile.php
session_start();

// Verificar autenticación
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: index.php");
    exit();
}

require_once '../../config/database.php';

// Obtener datos del usuario
$database = new Database();
$db = $database->getConnection();

$query = "SELECT nombre, correo, rol, fecha_registro FROM usuarios WHERE id = :id";
$stmt = $db->prepare($query);
$stmt->bindParam(':id', $_SESSION['user_id']);
$stmt->execute();
$usuario = $stmt->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi Perfil - SCS Group</title>
    <link rel="stylesheet" href="css/bootstrap.css">
</head>
<body>
    <?php include 'partials/header.php'; ?>
    
    <div class="container mt-5">
        <h2>Mi Perfil</h2>
        <div class="card">
            <div class="card-body">
                <p><strong>Nombre:</strong> <?php echo htmlspecialchars($usuario['nombre']); ?></p>
                <p><strong>Correo:</strong> <?php echo htmlspecialchars($usuario['correo']); ?></p>
                <p><strong>Rol:</strong> <?php echo htmlspecialchars($usuario['rol']); ?></p>
                <p><strong>Fecha de registro:</strong> <?php echo $usuario['fecha_registro']; ?></p>
                <a href="dashboard.php" class="btn btn-primary">Volver al Dashboard</a>
            </div>
        </div>
    </div>
</body>
</html>