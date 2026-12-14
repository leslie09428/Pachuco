<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['error' => 'Método no permitido.'], 405);
}
requireCsrf();
$body = readJsonBody();
$text = trim(is_string($body['texto'] ?? null) ? $body['texto'] : '');
if ($text === '') {
    jsonResponse(['error' => 'Falta el texto.'], 400);
}
$apiKey = trim((string) getenv('OPENAI_API_KEY'));
if ($apiKey === '') {
    jsonResponse(['error' => 'Configura OPENAI_API_KEY en el archivo .env del servidor.'], 503);
}

$model = (string) (getenv('OPENAI_TTS_MODEL') ?: 'gpt-4o-mini-tts');
$voice = (string) (getenv('OPENAI_TTS_VOICE') ?: 'onyx');
$payload = json_encode([
    'model' => $model,
    'input' => mb_substr($text, 0, 600),
    'voice' => $voice,
    'instructions' => 'Habla en español mexicano, con tono barrial, orgulloso y carismático, como un pachuco',
    'response_format' => 'mp3',
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

$handle = curl_init('https://api.openai.com/v1/audio/speech');
curl_setopt_array($handle, [
    CURLOPT_POST => true,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT => 60,
]);
$audio = curl_exec($handle);
$status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
$curlError = curl_error($handle);
curl_close($handle);

if ($audio === false) {
    error_log('OpenAI TTS connection error: ' . $curlError);
    jsonResponse(['error' => 'No se pudo conectar con OpenAI para generar la voz.'], 502);
}
if ($status < 200 || $status >= 300) {
    error_log("OpenAI TTS returned HTTP {$status} for model {$model}.");
    $message = match ($status) {
        401 => 'La clave de OpenAI no es válida.',
        403 => 'La clave no tiene permiso para generar voz con OpenAI.',
        404 => 'No se encontró el modelo de voz configurado en OpenAI.',
        429 => 'OpenAI alcanzó el límite de solicitudes o créditos para generar voz.',
        503 => 'OpenAI está temporalmente saturado para generar voz. Intenta de nuevo.',
        default => 'OpenAI no pudo generar la voz.',
    };
    jsonResponse(['error' => $message], in_array($status, [429, 503], true) ? $status : 502);
}
if ($audio === '') {
    error_log('OpenAI TTS returned an empty audio response.');
    jsonResponse(['error' => 'OpenAI no devolvió el audio.'], 502);
}

header('Content-Type: audio/mpeg');
header('Cache-Control: no-store');
header('Content-Length: ' . strlen($audio));
echo $audio;
