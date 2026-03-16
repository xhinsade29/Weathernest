<?php
// Database Monitoring Script
header('Content-Type: text/plain');
header('Refresh: 5'); // Auto-refresh every 5 seconds

$conn = new mysqli('localhost', 'root', '', 'weathernest');
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

echo "=== WeatherNest Database Monitor ===\n";
echo "Last updated: " . date('Y-m-d H:i:s') . "\n\n";

// Get latest 10 records
$result = $conn->query("SELECT id, temp, humidity, heat_index, dew_point, rssi, created_at 
                       FROM readings ORDER BY created_at DESC LIMIT 10");

if ($result->num_rows === 0) {
    echo "No records found in database.\n";
} else {
    echo sprintf("%-4s %-6s %-9s %-10s %-9s %-6s %-20s\n", 
                 "ID", "Temp", "Humidity", "HeatIdx", "DewPt", "RSSI", "Timestamp");
    echo str_repeat("-", 70) . "\n";
    
    while ($row = $result->fetch_assoc()) {
        echo sprintf("%-4d %-6.1f %-9.1f %-10.1f %-9.1f %-6d %-20s\n", 
                     $row['id'], 
                     $row['temp'], 
                     $row['humidity'], 
                     $row['heat_index'], 
                     $row['dew_point'], 
                     $row['rssi'], 
                     $row['created_at']);
    }
}

// Get total count
$count = $conn->query("SELECT COUNT(*) as total FROM readings")->fetch_assoc()['total'];
echo "\nTotal records: $count\n";

// Get last record time
$last = $conn->query("SELECT created_at FROM readings ORDER BY created_at DESC LIMIT 1")->fetch_assoc();
if ($last) {
    $lastTime = new DateTime($last['created_at']);
    $now = new DateTime();
    $interval = $now->diff($lastTime);
    echo "Last record: " . $interval->format('%i minutes %s seconds ago') . "\n";
}

$conn->close();
?>
