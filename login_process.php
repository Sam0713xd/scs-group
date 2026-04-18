<?php
// includes/GoogleCalendarHandler.php
// ─────────────────────────────────────────────────────────────────────────────
// Sincronización con Google Calendar — Service Account
//
// PREREQUISITOS:
//   1. composer require google/apiclient:^2.0
//   2. config/google-credentials.json  (archivo descargado de Google Cloud Console)
//   3. Ejecutar SQL:
//      ALTER TABLE actividades_calendario
//        ADD COLUMN IF NOT EXISTS google_event_id VARCHAR(255) NULL DEFAULT NULL;
//
// SETUP DE SERVICE ACCOUNT:
//   1. Google Cloud Console → APIs → Habilitar "Google Calendar API"
//   2. IAM → Cuentas de servicio → Crear cuenta → Descargar JSON → guardar en config/
//   3. En Google Calendar → Configuración del calendario → Compartir con personas
//      → Agregar el email de la cuenta de servicio con permisos "Hacer cambios en eventos"
//   4. Cambiar CALENDAR_ID abajo al ID del calendario que compartiste
// ─────────────────────────────────────────────────────────────────────────────

class GoogleCalendarHandler {

    /**
     * ID del calendario donde se crean los eventos.
     * Usa 'primary' para el calendario principal de la Service Account,
     * O el ID del calendario que le compartiste (ej: 'abc123@group.calendar.google.com').
     */
    private const CALENDAR_ID = 'primary';

    /** Zona horaria de los eventos */
    private const TIMEZONE = 'America/New_York';

    /** Ruta al JSON de credenciales de la Service Account */
    private const CREDENTIALS_PATH = __DIR__ . '/../config/google-credentials.json';

    /** Ruta al autoloader de Composer */
    private const AUTOLOAD_PATH = __DIR__ . '/../vendor/autoload.php';

    /** Colores de Google Calendar por constructora */
    private const COLOR_MAP = [
        'Pulte'     => '9',  // Blueberry (azul)
        'Fischer'   => '2',  // Sage (verde)
        'Beazer'    => '11', // Tomato (rojo)
        'Onyx'      => '8',  // Graphite (gris)
        'Dr Horton' => '3',  // Grape (morado)
    ];

    private $service      = null;
    private bool $isConfigured = false;
    private $db           = null;

    // ─────────────────────────────────────────────────────────────────────────
    // CONSTRUCTOR
    // ─────────────────────────────────────────────────────────────────────────

    public function __construct() {
        $this->initDB();

        if (!file_exists(self::AUTOLOAD_PATH)) {
            error_log("GoogleCalendarHandler: falta vendor/autoload.php — ejecuta: composer require google/apiclient:^2.0");
            return;
        }

        if (!file_exists(self::CREDENTIALS_PATH)) {
            error_log("GoogleCalendarHandler: falta config/google-credentials.json");
            return;
        }

        require_once self::AUTOLOAD_PATH;

        try {
            $client = new \Google\Client();
            $client->setApplicationName('TRIM Calendar Sync');
            $client->setAuthConfig(self::CREDENTIALS_PATH);
            $client->setScopes([\Google\Service\Calendar::CALENDAR]);

            $this->service      = new \Google\Service\Calendar($client);
            $this->isConfigured = true;
        } catch (\Throwable $e) {
            error_log("GoogleCalendarHandler: fallo al inicializar — " . $e->getMessage());
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // API PÚBLICA
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Punto de entrada único para create / update / delete.
     *
     * @param int|string $activityId  ID de la actividad en la BD local
     * @param array      $data        Campos de la actividad (vacío para delete)
     * @param string     $operation   'create' | 'update' | 'delete'
     */
    public function syncEvent($activityId, array $data, string $operation): bool {
        if (!$this->isConfigured) return false;

        try {
            switch ($operation) {
                case 'create': return $this->doCreate($activityId, $data);
                case 'update': return $this->doUpdate($activityId, $data);
                case 'delete': return $this->doDelete($activityId);
                default:
                    error_log("GoogleCalendarHandler: operación inválida '$operation'");
                    return false;
            }
        } catch (\Throwable $e) {
            error_log("GoogleCalendarHandler::syncEvent [$operation] id=$activityId — " . $e->getMessage());
            return false;
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // OPERACIONES INTERNAS
    // ─────────────────────────────────────────────────────────────────────────

    private function doCreate($activityId, array $data): bool {
        $event   = $this->buildEvent($data);
        $created = $this->service->events->insert(self::CALENDAR_ID, $event);

        if ($created && $created->getId()) {
            $this->saveGoogleEventId($activityId, $created->getId());
            error_log("GoogleCalendarHandler: creado googleId={$created->getId()} actId=$activityId");
            return true;
        }

        error_log("GoogleCalendarHandler: insert no devolvió ID");
        return false;
    }

    private function doUpdate($activityId, array $data): bool {
        $googleId = $this->getGoogleEventId($activityId);

        if (!$googleId) {
            return $this->doCreate($activityId, $data);
        }

        try {
            $existing = $this->service->events->get(self::CALENDAR_ID, $googleId);
        } catch (\Google\Service\Exception $e) {
            if ($e->getCode() === 404 || $e->getCode() === 410) {
                $this->removeGoogleEventId($activityId);
                return $this->doCreate($activityId, $data);
            }
            throw $e;
        }

        $updated = $this->buildEvent($data);
        $existing->setSummary($updated->getSummary());
        $existing->setDescription($updated->getDescription());
        $existing->setLocation($updated->getLocation());
        $existing->setStart($updated->getStart());
        $existing->setEnd($updated->getEnd());
        $existing->setColorId($updated->getColorId());
        $existing->setReminders($updated->getReminders());

        $this->service->events->update(self::CALENDAR_ID, $googleId, $existing);
        error_log("GoogleCalendarHandler: actualizado googleId=$googleId actId=$activityId");
        return true;
    }

    private function doDelete($activityId): bool {
        $googleId = $this->getGoogleEventId($activityId);

        if (!$googleId) {
            return true; // No había evento en Google
        }

        try {
            $this->service->events->delete(self::CALENDAR_ID, $googleId);
        } catch (\Google\Service\Exception $e) {
            // 404/410 = ya no existe; OK
            if ($e->getCode() !== 404 && $e->getCode() !== 410) {
                throw $e;
            }
        }

        $this->removeGoogleEventId($activityId);
        error_log("GoogleCalendarHandler: eliminado googleId=$googleId actId=$activityId");
        return true;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // CONSTRUCCIÓN DEL OBJETO EVENTO
    // ─────────────────────────────────────────────────────────────────────────

    private function buildEvent(array $data): \Google\Service\Calendar\Event {
        $fecha        = $data['fecha']          ?? date('Y-m-d');
        $hora         = $data['hora']           ?? null;
        $lote         = $data['lote']           ?? '';
        $constructora = $data['constructora']   ?? '';
        $tipo         = $data['tipo_actividad'] ?? '';
        $direccion    = $data['direccion']      ?? '';
        $descripcion  = $data['descripcion']    ?? '';

        $summary     = "[{$tipo}] Lote {$lote} – {$constructora}";
        $description = "🏗️ Constructora: {$constructora}\n"
                     . "🏠 Lote: {$lote}\n"
                     . "📍 Dirección: {$direccion}\n"
                     . "🔖 Tipo: {$tipo}"
                     . ($descripcion ? "\n📝 Notas: {$descripcion}" : '');

        [$startDT, $endDT] = $this->buildDateTimes($fecha, $hora);
        $colorId = self::COLOR_MAP[$constructora] ?? '1';

        $event = new \Google\Service\Calendar\Event([
            'summary'     => $summary,
            'description' => $description,
            'location'    => $direccion,
            'colorId'     => $colorId,
            'reminders'   => [
                'useDefault' => false,
                'overrides'  => [
                    ['method' => 'email',  'minutes' => 1440],
                    ['method' => 'popup',  'minutes' => 60],
                ],
            ],
        ]);

        $event->setStart($startDT);
        $event->setEnd($endDT);

        return $event;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // UTILIDADES DE FECHA
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * @return array [EventDateTime $start, EventDateTime $end]
     */
    private function buildDateTimes(string $fecha, ?string $hora): array {
        $EDT  = \Google\Service\Calendar\EventDateTime::class;
        $hora = $hora ? substr(trim($hora), 0, 5) : null; // 'HH:MM'

        if ($hora && preg_match('/^\d{2}:\d{2}$/', $hora)) {
            $startTs = strtotime("{$fecha} {$hora}:00");
            $endTs   = $startTs + 3600; // +1 hora

            $start = new $EDT();
            $start->setDateTime(date(\DateTimeInterface::RFC3339, $startTs));
            $start->setTimeZone(self::TIMEZONE);

            $end = new $EDT();
            $end->setDateTime(date(\DateTimeInterface::RFC3339, $endTs));
            $end->setTimeZone(self::TIMEZONE);
        } else {
            // Todo el día
            $start = new $EDT();
            $start->setDate($fecha);

            $end = new $EDT();
            $end->setDate(date('Y-m-d', strtotime($fecha . ' +1 day')));
        }

        return [$start, $end];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // PERSISTENCIA google_event_id
    // ─────────────────────────────────────────────────────────────────────────

    private function saveGoogleEventId($activityId, string $googleId): void {
        if (!$this->db) return;
        try {
            $stmt = $this->db->getConnection()->prepare(
                "UPDATE actividades_calendario SET google_event_id = :gid WHERE id = :id"
            );
            $stmt->execute([':gid' => $googleId, ':id' => $activityId]);
        } catch (\Throwable $e) {
            $this->ensureColumn();
            error_log("GoogleCalendarHandler::saveGoogleEventId – " . $e->getMessage());
        }
    }

    private function getGoogleEventId($activityId): ?string {
        if (!$this->db) return null;
        try {
            $stmt = $this->db->getConnection()->prepare(
                "SELECT google_event_id FROM actividades_calendario WHERE id = :id"
            );
            $stmt->execute([':id' => $activityId]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            return ($row && !empty($row['google_event_id'])) ? $row['google_event_id'] : null;
        } catch (\Throwable $e) {
            error_log("GoogleCalendarHandler::getGoogleEventId – " . $e->getMessage());
            return null;
        }
    }

    private function removeGoogleEventId($activityId): void {
        if (!$this->db) return;
        try {
            $stmt = $this->db->getConnection()->prepare(
                "UPDATE actividades_calendario SET google_event_id = NULL WHERE id = :id"
            );
            $stmt->execute([':id' => $activityId]);
        } catch (\Throwable $e) {
            error_log("GoogleCalendarHandler::removeGoogleEventId – " . $e->getMessage());
        }
    }

    /** Migración automática: agrega columna si no existe */
    private function ensureColumn(): void {
        if (!$this->db) return;
        try {
            $this->db->getConnection()->exec(
                "ALTER TABLE actividades_calendario
                 ADD COLUMN IF NOT EXISTS google_event_id VARCHAR(255) NULL DEFAULT NULL
                 COMMENT 'ID del evento en Google Calendar'"
            );
        } catch (\Throwable $e) {
            error_log("GoogleCalendarHandler::ensureColumn – " . $e->getMessage());
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // INICIALIZAR BD
    // ─────────────────────────────────────────────────────────────────────────

    private function initDB(): void {
        try {
            if (!class_exists('CalendarDB') && file_exists(__DIR__ . '/calendar_db.php')) {
                require_once __DIR__ . '/calendar_db.php';
            }
            if (class_exists('CalendarDB')) {
                $this->db = new CalendarDB();
            }
        } catch (\Throwable $e) {
            error_log("GoogleCalendarHandler::initDB – " . $e->getMessage());
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // UTILIDAD EXTRA — listar eventos
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Listar eventos de Google Calendar en un rango de fechas.
     * Útil para auditoría o sincronización inversa.
     */
    public function listEvents(string $startDate, string $endDate): array {
        if (!$this->isConfigured) return [];
        try {
            $events = $this->service->events->listEvents(self::CALENDAR_ID, [
                'timeMin'      => $startDate . 'T00:00:00Z',
                'timeMax'      => $endDate   . 'T23:59:59Z',
                'singleEvents' => true,
                'orderBy'      => 'startTime',
            ]);
            return $events->getItems() ?? [];
        } catch (\Throwable $e) {
            error_log("GoogleCalendarHandler::listEvents – " . $e->getMessage());
            return [];
        }
    }
}