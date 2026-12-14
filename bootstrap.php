<?php
declare(strict_types=1);

$projectRoot = dirname(__DIR__);

foreach ([$projectRoot . DIRECTORY_SEPARATOR . '.env', __DIR__ . DIRECTORY_SEPARATOR . '.env'] as $envFile) {
    if (!is_file($envFile) || !is_readable($envFile)) {
        continue;
    }

    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        $value = trim(trim($value), "\"'");
        if ($name !== '' && getenv($name) === false) {
            putenv($name . '=' . $value);
            $_ENV[$name] = $value;
        }
    }
}

$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params([
    'httponly' => true,
    'secure' => $isHttps,
    'samesite' => 'Lax',
    'path' => appBasePath() ?: '/',
]);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/content.php';

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function appBasePath(): string
{
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if (!in_array(basename($scriptName), ['index.php', 'router.php'], true)) {
        return '';
    }
    $directory = str_replace('\\', '/', dirname($scriptName));
    return $directory === '.' || $directory === '/' ? '' : rtrim($directory, '/');
}

function appUrl(string $path): string
{
    $path = '/' . ltrim($path, '/');
    return appBasePath() . $path;
}

function jsonResponse(array $body, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function readJsonBody(): array
{
    $body = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($body)) {
        jsonResponse(['error' => 'La solicitud no tiene un formato válido.'], 400);
    }
    return $body;
}

function requireCsrf(): void
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($token) || !hash_equals((string) $_SESSION['csrf_token'], $token)) {
        jsonResponse(['error' => 'La sesión expiró. Recarga la página e inténtalo otra vez.'], 403);
    }
}

function geminiApiKey(): string
{
    return trim((string) getenv('GEMINI_API_KEY'));
}

function supabaseConfiguration(): array
{
    return [
        'url' => rtrim((string) (getenv('SUPABASE_URL') ?: getenv('NEXT_PUBLIC_SUPABASE_URL')), '/'),
        'key' => trim((string) (getenv('SUPABASE_ANON_KEY') ?: getenv('NEXT_PUBLIC_SUPABASE_ANON_KEY'))),
    ];
}

function supabaseRequest(string $path, string $method, array $payload = [], ?string $accessToken = null): array
{
    $config = supabaseConfiguration();
    if ($config['url'] === '' || $config['key'] === '' || !function_exists('curl_init')) {
        throw new RuntimeException('La autenticación no está configurada en el servidor.');
    }

    $headers = [
        'apikey: ' . $config['key'],
        'Content-Type: application/json',
    ];
    if ($accessToken !== null) {
        $headers[] = 'Authorization: Bearer ' . $accessToken;
    }
    $handle = curl_init($config['url'] . '/auth/v1/' . ltrim($path, '/'));
    curl_setopt_array($handle, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
    ]);
    if ($payload !== []) {
        curl_setopt($handle, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE));
    }
    $raw = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
    $curlError = curl_error($handle);
    curl_close($handle);

    if ($raw === false) {
        throw new RuntimeException('No se pudo conectar con el servicio de cuentas: ' . $curlError);
    }
    $data = json_decode($raw, true);
    return ['status' => $status, 'data' => is_array($data) ? $data : []];
}

function authErrorMessage(array $data, int $status): string
{
    $message = strtolower((string) ($data['msg'] ?? $data['message'] ?? $data['error_description'] ?? ''));
    if (str_contains($message, 'invalid login credentials')) return 'El correo o la contraseña no son correctos.';
    if (str_contains($message, 'email not confirmed')) return 'Confirma tu correo antes de iniciar sesión.';
    if (str_contains($message, 'already registered')) return 'Este correo ya tiene una cuenta.';
    if (str_contains($message, 'expired') || str_contains($message, 'invalid otp')) return 'El código no es válido o ya venció. Solicita otro correo.';
    if (str_contains($message, 'rate limit') || str_contains($message, 'too many')) return 'Espera un momento antes de solicitar otro correo.';
    if (str_contains($message, 'password')) return 'La contraseña no cumple los requisitos.';
    if ($status === 429) return 'Se hicieron demasiadas solicitudes. Intenta de nuevo más tarde.';
    return 'No se pudo completar la operación. Revisa los datos e inténtalo de nuevo.';
}

function safeRedirect(string $path): string
{
    if (!str_starts_with($path, '/') || str_starts_with($path, '//') || str_contains($path, "\r") || str_contains($path, "\n")) {
        return appUrl('/');
    }
    return $path;
}
