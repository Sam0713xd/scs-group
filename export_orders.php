<?php
// calendar_api.php - API para el calendario
require_once 'includes/session_init.php';
require_once 'includes/calendar_db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    echo json_encode(['success' => false, 'error' => 'No autenticado']);
    exit;
}

$current_user = getCurrentUser();
if (!$current_user) {
    echo json_encode(['success' => false, 'error' => 'Usuario no encontrado']);
    exit;
}

$calendarDB = new CalendarDB();
$action = $_GET['action'] ?? '';

switch ($action) {
    case 'get_month':
        $year = $_GET['year'] ?? date('Y');
        $month = $_GET['month'] ?? date('n');
        
        // Calcular primer y último día del mes
        $first_day = date("{$year}-{$month}-01");
        $last_day = date("{$year}-{$month}-t");
        
        // Obtener actividades del mes
        $activities = [];
        
        $query = "SELECT * FROM actividades_calendario 
                  WHERE fecha BETWEEN :first_day AND :last_day
                  ORDER BY fecha ASC, hora ASC";
        
        $stmt = $calendarDB->conn->prepare($query);
        $stmt->execute([
            ':first_day' => $first_day,
            ':last_day' => $last_day
        ]);
        
        $activities = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Agregar cheques y fotos a cada actividad
        foreach ($activities as &$activity) {
            $activity['cheques'] = $calendarDB->getChequesByActivity($activity['id']);
            $activity['fotos'] = $calendarDB->getFotosByActivity($activity['id']);
        }
        
        echo json_encode([
            'success' => true,
            'activities' => $activities
        ]);
        break;
        
    case 'get_activity':
        $id = $_GET['id'] ?? 0;
        
        if ($id) {
            $activity = $calendarDB->getActivityById($id);
            
            if ($activity) {
                $activity['cheques'] = $calendarDB->getChequesByActivity($id);
                $activity['fotos'] = $calendarDB->getFotosByActivity($id);
                
                echo json_encode([
                    'success' => true,
                    'activity' => $activity
                ]);
            } else {
                echo json_encode(['success' => false, 'error' => 'Actividad no encontrada']);
            }
        } else {
            echo json_encode(['success' => false, 'error' => 'ID no válido']);
        }
        break;
        
    case 'search':
        $query = $_GET['q'] ?? '';
        
        if (strlen($query) >= 2) {
            $results = $calendarDB->searchActivities($query);
            
            echo json_encode([
                'success' => true,
                'results' => $results
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Término de búsqueda muy corto']);
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'error' => 'Acción no válida']);
}
?>