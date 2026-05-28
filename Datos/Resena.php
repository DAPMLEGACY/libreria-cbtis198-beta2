<?php
/**
 * ═══════════════════════════════════════════════════
 *  Librería CBTis 198 — Proxy seguro para Anthropic
 *  Archivo: api/resena.php
 *  v2 — Sin cambios críticos; este archivo ya era correcto.
 * ═══════════════════════════════════════════════════
 *
 *  PROPÓSITO:
 *    Recibe peticiones del frontend, valida los datos
 *    y llama a la API de Anthropic sin exponer la
 *    API Key en el código del cliente.
 *
 *  USO:
 *    POST /api/resena.php
 *    Body JSON: { "title": "...", "author": "...", "genre": "..." }
 *
 *  INSTALACIÓN:
 *    1. Sube este archivo a tu servidor PHP (ej. cPanel, Hostinger, etc.)
 *    2. Crea el archivo .env en la raíz del proyecto (ver instrucciones abajo)
 *       O configura la variable de entorno directamente en el servidor.
 *    3. Asegúrate de que Apache/Nginx NO sirva el archivo .env públicamente.
 *       Agrega en .htaccess:
 *         <Files ".env">
 *           Order allow,deny
 *           Deny from all
 *         </Files>
 *
 *  ARCHIVO .env (en la raíz del proyecto, NUNCA subir a GitHub):
 *    ANTHROPIC_API_KEY=sk-ant-XXXXXXXXXXXXXXXXXXXXXXXX
 *    ALLOWED_ORIGIN=https://tuusuario.github.io
 *
 *  NOTA IMPORTANTE:
 *    Si tu sitio está en GitHub Pages (hosting estático),
 *    PHP no funciona ahí. Debes subir este archivo a un
 *    servidor PHP separado (Hostinger, cPanel, Render, etc.)
 *    y actualizar RESENA_API_URL en Index.html con la URL completa.
 *    Ejemplo: const RESENA_API_URL = 'https://tu-servidor.com/api/resena.php';
 */

declare(strict_types=1);

/* ── Configuración ── */
define('MAX_TITLE_LEN',  120);
define('MAX_AUTHOR_LEN',  80);
define('MAX_GENRE_LEN',   60);
define('ANTHROPIC_MODEL', 'claude-sonnet-4-20250514');
define('ANTHROPIC_URL',   'https://api.anthropic.com/v1/messages');

/* ══════════════════════════════
   1. CABECERAS CORS
══════════════════════════════ */
$allowedOrigin = getenv('ALLOWED_ORIGIN') ?: '*';   // Cambia '*' por tu dominio en producción
header("Access-Control-Allow-Origin: {$allowedOrigin}");
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Content-Type: application/json; charset=utf-8');

/* Pre-flight OPTIONS */
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/* ══════════════════════════════
   2. SOLO ACEPTAR POST
══════════════════════════════ */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respondError(405, 'Método no permitido.');
}

/* ══════════════════════════════
   3. LEER Y VALIDAR BODY JSON
══════════════════════════════ */
$raw  = file_get_contents('php://input');
$body = json_decode($raw, true);

if (json_last_error() !== JSON_ERROR_NONE || !is_array($body)) {
    respondError(400, 'El cuerpo de la petición no es JSON válido.');
}

$title  = trim((string) ($body['title']  ?? ''));
$author = trim((string) ($body['author'] ?? ''));
$genre  = trim((string) ($body['genre']  ?? ''));

/* Validaciones básicas */
if ($title === '' || $author === '') {
    respondError(422, 'Los campos "title" y "author" son obligatorios.');
}
if (mb_strlen($title)  > MAX_TITLE_LEN)  respondError(422, 'El título es demasiado largo.');
if (mb_strlen($author) > MAX_AUTHOR_LEN) respondError(422, 'El nombre del autor es demasiado largo.');
if (mb_strlen($genre)  > MAX_GENRE_LEN)  respondError(422, 'El género es demasiado largo.');

/* Sanitizar: eliminar etiquetas HTML y caracteres de control */
$title  = sanitize($title);
$author = sanitize($author);
$genre  = sanitize($genre);

/* ══════════════════════════════
   4. CARGAR API KEY
══════════════════════════════ */

/*
 * Intenta cargar la API Key desde el archivo .env si existe.
 * Si no existe, intenta desde las variables de entorno del servidor.
 */
$envFile = dirname(__DIR__) . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (strpos(trim($line), '#') === 0) continue;
        [$key, $val] = array_pad(explode('=', $line, 2), 2, '');
        putenv(trim($key) . '=' . trim($val));
    }
}

$apiKey = getenv('ANTHROPIC_API_KEY');

if (!$apiKey || strlen($apiKey) < 20) {
    error_log('[CBTis198] ANTHROPIC_API_KEY no configurada o inválida.');
    respondError(500, 'El servidor no está configurado correctamente. Contacta al administrador.');
}

/* ══════════════════════════════
   5. CONSTRUIR PROMPT
══════════════════════════════ */
$genrePart = $genre !== '' ? " (género: {$genre})" : '';
$prompt    = <<<PROMPT
Escribe una reseña atractiva y breve (máximo 120 palabras) del libro "{$title}" de {$author}{$genrePart}.
La reseña debe despertar el interés del lector, mencionar los temas principales y terminar con una recomendación.
Responde SOLO con el texto de la reseña, sin título ni comillas.
PROMPT;

/* ══════════════════════════════
   6. LLAMAR A ANTHROPIC
══════════════════════════════ */
$payload = json_encode([
    'model'      => ANTHROPIC_MODEL,
    'max_tokens' => 300,
    'messages'   => [
        ['role' => 'user', 'content' => $prompt]
    ],
], JSON_UNESCAPED_UNICODE);

$ch = curl_init(ANTHROPIC_URL);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => $payload,
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_HTTPHEADER     => [
        'Content-Type: application/json',
        'x-api-key: ' . $apiKey,
        'anthropic-version: 2023-06-01',
    ],
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
]);

$response   = curl_exec($ch);
$httpStatus = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError  = curl_error($ch);
curl_close($ch);

/* Error de red o cURL */
if ($response === false) {
    error_log("[CBTis198] cURL error: {$curlError}");
    respondError(502, 'No se pudo conectar con el servicio de reseñas.');
}

/* Error HTTP de Anthropic */
if ($httpStatus !== 200) {
    error_log("[CBTis198] Anthropic respondió con HTTP {$httpStatus}: {$response}");
    respondError(502, 'El servicio de reseñas respondió con un error.');
}

/* ══════════════════════════════
   7. PARSEAR RESPUESTA
══════════════════════════════ */
$data = json_decode($response, true);

if (json_last_error() !== JSON_ERROR_NONE) {
    error_log('[CBTis198] Respuesta de Anthropic no es JSON válido.');
    respondError(502, 'Respuesta inesperada del servicio de reseñas.');
}

/* Extraer texto de la respuesta */
$resena = '';
foreach ($data['content'] ?? [] as $block) {
    if (($block['type'] ?? '') === 'text') {
        $resena .= $block['text'];
    }
}
$resena = trim($resena);

if ($resena === '') {
    respondError(502, 'El servicio de reseñas no devolvió texto.');
}

/* ══════════════════════════════
   8. RESPONDER AL FRONTEND
══════════════════════════════ */
echo json_encode(['resena' => $resena], JSON_UNESCAPED_UNICODE);
exit;


/* ══════════════════════════════
   FUNCIONES AUXILIARES
══════════════════════════════ */

/**
 * Envía una respuesta de error en JSON y termina la ejecución.
 */
function respondError(int $code, string $message): void
{
    http_response_code($code);
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Elimina etiquetas HTML y caracteres de control de un string.
 */
function sanitize(string $str): string
{
    $str = strip_tags($str);
    $str = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $str);
    return $str;
}