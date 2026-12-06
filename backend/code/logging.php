<?php
if (session_status() === PHP_SESSION_NONE) {
session_start();
}

// 1. Manual Event Logger (Call this whenever you want to log a specific milestone or error)
function log_event(string $eventType, string $details = ''): void {
$logFile = '/var/log/botanylogs/events.log';

//Grabs computer data to store date, IP username or GUEST if not set and the file this was accessed from
$timestamp = date('Y-m-d H:i:s');
$ip        = $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN_IP';
$user      = $_SESSION['username'] ?? 'Guest';
$file      = basename($_SERVER['SCRIPT_FILENAME'] ?? 'UNKNOWN');

//Formats the string in a a way we can esily shove onto a log script
$line = sprintf(
        "[%s] | %s | IP: %s | User: %s | File: %s | %s" . PHP_EOL,
        $timestamp,
        strtoupper($eventType),
        $ip,
        $user,
        $file,
        $details
);

//actually writes the content to the file held in the filepath $logFile
file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
}

// 2. Automatic Access Logger (Queued automatically as soon as this file is required)
register_shutdown_function(function (): void {
$logFile = '/var/log/botanylogs/access.log';

//Grabs computer data to store date, IP username or GUEST if not set and the file this was accessed from
$timestamp  = date('Y-m-d H:i:s');
$ip         = $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN_IP';
$method     = $_SERVER['REQUEST_METHOD'] ?? 'CLI';
$uri        = $_SERVER['REQUEST_URI'] ?? 'UNKNOWN_URI';
$statusCode = http_response_code() ?: 200;
$user       = $_SESSION['username'] ?? 'Guest';

//Formats the string in a a way we can esily shove onto a log script
$line = sprintf(
        "[%s] | %s %s | Status: %d | IP: %s | User: %s" . PHP_EOL,
        $timestamp,
        $method,
        $uri,
        $statusCode,
        $ip,
        $user
);

//actually writes the content to the file held in the filepath $logFile
file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
});
