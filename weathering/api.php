<?php
/*
 * ============================================================
 *  WeatherNest · PHP API  (api.php)
 * ============================================================
 *  Place this file at:  /var/www/html/weather/api.php
 *  (or inside your XAMPP/WAMP htdocs/weather/ folder)
 *
 *  Endpoints:
 *    POST /api.php          → ESP32 inserts new reading
 *    GET  /api.php?q=latest → Latest single reading
 *    GET  /api.php?q=history&limit=50  → Last N readings
 *    GET  /api.php?q=stats             → 24h min/max/avg
 *    GET  /api.php?q=status            → DB record count etc.
 * ============================================================
 */

// ── Config ───────────────────────────────────────────────────
define('DB_HOST',  'localhost');
define('DB_USER',  'root');          // <-- change to your MySQL user
define('DB_PASS',  '');              // <-- change to your MySQL password
define('DB_NAME',  'weathernest');
define('API_KEY',  'my_secret_key_123');  // must match ESP32 sketch

// ── CORS ─────────────────────────────────────────────────────
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ── DB Connect ───────────────────────────────────────────────
function dbConnect(): mysqli {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    if ($conn->connect_error) {
        jsonError(503, 'DB connection failed: ' . $conn->connect_error);
    }
    $conn->set_charset('utf8mb4');
    return $conn;
}

// ── Helpers ──────────────────────────────────────────────────
function jsonOk(array $data): void {
    echo json_encode(array_merge(['ok' => true], $data), JSON_UNESCAPED_UNICODE);
    exit;
}

function jsonError(int $code, string $msg): void {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg]);
    exit;
}

// ── Auto-create table if not exists ──────────────────────────
function ensureTable(mysqli $db): void {
    $sql = "
    CREATE TABLE IF NOT EXISTS readings (
        id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        temp        FLOAT(5,2)   NOT NULL,
        humidity    FLOAT(5,2)   NOT NULL,
        heat_index  FLOAT(5,2)   NOT NULL DEFAULT 0,
        dew_point   FLOAT(5,2)   NOT NULL DEFAULT 0,
        rssi        SMALLINT     DEFAULT NULL,
        uptime_s    INT UNSIGNED DEFAULT NULL,
        created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ";
    $db->query($sql);
}

// ============================================================
//  POST → Insert reading from ESP32
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $raw  = file_get_contents('php://input');
    $data = json_decode($raw, true);

    if (!$data) {
        jsonError(400, 'Invalid JSON body');
    }

    // Validate API key
    if (($data['api_key'] ?? '') !== API_KEY) {
        jsonError(403, 'Invalid API key');
    }

    // Validate required fields
    foreach (['temp', 'humidity'] as $field) {
        if (!isset($data[$field]) || !is_numeric($data[$field])) {
            jsonError(400, "Missing or invalid field: $field");
        }
    }

    $temp       = (float)$data['temp'];
    $humidity   = (float)$data['humidity'];
    $heatIndex  = isset($data['heat_index'])  ? (float)$data['heat_index']  : 0;
    $dewPoint   = isset($data['dew_point'])   ? (float)$data['dew_point']   : 0;
    $rssi       = isset($data['rssi'])        ? (int)$data['rssi']          : null;
    $uptimeS    = isset($data['uptime_s'])    ? (int)$data['uptime_s']      : null;

    // Sanity-check ranges
    if ($temp < -40 || $temp > 80)         jsonError(422, "Temp out of range: $temp");
    if ($humidity < 0 || $humidity > 100)  jsonError(422, "Humidity out of range: $humidity");

    $db = dbConnect();
    ensureTable($db);

    $stmt = $db->prepare("
        INSERT INTO readings (temp, humidity, heat_index, dew_point, rssi, uptime_s)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->bind_param('ddddii', $temp, $humidity, $heatIndex, $dewPoint, $rssi, $uptimeS);

    if (!$stmt->execute()) {
        jsonError(500, 'Insert failed: ' . $stmt->error);
    }

    $insertId = $stmt->insert_id;
    $stmt->close();
    $db->close();

    jsonOk(['id' => $insertId, 'message' => 'Reading saved']);
}

// ============================================================
//  GET → Query data
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    $q = $_GET['q'] ?? 'latest';
    $db = dbConnect();
    ensureTable($db);

    // ── latest ──────────────────────────────────────────────
    if ($q === 'latest') {
        $res = $db->query("
            SELECT * FROM readings ORDER BY created_at DESC LIMIT 1
        ");
        $row = $res->fetch_assoc();
        if (!$row) jsonError(404, 'No readings yet');

        // Comfort index
        $ci = 100
            - abs($row['temp'] - 22) * 4
            - abs($row['humidity'] - 50) * 0.5;
        $ci = max(0, min(100, $ci));

        $status = 'Normal';
        if ($row['temp'] > 35)      $status = 'Hot';
        elseif ($row['temp'] > 30)  $status = 'Warm';
        elseif ($row['temp'] < 18)  $status = 'Cool';

        jsonOk([
            'id'         => (int)$row['id'],
            'temp'       => (float)$row['temp'],
            'humidity'   => (float)$row['humidity'],
            'heat_index' => (float)$row['heat_index'],
            'dew_point'  => (float)$row['dew_point'],
            'rssi'       => $row['rssi'] !== null ? (int)$row['rssi'] : null,
            'uptime_s'   => $row['uptime_s'] !== null ? (int)$row['uptime_s'] : null,
            'comfort'    => round($ci),
            'status'     => $status,
            'created_at' => $row['created_at'],
        ]);
    }

    // ── history ─────────────────────────────────────────────
    elseif ($q === 'history') {
        $limit = max(1, min(500, (int)($_GET['limit'] ?? 50)));
        $res   = $db->query("
            SELECT id, temp, humidity, heat_index, dew_point, rssi, created_at
            FROM readings
            ORDER BY created_at DESC
            LIMIT $limit
        ");

        $rows = [];
        while ($r = $res->fetch_assoc()) {
            $rows[] = [
                'id'         => (int)$r['id'],
                'temp'       => (float)$r['temp'],
                'humidity'   => (float)$r['humidity'],
                'heat_index' => (float)$r['heat_index'],
                'dew_point'  => (float)$r['dew_point'],
                'rssi'       => $r['rssi'] !== null ? (int)$r['rssi'] : null,
                'created_at' => $r['created_at'],
            ];
        }

        // Return in chronological order
        jsonOk(['data' => array_reverse($rows), 'count' => count($rows)]);
    }

    // ── stats ────────────────────────────────────────────────
    elseif ($q === 'stats') {
        $hours = max(1, min(720, (int)($_GET['hours'] ?? 24)));
        $res = $db->query("
            SELECT
                COUNT(*)          AS total,
                MIN(temp)         AS temp_min,
                MAX(temp)         AS temp_max,
                AVG(temp)         AS temp_avg,
                MIN(humidity)     AS hum_min,
                MAX(humidity)     AS hum_max,
                AVG(humidity)     AS hum_avg,
                MIN(heat_index)   AS hi_min,
                MAX(heat_index)   AS hi_max,
                MIN(dew_point)    AS dp_min,
                MAX(dew_point)    AS dp_max
            FROM readings
            WHERE created_at >= NOW() - INTERVAL $hours HOUR
        ");
        $r = $res->fetch_assoc();

        jsonOk([
            'hours'    => $hours,
            'total'    => (int)$r['total'],
            'temp'     => ['min' => (float)$r['temp_min'], 'max' => (float)$r['temp_max'], 'avg' => round((float)$r['temp_avg'], 1)],
            'humidity' => ['min' => (float)$r['hum_min'],  'max' => (float)$r['hum_max'],  'avg' => round((float)$r['hum_avg'], 1)],
            'heat_index' => ['min' => (float)$r['hi_min'], 'max' => (float)$r['hi_max']],
            'dew_point'  => ['min' => (float)$r['dp_min'], 'max' => (float)$r['dp_max']],
        ]);
    }

    // ── status ───────────────────────────────────────────────
    elseif ($q === 'status') {
        $total = $db->query("SELECT COUNT(*) AS c FROM readings")->fetch_assoc()['c'];
        $first = $db->query("SELECT created_at FROM readings ORDER BY created_at ASC  LIMIT 1")->fetch_assoc();
        $last  = $db->query("SELECT created_at FROM readings ORDER BY created_at DESC LIMIT 1")->fetch_assoc();

        jsonOk([
            'db_name'      => DB_NAME,
            'table'        => 'readings',
            'total_records'=> (int)$total,
            'first_record' => $first['created_at'] ?? null,
            'last_record'  => $last['created_at']  ?? null,
            'server_time'  => date('Y-m-d H:i:s'),
            'php_version'  => PHP_VERSION,
        ]);
    }

    else {
        jsonError(400, "Unknown query: $q. Use: latest, history, stats, status");
    }

    $db->close();
}
?>
