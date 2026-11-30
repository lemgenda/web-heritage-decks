<?php
declare(strict_types=1);

/**
 * Heritage Decks contact endpoint.
 * Requires PHP 7.4+ with mail() configured by the hosting provider.
 */
const RECIPIENT = 'lem.treursic@gmail.com';
const SENDER = 'contact@heritage-decks.com';
const MAX_BODY_BYTES = 20000;
const RATE_LIMIT = 3;
const RATE_WINDOW = 900;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

$allowedOrigins = ['https://lemgenda.github.io', 'https://heritage-decks.com', 'https://www.heritage-decks.com'];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
}

function respond(int $status, array $payload): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($origin !== '' && !in_array($origin, $allowedOrigins, true)) {
    respond(403, ['success' => false, 'message' => 'Origin not allowed.']);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, ['success' => false, 'message' => 'Method not allowed.']);
}
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > MAX_BODY_BYTES) {
    respond(413, ['success' => false, 'message' => 'The submitted message is too large.']);
}
if (trim((string)($_POST['website'] ?? '')) !== '') {
    respond(200, ['success' => true]);
}

function clean_field(string $key, int $maxLength): string
{
    $value = trim((string)($_POST[$key] ?? ''));
    $value = str_replace(["\r", "\n", "\0"], ' ', $value);
    return function_exists('mb_substr') ? mb_substr($value, 0, $maxLength, 'UTF-8') : substr($value, 0, $maxLength);
}

$name = clean_field('name', 120);
$email = trim((string)($_POST['email'] ?? ''));
$phone = clean_field('phone', 40);
$vessel = clean_field('vessel', 160);
$service = clean_field('service', 80);
$message = trim((string)($_POST['message'] ?? ''));
$consent = (string)($_POST['consent'] ?? '');

if ($name === '' || $phone === '' || $message === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(422, ['success' => false, 'message' => 'Please check the required fields and email address.']);
}
if (strlen($message) > 8000 || strlen($name) > 500 || strlen($vessel) > 800) {
    respond(422, ['success' => false, 'message' => 'One or more fields exceed the allowed length.']);
}
if (!preg_match('/^[+()0-9.\s\/-]{7,30}$/', $phone)) {
    respond(422, ['success' => false, 'message' => 'Please enter a valid phone number.']);
}
if (!in_array($consent, ['on', '1', 'true'], true)) {
    respond(422, ['success' => false, 'message' => 'Privacy consent is required.']);
}
$allowedServices = ['', 'decking', 'refit', 'scanning', 'carpentry'];
if (!in_array($service, $allowedServices, true)) {
    respond(422, ['success' => false, 'message' => 'Please select a valid service.']);
}

$rateDirectory = __DIR__ . '/.rate-limits';
if (!is_dir($rateDirectory) && !mkdir($rateDirectory, 0700, true) && !is_dir($rateDirectory)) {
    error_log('Heritage Decks contact endpoint: unable to create rate-limit directory.');
    respond(503, ['success' => false, 'message' => 'The contact service is temporarily unavailable.']);
}
$ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
$rateFile = $rateDirectory . '/' . hash('sha256', $ip . '|' . __DIR__) . '.json';
$handle = fopen($rateFile, 'c+');
if ($handle === false || !flock($handle, LOCK_EX)) {
    if (is_resource($handle)) fclose($handle);
    respond(503, ['success' => false, 'message' => 'The contact service is temporarily unavailable.']);
}
$now = time();
$recent = [];
$stored = stream_get_contents($handle);
if (is_string($stored) && $stored !== '') {
    $decoded = json_decode($stored, true);
    if (is_array($decoded)) $recent = array_filter($decoded, static fn($time) => is_int($time) && $time > $now - RATE_WINDOW);
}
if (count($recent) >= RATE_LIMIT) {
    flock($handle, LOCK_UN);
    fclose($handle);
    respond(429, ['success' => false, 'message' => 'Too many inquiries have been submitted. Please try again later.']);
}
$recent[] = $now;
ftruncate($handle, 0);
rewind($handle);
fwrite($handle, json_encode(array_values($recent)));
fflush($handle);
flock($handle, LOCK_UN);
fclose($handle);

$serviceLabels = [
    '' => 'Not specified',
    'decking' => 'Complete new teak deck',
    'refit' => 'Teak deck refit and restoration',
    'scanning' => '3D laser scanning and digitizing',
    'carpentry' => 'Custom carpentry / table / platform',
];
$serviceLabel = $serviceLabels[$service];
$submittedAt = gmdate('Y-m-d H:i:s') . ' UTC';
$subject = '=?UTF-8?B?' . base64_encode('New Heritage Decks website inquiry') . '?=';
$plain = "New inquiry received through the Heritage Decks website.\n\n"
    . "Name: {$name}\nEmail: {$email}\nPhone: {$phone}\n"
    . "Vessel: " . ($vessel !== '' ? $vessel : 'Not provided') . "\n"
    . "Requested service: {$serviceLabel}\n\nProject description:\n{$message}\n\n"
    . "Privacy consent: Yes\nSubmitted: {$submittedAt}\n";
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$html = '<!doctype html><html><body style="font-family:Arial,sans-serif;color:#222">'
    . '<h2>New Heritage Decks website inquiry</h2><table cellpadding="6" cellspacing="0">'
    . '<tr><th align="left">Name</th><td>' . $escape($name) . '</td></tr>'
    . '<tr><th align="left">Email</th><td>' . $escape($email) . '</td></tr>'
    . '<tr><th align="left">Phone</th><td>' . $escape($phone) . '</td></tr>'
    . '<tr><th align="left">Vessel</th><td>' . $escape($vessel !== '' ? $vessel : 'Not provided') . '</td></tr>'
    . '<tr><th align="left">Requested service</th><td>' . $escape($serviceLabel) . '</td></tr>'
    . '</table><h3>Project description</h3><p>' . nl2br($escape($message)) . '</p>'
    . '<p><small>Privacy consent: Yes<br>Submitted: ' . $escape($submittedAt) . '</small></p></body></html>';

$boundary = '=_HeritageDecks_' . bin2hex(random_bytes(16));
$body = "--{$boundary}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n{$plain}\r\n"
    . "--{$boundary}\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n{$html}\r\n"
    . "--{$boundary}--\r\n";
$headers = [
    'MIME-Version: 1.0',
    'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    'From: Heritage Decks Website <' . SENDER . '>',
    'Reply-To: ' . $email,
    'X-Mailer: PHP/' . PHP_VERSION,
];
if (!mail(RECIPIENT, $subject, $body, implode("\r\n", $headers), '-f' . SENDER)) {
    error_log('Heritage Decks contact endpoint: PHP mail() returned false.');
    respond(502, ['success' => false, 'message' => 'The mail server could not accept your inquiry. Please try again later.']);
}
respond(200, ['success' => true]);
