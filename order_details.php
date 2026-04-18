<?php
// calendar_export.php - Manejo de exportaciones de calendario

require_once 'includes/session_init.php';
require_once 'includes/calendar_db.php';
requireLogin();

$current_user = getCurrentUser();
if (!$current_user || $current_user['rol'] != 'admin') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'No tienes permisos para exportar']);
    exit();
}

$calendarDB = new CalendarDB();

$action = $_GET['action'] ?? '';
$response = ['success' => false, 'message' => 'Acción no válida'];

switch ($action) {
    case 'export_day':
        if (!empty($_GET['date'])) {
            $date = $_GET['date'];
            $activities = $calendarDB->getActivitiesByDate($date);
            
            // Agregar cheques y fotos a cada actividad
            foreach ($activities as &$activity) {
                $activity['cheques'] = $calendarDB->getChequesByActivity($activity['id']);
                $activity['fotos'] = $calendarDB->getFotosByActivity($activity['id']);
            }
            
            $response = [
                'success' => true,
                'activities' => $activities,
                'has_photos' => count(array_filter($activities, function($a) {
                    return !empty($a['fotos']);
                })) > 0
            ];
        }
        break;
        
    case 'export_week':
        if (!empty($_GET['start']) && !empty($_GET['end'])) {
            $start = $_GET['start'];
            $end = $_GET['end'];
            $activities = $calendarDB->getActivitiesByDateRange($start, $end);
            
            // Agregar cheques y fotos a cada actividad
            foreach ($activities as &$activity) {
                $activity['cheques'] = $calendarDB->getChequesByActivity($activity['id']);
                $activity['fotos'] = $calendarDB->getFotosByActivity($activity['id']);
            }
            
            $response = [
                'success' => true,
                'activities' => $activities,
                'has_photos' => count(array_filter($activities, function($a) {
                    return !empty($a['fotos']);
                })) > 0
            ];
        }
        break;
        
    case 'export_month':
        if (!empty($_GET['year']) && !empty($_GET['month'])) {
            $year = $_GET['year'];
            $month = $_GET['month'];
            $start = date("{$year}-{$month}-01");
            $end = date("{$year}-{$month}-t");
            $activities = $calendarDB->getActivitiesByDateRange($start, $end);
            
            // Agregar cheques y fotos a cada actividad
            foreach ($activities as &$activity) {
                $activity['cheques'] = $calendarDB->getChequesByActivity($activity['id']);
                $activity['fotos'] = $calendarDB->getFotosByActivity($activity['id']);
            }
            
            $response = [
                'success' => true,
                'activities' => $activities,
                'has_photos' => count(array_filter($activities, function($a) {
                    return !empty($a['fotos']);
                })) > 0
            ];
        }
        break;
        
    case 'export_range':
        if (!empty($_GET['start']) && !empty($_GET['end'])) {
            $start = $_GET['start'];
            $end = $_GET['end'];
            $activities = $calendarDB->getActivitiesByDateRange($start, $end);
            
            // Agregar cheques y fotos a cada actividad
            foreach ($activities as &$activity) {
                $activity['cheques'] = $calendarDB->getChequesByActivity($activity['id']);
                $activity['fotos'] = $calendarDB->getFotosByActivity($activity['id']);
            }
            
            $response = [
                'success' => true,
                'activities' => $activities,
                'has_photos' => count(array_filter($activities, function($a) {
                    return !empty($a['fotos']);
                })) > 0
            ];
        }
        break;
        
    case 'export_all':
        // Exportar todas las actividades (últimos 5 años por defecto)
        $end = date('Y-m-d');
        $start = date('Y-m-d', strtotime('-5 years'));
        $activities = $calendarDB->getActivitiesByDateRange($start, $end);
        
        // Agregar cheques y fotos a cada actividad
        foreach ($activities as &$activity) {
            $activity['cheques'] = $calendarDB->getChequesByActivity($activity['id']);
            $activity['fotos'] = $calendarDB->getFotosByActivity($activity['id']);
        }
        
        $response = [
            'success' => true,
            'activities' => $activities,
            'has_photos' => count(array_filter($activities, function($a) {
                return !empty($a['fotos']);
            })) > 0
        ];
        break;
        
    case 'export_custom':
        if (!empty($_POST['start_date']) && !empty($_POST['end_date'])) {
            $start = $_POST['start_date'];
            $end = $_POST['end_date'];
            $activities = $calendarDB->getActivitiesByDateRange($start, $end);
            
            // Agregar cheques y fotos a cada actividad
            foreach ($activities as &$activity) {
                $activity['cheques'] = $calendarDB->getChequesByActivity($activity['id']);
                $activity['fotos'] = $calendarDB->getFotosByActivity($activity['id']);
            }
            
            $response = [
                'success' => true,
                'activities' => $activities,
                'has_photos' => count(array_filter($activities, function($a) {
                    return !empty($a['fotos']);
                })) > 0
            ];
        }
        break;
}

header('Content-Type: application/json');
echo json_encode($response);
exit();
?>