<?php
// order_details.php
require_once 'includes/session_init.php';
requireLogin('index.php');

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die("ID de orden no válido");
}

$order_id = intval($_GET['id']);

require_once 'config/database.php';
$database = new Database();
$pdo = $database->getConnection();

// Obtener información de la orden
$stmt = $pdo->prepare("SELECT o.*, u.nombre as cliente, u.correo, u.telefono 
                       FROM ordenes o 
                       JOIN usuarios u ON o.usuario_id = u.id 
                       WHERE o.id = ?");
$stmt->execute([$order_id]);
$orden = $stmt->fetch();

if (!$orden) {
    die("Orden no encontrada");
}

// Obtener detalles de la orden
$stmt = $pdo->prepare("SELECT od.*, s.nombre as servicio_nombre 
                       FROM orden_detalles od 
                       JOIN servicios s ON od.servicio_id = s.id 
                       WHERE od.orden_id = ?");
$stmt->execute([$order_id]);
$detalles = $stmt->fetchAll();
?>
<div class="order-details">
    <h5>Orden #<?php echo $orden['id']; ?></h5>
    
    <div class="row mb-4">
        <div class="col-md-6">
            <p><strong>Cliente:</strong> <?php echo htmlspecialchars($orden['cliente']); ?></p>
            <p><strong>Email:</strong> <?php echo htmlspecialchars($orden['correo']); ?></p>
            <p><strong>Teléfono:</strong> <?php echo htmlspecialchars($orden['telefono'] ?? 'No registrado'); ?></p>
        </div>
        <div class="col-md-6">
            <p><strong>Fecha:</strong> <?php echo date('d/m/Y H:i:s', strtotime($orden['fecha'])); ?></p>
            <p><strong>Estado:</strong> 
                <span class="badge bg-<?php 
                    echo $orden['estado'] == 'completado' ? 'success' : 
                         ($orden['estado'] == 'pendiente' ? 'warning' : 'danger'); 
                ?>">
                    <?php echo ucfirst($orden['estado']); ?>
                </span>
            </p>
        </div>
    </div>
    
    <h6>Detalles de los servicios:</h6>
    <div class="table-responsive">
        <table class="table table-sm">
            <thead>
                <tr>
                    <th>Servicio</th>
                    <th>Cantidad</th>
                    <th>Precio Unitario</th>
                    <th>Subtotal</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($detalles as $detalle): ?>
                <tr>
                    <td><?php echo htmlspecialchars($detalle['servicio_nombre']); ?></td>
                    <td><?php echo $detalle['cantidad']; ?></td>
                    <td>$<?php echo number_format($detalle['precio_unitario'], 2); ?></td>
                    <td>$<?php echo number_format($detalle['precio_unitario'] * $detalle['cantidad'], 2); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" class="text-end"><strong>Total:</strong></td>
                    <td><strong>$<?php echo number_format($orden['total'], 2); ?></strong></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>