<?php
/**
 * POST /apoiar/criar_pix.php
 * Cria uma Order Pix na Orders API v1 do Mercado Pago usando cURL puro.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'error' => 'Método não permitido. Utilize POST.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$sessionFile = dirname(__DIR__) . '/config/session.php';
if (is_file($sessionFile) && session_status() !== PHP_SESSION_ACTIVE) {
    @include_once $sessionFile;
}

if (!apoiar_usuario_pode_ver()) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'error' => 'Acesso restrito durante os testes.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$rawInput = file_get_contents('php://input');
$inputData = json_decode((string)$rawInput, true);
if (!is_array($inputData)) {
    $inputData = $_POST;
}

$rawValor = $inputData['valor'] ?? null;
if ($rawValor === null || $rawValor === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Informe um valor para a contribuição.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (is_string($rawValor)) {
    $cleanValor = preg_replace('/[^\d.,-]/', '', trim($rawValor));
    if (strpos($cleanValor, ',') !== false && strpos($cleanValor, '.') !== false) {
        $cleanValor = str_replace('.', '', $cleanValor);
        $cleanValor = str_replace(',', '.', $cleanValor);
    } elseif (strpos($cleanValor, ',') !== false) {
        $cleanValor = str_replace(',', '.', $cleanValor);
    }
    $valor = is_numeric($cleanValor) ? (float)$cleanValor : 0.0;
} else {
    $valor = is_numeric($rawValor) ? (float)$rawValor : 0.0;
}

if (!is_finite($valor) || $valor < APOIAR_VALOR_MINIMO) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'error' => 'O valor mínimo para contribuição é de ' . apoiar_format_brl(APOIAR_VALOR_MINIMO) . '.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (apoiar_get_mp_token() === '') {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Integração com o Mercado Pago ainda não configurada no servidor.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Tenta ler email do usuário logado na sessão, sem exigir autenticação pública
$payerEmail = APOIAR_DEFAULT_PAYER_EMAIL;
if (!empty($_SESSION['email']) && filter_var($_SESSION['email'], FILTER_VALIDATE_EMAIL)) {
    $payerEmail = (string)$_SESSION['email'];
}

$amountStr = number_format($valor, 2, '.', '');
$externalReference = 'apoio_' . date('YmdHis') . '_' . bin2hex(random_bytes(4));
$idempotencyKey = apoiar_generate_uuid_v4();

$payerPayload = [
    'email' => $payerEmail
];
$simularApro = (APOIAR_APENAS_ADMIN && apoiar_is_admin() && !empty($inputData['simular_apro']));

if (!empty($_SESSION['loggedin']) && !empty($_SESSION['nomereal'])) {
    $partesNome = preg_split('/\s+/', trim((string)$_SESSION['nomereal']), 2);
    $primeiroNome = trim((string)($partesNome[0] ?? ''));
    $sobrenome = trim((string)($partesNome[1] ?? ''));
    if ($simularApro) {
        $payerPayload['first_name'] = 'APRO';
    } elseif ($primeiroNome !== '') {
        $payerPayload['first_name'] = $primeiroNome;
    }
    if ($sobrenome !== '') {
        $payerPayload['last_name'] = $sobrenome;
    }
} elseif ($simularApro) {
    $payerPayload['first_name'] = 'APRO';
}

$extraHeaders = [];
$deviceId = substr(preg_replace('/[\r\n\x00-\x1F\x7F]/', '', trim((string)($inputData['device_id'] ?? ''))), 0, 512);
if ($deviceId !== '') {
    $extraHeaders[] = 'X-meli-session-id: ' . $deviceId;
}

$payload = [
    'type' => 'online',
    'processing_mode' => 'automatic',
    'total_amount' => $amountStr,
    'external_reference' => $externalReference,
    'description' => 'Apoio comunitário CONFUSA.top',
    'items' => [
        [
            'external_code' => 'APOIO-CONFUSA',
            'title' => 'Apoio comunitário CONFUSA.top',
            'description' => 'Contribuição voluntária para manutenção do portal CONFUSA.top',
            'category_id' => 'others',
            'quantity' => 1,
            'unit_price' => $amountStr
        ]
    ],
    'payer' => $payerPayload,
    'transactions' => [
        'payments' => [
            [
                'amount' => $amountStr,
                'payment_method' => [
                    'id' => 'pix',
                    'type' => 'bank_transfer',
                    'statement_descriptor' => 'CONFUSATOP'
                ]
            ]
        ]
    ]
];

$resp = apoiar_curl_mp('POST', APOIAR_MP_API_BASE, $payload, $idempotencyKey, $extraHeaders);

if (!$resp['ok'] || !is_array($resp['data'])) {
    error_log('[CONFUSA Apoio] Erro ao criar Pix no Mercado Pago (HTTP ' . $resp['http_code'] . '): ' . ($resp['error'] ?? 'desconhecido'));
    http_response_code($resp['http_code'] >= 400 && $resp['http_code'] < 500 ? $resp['http_code'] : 502);
    echo json_encode([
        'success' => false,
        'error' => $resp['error'] ?: 'Não foi possível gerar o Pix no momento. Tente novamente.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$order = $resp['data'];
$payment = $order['transactions']['payments'][0] ?? [];
$paymentMethod = $payment['payment_method'] ?? [];

$orderId = (string)($order['id'] ?? '');
$qrCode = (string)($paymentMethod['qr_code'] ?? '');
$qrCodeBase64 = (string)($paymentMethod['qr_code_base64'] ?? '');

if ($orderId === '' || $qrCode === '' || $qrCodeBase64 === '') {
    error_log('[CONFUSA Apoio] Resposta incompleta do Mercado Pago ao criar Pix para order ' . $orderId);
    http_response_code(502);
    echo json_encode([
        'success' => false,
        'error' => 'O Mercado Pago não retornou os dados do QR Code Pix.'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$ownerMeta = apoiar_get_current_user_meta();
if ($ownerMeta['user_id'] !== null || $ownerMeta['user_label'] !== '') {
    apoiar_register_order_owner($orderId, $ownerMeta['user_id'], $ownerMeta['user_label']);
}

echo json_encode([
    'success' => true,
    'order_id' => $orderId,
    'amount' => $amountStr,
    'qr_code' => $qrCode,
    'qr_code_base64' => $qrCodeBase64
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
