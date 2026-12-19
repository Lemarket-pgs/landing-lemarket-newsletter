<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// El texto debe ser IDÉNTICO al de la casilla en HubSpot (sin HTML)
const CONSENT_TEXT = 'Acepto recibir el newsletter y comunicaciones de Silena Severini y LeMarket por correo, WhatsApp y otros canales, y confirmo haber leído la Política de Privacidad y los Términos y Condiciones.';

function respond(int $status, bool $ok, string $message = ''): never
{
    http_response_code($status);
    echo json_encode(['ok' => $ok, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function is_corporate_email(string $email): bool
{
    $domain = substr((string) strrchr($email, '@'), 1);
    $free = [
        'gmail.com', 'googlemail.com', 'icloud.com', 'me.com', 'aol.com',
        'protonmail.com', 'proton.me', 'gmx.com', 'yandex.com', 'zoho.com',
        'mail.com', 'msn.com',
    ];
    return !in_array($domain, $free, true)
        && !preg_match('/^(yahoo|ymail|hotmail|outlook|live)\.[a-z.]+$/', $domain);
}

// 1. Solo POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, false, 'Método no permitido.');
}

// 2. Credenciales
$configPath = dirname(__DIR__, 3) . '/config/hubspot.php';
if (!is_file($configPath)) {
    error_log('Falta config de HubSpot en ' . $configPath);
    respond(500, false, 'Error de configuración del servidor.');
}
$config = require $configPath;

// 3. Honeypot: fingimos éxito para no darle pistas al bot
if (!empty($_POST['website'])) {
    respond(200, true);
}

// 4. Validación (la que de verdad cuenta)
$field = fn(string $name): string => trim((string) ($_POST[$name] ?? ''));

$firstname = $field('firstname');
$lastname  = $field('lastname');
$email     = strtolower($field('email'));
$country   = $field('country');
$phone     = $field('phone');
$consent   = $field('consent_communications') === 'true';

if ($firstname === '' || $lastname === '' || $country === '') {
    respond(422, false, 'Completa todos los campos.');
}
if (strlen(preg_replace('/\D/', '', $phone)) < 7) {
    respond(422, false, 'El teléfono no es válido.');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(422, false, 'El correo no es válido.');
}
if (!is_corporate_email($email)) {
    respond(422, false, 'Usa tu correo corporativo (no Gmail, Hotmail, etc.).');
}
if (!$consent) {
    respond(422, false, 'Debes aceptar las condiciones para suscribirte.');
}

// 5. Contexto: asocia el contacto a su historial de visitas en HubSpot
$context = ['pageName' => 'Newsletter LeMarket'];
$context['pageUri'] = $_SERVER['HTTP_REFERER'] ?? 'https://newsletter.lemarket.co/';

$hutk = $_COOKIE['hubspotutk'] ?? '';
if (preg_match('/^[a-f0-9]{32}$/', $hutk)) {
    $context['hutk'] = $hutk;
}

$ip = $_SERVER['REMOTE_ADDR'] ?? '';
if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
    $context['ipAddress'] = $ip; // en local (127.0.0.1) no se envía
}

// 6. Payload para la Forms API v3
$fields = [];
foreach (compact('firstname', 'lastname', 'email', 'country', 'phone') as $name => $value) {
    $fields[] = ['objectTypeId' => '0-1', 'name' => $name, 'value' => $value];
}

$payload = [
    'fields'  => $fields,
    'context' => $context,
    'legalConsentOptions' => [
        'consent' => [
            'consentToProcess' => true,
            'text'             => CONSENT_TEXT,
            'communications'   => [[
                'value'              => true,
                'subscriptionTypeId' => (int) $config['subscription_type_id'],
                'text'               => CONSENT_TEXT,
            ]],
        ],
    ],
];

// 7. Envío a HubSpot
$url = sprintf(
    'https://api.hsforms.com/submissions/v3/integration/submit/%s/%s',
    rawurlencode((string) $config['portal_id']),
    rawurlencode((string) $config['form_id'])
);

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 10,
]);
$body   = curl_exec($ch);
$status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

if ($body === false) {
    error_log('HubSpot cURL: ' . curl_error($ch));
    respond(502, false, 'No pudimos conectar. Inténtalo de nuevo.');
}
if ($status < 200 || $status >= 300) {
    error_log("HubSpot $status: $body");
    respond(502, false, 'No pudimos registrar tu suscripción. Inténtalo de nuevo.');
}

respond(200, true);