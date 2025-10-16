<?php
// public/index.php

// ... (keep the initial error reporting, security check, etc.) ...

// Bootstrap the application
require_once dirname(__DIR__) . '/vendor/autoload.php';

use MCP\Framework\HttpServer;
use MCP\Framework\ToolLoader; // <-- Import our new loader
use MCP\Framework\ToolContext;
use GuzzleHttp\Client;

// --- Storage & Logging Setup ---
$storageDir = dirname(__DIR__) . '/storage';
if (!is_dir($storageDir)) {
    @mkdir($storageDir, 0775, true);
}
@ini_set('log_errors', '1');
@ini_set('error_log', $storageDir . '/error.log');

// --- No server-level auth ---
// Authentication is handled per tool via call arguments (e.g., api_key).

// --- Health Check (GET) ---
if (($_GET['health'] ?? '') === '1') {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Content-Type: application/json');
    echo json_encode(['status' => 'ok']);
    exit;
}

// --- Handle the Request ---
// CORS preflight support
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Method Not Allowed']);
    exit;
}

// --- Basic Rate Limiting ---
$clientIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$rateFile = $storageDir . '/ratelimit.json';
$limitPerMinute = 60; // adjust as needed
$now = time();
$windowStart = $now - 60;
$rates = [];
if (file_exists($rateFile)) {
    $raw = file_get_contents($rateFile);
    $rates = json_decode($raw, true) ?: [];
}
// prune old entries
foreach ($rates as $ip => $timestamps) {
    $rates[$ip] = array_values(array_filter($timestamps, fn($t) => $t >= $windowStart));
}
$current = $rates[$clientIp] ?? [];
if (count($current) >= $limitPerMinute) {
    http_response_code(429);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Too Many Requests']);
    exit;
}
$current[] = $now;
$rates[$clientIp] = $current;
file_put_contents($rateFile, json_encode($rates), LOCK_EX);

// --- Body Size Guard ---
$contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
$maxBytes = 1024 * 1024; // 1 MB
if ($contentLength > $maxBytes) {
    http_response_code(413);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Payload Too Large']);
    exit;
}

 $jsonRpcPayload = file_get_contents('php://input');

// --- Server Setup ---
 // Build ToolContext with HTTP defaults; tools set base_uri explicitly.
 $context = new ToolContext([], [
     'timeout' => 10.0,
     'connect_timeout' => 5.0,
     'http_errors' => false,
     'headers' => [
         'Accept-Encoding' => 'gzip',
         'Connection' => 'keep-alive',
     ],
 ]);
 $server = new HttpServer('vbout-mcp-lamp', '1.0.0');

// --- Auto-Register All Tools ---
 $loader = new ToolLoader($context);

// The magic happens here! Load all tools from the MCP\Tools namespace.
 $discoveredTools = $loader->loadFromNamespace('MCP\Tools');
 // Log discovery diagnostics
 @error_log('Tool discovery count=' . count($discoveredTools));

 // Add each discovered tool to the server
foreach ($discoveredTools as $tool) {
    @error_log('Register tool=' . $tool->getName());
    $server->addTool($tool);
}


// --- Process and Respond ---
 $response = $server->handleRequest($jsonRpcPayload);

header('Content-Type: application/json');
echo $response->toJson();