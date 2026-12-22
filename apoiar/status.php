<?php
/**
 * GET /apoiar/status.php
 * Retorna o total arrecadado, resumo de transparência e (opcionalmente) o status de um order_id específico.
 * Nunca expõe a lista de IDs processados nem dados sensíveis.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

require_once __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Método não permitido.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (APOIAR_APENAS_ADMIN) {
    $sessionFile = dirname(__DIR__) . '/config/session.php';
    if (is_file($sessionFile) && session_status() !== PHP_SESSION_ACTIVE) {
        @include_once $sessionFile;
    }
    if (!apoiar_usuario_pode_ver()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Acesso restrito durante os testes.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

if (apoiar_get_db() === null) {
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'Banco de dados temporariamente indisponível.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$orderId = '';
$orderStatus = null;
$paid = null;

if (isset($_GET['order_id']) && trim((string)$_GET['order_id']) !== '') {
    $orderId = preg_replace('/[^A-Za-z0-9_-]/', '', trim((string)$_GET['order_id']));

    if ($orderId !== '') {
        if (apoiar_order_exists($orderId)) {
            $orderStatus = 'processed';
            $paid = true;
        } elseif (apoiar_get_mp_token() !== '') {
            $url = rtrim(APOIAR_MP_API_BASE, '/') . '/' . rawurlencode($orderId);
            $resp = apoiar_curl_mp('GET', $url);

            if ($resp['ok'] && is_array($resp['data'])) {
                $order = $resp['data'];
                $orderStatus = (string)($order['status'] ?? 'pending');
                $paid = ($orderStatus === 'processed');

                if ($paid) {
                    $amount = (float)($order['total_amount'] ?? 0);
                    apoiar_credit_order($orderId, $amount);
                }
            } else {
                $orderStatus = 'unknown';
                $paid = false;
            }
        } else {
            $orderStatus = 'pending';
            $paid = false;
        }
    }
}

$saldo = apoiar_read_saldo(0);
$resumo = apoiar_calcular_resumo_financeiro(null, $saldo);

$response = [
    'success' => true,
    'total' => $resumo['total_arrecadado'],
    'custo_mensal' => $resumo['custo_mensal'],
    'custo_acumulado' => $resumo['custo_acumulado'],
    'balanco' => $resumo['balanco'],
    'falta_para_cobrir' => $resumo['falta_para_cobrir'],
    'excedente' => $resumo['excedente'],
    'meses_contabilizados' => $resumo['meses_contabilizados'],
    'meses_reserva' => $resumo['meses_reserva'],
    'percentual_cobertura' => $resumo['percentual_cobertura'],
    'percentual_real' => $resumo['percentual_real'],
    'mes_inicio' => $resumo['mes_inicio'],
    'mes_atual' => $resumo['mes_atual'],
    'aguardando_inicio' => $resumo['aguardando_inicio'],
    'pago_ate' => $resumo['pago_ate'],
    'meta_referencia' => $resumo['meta_referencia']
];

if ($orderId !== '') {
    $response['order_id'] = $orderId;
    $response['order_status'] = $orderStatus;
    $response['paid'] = $paid;
}

echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
