<?php
// export_orders.php
require_once 'includes/session_init.php';
requireRole('admin');

require_once 'config/database.php';
$database = new Database();
$pdo = $database->getConnection();

// Obtener todas las órdenes
$stmt = $pdo->query("SELECT o.*, u.nombre as cliente, u.correo 
                     FROM ordenes o 
                     JOIN usuarios u ON o.usuario_id = u.id 
                     ORDER BY o.fecha DESC");
$ordenes = $stmt->fetchAll();

// Crear archivo CSV
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=ordenes_scs_group_' . date('Y-m-d') . '.csv');

$output = fopen('php://output', 'w');

// Encabezados
fputcsv($output, [
    'ID Orden',
    'Cliente',
    'Email',
    'Fecha',
    'Estado',
    'Total ($)'
]);

// Datos
foreach ($ordenes as $orden) {
    fputcsv($output, [
        $orden['id'],
        $orden['cliente'],
        $orden['correo'],
        date('d/m/Y H:i', strtotime($orden['fecha'])),
        $orden['estado'],
        number_format($orden['total'], 2)
    ]);
}

fclose($output);
exit();