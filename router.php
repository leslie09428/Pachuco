<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$basePath = appBasePath();
if ($basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath . '/'))) {
    $path = substr($path, strlen($basePath)) ?: '/';
}

if ($path === '/plaza-pachuco.png') {
    $image = dirname(__DIR__) . '/public/plaza-pachuco.png';
    if (!is_file($image) || !is_readable($image)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: image/png');
    header('Content-Length: ' . filesize($image));
    header('Cache-Control: public, max-age=86400');
    readfile($image);
    exit;
}

if (str_starts_with($path, '/models/')) {
    $model = basename($path);
    if (!in_array($model, ['pachuco.glb', 'pachuca.glb'], true)) {
        http_response_code(404);
        exit;
    }

    $modelPaths = [
        __DIR__ . '/models/' . $model,
        __DIR__ . '/public/models/' . $model,
        dirname(__DIR__) . '/public/models/' . $model,
    ];
    $file = null;
    foreach ($modelPaths as $modelPath) {
        if (is_file($modelPath) && is_readable($modelPath)) {
            $file = $modelPath;
            break;
        }
    }
    if ($file === null) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'No se encontró el modelo 3D. Coloca pachuco.glb en la carpeta models junto a index.php.';
        exit;
    }
    set_time_limit(0);
    $size = filesize($file);
    $start = 0;
    $end = $size - 1;
    $status = 200;
    $range = $_SERVER['HTTP_RANGE'] ?? '';
    if ($range !== '') {
        if (!preg_match('/^bytes=(\d*)-(\d*)$/', $range, $matches)
            || ($matches[1] === '' && $matches[2] === '')) {
            http_response_code(416);
            header('Content-Range: bytes */' . $size);
            exit;
        }
        if ($matches[1] === '') {
            $suffix = (int) $matches[2];
            $start = max(0, $size - $suffix);
        } else {
            $start = (int) $matches[1];
            if ($matches[2] !== '') {
                $end = min($end, (int) $matches[2]);
            }
        }
        if ($start > $end || $start >= $size) {
            http_response_code(416);
            header('Content-Range: bytes */' . $size);
            exit;
        }
        $status = 206;
    }

    http_response_code($status);
    header('Content-Type: model/gltf-binary');
    header('Accept-Ranges: bytes');
    header('Content-Length: ' . ($end - $start + 1));
    header('Cache-Control: public, max-age=86400');
    if ($status === 206) {
        header("Content-Range: bytes {$start}-{$end}/{$size}");
    }
    $handle = fopen($file, 'rb');
    if ($handle !== false) {
        fseek($handle, $start);
        $remaining = $end - $start + 1;
        while ($remaining > 0 && !feof($handle)) {
            $chunk = fread($handle, min(1024 * 1024, $remaining));
            if ($chunk === false || $chunk === '') break;
            echo $chunk;
            $remaining -= strlen($chunk);
            flush();
        }
        fclose($handle);
    }
    exit;
}

$assetsRoot = realpath(__DIR__ . '/assets');
$staticFile = realpath(__DIR__ . str_replace('/', DIRECTORY_SEPARATOR, $path));
if (
    $staticFile !== false
    && $assetsRoot !== false
    && str_starts_with($staticFile, $assetsRoot . DIRECTORY_SEPARATOR)
) {
    $mimeType = match (strtolower(pathinfo($staticFile, PATHINFO_EXTENSION))) {
        'css' => 'text/css; charset=utf-8',
        'js' => 'text/javascript; charset=utf-8',
        'png' => 'image/png',
        default => null,
    };
    if ($mimeType !== null) {
        header('Content-Type: ' . $mimeType);
        header('Cache-Control: public, max-age=3600');
        readfile($staticFile);
        exit;
    }
}

$apiRoutes = [
    '/api/chat' => __DIR__ . '/api/chat.php',
    '/api/voice' => __DIR__ . '/api/voice.php',
    '/api/auth' => __DIR__ . '/api/auth.php',
];
if (isset($apiRoutes[$path])) {
    require $apiRoutes[$path];
    exit;
}

require __DIR__ . '/index.php';
