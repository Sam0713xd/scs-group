<?php


// calendar.php - Versión completa con base de datos y exportación

// Crear directorio de uploads si no existe
 $upload_dir = 'uploads/actividades/';
if (!file_exists($upload_dir)) {
    if (!mkdir($upload_dir, 0755, true)) { // Cambiado a 0755 por seguridad
        die("Error: No se pudo crear el directorio de uploads. Por favor, crea manualmente la carpeta 'uploads/actividades/' con permisos de escritura.");
    }
    
    // Archivos de seguridad
    file_put_contents($upload_dir . '.htaccess', "Order Deny,Allow\nDeny from all");
    file_put_contents($upload_dir . 'index.html', '<html><body><h1>Acceso restringido</h1></body></html>');
}

// Verificar que el directorio tiene permisos de escritura
if (!is_writable($upload_dir)) {
    die("Error: El directorio 'uploads/actividades/' no tiene permisos de escritura. Por favor, cambia los permisos a 755.");
}

// Incluir archivos necesarios (solo una vez cada uno)
require_once __DIR__ . '/../../includes/session_init.php';
requireLogin();

require_once __DIR__ . '/../../includes/calendar_db.php';

 $current_user = getCurrentUser();
if (!$current_user) {
    header("Location: ../../index.php");
    exit();
}

 $user_id = $current_user['id'];
 $user_nombre = $current_user['nombre'];
 $user_rol = $current_user['rol'];

// Instanciar la clase de base de datos
 $calendarDB = new CalendarDB();

// Definir permisos basados en el rol
 $puede_editar = ($user_rol == 'admin');
 $puede_ver_cheques = ($user_rol == 'admin' || $user_rol == 'supervisor');
 $puede_ver_fotos = ($user_rol == 'admin' || $user_rol == 'supervisor');

// Variables para datos iniciales
 $current_date_obj = new DateTime();
 $current_year = $current_date_obj->format('Y');
 $current_month = $current_date_obj->format('n');

// Si se especifica mes/año en URL
if (isset($_GET['year']) && isset($_GET['month'])) {
    $current_year = intval($_GET['year']);
    $current_month = intval($_GET['month']);
    $current_date_obj = new DateTime("{$current_year}-{$current_month}-01");
}

// Función para obtener actividades del mes actual
function getMonthlyActivities($year, $month) {
    global $calendarDB;
    
    // Calcular primer y último día del mes
    $first_day = "$year-" . str_pad($month, 2, '0', STR_PAD_LEFT) . "-01";
    $last_day = date("Y-m-t", strtotime($first_day));
    
    // Obtener actividades del mes usando el método de la clase
    $activities = $calendarDB->getActivitiesByDateRange($first_day, $last_day);
    
    // Organizar por fecha para el frontend
    $organized = [];
    foreach ($activities as $activity) {
        $date_key = $activity['fecha'];
        if (!isset($organized[$date_key])) {
            $organized[$date_key] = [];
        }
        
        // Obtener cheques y fotos para esta actividad
        $activity['cheques'] = $calendarDB->getChequesByActivity($activity['id']);
        $activity['fotos'] = $calendarDB->getFotosByActivity($activity['id']);
        
        $organized[$date_key][] = $activity;
    }
    
    return $organized;
}

// Función para obtener actividades para exportación
function getActivitiesForExport($startDate = null, $endDate = null) {
    global $calendarDB;
    
    // Si no se especifican fechas, obtener todas las actividades
    if (!$startDate || !$endDate) {
        $activities = $calendarDB->getAllActivities();
    } else {
        $activities = $calendarDB->getActivitiesByDateRange($startDate, $endDate);
    }
    
    // Agregar información adicional a cada actividad
    foreach ($activities as &$activity) {
        $activity['cheques'] = $calendarDB->getChequesByActivity($activity['id']);
        $activity['fotos'] = $calendarDB->getFotosByActivity($activity['id']);
        $activity['creador_nombre'] = $calendarDB->getUserName($activity['usuario_creador_id']);
    }
    
    return $activities;
}

// Procesar acciones POST (incluyendo exportación)
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    header('Content-Type: application/json');
    
    $action = $_POST['action'] ?? '';
    $response = ['success' => false, 'message' => 'Acción no válida'];
    
    try {
        switch ($action) {
            case 'save_activity':
                if ($puede_editar) {
                    $data = [
                        'fecha' => $_POST['fecha'],
                        'tipo_actividad' => $_POST['tipo_actividad'],
                        'lote' => $_POST['lote'],
                        'constructora' => $_POST['constructora'],
                        'direccion' => $_POST['direccion'],
                        'descripcion' => $_POST['descripcion'] ?? '',
                        'hora' => !empty($_POST['hora']) ? $_POST['hora'] . ':00' : null,
                        'usuario_creador_id' => $user_id
                    ];
                    
                    // Determinar si es creación o actualización
                    if (!empty($_POST['actividad_id']) && is_numeric($_POST['actividad_id'])) {
                        $success = $calendarDB->updateActivity($_POST['actividad_id'], $data);
                        $message = $success ? 'Actividad actualizada correctamente' : 'Error al actualizar la actividad';
                        $activity_id = $_POST['actividad_id'];
                    } else {
                        $data['usuario_creador_id'] = $user_id;
                        $success = $calendarDB->createActivity($data);
                        $message = $success ? 'Actividad creada correctamente' : 'Error al crear la actividad';
                        $activity_id = $success ? $calendarDB->getLastInsertId() : null;
                    }
                    
                    $response = [
                        'success' => $success,
                        'message' => $message,
                        'activity_id' => $activity_id
                    ];
                } else {
                    $response = ['success' => false, 'message' => 'No tienes permisos para esta acción'];
                }
                break;
                
            case 'delete_activity':
                if ($puede_editar && !empty($_POST['actividad_id'])) {
                    $success = $calendarDB->deleteActivity($_POST['actividad_id'], $user_id);
                    $response = [
                        'success' => $success,
                        'message' => $success ? 'Actividad eliminada correctamente' : 'Error al eliminar la actividad'
                    ];
                } else {
                    $response = ['success' => false, 'message' => 'No tienes permisos o ID no válido'];
                }
                break;
                
            case 'save_cheque':
                if ($puede_editar && !empty($_POST['actividad_id'])) {
                    $data = [
                        'actividad_id' => $_POST['actividad_id'],
                        'numero_cheque' => $_POST['numero_cheque'],
                        'banco' => $_POST['banco'],
                        'valor' => $_POST['valor'],
                        'fecha_cheque' => $_POST['fecha_cheque'],
                        'descripcion' => $_POST['descripcion'] ?? ''
                    ];
                    
                    if (!empty($_POST['cheque_id']) && is_numeric($_POST['cheque_id'])) {
                        $success = $calendarDB->updateCheque($_POST['cheque_id'], $data);
                        $message = $success ? 'Cheque actualizado correctamente' : 'Error al actualizar el cheque';
                    } else {
                        $success = $calendarDB->addCheque($data);
                        $message = $success ? 'Cheque guardado correctamente' : 'Error al guardar el cheque';
                    }
                    
                    $response = [
                        'success' => $success,
                        'message' => $message
                    ];
                } else {
                    $response = ['success' => false, 'message' => 'No tienes permisos o actividad no válida'];
                }
                break;
                
            case 'delete_cheque':
                if ($puede_editar && !empty($_POST['cheque_id']) && !empty($_POST['actividad_id'])) {
                    $success = $calendarDB->deleteCheque($_POST['cheque_id'], $_POST['actividad_id']);
                    $response = [
                        'success' => $success,
                        'message' => $success ? 'Cheque eliminado correctamente' : 'Error al eliminar el cheque'
                    ];
                } else {
                    $response = ['success' => false, 'message' => 'No tienes permisos o datos no válidos'];
                }
                break;
                
            case 'save_foto':
                if ($puede_editar && !empty($_POST['actividad_id']) && isset($_FILES['foto'])) {
                    $upload_dir = 'uploads/actividades/';
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0755, true);
                    }
                    
                    $file = $_FILES['foto'];
                    $file_name = uniqid() . '_' . basename($file['name']);
                    $file_path = $upload_dir . $file_name;
                    
                    if (move_uploaded_file($file['tmp_name'], $file_path)) {
                        $data = [
                            'actividad_id' => $_POST['actividad_id'],
                            'nombre_archivo' => $file_name,
                            'ruta_archivo' => $file_path,
                            'tipo_mime' => $file['type'],
                            'tamano' => $file['size'],
                            'descripcion' => $_POST['descripcion'] ?? ''
                        ];
                        
                        $success = $calendarDB->saveFotoInfo($data);
                        $response = [
                            'success' => $success,
                            'message' => $success ? 'Foto subida correctamente' : 'Error al guardar la foto',
                            'foto_url' => $success ? $file_path : null
                        ];
                    } else {
                        $response = ['success' => false, 'message' => 'Error al subir el archivo'];
                    }
                } else {
                    $response = ['success' => false, 'message' => 'No tienes permisos o datos no válidos'];
                }
                break;
                
            case 'delete_foto':
                if ($puede_editar && !empty($_POST['foto_id']) && !empty($_POST['actividad_id'])) {
                    // Primero obtener la ruta del archivo para eliminarlo
                    $query = "SELECT ruta_archivo FROM fotos_actividades WHERE id = :foto_id AND actividad_id = :actividad_id";
                    $stmt = $calendarDB->getConnection()->prepare($query);
                    $stmt->execute([
                        ':foto_id' => $_POST['foto_id'],
                        ':actividad_id' => $_POST['actividad_id']
                    ]);
                    $foto = $stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($foto && file_exists($foto['ruta_archivo'])) {
                        unlink($foto['ruta_archivo']);
                    }
                    
                    $success = $calendarDB->deleteFoto($_POST['foto_id'], $_POST['actividad_id']);
                    $response = [
                        'success' => $success,
                        'message' => $success ? 'Foto eliminada correctamente' : 'Error al eliminar la foto'
                    ];
                } else {
                    $response = ['success' => false, 'message' => 'No tienes permisos o datos no válidos'];
                }
                break;
                
            case 'search_activities':
                if (!empty($_POST['query'])) {
                    $activities = $calendarDB->searchActivities($_POST['query']);
                    
                    // Agregar cheques y fotos a cada actividad
                    foreach ($activities as &$activity) {
                        $activity['cheques'] = $calendarDB->getChequesByActivity($activity['id']);
                        $activity['fotos'] = $calendarDB->getFotosByActivity($activity['id']);
                    }
                    
                    $response = [
                        'success' => true,
                        'activities' => $activities
                    ];
                } else {
                    $response = ['success' => false, 'message' => 'Consulta vacía'];
                }
                break;
                
            case 'export_day':
                if ($puede_editar && !empty($_POST['date'])) {
                    $date = $_POST['date'];
                    $activities = getActivitiesForExport($date, $date);
                    $has_photos = false;
                    
                    foreach ($activities as $activity) {
                        if (!empty($activity['fotos'])) {
                            $has_photos = true;
                            break;
                        }
                    }
                    
                    $response = [
                        'success' => true,
                        'activities' => $activities,
                        'has_photos' => $has_photos,
                        'message' => 'Datos listos para exportación'
                    ];
                } else {
                    $response = ['success' => false, 'message' => 'No tienes permisos o fecha no válida'];
                }
                break;
                
            case 'export_week':
                if ($puede_editar && !empty($_POST['start']) && !empty($_POST['end'])) {
                    $start = $_POST['start'];
                    $end = $_POST['end'];
                    $activities = getActivitiesForExport($start, $end);
                    $has_photos = false;
                    
                    foreach ($activities as $activity) {
                        if (!empty($activity['fotos'])) {
                            $has_photos = true;
                            break;
                        }
                    }
                    
                    $response = [
                        'success' => true,
                        'activities' => $activities,
                        'has_photos' => $has_photos,
                        'message' => 'Datos listos para exportación'
                    ];
                } else {
                    $response = ['success' => false, 'message' => 'No tienes permisos o fechas no válidas'];
                }
                break;
                
            case 'export_month':
                if ($puede_editar && !empty($_POST['year']) && !empty($_POST['month'])) {
                    $year = $_POST['year'];
                    $month = $_POST['month'];
                    $start = date("{$year}-{$month}-01");
                    $end = date("{$year}-{$month}-t");
                    $activities = getActivitiesForExport($start, $end);
                    $has_photos = false;
                    
                    foreach ($activities as $activity) {
                        if (!empty($activity['fotos'])) {
                            $has_photos = true;
                            break;
                        }
                    }
                    
                    $response = [
                        'success' => true,
                        'activities' => $activities,
                        'has_photos' => $has_photos,
                        'message' => 'Datos listos para exportación'
                    ];
                } else {
                    $response = ['success' => false, 'message' => 'No tienes permisos o datos no válidos'];
                }
                break;
                
            case 'export_range':
                if ($puede_editar && !empty($_POST['start']) && !empty($_POST['end'])) {
                    $start = $_POST['start'];
                    $end = $_POST['end'];
                    $activities = getActivitiesForExport($start, $end);
                    $has_photos = false;
                    
                    foreach ($activities as $activity) {
                        if (!empty($activity['fotos'])) {
                            $has_photos = true;
                            break;
                        }
                    }
                    
                    $response = [
                        'success' => true,
                        'activities' => $activities,
                        'has_photos' => $has_photos,
                        'message' => 'Datos listos para exportación'
                    ];
                } else {
                    $response = ['success' => false, 'message' => 'No tienes permisos o fechas no válidas'];
                }
                break;
                
            case 'export_all':
                if ($puede_editar) {
                    $activities = getActivitiesForExport();
                    $has_photos = false;
                    
                    foreach ($activities as $activity) {
                        if (!empty($activity['fotos'])) {
                            $has_photos = true;
                            break;
                        }
                    }
                    
                    $response = [
                        'success' => true,
                        'activities' => $activities,
                        'has_photos' => $has_photos,
                        'message' => 'Datos listos para exportación'
                    ];
                } else {
                    $response = ['success' => false, 'message' => 'No tienes permisos para exportar'];
                }
                break;
        }
    } catch (Exception $e) {
        $response = ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
    }
    
    echo json_encode($response);
    exit;
}

// Obtener actividades del mes actual para JavaScript
 $monthly_activities = getMonthlyActivities($current_year, $current_month);

// Convertir a formato JSON para JavaScript
 $activities_json = json_encode($monthly_activities);

// Mapeo de constructoras a colores (para frontend)
 $constructoraColors = [
    'Pulte' => '#82A3FC',
    'Fischer' => '#00913F',
    'Beazer' => '#F80000',
    'Onyx' => '#9C9C9C',
    'Dr Horton' => '#7438D2'
];

// Mapeo de constructoras a nombres completos
 $constructoraNames = [
    'Pulte' => 'Pulte',
    'Fischer' => 'Fischer',
    'Beazer' => 'Beazer',
    'Onyx' => 'Onyx',
    'Dr Horton' => 'Dr Horton'
];

// Incluir header
include __DIR__ . '/../../partials/header.php';
?>
    <!-- SheetJS para exportar a Excel -->
    <script src="https://cdn.sheetjs.com/xlsx-0.20.2/package/dist/xlsx.full.min.js"></script>
    <!-- jsPDF para exportar fotos a PDF -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <!-- jsPDF-AutoTable para tablas en PDF -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.28/jspdf.plugin.autotable.min.js"></script>
    <!-- html2canvas para capturar imágenes -->
    <script src="https://html2canvas.hertzen.com/dist/html2canvas.min.js"></script>
    <!-- slider stylesheet -->
    <link rel="stylesheet" type="text/css"
        href="https://cdnjs.cloudflare.com/ajax/libs/OwlCarousel2/2.1.3/assets/owl.carousel.min.css" />
    
    <style>
    /* ========== ESTILO 1 - PARA EL MENÚ SUPERIOR CORREGIDO ========== */
    /*header section*/
    .sub_page .hero_area {
        height: auto;
    }

    .hero_area.sub_pages {
        height: auto;
    }

    .header_section {
        background-color: #000000 !important;
        font-family: "Poppins", sans-serif;
        padding: 10px 0;
    }

    .custom_nav-container .navbar-nav .nav-item {
        margin: 0 5px !important;
    }

    .custom_nav-container .navbar-nav .nav-item .nav-link {
    padding: 8px 8px !important;
    color: #ffffff !important;
    text-align: center;
    position: relative;
    white-space: nowrap;
    font-size: 0.85rem;
}

    .custom_nav-container .navbar-nav .nav-item .nav-link::before {
        content: "";
        display: none;
        position: absolute;
        bottom: 3px;
        left: 50%;
        width: 17px;
        height: 4px;
        -webkit-transform: translateX(-50%);
                transform: translateX(-50%);
        background-color: #ff4f5a;
        border-radius: 5px;
    }

    .custom_nav-container .navbar-nav .nav-item .nav-link:hover::before {
        display: block;
    }

    .custom_nav-container .navbar-nav .nav-item.active a::before {
        display: block;
    }

    .custom_nav-container .navbar-nav .nav-item.active .nav-link {
        color: #ffffff !important;
        font-weight: 600;
    }

    .custom_nav-container .nav_search-btn {
        background-image: url(../images/search-icon.png);
        background-size: 22px;
        background-repeat: no-repeat;
        background-position-y: 7px;
        width: 35px;
        height: 35px;
        padding: 0;
        border: none;
    }

    .navbar-brand {
        display: -webkit-box;
        display: -ms-flexbox;
        display: flex;
        -webkit-box-align: center;
            -ms-flex-align: center;
                align-items: center;
    }

    .navbar-brand img {
        width: 45px;
        margin-right: 5px;
    }

    .navbar-brand span {
        font-weight: bold;
        font-size: 24px;
        color: #ffffff !important;
    }

    .custom_nav-container {
        z-index: 99999;
        padding: 0;
    }

    .custom_nav-container .navbar-toggler {
        outline: none;
        order: 2;
        margin-left: auto;
    }

    .custom_nav-container .navbar-toggler .navbar-toggler-icon {
        background-image: url(../images/menu.png);
        background-size: 42px;
    }

    .navbar {
        display: flex;
        align-items: center;
        width: 100%;
    }

    .navbar-brand {
        margin-right: 20px;
    }

    .navbar-toggler-icon {
        background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' width='30' height='30' viewBox='0 0 30 30'%3e%3cpath stroke='rgba(255, 255, 255, 0.9)' stroke-linecap='round' stroke-miterlimit='10' stroke-width='2' d='M4 7h22M4 15h22M4 23h22'/%3e%3c/svg%3e") !important;
    }

    .navbar-toggler {
        border: 1px solid rgba(255, 255, 255, 0.2);
    }

    .nav-link {
        font-family: 'Roboto', sans-serif;
        font-weight: 500;
        transition: all 0.3s;
    }

    .nav-link:hover {
        color: #ff4f5a !important;
        transform: translateY(-2px);
    }

    .dropdown-menu {
        background-color: #333 !important;
        border: none;
        box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
    }

    .dropdown-item {
        color: #ffffff !important;
        padding: 10px 20px;
    }

    .dropdown-item:hover {
        background-color: #ff4f5a !important;
        color: #ffffff !important;
    }

    .dropdown-divider {
        border-top: 1px solid #555;
    }

    /* ========== AJUSTES RESPONSIVE PARA EL MENÚ ========== */
   @media (max-width: 992px) {
            .header_section .navbar-nav {
                flex-direction: column !important;
                width: 100%;
                text-align: center;
                margin-top: 15px;
            }
            
            .custom_nav-container .navbar-nav .nav-item {
                margin: 5px 0 !important;
                width: 100%;
            }
            
            .custom_nav-container .navbar-nav .nav-item .nav-link {
                padding: 12px 20px !important;
                display: block;
                width: 100%;
            }
            
            .navbar-collapse {
                background-color: rgba(0, 0, 0, 0.95);
                padding: 20px;
                border-radius: 0 0 10px 10px;
            }
        }

    @media (min-width: 993px) {
        .navbar-collapse {
            display: flex !important;
            justify-content: center;
            flex-grow: 1;
        }
        
        .navbar-nav {
            justify-content: center;
        }
    }


    /* ========== ESTILO 2 - CALENDARIO ========== */
    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    }

    body {
    background-color: #f5f7fa;
    color: #333;
    padding: 0;
}

    .container {
        max-width: 1200px;
        margin: 0 auto;
    }

    .container > header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 20px;
        padding-bottom: 15px;
        border-bottom: 1px solid #e1e4e8;
        margin-top: 20px;
        flex-wrap: wrap;
        gap: 15px;
    }

    h1 {
        color: #2c3e50;
    }

    .permission-indicator {
        display: inline-block;
        padding: 5px 15px;
        border-radius: 20px;
        font-size: 0.9rem;
        font-weight: 600;
        margin-left: 20px;
        vertical-align: middle;
    }

    .admin-indicator {
        background-color: #dc3545;
        color: white;
    }

    .supervisor-indicator {
        background-color: #ffc107;
        color: #212529;
    }

    .usuario-indicator {
        background-color: #6c757d;
        color: white;
    }

    .trabajador-indicator {
        background-color: #17a2b8;
        color: white;
    }

    .search-container {
        margin-bottom: 20px;
        position: relative;
        width: 100%;
        max-width: 500px;
        margin-left: auto;
        margin-right: auto;
    }

    .search-box {
        position: relative;
        width: 100%;
    }

    #search-input {
        width: 100%;
        padding: 12px 20px;
        padding-right: 50px;
        border: 2px solid #3498db;
        border-radius: 25px;
        font-size: 1rem;
        transition: all 0.3s;
        box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    }

    #search-input:focus {
        outline: none;
        border-color: #2980b9;
        box-shadow: 0 2px 10px rgba(52, 152, 219, 0.3);
    }

    .search-icon {
        position: absolute;
        right: 15px;
        top: 50%;
        transform: translateY(-50%);
        color: #3498db;
        font-size: 1.2rem;
        pointer-events: none;
    }

    .search-results {
        position: absolute;
        top: 100%;
        left: 0;
        right: 0;
        background-color: white;
        border: 1px solid #ddd;
        border-radius: 10px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        max-height: 400px;
        overflow-y: auto;
        z-index: 1000;
        display: none;
        margin-top: 5px;
    }

    .search-result-item {
        padding: 15px;
        border-bottom: 1px solid #eee;
        cursor: pointer;
        transition: background-color 0.2s;
    }

    .search-result-item:hover {
        background-color: #f8f9fa;
    }

    .search-result-item:last-child {
        border-bottom: none;
    }

    .result-title {
        font-weight: bold;
        color: #2c3e50;
        margin-bottom: 5px;
        font-size: 1.1rem;
    }

    .result-details {
        display: flex;
        justify-content: space-between;
        font-size: 0.9rem;
        color: #666;
    }

    .result-date {
        color: #3498db;
        font-weight: 500;
    }

    .result-occurrences {
        background-color: #e8f4fd;
        padding: 10px;
        margin-top: 10px;
        border-radius: 5px;
        border-left: 3px solid #3498db;
    }

    .occurrence-item {
        padding: 8px;
        margin: 5px 0;
        background-color: white;
        border: 1px solid #e1e4e8;
        border-radius: 4px;
        cursor: pointer;
        transition: all 0.2s;
    }

    .occurrence-item:hover {
        background-color: #3498db;
        color: white;
        border-color: #3498db;
    }

    .occurrence-date {
        font-weight: 500;
    }

    .occurrence-count {
        float: right;
        background-color: #27ae60;
        color: white;
        padding: 2px 8px;
        border-radius: 10px;
        font-size: 0.8rem;
    }

    .no-results {
        padding: 20px;
        text-align: center;
        color: #95a5a6;
        font-style: italic;
    }

    .view-controls {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 15px;
        flex-wrap: wrap;
    }

    .view-btn {
        background-color: #6c757d;
        color: white;
        border: none;
        padding: 8px 15px;
        border-radius: 4px;
        cursor: pointer;
        transition: all 0.3s;
        font-size: 0.9rem;
    }

    .view-btn.active {
        background-color: #3498db;
        font-weight: bold;
    }

    .view-btn:hover:not(.active) {
        background-color: #5a6268;
    }

    .view-navigation {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 15px;
        flex-wrap: wrap;
    }

    .view-navigation button {
        background-color: #3498db;
        color: white;
        border: none;
        padding: 8px 15px;
        border-radius: 4px;
        cursor: pointer;
        transition: background-color 0.3s;
        display: flex;
        align-items: center;
        gap: 5px;
    }

    .view-navigation button:hover {
        background-color: #2980b9;
    }

    .view-navigation .nav-icon {
        font-size: 1.1em;
    }

    .current-range {
        font-size: 1.1rem;
        font-weight: bold;
        min-width: 200px;
        text-align: center;
        padding: 8px 15px;
        background-color: #f8f9fa;
        border-radius: 4px;
        border: 1px solid #e1e4e8;
    }

    .range-controls {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 15px;
        flex-wrap: wrap;
    }

    .range-controls input {
        padding: 8px 12px;
        border: 1px solid #ddd;
        border-radius: 4px;
        width: 120px;
    }

    .range-controls button {
        background-color: #17a2b8;
        color: white;
        border: none;
        padding: 8px 15px;
        border-radius: 4px;
        cursor: pointer;
        transition: background-color 0.3s;
    }

    .range-controls button:hover {
        background-color: #138496;
    }

    .calendar-controls {
        display: flex;
        align-items: center;
        gap: 15px;
        flex-wrap: wrap;
    }

    .calendar-controls button {
        background-color: #3498db;
        color: white;
        border: none;
        padding: 8px 15px;
        border-radius: 4px;
        cursor: pointer;
        transition: background-color 0.3s;
    }

    .calendar-controls button:hover {
        background-color: #2980b9;
    }

    .current-month {
        font-size: 1.2rem;
        font-weight: bold;
        min-width: 200px;
        text-align: center;
    }

    .export-buttons {
        display: flex;
        gap: 10px;
        margin-bottom: 20px;
        flex-wrap: wrap;
    }

    .export-btn {
        background-color: #27ae60;
        color: white;
        border: none;
        padding: 8px 15px;
        border-radius: 4px;
        cursor: pointer;
        transition: background-color 0.3s;
        display: flex;
        align-items: center;
        gap: 5px;
    }

    .export-btn:hover {
        background-color: #219653;
    }

    .export-btn i {
        font-style: normal;
        font-size: 1.1em;
    }

    .calendar {
        display: grid;
        grid-template-columns: repeat(7, 1fr);
        gap: 1px;
        background-color: #ddd;
        border: 1px solid #ddd;
        border-radius: 8px;
        overflow: hidden;
        box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
    }

    .calendar.day-view {
        grid-template-columns: 1fr;
        max-height: 600px;
        overflow-y: auto;
    }

    .calendar.week-view {
        grid-template-columns: repeat(7, 1fr);
    }

    .calendar.month-view {
        grid-template-columns: repeat(7, 1fr);
    }

    .calendar.range-view {
        grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    }

    .day-header {
        background-color: #2c3e50;
        color: white;
        padding: 12px;
        text-align: center;
        font-weight: bold;
    }

    .day {
        background-color: white;
        padding: 10px;
        min-height: 120px;
        position: relative;
        cursor: pointer;
        transition: background-color 0.2s;
    }

    .day:hover {
        background-color: #f8f9fa;
    }

    .day-number {
        font-weight: bold;
        margin-bottom: 5px;
    }

    .other-month {
        background-color: #f8f9fa;
        color: #aaa;
    }

    .today {
        background-color: #e8f4fd;
    }

    .today .day-number {
        color: #3498db;
        font-weight: bold;
    }

    .activity {
        background-color: #3498db;
        color: white;
        padding: 3px 6px;
        border-radius: 3px;
        font-size: 0.8rem;
        margin-bottom: 3px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        cursor: pointer;
    }

    .activity:hover {
        opacity: 0.9;
    }

    .activity-title-main {
        font-weight: bold;
        font-size: 0.9em;
        margin-bottom: 2px;
    }

    .activity-description {
        font-size: 0.75em;
        opacity: 0.9;
        white-space: normal;
        line-height: 1.2;
    }

    .activity-cheque {
        font-size: 0.75em;
        background-color: rgba(255, 255, 255, 0.2);
        padding: 1px 4px;
        border-radius: 2px;
        margin-top: 2px;
        display: inline-block;
    }

    .day-view .day {
        min-height: auto;
        border-bottom: 1px solid #eee;
        cursor: default;
    }

    .day-view .day-header {
        background-color: #3498db;
    }

    .day-view .day-number {
        font-size: 1.2em;
        color: #2c3e50;
    }

    .range-view .day {
        min-height: 100px;
    }

    .range-view .day-header {
        background-color: #9b59b6;
    }

    .modal-overlay {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background-color: rgba(0, 0, 0, 0.5);
        display: none;
        z-index: 1000;
        align-items: center;
        justify-content: center;
    }

    .modal {
        background-color: white;
        border-radius: 8px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.2);
        width: 90%;
        max-width: 800px;
        max-height: 90vh;
        overflow-y: auto;
        position: relative;
        animation: modalFadeIn 0.3s ease-out;
    }

    .modal.fullscreen {
        width: 95%;
        height: 95vh;
        max-width: none;
        max-height: none;
    }

    @keyframes modalFadeIn {
        from {
            opacity: 0;
            transform: translateY(-20px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .modal-header {
        padding: 20px;
        border-bottom: 1px solid #e1e4e8;
        display: flex;
        justify-content: space-between;
        align-items: center;
        background-color: #2c3e50;
        color: white;
        border-radius: 8px 8px 0 0;
    }

    .modal-header h2 {
        margin: 0;
        font-size: 1.5rem;
    }

    .modal-close {
        background: none;
        border: none;
        color: white;
        font-size: 1.5rem;
        cursor: pointer;
        padding: 5px;
    }

    .modal-body {
        padding: 20px;
    }

    .form-group {
        margin-bottom: 15px;
    }

    label {
        display: block;
        margin-bottom: 5px;
        font-weight: 500;
    }

    input, textarea, select {
        width: 100%;
        padding: 10px;
        border: 1px solid #ddd;
        border-radius: 4px;
        font-size: 1rem;
    }

    textarea {
        min-height: 80px;
        resize: vertical;
    }

    .form-buttons {
        display: flex;
        justify-content: flex-end;
        gap: 10px;
        margin-top: 20px;
        flex-wrap: wrap;
    }

    .btn {
        padding: 10px 20px;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        font-weight: 500;
        transition: background-color 0.3s;
    }

    .btn-primary {
        background-color: #3498db;
        color: white;
    }

    .btn-primary:hover {
        background-color: #2980b9;
    }

    .btn-secondary {
        background-color: #95a5a6;
        color: white;
    }

    .btn-secondary:hover {
        background-color: #7f8c8d;
    }

    .btn-fullscreen {
        background-color: #9b59b6;
        color: white;
    }

    .btn-fullscreen:hover {
        background-color: #8e44ad;
    }

    .activity-info {
        margin-bottom: 15px;
    }

    .activity-info strong {
        display: inline-block;
        width: 120px;
        vertical-align: top;
    }

    .activity-info span {
        display: inline-block;
        width: calc(100% - 130px);
        vertical-align: top;
    }

    .cheque-section {
        background-color: #f8f9fa;
        padding: 15px;
        border-radius: 6px;
        margin-top: 20px;
        border-left: 4px solid #27ae60;
    }

    .cheque-section h3 {
        margin-bottom: 10px;
        color: #2c3e50;
    }

    .cheque-item {
        background-color: white;
        padding: 10px;
        border-radius: 4px;
        margin-bottom: 10px;
        border: 1px solid #e1e4e8;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .cheque-info {
        flex: 1;
    }

    .cheque-actions {
        display: flex;
        gap: 5px;
    }

    .cheque-btn {
        padding: 4px 8px;
        border: none;
        border-radius: 3px;
        cursor: pointer;
        font-size: 0.8rem;
    }

    .add-cheque-btn {
        background-color: #27ae60;
        color: white;
        margin-top: 10px;
    }

    .add-cheque-btn:hover {
        background-color: #219653;
    }

    .delete-cheque-btn {
        background-color: #e74c3c;
        color: white;
    }

    .delete-cheque-btn:hover {
        background-color: #c0392b;
    }

    .edit-cheque-btn {
        background-color: #3498db;
        color: white;
    }

    .edit-cheque-btn:hover {
        background-color: #2980b9;
    }

    .cheque-form {
        background-color: #e8f4fd;
        padding: 15px;
        border-radius: 6px;
        margin-top: 15px;
        border: 1px solid #3498db;
        display: none;
    }

    .delete-btn {
        background-color: #e74c3c;
        color: white;
        padding: 8px 15px;
        border: none;
        border-radius: 4px;
        cursor: pointer;
        margin-top: 10px;
    }

    .delete-btn:hover {
        background-color: #c0392b;
    }

    .form-row {
        display: flex;
        gap: 15px;
    }

    .form-row .form-group {
        flex: 1;
    }

    .currency-input {
        position: relative;
    }

    .currency-input:before {
        content: "$";
        position: absolute;
        left: 10px;
        top: 50%;
        transform: translateY(-50%);
        color: #666;
    }

    .currency-input input {
        padding-left: 25px;
    }

    .photos-section {
        background-color: #f8f9fa;
        padding: 15px;
        border-radius: 6px;
        margin-top: 20px;
        border-left: 4px solid #f39c12;
    }

    .photos-section h3 {
        margin-bottom: 10px;
        color: #2c3e50;
    }

    .photo-upload-area {
        border: 2px dashed #3498db;
        border-radius: 8px;
        padding: 30px;
        text-align: center;
        margin-bottom: 20px;
        cursor: pointer;
        transition: background-color 0.3s;
    }

    .photo-upload-area:hover {
        background-color: #e8f4fd;
    }

    .photo-upload-area i {
        font-size: 3rem;
        color: #3498db;
        margin-bottom: 10px;
    }

    .photos-preview {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
        gap: 10px;
        margin-top: 15px;
    }

    .photo-item {
        position: relative;
        border-radius: 4px;
        overflow: hidden;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
    }

    .photo-item img {
        width: 100%;
        height: 150px;
        object-fit: cover;
        display: block;
    }

    .photo-remove {
        position: absolute;
        top: 5px;
        right: 5px;
        background-color: rgba(231, 76, 60, 0.9);
        color: white;
        border: none;
        border-radius: 50%;
        width: 25px;
        height: 25px;
        cursor: pointer;
        font-size: 0.8rem;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .permission-notice {
        background-color: #fff3cd;
        border: 1px solid #ffeaa7;
        color: #856404;
        padding: 15px;
        border-radius: 5px;
        margin: 15px 0;
        text-align: center;
    }

    .permission-notice i {
        margin-right: 10px;
    }

    .loading {
        text-align: center;
        padding: 20px;
        color: #666;
    }

    .loading-spinner {
        border: 4px solid #f3f3f3;
        border-top: 4px solid #3498db;
        border-radius: 50%;
        width: 40px;
        height: 40px;
        animation: spin 1s linear infinite;
        margin: 0 auto 10px;
    }

    @keyframes spin {
        0% { transform: rotate(0deg); }
        100% { transform: rotate(360deg); }
    }

    @media (max-width: 768px) {
        body {
            padding: 10px;
        }
        
        .calendar {
            grid-template-columns: repeat(7, 1fr);
        }
        
        .calendar.range-view {
            grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
        }
        
        .day {
            min-height: 100px;
            padding: 5px;
        }
        
        .activity {
            font-size: 0.7rem;
        }
        
        .activity-title-main {
            font-size: 0.8em;
        }
        
        .activity-description {
            font-size: 0.7em;
        }
        
        .container > header {
            flex-direction: column;
            gap: 15px;
        }
        
        .form-row {
            flex-direction: column;
            gap: 0;
        }
        
        .export-buttons {
            flex-wrap: wrap;
        }
        
        .calendar-controls {
            flex-wrap: wrap;
            justify-content: center;
        }
        
        .modal {
            width: 95%;
        }
        
        .view-controls, .range-controls, .view-navigation {
            justify-content: center;
        }
        
        .search-container {
            max-width: 100%;
        }
    }

    /* ========== AJUSTES FINALES ========== */
    .hero_area {
        min-height: auto;
        margin-top: 0;
    }

    .container {
        margin-top: 30px;
    }

    @media (min-width: 993px) {
        .dropdown-menu {
            position: absolute !important;
        }
    }



    
/* Asegurar que el modal se muestre correctamente incluso si hay reglas de estilo conflictivas */
#modal-overlay[style*="display"] {
    display: flex !important;
}

#modal-overlay[style*="flex"] {
    display: flex !important;
    position: fixed !important;
    top: 0 !important;
    left: 0 !important;
    right: 0 !important;
    bottom: 0 !important;
    z-index: 99999 !important;
    background-color: rgba(0, 0, 0, 0.5) !important;
    align-items: center !important;
    justify-content: center !important;
}

/* Asegurar que el modal dentro sea visible */
#modal-overlay[style*="flex"] #modal {
    display: block !important;
    position: relative !important;
    z-index: 100000 !important;
}

/* Eliminar cualquier regla que pueda estar ocultando el modal */
.modal-overlay {
    /* NO usar display: none !important aquí */
}

    </style>

        <div class="container">
            <header>
                <h1>Calendario de Actividades TRIM</h1>
                <div class="calendar-controls">
                    <button id="prev-month">Mes Anterior</button>
                    <div class="current-month" id="current-month"><?php 
                        echo $current_date_obj->format('F Y');
                    ?></div>
                    <button id="next-month">Mes Siguiente</button>
                    <button id="today-btn">Hoy</button>
                </div>
            </header>

            <!-- Notificación de permisos -->
            <?php if ($user_rol == 'usuario' || $user_rol == 'trabajador'): ?>
            <div class="permission-notice">
                <i class="fas fa-info-circle"></i>
                <strong>Modo de visualización:</strong> Puedes ver el calendario y las actividades, pero no realizar modificaciones.
            </div>
            <?php endif; ?>

            <!-- Barra de búsqueda -->
            <div class="search-container">
                <div class="search-box">
                    <input type="text" id="search-input" placeholder="Buscar actividades: lote/constructora/dirección/actividad...">
                    <div class="search-icon">🔍</div>
                    <div class="search-results" id="search-results"></div>
                </div>
            </div>

            <!-- Controles de vista -->
            <div class="view-controls">
                <button class="view-btn active" data-view="month">Vista Mensual</button>
                <button class="view-btn" data-view="week">Vista Semanal</button>
                <button class="view-btn" data-view="day">Vista Diaria</button>
                <button class="view-btn" data-view="range">Rango Personalizado</button>
            </div>

            <!-- Navegación específica por vista -->
            <div class="view-navigation" id="view-navigation" style="display: none;">
                <button id="prev-view">
                    <span class="nav-icon">◀</span> Anterior
                </button>
                <div class="current-range" id="current-range"></div>
                <button id="next-view">
                    Siguiente <span class="nav-icon">▶</span>
                </button>
            </div>

            <div class="range-controls" id="range-controls" style="display: none;">
                <label for="start-date">Fecha Inicio:</label>
                <input type="date" id="start-date">
                <label for="end-date">Fecha Fin:</label>
                <input type="date" id="end-date">
                <label for="range-days">Días a mostrar:</label>
                <input type="number" id="range-days" min="1" max="31" value="7" placeholder="Número de días">
                <button id="apply-range">Aplicar Rango</button>
            </div>

            <?php if ($puede_editar): ?>
            <div class="export-buttons">
                <button class="export-btn" id="export-current">
                    <i>📅</i> Exportar Vista Actual
                </button>
                <button class="export-btn" id="export-day">
                    <i>📅</i> Exportar Día
                </button>
                <button class="export-btn" id="export-week">
                    <i>📆</i> Exportar Semana
                </button>
                <button class="export-btn" id="export-month">
                    <i>📊</i> Exportar Mes
                </button>
                <button class="export-btn" id="export-range">
                    <i>📈</i> Exportar Rango Actual
                </button>
                <button class="export-btn" id="export-all">
                    <i>💾</i> Exportar Todo
                </button>
            </div>
            <?php endif; ?>

            <div class="calendar month-view" id="calendar">
                <!-- Los días se generarán con JavaScript -->
            </div>

            <!-- Modal flotante para actividades -->
            <div class="modal-overlay" id="modal-overlay">
                <div class="modal" id="modal">
                    <div class="modal-header">
                        <h2 id="modal-title">Detalles de Actividad</h2>
                        <div>
                            <button class="btn btn-fullscreen" id="fullscreen-toggle">Pantalla Completa</button>
                            <button class="modal-close" id="modal-close">&times;</button>
                        </div>
                    </div>
                    <div class="modal-body">
                        <div id="activity-form-container" style="display: none;">
                            <form id="activity-form-element" method="POST">
                                <input type="hidden" name="action" value="save_activity">
                                <input type="hidden" id="activity-id" name="actividad_id" value="">
                                <input type="hidden" id="activity-date" name="fecha" value="">
                                
                                <div class="form-group">
                                    <label for="activity-type">Tipo de Actividad:</label>
                                    <select id="activity-type" name="tipo_actividad" required>
                                        <option value="" disabled selected>Seleccione el tipo</option>
                                        <option value="Trim 1">Trim 1</option>
                                        <option value="Trim Final">Trim Final</option>
                                    </select>
                                </div>
                                <div class="form-row">
                                    <div class="form-group">
                                        <label for="activity-lote">Lote de la Casa:</label>
                                        <input type="text" id="activity-lote" name="lote" placeholder="Ej: Lote 15" required>
                                    </div>
                                    <div class="form-group">
                                        <label for="activity-color">Constructora:</label>
                                        <select id="activity-color" name="constructora" required>
                                            <option value="" disabled selected>Seleccione constructora</option>
                                            <option value="Pulte">Pulte</option>
                                            <option value="Fischer">Fischer</option>
                                            <option value="Beazer">Beazer</option>
                                            <option value="Onyx">Onyx</option>
                                            <option value="Dr Horton">Dr Horton</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label for="activity-direccion">Dirección:</label>
                                    <textarea id="activity-direccion" name="direccion" placeholder="Ingrese la dirección completa de la casa" required></textarea>
                                </div>
                                <div class="form-group">
                                    <label for="activity-descripcion">Descripción Adicional:</label>
                                    <textarea id="activity-descripcion" name="descripcion" placeholder="Ingrese detalles adicionales sobre la actividad"></textarea>
                                </div>
                                <div class="form-group">
                                    <label for="activity-time">Hora:</label>
                                    <input type="time" id="activity-time" name="hora">
                                </div>
                                
                                <!-- Sección para cargar fotos (solo admin) -->
                                <?php if ($user_rol == 'admin'): ?>
                                <div class="photos-section">
                                    <h3>Fotos de la Actividad</h3>
                                    <div class="photo-upload-area" id="photo-upload-area">
                                        <i>📷</i>
                                        <p>Haz clic o arrastra fotos aquí para subirlas</p>
                                        <input type="file" id="photo-input" accept="image/*" multiple style="display: none;">
                                    </div>
                                    <div class="photos-preview" id="photos-preview">
                                        <!-- Las previsualizaciones de fotos aparecerán aquí -->
                                    </div>
                                </div>
                                <?php endif; ?>
                                
                                <div class="form-buttons">
                                    <button type="button" class="btn btn-secondary" id="cancel-activity">Cancelar</button>
                                    <?php if ($user_rol == 'admin'): ?>
                                    <button type="submit" class="btn btn-primary">Guardar Actividad</button>
                                    <?php endif; ?>
                                </div>
                            </form>
                        </div>

                        <div id="activity-details" style="display: none;">
                            <div class="activity-info">
                                <strong>Fecha:</strong> <span id="detail-date"></span>
                            </div>
                            <div class="activity-info">
                                <strong>Tipo de Actividad:</strong> <span id="detail-type"></span>
                            </div>
                            <div class="activity-info">
                                <strong>Lote:</strong> <span id="detail-lote"></span>
                            </div>
                            <div class="activity-info">
                                <strong>Constructora:</strong> <span id="detail-color"></span>
                            </div>
                            <div class="activity-info">
                                <strong>Dirección:</strong> <span id="detail-direccion"></span>
                            </div>
                            <div class="activity-info">
                                <strong>Descripción:</strong> <span id="detail-descripcion"></span>
                            </div>
                            <div class="activity-info">
                                <strong>Hora:</strong> <span id="detail-time"></span>
                            </div>
                            
                            <!-- Sección para mostrar fotos (solo admin y supervisor) -->
                            <?php if ($user_rol == 'admin' || $user_rol == 'supervisor'): ?>
                            <div class="photos-section" id="detail-photos-section">
                                <h3>Fotos de la Actividad</h3>
                                <div class="photos-preview" id="detail-photos-preview">
                                    <!-- Las fotos se mostrarán aquí -->
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <!-- Sección de Cheques (solo admin) -->
                            <?php if ($user_rol == 'admin'): ?>
                            <div class="cheque-section">
                                <h3>Cheques Asociados</h3>
                                <div id="cheques-list">
                                    <!-- Los cheques se mostrarán aquí -->
                                </div>
                                <button class="btn add-cheque-btn" id="add-cheque-btn">+ Agregar Cheque</button>
                                
                                <div class="cheque-form" id="cheque-form">
                                    <h4 id="cheque-form-title">Nuevo Cheque</h4>
                                    <form id="cheque-form-element">
                                        <input type="hidden" id="cheque-activity-id" name="actividad_id" value="">
                                        <input type="hidden" id="cheque-id" name="cheque_id" value="">
                                        <div class="form-row">
                                            <div class="form-group">
                                                <label for="cheque-numero">Número de Cheque:</label>
                                                <input type="text" id="cheque-numero" name="numero_cheque" placeholder="Ej: 001234" required>
                                            </div>
                                            <div class="form-group">
                                                <label for="cheque-banco">Banco:</label>
                                                <input type="text" id="cheque-banco" name="banco" placeholder="Ej: Banco Nacional" required>
                                            </div>
                                        </div>
                                        <div class="form-row">
                                            <div class="form-group currency-input">
                                                <label for="cheque-valor">Valor:</label>
                                                <input type="number" id="cheque-valor" name="valor" placeholder="0.00" step="0.01" min="0" required>
                                            </div>
                                            <div class="form-group">
                                                <label for="cheque-fecha">Fecha del Cheque:</label>
                                                <input type="date" id="cheque-fecha" name="fecha_cheque" required>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label for="cheque-descripcion">Descripción:</label>
                                            <textarea id="cheque-descripcion" name="descripcion" placeholder="Descripción del cheque"></textarea>
                                        </div>
                                        <div class="form-buttons">
                                            <button type="button" class="btn btn-secondary" id="cancel-cheque">Cancelar</button>
                                            <button type="submit" class="btn btn-primary">Guardar Cheque</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <div class="form-buttons">
                                <?php if ($user_rol == 'admin'): ?>
                                <button class="btn btn-secondary" id="edit-activity">Editar Actividad</button>
                                <button class="btn delete-btn" id="delete-activity">Eliminar Actividad</button>
                                <?php else: ?>
                                <button class="btn btn-secondary" id="close-details">Cerrar</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    <script>
        // Variables globales
        let currentDate = new Date(<?php echo $current_year; ?>, <?php echo $current_month - 1; ?>, 1);
        let activities = <?php echo $activities_json; ?>;
        let selectedDate = null;
        let selectedActivityId = null;
        let editingActivityId = null;
        let editingChequeId = null;
        let currentPhotos = [];
        let isFullscreen = false;
        let currentView = 'month';
        let rangeStartDate = null;
        let rangeEndDate = null;
        let searchTimeout = null;

        // Permisos del usuario (obtenidos de PHP)
        const userRole = '<?php echo $user_rol; ?>';
        const canEdit = <?php echo $puede_editar ? 'true' : 'false'; ?>;
        const canViewCheques = <?php echo $puede_ver_cheques ? 'true' : 'false'; ?>;
        const canViewPhotos = <?php echo $puede_ver_fotos ? 'true' : 'false'; ?>;

        // Mapeo de constructoras a colores
        const constructoraColors = <?php echo json_encode($constructoraColors); ?>;
        const constructoraNames = <?php echo json_encode($constructoraNames); ?>;

        // Inicializar el calendario
        document.addEventListener('DOMContentLoaded', function() {
            renderCalendar();
            setupEventListeners();
            setupViewControls();
            setupSearch();
            updateViewNavigation();
            
            // Configurar fechas por defecto para el rango
            const today = new Date();
            const weekStart = new Date(today);
            weekStart.setDate(today.getDate() - today.getDay());
            const weekEnd = new Date(today);
            weekEnd.setDate(today.getDate() + (6 - today.getDay()));
            
            document.getElementById('start-date').valueAsDate = weekStart;
            document.getElementById('end-date').valueAsDate = weekEnd;
            
            // Configurar permisos en el frontend
            setupPermissions();
        });


        // Agregar justo después de showModal(); en showActivityForm
console.log('Verificando visibilidad del modal:');
const overlay = document.getElementById('modal-overlay');
console.log('Display del overlay:', window.getComputedStyle(overlay).display);
console.log('Z-index del overlay:', window.getComputedStyle(overlay).zIndex);

        document.addEventListener('DOMContentLoaded', function() {
    // AGREGAR ESTA FUNCIÓN DE DIAGNÓSTICO
    function diagnosticarFormulario() {
        console.log('\n=== DIAGNÓSTICO DEL FORMULARIO ===');
        console.log('Usuario puede editar:', canEdit);
        console.log('Rol del usuario:', userRole);
        console.log('Actividades cargadas:', Object.keys(activities).length, 'fechas');
        
        const elementosRequeridos = {
            // Modal
            'modal-overlay': document.getElementById('modal-overlay'),
            'modal': document.getElementById('modal'),
            'modal-title': document.getElementById('modal-title'),
            'modal-close': document.getElementById('modal-close'),
            
            // Contenedores
            'activity-form-container': document.getElementById('activity-form-container'),
            'activity-details': document.getElementById('activity-details'),
            
            // Formulario
            'activity-form-element': document.getElementById('activity-form-element'),
            'activity-id': document.getElementById('activity-id'),
            'activity-date': document.getElementById('activity-date'),
            'activity-type': document.getElementById('activity-type'),
            'activity-lote': document.getElementById('activity-lote'),
            'activity-color': document.getElementById('activity-color'),
            'activity-direccion': document.getElementById('activity-direccion'),
            'activity-descripcion': document.getElementById('activity-descripcion'),
            'activity-time': document.getElementById('activity-time'),
            
            // Botones
            'cancel-activity': document.getElementById('cancel-activity'),
            'edit-activity': document.getElementById('edit-activity'),
            'delete-activity': document.getElementById('delete-activity'),
            
            // Fotos (si aplica)
            'photos-preview': document.getElementById('photos-preview'),
            'photo-upload-area': document.getElementById('photo-upload-area'),
            'photo-input': document.getElementById('photo-input')
        };
        
        let errores = 0;
        for (const [id, elemento] of Object.entries(elementosRequeridos)) {
            if (elemento) {
                console.log(`✓ ${id}: encontrado`);
            } else {
                console.error(`✗ ${id}: NO ENCONTRADO`);
                errores++;
            }
        }
        
        if (errores > 0) {
            console.error(`\n⚠️ SE ENCONTRARON ${errores} ELEMENTOS FALTANTES`);
            console.error('Revisa el HTML y asegúrate de que todos los IDs estén correctos');
        } else {
            console.log('\n✅ TODOS LOS ELEMENTOS ENCONTRADOS');
        }
        
        console.log('=== FIN DIAGNÓSTICO ===\n');
    }
    
    // Llamar diagnóstico después de 1 segundo
    setTimeout(diagnosticarFormulario, 1000);
    
    // ... resto del código existente de DOMContentLoaded ...
    renderCalendar();
    setupEventListeners();
    // etc.
});


        // Configurar permisos en el frontend
        function setupPermissions() {
            // Si no puede editar, ocultar botones de exportación
            if (!canEdit) {
                const exportButtons = document.querySelectorAll('.export-btn');
                exportButtons.forEach(btn => {
                    if (btn.id !== 'export-current') {
                        btn.style.display = 'none';
                    }
                });
                
                // Cambiar mensaje del botón exportar vista actual
                document.getElementById('export-current').innerHTML = '<i>📅</i> Ver Vista Actual';
            }
        }

        // Configurar event listeners
        function setupEventListeners() {
            document.getElementById('prev-month').addEventListener('click', prevMonth);
            document.getElementById('next-month').addEventListener('click', nextMonth);
            document.getElementById('today-btn').addEventListener('click', goToToday);
            document.getElementById('cancel-activity').addEventListener('click', closeModal);
            
            // Modal (todos pueden cerrarlo)
            document.getElementById('modal-close').addEventListener('click', closeModal);
            document.getElementById('modal-overlay').addEventListener('click', function(e) {
                if (e.target === this) {
                    closeModal();
                }
            });
            
            // Botón de pantalla completa
            document.getElementById('fullscreen-toggle').addEventListener('click', toggleFullscreen);
            
            // Rango personalizado
            document.getElementById('apply-range').addEventListener('click', applyRange);
            
            // Navegación por vista
            document.getElementById('prev-view').addEventListener('click', prevView);
            document.getElementById('next-view').addEventListener('click', nextView);
            
            // Solo configurar eventos de edición si tiene permisos
            if (canEdit) {
                document.getElementById('activity-form-element').addEventListener('submit', saveActivity);
                document.getElementById('edit-activity').addEventListener('click', editActivity);
                document.getElementById('delete-activity').addEventListener('click', function() {
                    if (selectedActivityId && selectedDate) {
                        deleteActivity(selectedActivityId, selectedDate);
                    } else {
                        alert('No se puede eliminar la actividad. ID no encontrado.');
                    }
                });
                
                // Botones de exportación
                document.getElementById('export-current').addEventListener('click', exportCurrentView);
                document.getElementById('export-day').addEventListener('click', exportDay);
                document.getElementById('export-week').addEventListener('click', exportWeek);
                document.getElementById('export-month').addEventListener('click', exportMonth);
                document.getElementById('export-range').addEventListener('click', exportRange);
                document.getElementById('export-all').addEventListener('click', exportAll);
                
                // Botones de cheques (solo admin)
                if (userRole === 'admin') {
                    setupPhotoUpload();
                    document.getElementById('add-cheque-btn').addEventListener('click', showChequeForm);
                    document.getElementById('cancel-cheque').addEventListener('click', hideChequeForm);
                    document.getElementById('cheque-form-element').addEventListener('submit', saveCheque);
                }
            } else {
                // Para usuarios sin permisos de edición
                document.getElementById('close-details').addEventListener('click', closeModal);
                
                // Cambiar función de exportar vista actual a solo visualización
                document.getElementById('export-current').addEventListener('click', function() {
                    alert('Esta es una vista de solo lectura. Solo el administrador puede exportar datos.');
                });
            }
        }

        // Configurar controles de vista
        function setupViewControls() {
            const viewButtons = document.querySelectorAll('.view-btn');
            viewButtons.forEach(button => {
                button.addEventListener('click', function() {
                    // Quitar clase active de todos los botones
                    viewButtons.forEach(btn => btn.classList.remove('active'));
                    // Agregar clase active al botón clickeado
                    this.classList.add('active');
                    
                    // Cambiar vista
                    currentView = this.dataset.view;
                    
                    // Mostrar/ocultar controles de rango
                    const rangeControls = document.getElementById('range-controls');
                    const viewNavigation = document.getElementById('view-navigation');
                    
                    if (currentView === 'range') {
                        rangeControls.style.display = 'flex';
                        viewNavigation.style.display = 'flex';
                    } else if (currentView === 'day' || currentView === 'week') {
                        rangeControls.style.display = 'none';
                        viewNavigation.style.display = 'flex';
                    } else {
                        rangeControls.style.display = 'none';
                        viewNavigation.style.display = 'none';
                    }
                    
                    // Actualizar navegación
                    updateViewNavigation();
                    
                    // Renderizar calendario con nueva vista
                    renderCalendar();
                });
            });
        }

        // Configurar búsqueda
        function setupSearch() {
            const searchInput = document.getElementById('search-input');
            const searchResults = document.getElementById('search-results');
            
            searchInput.addEventListener('input', function() {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(() => {
                    performSearch(this.value.trim());
                }, 300);
            });
            
            searchInput.addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    performSearch(this.value.trim());
                }
            });
            
            // Cerrar resultados al hacer clic fuera
            document.addEventListener('click', function(e) {
                if (!searchResults.contains(e.target) && e.target !== searchInput) {
                    searchResults.style.display = 'none';
                }
            });
        }

        // Configurar carga de fotos (solo admin)
        function setupPhotoUpload() {
            const photoInput = document.getElementById('photo-input');
            const uploadArea = document.getElementById('photo-upload-area');
            
            if (photoInput && uploadArea) {
                uploadArea.addEventListener('click', () => {
                    photoInput.click();
                });
                
                uploadArea.addEventListener('dragover', (e) => {
                    e.preventDefault();
                    uploadArea.style.backgroundColor = '#e8f4fd';
                });
                
                uploadArea.addEventListener('dragleave', () => {
                    uploadArea.style.backgroundColor = '';
                });
                
                uploadArea.addEventListener('drop', (e) => {
                    e.preventDefault();
                    uploadArea.style.backgroundColor = '';
                    const files = Array.from(e.dataTransfer.files);
                    handlePhotoFiles(files);
                });
                
                photoInput.addEventListener('change', (e) => {
                    const files = Array.from(e.target.files);
                    handlePhotoFiles(files);
                });
            }
        }

        // Manejar archivos de fotos
        function handlePhotoFiles(files) {
            const validFiles = files.filter(file => file.type.startsWith('image/'));
            
            validFiles.forEach(file => {
                const reader = new FileReader();
                reader.onload = function(e) {
                    currentPhotos.push({
                        name: file.name,
                        dataUrl: e.target.result,
                        timestamp: new Date().toISOString(),
                        file: file
                    });
                    updatePhotoPreview();
                };
                reader.readAsDataURL(file);
            });
        }

        // Actualizar previsualización de fotos
        function updatePhotoPreview() {
            const preview = document.getElementById('photos-preview');
            if (preview) {
                preview.innerHTML = '';
                
                currentPhotos.forEach((photo, index) => {
                    const photoItem = document.createElement('div');
                    photoItem.className = 'photo-item';
                    
                    const img = document.createElement('img');
                    img.src = photo.dataUrl;
                    img.alt = photo.name;
                    
                    const removeBtn = document.createElement('button');
                    removeBtn.className = 'photo-remove';
                    removeBtn.innerHTML = '×';
                    removeBtn.addEventListener('click', (e) => {
                        e.stopPropagation();
                        currentPhotos.splice(index, 1);
                        updatePhotoPreview();
                    });
                    
                    photoItem.appendChild(img);
                    photoItem.appendChild(removeBtn);
                    preview.appendChild(photoItem);
                });
            }
        }

        // Mostrar fotos en los detalles
        function showPhotosInDetails(photos) {
            const preview = document.getElementById('detail-photos-preview');
            if (!preview) return;
            
            preview.innerHTML = '';
            
            if (!photos || photos.length === 0) {
                const section = document.getElementById('detail-photos-section');
                if (section) section.style.display = 'none';
                return;
            }
            
            const section = document.getElementById('detail-photos-section');
            if (section) section.style.display = 'block';
            
            photos.forEach((photo, index) => {
                const photoItem = document.createElement('div');
                photoItem.className = 'photo-item';
                
                const img = document.createElement('img');
                img.src = '<?php echo $upload_dir; ?>' + photo.nombre_archivo;
                img.alt = photo.nombre_archivo;
                img.style.cursor = 'pointer';
                img.addEventListener('click', () => {
                    window.open('<?php echo $upload_dir; ?>' + photo.nombre_archivo, '_blank');
                });
                
                photoItem.appendChild(img);
                preview.appendChild(photoItem);
            });
        }

        // Renderizar el calendario según la vista actual
        function renderCalendar() {
            const calendarElement = document.getElementById('calendar');
            calendarElement.innerHTML = '';
            
            // Remover todas las clases de vista
            calendarElement.classList.remove('month-view', 'week-view', 'day-view', 'range-view');
            // Agregar clase de vista actual
            calendarElement.classList.add(`${currentView}-view`);

            // Actualizar el título del mes
            document.getElementById('current-month').textContent = 
                currentDate.toLocaleDateString('es-ES', { month: 'long', year: 'numeric' }).toUpperCase();

            switch(currentView) {
                case 'month':
                    renderMonthView(calendarElement);
                    break;
                case 'week':
                    renderWeekView(calendarElement);
                    break;
                case 'day':
                    renderDayView(calendarElement);
                    break;
                case 'range':
                    renderRangeView(calendarElement);
                    break;
            }
        }

        // Renderizar vista mensual
        function renderMonthView(calendarElement) {
            // Añadir encabezados de días
            const daysOfWeek = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
            daysOfWeek.forEach(day => {
                const dayHeader = document.createElement('div');
                dayHeader.className = 'day-header';
                dayHeader.textContent = day;
                calendarElement.appendChild(dayHeader);
            });

            // Obtener información del mes actual
            const year = currentDate.getFullYear();
            const month = currentDate.getMonth();

            // Obtener el primer día del mes y el último día del mes
            const firstDay = new Date(year, month, 1);
            const lastDay = new Date(year, month + 1, 0);

            // Obtener el día de la semana del primer día (0 = Domingo, 1 = Lunes, etc.)
            const firstDayOfWeek = firstDay.getDay();

            // Obtener el último día del mes anterior
            const prevMonthLastDay = new Date(year, month, 0).getDate();

            // Añadir días del mes anterior
            for (let i = firstDayOfWeek - 1; i >= 0; i--) {
                const dayElement = createDayElement(prevMonthLastDay - i, true, year, month - 1);
                calendarElement.appendChild(dayElement);
            }

            // Añadir días del mes actual
            for (let i = 1; i <= lastDay.getDate(); i++) {
                const dayElement = createDayElement(i, false, year, month);
                
                // Marcar si es hoy
                const today = new Date();
                if (i === today.getDate() && 
                    month === today.getMonth() && 
                    year === today.getFullYear()) {
                    dayElement.classList.add('today');
                }
                
                calendarElement.appendChild(dayElement);
            }

            // Calcular cuántos días del próximo mes necesitamos agregar
            const totalCells = 42; // 6 semanas * 7 días
            const daysInCalendar = firstDayOfWeek + lastDay.getDate();
            const nextMonthDays = totalCells - daysInCalendar;

            // Añadir días del próximo mes
            for (let i = 1; i <= nextMonthDays; i++) {
                const dayElement = createDayElement(i, true, year, month + 1);
                calendarElement.appendChild(dayElement);
            }
        }

        // Renderizar vista semanal
        function renderWeekView(calendarElement) {
            // Añadir encabezados de días
            const daysOfWeek = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
            daysOfWeek.forEach(day => {
                const dayHeader = document.createElement('div');
                dayHeader.className = 'day-header';
                dayHeader.textContent = day;
                calendarElement.appendChild(dayHeader);
            });

            // Obtener el inicio de la semana (domingo)
            const weekStart = new Date(currentDate);
            weekStart.setDate(currentDate.getDate() - currentDate.getDay());
            
            // Añadir los 7 días de la semana
            for (let i = 0; i < 7; i++) {
                const dayDate = new Date(weekStart);
                dayDate.setDate(weekStart.getDate() + i);
                
                const dayElement = createDayElementForDate(dayDate);
                
                // Marcar si es hoy
                const today = new Date();
                if (dayDate.toDateString() === today.toDateString()) {
                    dayElement.classList.add('today');
                }
                
                calendarElement.appendChild(dayElement);
            }
        }

        // Renderizar vista diaria
        function renderDayView(calendarElement) {
            // Añadir encabezado del día
            const dayHeader = document.createElement('div');
            dayHeader.className = 'day-header';
            dayHeader.textContent = currentDate.toLocaleDateString('es-ES', { 
                weekday: 'long', 
                year: 'numeric', 
                month: 'long', 
                day: 'numeric' 
            }).toUpperCase();
            calendarElement.appendChild(dayHeader);
            
            // Añadir el día
            const dayElement = createDayElementForDate(currentDate);
            dayElement.classList.add('today');
            calendarElement.appendChild(dayElement);
        }

        // Renderizar vista de rango personalizado
        function renderRangeView(calendarElement) {
            if (!rangeStartDate || !rangeEndDate) {
                // Usar rango por defecto (7 días desde hoy)
                rangeStartDate = new Date();
                rangeEndDate = new Date();
                rangeEndDate.setDate(rangeStartDate.getDate() + 6);
            }
            
            // Calcular número de días en el rango
            const timeDiff = Math.abs(rangeEndDate - rangeStartDate);
            const diffDays = Math.ceil(timeDiff / (1000 * 60 * 60 * 24)) + 1;
            
            // Limitar a máximo 31 días (tamaño de mes)
            const maxDays = Math.min(diffDays, 31);
            
            // Crear encabezados para cada día
            for (let i = 0; i < maxDays; i++) {
                const currentDay = new Date(rangeStartDate);
                currentDay.setDate(rangeStartDate.getDate() + i);
                
                const dayHeader = document.createElement('div');
                dayHeader.className = 'day-header';
                dayHeader.textContent = currentDay.toLocaleDateString('es-ES', { 
                    weekday: 'short',
                    day: 'numeric',
                    month: 'short'
                });
                calendarElement.appendChild(dayHeader);
                
                const dayElement = createDayElementForDate(currentDay);
                
                // Marcar si es hoy
                const today = new Date();
                if (currentDay.toDateString() === today.toDateString()) {
                    dayElement.classList.add('today');
                }
                
                calendarElement.appendChild(dayElement);
            }
        }

        // Aplicar rango personalizado
        function applyRange() {
            const startDateInput = document.getElementById('start-date');
            const endDateInput = document.getElementById('end-date');
            const daysInput = document.getElementById('range-days');
            
            if (startDateInput.value && daysInput.value) {
                rangeStartDate = new Date(startDateInput.value);
                rangeEndDate = new Date(startDateInput.value);
                rangeEndDate.setDate(rangeStartDate.getDate() + parseInt(daysInput.value) - 1);
                
                // Actualizar campo de fecha fin
                endDateInput.valueAsDate = rangeEndDate;
                
                // Actualizar navegación
                updateViewNavigation();
                
                renderCalendar();
            } else {
                alert('Por favor, seleccione una fecha de inicio y número de días');
            }
        }

        // Crear elemento de día para una fecha específica
        function createDayElementForDate(date) {
            const dayNumber = date.getDate();
            const month = date.getMonth();
            const year = date.getFullYear();
            
            // Determinar si es de otro mes (comparando con currentDate)
            const isOtherMonth = month !== currentDate.getMonth() || year !== currentDate.getFullYear();
            
            return createDayElement(dayNumber, isOtherMonth, year, month);
        }

        // Crear elemento de día
        function createDayElement(dayNumber, isOtherMonth, year, month) {
    const dayElement = document.createElement('div');
    dayElement.className = 'day';
    
    if (isOtherMonth) {
        dayElement.classList.add('other-month');
    }
    
    const dayNumberElement = document.createElement('div');
    dayNumberElement.className = 'day-number';
    dayNumberElement.textContent = dayNumber;
    dayElement.appendChild(dayNumberElement);

    // Crear clave de fecha para buscar actividades
    const dateKey = `${year}-${String(month + 1).padStart(2, '0')}-${String(dayNumber).padStart(2, '0')}`;
    
    // Añadir actividades si existen para este día
    if (activities[dateKey]) {
        activities[dateKey].forEach(activity => {
            const activityElement = document.createElement('div');
            activityElement.className = 'activity';
            activityElement.style.backgroundColor = constructoraColors[activity.constructora] || activity.constructora;
            activityElement.dataset.activityId = activity.id;
            
            // Crear estructura para mostrar título y descripción
            const titleElement = document.createElement('div');
            titleElement.className = 'activity-title-main';
            titleElement.textContent = `${activity.lote}/${activity.constructora}/${activity.direccion.split('\n')[0]}/${activity.tipo_actividad}`;
            
            const descElement = document.createElement('div');
            descElement.className = 'activity-description';
            descElement.textContent = activity.descripcion || 'Sin descripción adicional';
            
            activityElement.appendChild(titleElement);
            activityElement.appendChild(descElement);
            
            // Mostrar información de cheques si existen
            if (canViewCheques && activity.cheques && activity.cheques.length > 0) {
                const totalCheques = activity.cheques.length;
                const totalValor = activity.cheques.reduce((sum, cheque) => sum + (parseFloat(cheque.valor) || 0), 0);
                
                const chequeElement = document.createElement('div');
                chequeElement.className = 'activity-cheque';
                chequeElement.textContent = `💰 ${totalCheques} cheque${totalCheques > 1 ? 's' : ''}: $${totalValor.toFixed(2)}`;
                activityElement.appendChild(chequeElement);
            }
            
            // Mostrar información de fotos si existen
            if (canViewPhotos && activity.fotos && activity.fotos.length > 0) {
                const photoElement = document.createElement('div');
                photoElement.className = 'activity-cheque';
                photoElement.textContent = `📷 ${activity.fotos.length} foto${activity.fotos.length > 1 ? 's' : ''}`;
                activityElement.appendChild(photoElement);
            }
            
            activityElement.addEventListener('click', function(e) {
                e.stopPropagation();
                showActivityDetails(activity, dateKey);
            });
            
            dayElement.appendChild(activityElement);
        });
    }

    // CORRECCIÓN CRÍTICA: Evento para agregar nueva actividad
    dayElement.addEventListener('click', function(e) {
        // Verificar que el click fue en el día mismo, no en una actividad
        if (e.target === dayElement || e.target === dayNumberElement) {
            console.log('Click en día detectado:', dayNumber, 'Fecha:', `${year}-${month+1}-${dayNumber}`);
            
            // Permitir crear actividades si:
            // 1. El usuario puede editar (canEdit = true)
            // 2. Y (NO es de otro mes O estamos en vista de rango)
            if (canEdit && (!isOtherMonth || currentView === 'range')) {
                console.log('Abriendo formulario de nueva actividad...');
                showActivityForm(dayNumber, year, month);
            } else {
                if (!canEdit) {
                    console.log('Usuario sin permisos de edición');
                } else if (isOtherMonth) {
                    console.log('Día de otro mes - no se puede crear actividad aquí');
                }
            }
        }
    });

    return dayElement;
}

        // Mostrar formulario de actividad (solo admin)
        function showActivityForm(dayNumber, year, month) {
    console.log('=== showActivityForm ===');
    console.log('Parámetros:', {dayNumber, year, month, canEdit, userRole});
    
    if (!canEdit) {
        alert('Solo el administrador puede crear actividades');
        return;
    }
    
    selectedDate = `${year}-${String(month + 1).padStart(2, '0')}-${String(dayNumber).padStart(2, '0')}`;
    selectedActivityId = null;
    editingActivityId = null;
    currentPhotos = [];
    
    console.log('Fecha seleccionada:', selectedDate);
    
    // Cambiar título del modal
    const modalTitle = document.getElementById('modal-title');
    if (modalTitle) {
        modalTitle.textContent = 'Nueva Actividad TRIM';
        console.log('✓ Título del modal actualizado');
    } else {
        console.error('✗ No se encontró modal-title');
    }
    
    // Mostrar formulario y ocultar detalles
    const formContainer = document.getElementById('activity-form-container');
    const detailsContainer = document.getElementById('activity-details');
    
    if (formContainer) {
        formContainer.style.display = 'block';
        console.log('✓ Formulario mostrado');
    } else {
        console.error('✗ No se encontró activity-form-container');
        alert('ERROR: No se encontró el contenedor del formulario. Verifica que el ID sea "activity-form-container"');
        return;
    }
    
    if (detailsContainer) {
        detailsContainer.style.display = 'none';
        console.log('✓ Detalles ocultados');
    }
    
    // Limpiar formulario
    const form = document.getElementById('activity-form-element');
    if (form) {
        form.reset();
        console.log('✓ Formulario reseteado');
    } else {
        console.error('✗ No se encontró el formulario activity-form-element');
    }
    
    // Establecer valores en los campos
    const campos = {
        'activity-id': '',
        'activity-date': selectedDate,
        'activity-type': '',
        'activity-lote': '',
        'activity-direccion': '',
        'activity-descripcion': '',
        'activity-time': '',
        'activity-color': ''
    };
    
    for (const [id, valor] of Object.entries(campos)) {
        const elemento = document.getElementById(id);
        if (elemento) {
            elemento.value = valor;
            console.log(`✓ ${id} = ${valor}`);
        } else {
            console.error(`✗ No se encontró ${id}`);
        }
    }
    
    // Limpiar preview de fotos
    const photosPreview = document.getElementById('photos-preview');
    if (photosPreview) {
        photosPreview.innerHTML = '';
        console.log('✓ Preview de fotos limpiado');
    }
    
    updatePhotoPreview();
    
    console.log('Abriendo modal...');
    showModal();
    console.log('=== Fin showActivityForm ===');
}

        // Mostrar detalles de actividad (todos pueden ver)
        function showActivityDetails(activity, dateKey) {
            selectedDate = dateKey;
            selectedActivityId = activity.id;
            editingActivityId = null;
            
            const date = new Date(activity.fecha);
            const formattedDate = date.toLocaleDateString('es-ES', { 
                weekday: 'long', 
                year: 'numeric', 
                month: 'long', 
                day: 'numeric' 
            });
            
            document.getElementById('modal-title').textContent = 'Detalles de Actividad';
            document.getElementById('activity-form-container').style.display = 'none';
            document.getElementById('activity-details').style.display = 'block';
            
            document.getElementById('detail-date').textContent = formattedDate;
            document.getElementById('detail-type').textContent = activity.tipo_actividad;
            document.getElementById('detail-lote').textContent = activity.lote;
            document.getElementById('detail-color').textContent = constructoraNames[activity.constructora] || activity.constructora;
            document.getElementById('detail-direccion').textContent = activity.direccion;
            document.getElementById('detail-descripcion').textContent = activity.descripcion || 'Sin descripción adicional';
            document.getElementById('detail-time').textContent = activity.hora ? activity.hora.substring(0, 5) : 'Todo el día';
            
            // Mostrar fotos (solo admin y supervisor)
            if (canViewPhotos) {
                showPhotosInDetails(activity.fotos || []);
            }
            
            // Mostrar cheques (solo admin)
            if (canEdit) {
                renderCheques(activity.cheques || []);
                document.getElementById('cheque-activity-id').value = activity.id;
            }
            
            showModal();
        }

        // Mostrar modal
        function showModal() {
    console.log('=== showModal iniciando ===');
    
    const overlay = document.getElementById('modal-overlay');
    const modal = document.getElementById('modal');
    
    if (!overlay || !modal) {
        console.error('Modal o overlay no encontrado');
        return;
    }
    
    // SOLUCIÓN: Usar setAttribute para forzar estilos con mayor especificidad
    overlay.setAttribute('style', `
        display: flex !important;
        position: fixed !important;
        top: 0 !important;
        left: 0 !important;
        right: 0 !important;
        bottom: 0 !important;
        background-color: rgba(0, 0, 0, 0.5) !important;
        z-index: 99999 !important;
        align-items: center !important;
        justify-content: center !important;
    `);
    
    modal.setAttribute('style', `
        display: block !important;
        position: relative !important;
        z-index: 100000 !important;
    `);
    
    document.body.style.overflow = 'hidden';
    
    // Verificar inmediatamente
    setTimeout(() => {
        const computedDisplay = window.getComputedStyle(overlay).display;
        console.log('Display después de forzar:', computedDisplay);
        
        if (computedDisplay === 'none') {
            console.error('⚠️ CRÍTICO: El display sigue siendo none');
            alert('Error crítico: El modal no puede mostrarse. Contacta al desarrollador.');
        } else {
            console.log('✅ Modal visible correctamente');
        }
    }, 50);
    
    console.log('=== showModal completado ===');
}

        // Cerrar modal
        function closeModal() {
    const overlay = document.getElementById('modal-overlay');
    const modal = document.getElementById('modal');
    
    overlay.setAttribute('style', 'display: none !important;');
    modal.removeAttribute('style');
    
    document.body.removeAttribute('style');
    hideChequeForm();
    currentPhotos = [];
}

        // Alternar pantalla completa del modal
        function toggleFullscreen() {
            const modal = document.getElementById('modal');
            isFullscreen = !isFullscreen;
            
            if (isFullscreen) {
                modal.classList.add('fullscreen');
                document.getElementById('fullscreen-toggle').textContent = 'Salir de Pantalla Completa';
            } else {
                modal.classList.remove('fullscreen');
                document.getElementById('fullscreen-toggle').textContent = 'Pantalla Completa';
            }
        }

        // Navegar al mes anterior
        function prevMonth() {
            currentDate.setMonth(currentDate.getMonth() - 1);
            updateViewNavigation();
            renderCalendar();
        }

        // Navegar al mes siguiente
        function nextMonth() {
            currentDate.setMonth(currentDate.getMonth() + 1);
            updateViewNavigation();
            renderCalendar();
        }

        // Ir al día actual
        function goToToday() {
            currentDate = new Date();
            updateViewNavigation();
            renderCalendar();
        }

        // Actualizar navegación de vista
        function updateViewNavigation() {
            const viewNavigation = document.getElementById('view-navigation');
            const currentRange = document.getElementById('current-range');
            
            if (currentView === 'day') {
                currentRange.textContent = currentDate.toLocaleDateString('es-ES', {
                    weekday: 'long',
                    day: 'numeric',
                    month: 'long',
                    year: 'numeric'
                });
            } else if (currentView === 'week') {
                const startOfWeek = new Date(currentDate);
                startOfWeek.setDate(currentDate.getDate() - currentDate.getDay());
                const endOfWeek = new Date(startOfWeek);
                endOfWeek.setDate(startOfWeek.getDate() + 6);
                
                currentRange.textContent = `${startOfWeek.toLocaleDateString('es-ES', { day: 'numeric', month: 'short' })} - ${endOfWeek.toLocaleDateString('es-ES', { day: 'numeric', month: 'short', year: 'numeric' })}`;
            } else if (currentView === 'range' && rangeStartDate && rangeEndDate) {
                currentRange.textContent = `${rangeStartDate.toLocaleDateString('es-ES', { day: 'numeric', month: 'short' })} - ${rangeEndDate.toLocaleDateString('es-ES', { day: 'numeric', month: 'short', year: 'numeric' })}`;
            } else {
                currentRange.textContent = currentDate.toLocaleDateString('es-ES', { month: 'long', year: 'numeric' });
            }
        }

        // Navegación anterior según vista
        function prevView() {
            if (currentView === 'day') {
                currentDate.setDate(currentDate.getDate() - 1);
            } else if (currentView === 'week') {
                currentDate.setDate(currentDate.getDate() - 7);
            } else if (currentView === 'range' && rangeStartDate && rangeEndDate) {
                const daysDiff = Math.ceil((rangeEndDate - rangeStartDate) / (1000 * 60 * 60 * 24)) + 1;
                rangeStartDate.setDate(rangeStartDate.getDate() - daysDiff);
                rangeEndDate.setDate(rangeEndDate.getDate() - daysDiff);
                
                // Actualizar campos de fecha
                document.getElementById('start-date').valueAsDate = rangeStartDate;
                document.getElementById('end-date').valueAsDate = rangeEndDate;
            } else {
                prevMonth();
            }
            
            updateViewNavigation();
            renderCalendar();
        }

        // Navegación siguiente según vista
        function nextView() {
            if (currentView === 'day') {
                currentDate.setDate(currentDate.getDate() + 1);
            } else if (currentView === 'week') {
                currentDate.setDate(currentDate.getDate() + 7);
            } else if (currentView === 'range' && rangeStartDate && rangeEndDate) {
                const daysDiff = Math.ceil((rangeEndDate - rangeStartDate) / (1000 * 60 * 60 * 24)) + 1;
                rangeStartDate.setDate(rangeStartDate.getDate() + daysDiff);
                rangeEndDate.setDate(rangeEndDate.getDate() + daysDiff);
                
                // Actualizar campos de fecha
                document.getElementById('start-date').valueAsDate = rangeStartDate;
                document.getElementById('end-date').valueAsDate = rangeEndDate;
            } else {
                nextMonth();
            }
            
            updateViewNavigation();
            renderCalendar();
        }

        // ========== FUNCIONES DE GUARDADO Y ELIMINACIÓN ==========

        // Guardar actividad (solo admin) - VERSIÓN CORREGIDA CON FOTOS
        async function saveActivity(e) {
            e.preventDefault();
            
            if (!canEdit) {
                alert('No tienes permisos para guardar actividades');
                return;
            }
            
            const formData = new FormData(e.target);
            formData.append('action', 'save_activity');
            
            try {
                const response = await fetch('calendar.php', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    // Si hay un ID de actividad y hay fotos, subir las fotos
                    if (result.activity_id && currentPhotos.length > 0) {
                        await uploadPhotos(result.activity_id);
                    }
                    
                    alert(result.message);
                    closeModal();
                    // Recargar la página para ver los cambios
                    window.location.reload();
                } else {
                    alert('Error: ' + result.message);
                }
            } catch (error) {
                alert('Error de conexión: ' + error.message);
            }
        }

        // Función para subir fotos después de guardar la actividad
        async function uploadPhotos(activityId) {
            for (let i = 0; i < currentPhotos.length; i++) {
                const photo = currentPhotos[i];
                if (!photo.file) continue;
                
                const photoFormData = new FormData();
                photoFormData.append('action', 'save_foto');
                photoFormData.append('actividad_id', activityId);
                photoFormData.append('foto', photo.file);
                photoFormData.append('descripcion', photo.descripcion || '');
                
                try {
                    const response = await fetch('calendar.php', {
                        method: 'POST',
                        body: photoFormData
                    });
                    
                    const result = await response.json();
                    if (!result.success) {
                        console.error('Error al subir foto:', result.message);
                    }
                } catch (error) {
                    console.error('Error de conexión al subir foto:', error);
                }
            }
        }

        // Editar actividad (solo admin)
        function editActivity() {
            if (!canEdit) {
                alert('No tienes permisos para editar actividades');
                return;
            }
            
            // Buscar la actividad actual
            const activity = activities[selectedDate]?.find(a => a.id === selectedActivityId);
            if (!activity) {
                alert('No se pudo encontrar la actividad');
                return;
            }
            
            editingActivityId = selectedActivityId;
            currentPhotos = [];
            
            document.getElementById('modal-title').textContent = 'Editar Actividad';
            document.getElementById('activity-form').style.display = 'block';
            document.getElementById('activity-details').style.display = 'none';
            
            // Llenar formulario con datos existentes
            document.getElementById('activity-id').value = activity.id;
            document.getElementById('activity-date').value = activity.fecha;
            document.getElementById('activity-type').value = activity.tipo_actividad;
            document.getElementById('activity-lote').value = activity.lote;
            document.getElementById('activity-direccion').value = activity.direccion;
            document.getElementById('activity-descripcion').value = activity.descripcion || '';
            document.getElementById('activity-time').value = activity.hora ? activity.hora.substring(0, 5) : '';
            document.getElementById('activity-color').value = activity.constructora;
            
            updatePhotoPreview();
        }

        // Renderizar lista de cheques (solo admin)
        function renderCheques(cheques) {
            const chequesList = document.getElementById('cheques-list');
            if (!chequesList) return;
            
            chequesList.innerHTML = '';
            
            if (cheques.length === 0) {
                chequesList.innerHTML = '<p>No hay cheques registrados para esta actividad.</p>';
                return;
            }
            
            cheques.forEach(cheque => {
                const chequeItem = document.createElement('div');
                chequeItem.className = 'cheque-item';
                chequeItem.dataset.chequeId = cheque.id;
                
                const chequeInfo = document.createElement('div');
                chequeInfo.className = 'cheque-info';
                chequeInfo.innerHTML = `
                    <strong>Cheque #${cheque.numero_cheque}</strong> - ${cheque.banco}<br>
                    <small>Valor: $${parseFloat(cheque.valor).toFixed(2)} | Fecha: ${cheque.fecha_cheque}</small>
                    ${cheque.descripcion ? `<br><small>${cheque.descripcion}</small>` : ''}
                `;
                
                const chequeActions = document.createElement('div');
                chequeActions.className = 'cheque-actions';
                
                if (canEdit) {
                    const editBtn = document.createElement('button');
                    editBtn.className = 'cheque-btn edit-cheque-btn';
                    editBtn.textContent = 'Editar';
                    editBtn.addEventListener('click', () => editCheque(cheque.id));
                    
                    const deleteBtn = document.createElement('button');
                    deleteBtn.className = 'cheque-btn delete-cheque-btn';
                    deleteBtn.textContent = 'Eliminar';
                    deleteBtn.addEventListener('click', () => deleteCheque(cheque.id));
                    
                    chequeActions.appendChild(editBtn);
                    chequeActions.appendChild(deleteBtn);
                }
                
                chequeItem.appendChild(chequeInfo);
                chequeItem.appendChild(chequeActions);
                
                chequesList.appendChild(chequeItem);
            });
        }

        // Mostrar formulario de cheque (solo admin)
        function showChequeForm() {
            if (!canEdit) return;
            
            editingChequeId = null;
            document.getElementById('cheque-form-title').textContent = 'Nuevo Cheque';
            document.getElementById('cheque-id').value = '';
            document.getElementById('cheque-numero').value = '';
            document.getElementById('cheque-banco').value = '';
            document.getElementById('cheque-valor').value = '';
            document.getElementById('cheque-fecha').valueAsDate = new Date();
            document.getElementById('cheque-descripcion').value = '';
            document.getElementById('cheque-form').style.display = 'block';
        }

        // Ocultar formulario de cheque
        function hideChequeForm() {
            const chequeForm = document.getElementById('cheque-form');
            if (chequeForm) {
                chequeForm.style.display = 'none';
            }
        }

        // Guardar cheque (solo admin)
        async function saveCheque(e) {
            e.preventDefault();
            
            if (!canEdit) {
                alert('No tienes permisos para gestionar cheques');
                return;
            }
            
            const formData = new FormData(e.target);
            formData.append('action', 'save_cheque');
            
            try {
                const response = await fetch('calendar.php', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    alert(result.message);
                    hideChequeForm();
                    
                    // Recargar la página para ver los cambios
                    window.location.reload();
                } else {
                    alert('Error: ' + result.message);
                }
            } catch (error) {
                alert('Error de conexión: ' + error.message);
            }
        }

        // Editar cheque (solo admin)
        function editCheque(chequeId) {
            if (!canEdit) return;
            
            const activity = activities[selectedDate]?.find(a => a.id === selectedActivityId);
            if (activity && activity.cheques) {
                const cheque = activity.cheques.find(c => c.id == chequeId);
                if (cheque) {
                    editingChequeId = chequeId;
                    document.getElementById('cheque-form-title').textContent = 'Editar Cheque';
                    document.getElementById('cheque-id').value = cheque.id;
                    document.getElementById('cheque-numero').value = cheque.numero_cheque;
                    document.getElementById('cheque-banco').value = cheque.banco;
                    document.getElementById('cheque-valor').value = cheque.valor;
                    document.getElementById('cheque-fecha').value = cheque.fecha_cheque;
                    document.getElementById('cheque-descripcion').value = cheque.descripcion || '';
                    document.getElementById('cheque-form').style.display = 'block';
                }
            }
        }

        // Eliminar cheque (solo admin)
        async function deleteCheque(chequeId) {
            if (!canEdit) return;
            
            if (!confirm('¿Estás seguro de que quieres eliminar este cheque?')) {
                return;
            }
            
            const formData = new FormData();
            formData.append('action', 'delete_cheque');
            formData.append('cheque_id', chequeId);
            formData.append('actividad_id', selectedActivityId);
            
            try {
                const response = await fetch('calendar.php', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    alert(result.message);
                    
                    // Recargar la página para ver los cambios
                    window.location.reload();
                } else {
                    alert('Error: ' + result.message);
                }
            } catch (error) {
                alert('Error de conexión: ' + error.message);
            }
        }

        // Eliminar actividad (solo admin)
        async function deleteActivity(activityId, dateKey) {
            if (!canEdit) {
                alert('No tienes permisos para eliminar actividades');
                return;
            }
            
            if (!confirm('¿Estás seguro de que quieres eliminar esta actividad y todos sus cheques y fotos?')) {
                return;
            }
            
            const formData = new FormData();
            formData.append('action', 'delete_activity');
            formData.append('actividad_id', activityId);
            
            try {
                const response = await fetch('calendar.php', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    alert(result.message);
                    closeModal();
                    
                    // Recargar la página para ver los cambios
                    window.location.reload();
                } else {
                    alert('Error: ' + result.message);
                }
            } catch (error) {
                alert('Error de conexión: ' + error.message);
            }
        }

        // ========== FUNCIONES DE EXPORTACIÓN (SOLO ADMIN) ==========

        // Función para exportar el día actual
        async function exportDay() {
            if (!canEdit) {
                alert('Solo el administrador puede exportar datos');
                return;
            }
            
            const targetDate = currentDate;
            const dateKey = `${targetDate.getFullYear()}-${String(targetDate.getMonth() + 1).padStart(2, '0')}-${String(targetDate.getDate()).padStart(2, '0')}`;
            
            try {
                // Obtener actividades del día usando FormData
                const formData = new FormData();
                formData.append('action', 'export_day');
                formData.append('date', dateKey);
                
                const response = await fetch('calendar.php', {
                    method: 'POST',
                    body: formData
                });
                
                const text = await response.text();
                let data;
                
                try {
                    data = JSON.parse(text);
                } catch (e) {
                    console.error('Respuesta no JSON:', text);
                    alert('Error del servidor: Respuesta no válida');
                    return;
                }
                
                if (data.success && data.activities && data.activities.length > 0) {
                    // Exportar Excel
                    exportToExcel(data.activities, `Actividades_Dia_${dateKey}`);
                    
                    // Exportar PDFs de fotos si hay
                    if (data.has_photos) {
                        await exportPhotosToPDF(data.activities, dateKey, 'dia');
                    }
                    
                    alert(`Exportación del día completada. ${data.activities.length} actividad(es) exportada(s).`);
                } else if (data.success && (!data.activities || data.activities.length === 0)) {
                    alert('No hay actividades para exportar en esta fecha.');
                } else {
                    alert('Error: ' + (data.message || 'Error desconocido'));
                }
            } catch (error) {
                alert('Error de conexión: ' + error.message);
            }
        }

        // Función para exportar la semana actual
        async function exportWeek() {
            if (!canEdit) {
                alert('Solo el administrador puede exportar datos');
                return;
            }
            
            const startOfWeek = new Date(currentDate);
            startOfWeek.setDate(currentDate.getDate() - currentDate.getDay());
            const endOfWeek = new Date(startOfWeek);
            endOfWeek.setDate(startOfWeek.getDate() + 6);
            
            const startStr = startOfWeek.toISOString().split('T')[0];
            const endStr = endOfWeek.toISOString().split('T')[0];
            
            try {
                const formData = new FormData();
                formData.append('action', 'export_week');
                formData.append('start', startStr);
                formData.append('end', endStr);
                
                const response = await fetch('calendar.php', {
                    method: 'POST',
                    body: formData
                });
                
                const text = await response.text();
                let data;
                
                try {
                    data = JSON.parse(text);
                } catch (e) {
                    console.error('Respuesta no JSON:', text);
                    alert('Error del servidor: Respuesta no válida');
                    return;
                }
                
                if (data.success && data.activities && data.activities.length > 0) {
                    exportToExcel(data.activities, `Actividades_Semana_${startStr}_a_${endStr}`);
                    
                    if (data.has_photos) {
                        await exportPhotosToPDF(data.activities, 'semana', 'semana');
                    }
                    
                    alert(`Exportación de la semana completada. ${data.activities.length} actividad(es) exportada(s).`);
                } else if (data.success && (!data.activities || data.activities.length === 0)) {
                    alert('No hay actividades para exportar en esta semana.');
                } else {
                    alert('Error: ' + (data.message || 'Error desconocido'));
                }
            } catch (error) {
                alert('Error de conexión: ' + error.message);
            }
        }

        // Función para exportar el mes actual
        async function exportMonth() {
            if (!canEdit) {
                alert('Solo el administrador puede exportar datos');
                return;
            }
            
            const year = currentDate.getFullYear();
            const month = currentDate.getMonth() + 1;
            
            try {
                const formData = new FormData();
                formData.append('action', 'export_month');
                formData.append('year', year);
                formData.append('month', month);
                
                const response = await fetch('calendar.php', {
                    method: 'POST',
                    body: formData
                });
                
                const text = await response.text();
                let data;
                
                try {
                    data = JSON.parse(text);
                } catch (e) {
                    console.error('Respuesta no JSON:', text);
                    alert('Error del servidor: Respuesta no válida');
                    return;
                }
                
                if (data.success && data.activities && data.activities.length > 0) {
                    const monthName = currentDate.toLocaleDateString('es-ES', { month: 'long' });
                    exportToExcel(data.activities, `Actividades_${monthName}_${year}`);
                    
                    if (data.has_photos) {
                        await exportPhotosToPDF(data.activities, `${year}-${month}`, 'mes');
                    }
                    
                    alert(`Exportación del mes completada. ${data.activities.length} actividad(es) exportada(s).`);
                } else if (data.success && (!data.activities || data.activities.length === 0)) {
                    alert('No hay actividades para exportar en este mes.');
                } else {
                    alert('Error: ' + (data.message || 'Error desconocido'));
                }
            } catch (error) {
                alert('Error de conexión: ' + error.message);
            }
        }

        // Función para exportar rango personalizado
        async function exportRange() {
            if (!canEdit) {
                alert('Solo el administrador puede exportar datos');
                return;
            }
            
            let startDate, endDate;
            
            if (currentView === 'range' && rangeStartDate && rangeEndDate) {
                startDate = rangeStartDate;
                endDate = rangeEndDate;
            } else {
                startDate = new Date(currentDate);
                startDate.setDate(currentDate.getDate() - currentDate.getDay());
                endDate = new Date(startDate);
                endDate.setDate(startDate.getDate() + 6);
            }
            
            const startStr = startDate.toISOString().split('T')[0];
            const endStr = endDate.toISOString().split('T')[0];
            
            try {
                const formData = new FormData();
                formData.append('action', 'export_range');
                formData.append('start', startStr);
                formData.append('end', endStr);
                
                const response = await fetch('calendar.php', {
                    method: 'POST',
                    body: formData
                });
                
                const text = await response.text();
                let data;
                
                try {
                    data = JSON.parse(text);
                } catch (e) {
                    console.error('Respuesta no JSON:', text);
                    alert('Error del servidor: Respuesta no válida');
                    return;
                }
                
                if (data.success && data.activities && data.activities.length > 0) {
                    exportToExcel(data.activities, `Actividades_Rango_${startStr}_a_${endStr}`);
                    
                    if (data.has_photos) {
                        await exportPhotosToPDF(data.activities, `${startStr}_a_${endStr}`, 'rango');
                    }
                    
                    alert(`Exportación del rango completada. ${data.activities.length} actividad(es) exportada(s).`);
                } else if (data.success && (!data.activities || data.activities.length === 0)) {
                    alert('No hay actividades para exportar en este rango de fechas.');
                } else {
                    alert('Error: ' + (data.message || 'Error desconocido'));
                }
            } catch (error) {
                alert('Error de conexión: ' + error.message);
            }
        }

        // Función para exportar todo
        async function exportAll() {
            if (!canEdit) {
                alert('Solo el administrador puede exportar datos');
                return;
            }
            
            if (confirm('¿Exportar TODAS las actividades? Esto puede tomar unos momentos.')) {
                try {
                    const formData = new FormData();
                    formData.append('action', 'export_all');
                    
                    const response = await fetch('calendar.php', {
                        method: 'POST',
                        body: formData
                    });
                    
                    const text = await response.text();
                    let data;
                    
                    try {
                        data = JSON.parse(text);
                    } catch (e) {
                        console.error('Respuesta no JSON:', text);
                        alert('Error del servidor: Respuesta no válida');
                        return;
                    }
                    
                    if (data.success && data.activities && data.activities.length > 0) {
                        const today = new Date().toISOString().split('T')[0];
                        exportToExcel(data.activities, `Todas_las_Actividades_${today}`);
                        
                        if (data.has_photos) {
                            await exportPhotosToPDF(data.activities, 'completo', 'completo');
                        }
                        
                        alert(`Exportación completa realizada. ${data.activities.length} actividad(es) exportada(s).`);
                    } else if (data.success && (!data.activities || data.activities.length === 0)) {
                        alert('No hay actividades para exportar.');
                    } else {
                        alert('Error: ' + (data.message || 'Error desconocido'));
                    }
                } catch (error) {
                    alert('Error de conexión: ' + error.message);
                }
            }
        }

        // Función para exportar vista actual
        function exportCurrentView() {
            if (!canEdit) {
                alert('Esta es una vista de solo lectura. Solo el administrador puede exportar datos.');
                return;
            }
            
            switch(currentView) {
                case 'day':
                    exportDay();
                    break;
                case 'week':
                    exportWeek();
                    break;
                case 'month':
                    exportMonth();
                    break;
                case 'range':
                    exportRange();
                    break;
                default:
                    exportMonth();
            }
        }

        // ========== FUNCIONES AUXILIARES PARA EXPORTACIÓN ==========

        // Exportar datos a Excel
        function exportToExcel(data, filename) {
            try {
                // Preparar datos para Excel
                const exportData = prepareExportData(data);
                
                // Crear hoja de cálculo
                const ws = XLSX.utils.json_to_sheet(exportData);
                
                // Ajustar anchos de columna
                const wscols = [
                    {wch: 12}, // Fecha
                    {wch: 15}, // Día de la Semana
                    {wch: 15}, // Tipo de Actividad
                    {wch: 10}, // Lote
                    {wch: 15}, // Constructora
                    {wch: 30}, // Dirección
                    {wch: 25}, // Descripción
                    {wch: 12}, // Hora
                    {wch: 15}, // Número de Fotos
                    {wch: 15}, // Número de Cheques
                    {wch: 20}, // Total Cheques
                    {wch: 15}, // Creado por
                    {wch: 20}  // Fecha Creación
                ];
                ws['!cols'] = wscols;
                
                // Crear libro de trabajo
                const wb = XLSX.utils.book_new();
                XLSX.utils.book_append_sheet(wb, ws, "Actividades");
                
                // Generar y descargar archivo
                XLSX.writeFile(wb, `${filename}.xlsx`);
            } catch (error) {
                alert('Error al exportar a Excel: ' + error.message);
            }
        }

        // Preparar datos de exportación
        function prepareExportData(activities) {
            const exportData = [];
            
            activities.forEach(activity => {
                const date = new Date(activity.fecha);
                const baseData = {
                    "Fecha": activity.fecha,
                    "Día de la Semana": date.toLocaleDateString('es-ES', { weekday: 'long' }),
                    "Tipo de Actividad": activity.tipo_actividad,
                    "Lote": activity.lote,
                    "Constructora": activity.constructora,
                    "Dirección": activity.direccion,
                    "Descripción": activity.descripcion || '',
                    "Hora": activity.hora ? activity.hora.substring(0, 5) : 'Todo el día',
                    "Número de Fotos": activity.fotos ? activity.fotos.length : 0,
                    "Número de Cheques": activity.cheques ? activity.cheques.length : 0,
                    "Total Cheques": activity.cheques ? '$' + activity.cheques.reduce((sum, cheque) => sum + parseFloat(cheque.valor), 0).toFixed(2) : '$0.00',
                    "Creado por": activity.creador_nombre || 'Desconocido',
                    "Fecha Creación": new Date(activity.creado_en).toLocaleString('es-ES')
                };
                
                exportData.push(baseData);
                
                // Si hay cheques, agregar filas adicionales
                if (activity.cheques && activity.cheques.length > 0) {
                    activity.cheques.forEach(cheque => {
                        exportData.push({
                            ...baseData,
                            "Tipo de Actividad": `CHEQUE: ${activity.tipo_actividad}`,
                            "Descripción": cheque.descripcion || '',
                            "Número de Cheque": cheque.numero_cheque,
                            "Banco": cheque.banco,
                            "Valor Cheque": `$${parseFloat(cheque.valor).toFixed(2)}`,
                            "Fecha Cheque": cheque.fecha_cheque
                        });
                    });
                }
            });
            
            return exportData;
        }

        // Exportar fotos a PDF
        async function exportPhotosToPDF(activities, context, type) {
            const { jsPDF } = window.jspdf;
            const pdf = new jsPDF('p', 'mm', 'a4');
            
            // Configurar fuente
            pdf.setFont("helvetica");
            
            // Página de portada
            pdf.setFontSize(20);
            pdf.text(`Reporte de Fotos - ${type.charAt(0).toUpperCase() + type.slice(1)}`, 20, 40);
            pdf.setFontSize(16);
            pdf.text(`Contexto: ${context}`, 20, 60);
            pdf.text(`Fecha de generación: ${new Date().toLocaleDateString('es-ES')}`, 20, 75);
            
            let actividadIndex = 1;
            let fotoGlobalIndex = 1;
            
            // Para cada actividad
            for (const activity of activities) {
                if (!activity.fotos || activity.fotos.length === 0) continue;
                
                // Nueva página para cada actividad
                if (actividadIndex > 1) {
                    pdf.addPage();
                }
                
                // Encabezado de actividad
                pdf.setFontSize(14);
                pdf.text(`Actividad ${actividadIndex}: ${activity.lote} - ${activity.constructora}`, 20, 30);
                pdf.setFontSize(12);
                pdf.text(`Fecha: ${activity.fecha}`, 20, 45);
                pdf.text(`Tipo: ${activity.tipo_actividad}`, 20, 55);
                pdf.text(`Fotos: ${activity.fotos.length}`, 20, 65);
                
                // Lista de fotos
                pdf.text("Fotos de esta actividad:", 20, 80);
                pdf.setFontSize(10);
                
                let yPos = 90;
                activity.fotos.forEach((foto, index) => {
                    if (yPos > 270) {
                        pdf.addPage();
                        yPos = 20;
                    }
                    pdf.text(`${fotoGlobalIndex}. ${foto.nombre_archivo}`, 30, yPos);
                    yPos += 7;
                    fotoGlobalIndex++;
                });
                
                actividadIndex++;
            }
            
            // Guardar PDF
            const cleanContext = context.replace(/[^a-z0-9]/gi, '_');
            pdf.save(`Fotos_${type}_${cleanContext}.pdf`);
        }

        // Realizar búsqueda
        async function performSearch(query) {
            const searchResults = document.getElementById('search-results');
            
            if (!query) {
                searchResults.style.display = 'none';
                return;
            }
            
            try {
                // Obtener resultados del servidor
                const formData = new FormData();
                formData.append('action', 'search_activities');
                formData.append('query', query);
                
                const response = await fetch('calendar.php', {
                    method: 'POST',
                    body: formData
                });
                
                const data = await response.json();
                
                if (data.success) {
                    displaySearchResults(data.activities, query);
                } else {
                    searchResults.innerHTML = '<div class="no-results">No se encontraron actividades</div>';
                    searchResults.style.display = 'block';
                }
            } catch (error) {
                console.error('Error en búsqueda:', error);
                searchResults.innerHTML = '<div class="no-results">Error al realizar la búsqueda</div>';
                searchResults.style.display = 'block';
            }
        }

        // Mostrar resultados de búsqueda
        function displaySearchResults(results, query) {
            const searchResults = document.getElementById('search-results');
            searchResults.innerHTML = '';
            
            if (!results || results.length === 0) {
                searchResults.innerHTML = '<div class="no-results">No se encontraron actividades</div>';
                searchResults.style.display = 'block';
                return;
            }
            
            // Agrupar por fecha
            const groupedByDate = {};
            results.forEach(result => {
                if (!groupedByDate[result.fecha]) {
                    groupedByDate[result.fecha] = [];
                }
                groupedByDate[result.fecha].push(result);
            });
            
            // Ordenar fechas
            const sortedDates = Object.keys(groupedByDate).sort((a, b) => new Date(b) - new Date(a));
            
            sortedDates.forEach(date => {
                const dateActivities = groupedByDate[date];
                const dateObj = new Date(date);
                const formattedDate = dateObj.toLocaleDateString('es-ES', { 
                    weekday: 'short',
                    day: 'numeric',
                    month: 'short',
                    year: 'numeric'
                });
                
                dateActivities.forEach(activity => {
                    const resultItem = document.createElement('div');
                    resultItem.className = 'search-result-item';
                    
                    const titleDiv = document.createElement('div');
                    titleDiv.className = 'result-title';
                    titleDiv.textContent = `${activity.lote} - ${activity.constructora}`;
                    
                    const detailsDiv = document.createElement('div');
                    detailsDiv.className = 'result-details';
                    detailsDiv.innerHTML = `
                        <span>${activity.tipo_actividad}</span>
                        <span class="result-date">${formattedDate}</span>
                    `;
                    
                    resultItem.appendChild(titleDiv);
                    resultItem.appendChild(detailsDiv);
                    
                    resultItem.addEventListener('click', () => {
                        goToActivity(date, activity.id);
                    });
                    
                    searchResults.appendChild(resultItem);
                });
            });
            
            searchResults.style.display = 'block';
        }

        // Ir a una actividad específica
        function goToActivity(dateKey, activityId) {
            const [year, month, day] = dateKey.split('-');
            const date = new Date(year, month - 1, day);
            
            // Cambiar a vista de día
            currentDate = date;
            currentView = 'day';
            
            // Actualizar controles de vista
            document.querySelectorAll('.view-btn').forEach(btn => btn.classList.remove('active'));
            document.querySelector('[data-view="day"]').classList.add('active');
            
            // Actualizar navegación
            updateViewNavigation();
            
            // Renderizar calendario
            renderCalendar();
            
            // Cerrar resultados de búsqueda
            document.getElementById('search-results').style.display = 'none';
            document.getElementById('search-input').value = '';
            
            // Buscar la actividad en los datos actuales
            if (activities[dateKey]) {
                const activity = activities[dateKey].find(a => a.id == activityId);
                if (activity) {
                    // Mostrar detalles después de un breve delay para que se renderice el calendario
                    setTimeout(() => {
                        showActivityDetails(activity, dateKey);
                    }, 100);
                }
            } else {
                // Si la actividad no está en los datos actuales, recargar la página con la fecha correcta
                setTimeout(() => {
                    window.location.href = `calendar.php?year=${year}&month=${month}`;
                }, 100);
            }
        }
    </script>

<?php
// Incluir footer
include __DIR__ . '/../../partials/footer.php';
?>