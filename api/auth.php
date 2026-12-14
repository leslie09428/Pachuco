<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

$action = (string) ($_GET['action'] ?? '');
$config = supabaseConfiguration();
if ($action === 'status' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    jsonResponse([
        'configured' => $config['url'] !== '' && $config['key'] !== '',
        'user' => $_SESSION['user'] ?? null,
        'csrfToken' => $_SESSION['csrf_token'],
    ]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['error' => 'Método no permitido.'], 405);
}
requireCsrf();
$body = readJsonBody();
$email = trim(is_string($body['email'] ?? null) ? $body['email'] : '');
$password = is_string($body['password'] ?? null) ? $body['password'] : '';

try {
    switch ($action) {
        case 'sign-in':
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
                jsonResponse(['error' => 'Escribe un correo y contraseña válidos.'], 400);
            }
            $result = supabaseRequest('token?grant_type=password', 'POST', ['email' => $email, 'password' => $password]);
            if ($result['status'] < 200 || $result['status'] >= 300 || !isset($result['data']['access_token'])) {
                jsonResponse(['error' => authErrorMessage($result['data'], $result['status'])], 400);
            }
            session_regenerate_id(true);
            $_SESSION['access_token'] = $result['data']['access_token'];
            $_SESSION['refresh_token'] = $result['data']['refresh_token'] ?? null;
            $_SESSION['user'] = ['email' => $result['data']['user']['email'] ?? $email];
            jsonResponse(['ok' => true, 'redirectTo' => safeRedirect((string) ($body['redirectTo'] ?? '/'))]);

        case 'sign-up':
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
                jsonResponse(['error' => 'Escribe un correo válido y una contraseña de al menos 8 caracteres.'], 400);
            }
            $result = supabaseRequest('signup', 'POST', ['email' => $email, 'password' => $password]);
            if ($result['status'] < 200 || $result['status'] >= 300) {
                jsonResponse(['error' => authErrorMessage($result['data'], $result['status'])], 400);
            }
            if (isset($result['data']['access_token'])) {
                session_regenerate_id(true);
                $_SESSION['access_token'] = $result['data']['access_token'];
                $_SESSION['refresh_token'] = $result['data']['refresh_token'] ?? null;
                $_SESSION['user'] = ['email' => $result['data']['user']['email'] ?? $email];
                jsonResponse(['ok' => true, 'needsVerification' => false]);
            }
            jsonResponse(['ok' => true, 'needsVerification' => true, 'email' => $email]);

        case 'verify-email':
            $code = trim(is_string($body['code'] ?? null) ? $body['code'] : '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $code === '') {
                jsonResponse(['error' => 'Escribe el correo y el código que recibiste.'], 400);
            }
            $result = supabaseRequest('verify', 'POST', ['email' => $email, 'token' => $code, 'type' => 'email']);
            if ($result['status'] < 200 || $result['status'] >= 300 || !isset($result['data']['access_token'])) {
                jsonResponse(['error' => authErrorMessage($result['data'], $result['status'])], 400);
            }
            session_regenerate_id(true);
            $_SESSION['access_token'] = $result['data']['access_token'];
            $_SESSION['refresh_token'] = $result['data']['refresh_token'] ?? null;
            $_SESSION['user'] = ['email' => $result['data']['user']['email'] ?? $email];
            jsonResponse(['ok' => true, 'redirectTo' => appUrl('/')]);

        case 'resend-email':
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                jsonResponse(['error' => 'Escribe un correo válido.'], 400);
            }
            $result = supabaseRequest('resend', 'POST', ['type' => 'signup', 'email' => $email]);
            if ($result['status'] < 200 || $result['status'] >= 300) {
                jsonResponse(['error' => authErrorMessage($result['data'], $result['status'])], 400);
            }
            jsonResponse(['ok' => true, 'message' => 'Si la cuenta puede recibir el correo, llegará un nuevo código. Usa el más reciente.']);

        case 'forgot-password':
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                jsonResponse(['error' => 'Escribe un correo válido.'], 400);
            }
            $origin = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost');
            $redirect = rawurlencode($origin . appUrl('/reset-password'));
            $result = supabaseRequest('recover?redirect_to=' . $redirect, 'POST', ['email' => $email]);
            if ($result['status'] < 200 || $result['status'] >= 300) {
                jsonResponse(['error' => authErrorMessage($result['data'], $result['status'])], 400);
            }
            jsonResponse(['ok' => true, 'message' => 'Si existe una cuenta con ese correo, recibirás instrucciones para restablecer la contraseña.']);

        case 'restore-session':
            $accessToken = is_string($body['accessToken'] ?? null) ? $body['accessToken'] : '';
            $refreshToken = is_string($body['refreshToken'] ?? null) ? $body['refreshToken'] : '';
            if ($accessToken === '') {
                jsonResponse(['error' => 'El enlace de recuperación no contiene una sesión válida.'], 400);
            }
            $result = supabaseRequest('user', 'GET', [], $accessToken);
            if ($result['status'] < 200 || $result['status'] >= 300 || !isset($result['data']['email'])) {
                jsonResponse(['error' => 'El enlace de recuperación no es válido o ya venció.'], 401);
            }
            session_regenerate_id(true);
            $_SESSION['access_token'] = $accessToken;
            $_SESSION['refresh_token'] = $refreshToken;
            $_SESSION['user'] = ['email' => $result['data']['email']];
            jsonResponse(['ok' => true]);

        case 'update-password':
            $newPassword = is_string($body['password'] ?? null) ? $body['password'] : '';
            if (strlen($newPassword) < 8) {
                jsonResponse(['error' => 'La contraseña debe tener al menos 8 caracteres.'], 400);
            }
            $token = $_SESSION['access_token'] ?? null;
            if (!is_string($token)) {
                jsonResponse(['error' => 'Abre el enlace de recuperación que recibiste por correo y vuelve a intentarlo.'], 401);
            }
            $result = supabaseRequest('user', 'PUT', ['password' => $newPassword], $token);
            if ($result['status'] < 200 || $result['status'] >= 300) {
                jsonResponse(['error' => authErrorMessage($result['data'], $result['status'])], 400);
            }
            jsonResponse(['ok' => true]);

        case 'sign-out':
            if (is_string($_SESSION['access_token'] ?? null)) {
                try {
                    supabaseRequest('logout', 'POST', [], $_SESSION['access_token']);
                } catch (Throwable $error) {
                    error_log('Supabase sign-out request failed: ' . $error->getMessage());
                }
            }
            unset($_SESSION['access_token'], $_SESSION['refresh_token'], $_SESSION['user']);
            session_regenerate_id(true);
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            jsonResponse(['ok' => true]);

        default:
            jsonResponse(['error' => 'La operación de cuenta no existe.'], 404);
    }
} catch (Throwable $error) {
    error_log('Supabase auth request failed: ' . $error->getMessage());
    jsonResponse(['error' => 'El servicio de cuentas no está disponible. Revisa la configuración de Supabase en el servidor.'], 503);
}
