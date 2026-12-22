<?php
/**
 * POST /apoiar/webhook.php
 * Recebe notificações da Orders API do Mercado Pago, valida assinatura x-signature (quando configurada),
 * confirma o status na API, credita no MySQL com idempotência e registra o recebimento para auditoria.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['received' => false, 'error' => 'Method Not Allowed']);
    exit;
}

$rawBody = file_get_contents('php://input');
$body = json_decode((string)$rawBody, true);
if (!is_array($body)) {
    $body = [];
}

$bodyType = trim((string)($body['type'] ?? ''));
$queryType = trim((string)($_GET['type'] ?? ($_GET['topic'] ?? '')));
$eventType = $bodyType !== '' ? $bodyType : $queryType;

$bodyDataId = trim((string)($body['data']['id'] ?? ''));
$queryDataId = trim((string)($_GET['data_id'] ?? ($_GET['id'] ?? '')));
$rawOrderId = $bodyDataId !== '' ? $bodyDataId : $queryDataId;
$sigDataId = $queryDataId !== '' ? $queryDataId : $bodyDataId;
$orderId = preg_replace('/[^A-Za-z0-9_-]/', '', $rawOrderId);

$sigStatus = 'skipped';
$webhookSecret = apoiar_get_webhook_secret();
if ($webhookSecret !== '') {
    $xSignature = (string)($_SERVER['HTTP_X_SIGNATURE'] ?? '');
    $xRequestId = (string)($_SERVER['HTTP_X_REQUEST_ID'] ?? '');

    if (!apoiar_validate_webhook_signature($xSignature, $xRequestId, $sigDataId, $webhookSecret)) {
        error_log('[CONFUSA Apoio Webhook] Assinatura x-signature inválida ou ausente.');
        apoiar_log_webhook($eventType, $orderId, 'invalid', '', 401, 'Assinatura x-signature inválida ou ausente');
        http_response_code(401);
        echo json_encode(['received' => false, 'error' => 'Invalid signature']);
        exit;
    }
    $sigStatus = 'valid';
}

if ($eventType === 'order' && $orderId !== '') {
    if (apoiar_get_mp_token() === '') {
        apoiar_log_webhook($eventType, $orderId, $sigStatus, 'no_token', 200, 'Access Token não configurado');
    } else {
        $url = rtrim(APOIAR_MP_API_BASE, '/') . '/' . rawurlencode($orderId);
        $resp = apoiar_curl_mp('GET', $url);

        if ($resp['ok'] && is_array($resp['data'])) {
            $order = $resp['data'];
            $status = (string)($order['status'] ?? '');

            if ($status === 'processed') {
                $amount = (float)($order['total_amount'] ?? 0);
                $creditResult = apoiar_credit_order($orderId, $amount);

                if (empty($creditResult['ok'])) {
                    apoiar_log_webhook($eventType, $orderId, $sigStatus, $status, 500, 'Erro ao gravar contribuição no banco');
                    http_response_code(500);
                    echo json_encode(['received' => false, 'error' => 'Database error']);
                    exit;
                }

                $detailMsg = !empty($creditResult['credited'])
                    ? 'Creditado ' . apoiar_format_brl($amount)
                    : 'Já processado (idempotente)';
                apoiar_log_webhook($eventType, $orderId, $sigStatus, $status, 200, $detailMsg);
            } else {
                apoiar_log_webhook($eventType, $orderId, $sigStatus, $status, 200, 'Aguardando pagamento');
            }
        } else {
            $errText = (string)($resp['error'] ?? ('HTTP ' . $resp['http_code']));
            error_log('[CONFUSA Apoio Webhook] Falha ao consultar order ' . $orderId . ': ' . $errText);
            apoiar_log_webhook($eventType, $orderId, $sigStatus, 'api_error', 200, $errText);
        }
    }
} else {
    apoiar_log_webhook($eventType !== '' ? $eventType : 'unknown', $orderId, $sigStatus, 'ignored', 200, 'Evento ignorado');
}

http_response_code(200);
echo json_encode(['received' => true]);
