<?php
/**
 * Configuração central, integração Mercado Pago (cURL) e persistência MySQL
 * do módulo de Apoio via Pix (CONFUSA.top). Compatível com PHP 7.2+.
 */

// ============================================================================
// CONFIGURAÇÃO RÁPIDA (PREENCHA NO .env COMO MP_ACCESS_TOKEN OU AQUI ABAIXO)
// ============================================================================
define('APOIAR_MP_ACCESS_TOKEN_FALLBACK', 'SEU_ACCESS_TOKEN_AQUI');
define('APOIAR_MP_WEBHOOK_SECRET_FALLBACK', 'SEU_WEBHOOK_SECRET_AQUI');
define('APOIAR_META_MENSAL_FALLBACK', 26.00);
define('APOIAR_INICIO_PADRAO', '2027-07');
define('APOIAR_APENAS_ADMIN', false); // Liberado para todos os usuários (altere para true para restringir a admins)

define('APOIAR_MP_API_BASE', 'https://api.mercadopago.com/v1/orders');
define('APOIAR_VALOR_MINIMO', 1.00);
define('APOIAR_DEFAULT_PAYER_EMAIL', 'apoiador@confusa.top');

/**
 * Carrega variáveis do arquivo .env da raiz do projeto sem sobrescrever variáveis já definidas.
 */
function apoiar_load_env(): void
{
    static $loaded = false;
    if ($loaded) {
        return;
    }
    $loaded = true;

    $envPath = dirname(__DIR__) . '/.env';
    if (!is_file($envPath) || !is_readable($envPath)) {
        return;
    }

    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || strpos($trimmed, '#') === 0 || strpos($line, '=') === false) {
            continue;
        }

        list($name, $value) = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value);

        if ($name === '') {
            continue;
        }

        if (preg_match('/^"(.*)"$/', $value, $matches) || preg_match("/^'(.*)'$/", $value, $matches)) {
            $value = $matches[1];
        }

        if (getenv($name) === false && !isset($_ENV[$name]) && !isset($_SERVER[$name])) {
            putenv($name . '=' . $value);
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }
}

/**
 * Retorna a origem do Access Token configurado: 'env', 'fallback' ou 'none'.
 */
function apoiar_get_token_source(): string
{
    apoiar_load_env();

    $envToken = getenv('MP_ACCESS_TOKEN');
    if ($envToken === false) {
        $envToken = $_ENV['MP_ACCESS_TOKEN'] ?? ($_SERVER['MP_ACCESS_TOKEN'] ?? '');
    }
    $envToken = trim((string)$envToken);
    if ($envToken !== '' && $envToken !== 'seu_access_token_mercado_pago_aqui') {
        return 'env';
    }

    $fallback = trim((string)APOIAR_MP_ACCESS_TOKEN_FALLBACK);
    if ($fallback !== '' && $fallback !== 'SEU_ACCESS_TOKEN_AQUI') {
        return 'fallback';
    }

    return 'none';
}

/**
 * Retorna o Access Token do Mercado Pago configurado ou string vazia se ausente.
 */
function apoiar_get_mp_token(): string
{
    $source = apoiar_get_token_source();
    if ($source === 'env') {
        $envToken = getenv('MP_ACCESS_TOKEN');
        if ($envToken === false) {
            $envToken = $_ENV['MP_ACCESS_TOKEN'] ?? ($_SERVER['MP_ACCESS_TOKEN'] ?? '');
        }
        return trim((string)$envToken);
    }
    if ($source === 'fallback') {
        return trim((string)APOIAR_MP_ACCESS_TOKEN_FALLBACK);
    }
    return '';
}

/**
 * Retorna a origem da Secret Signature do Webhook: 'env', 'fallback' ou 'none'.
 */
function apoiar_get_webhook_secret_source(): string
{
    apoiar_load_env();

    $envSecret = getenv('MP_WEBHOOK_SECRET');
    if ($envSecret === false) {
        $envSecret = $_ENV['MP_WEBHOOK_SECRET'] ?? ($_SERVER['MP_WEBHOOK_SECRET'] ?? '');
    }
    $envSecret = trim((string)$envSecret);
    if ($envSecret !== '' && $envSecret !== 'seu_webhook_secret_mercado_pago_aqui') {
        return 'env';
    }

    $fallback = trim((string)APOIAR_MP_WEBHOOK_SECRET_FALLBACK);
    if ($fallback !== '' && $fallback !== 'SEU_WEBHOOK_SECRET_AQUI') {
        return 'fallback';
    }

    return 'none';
}

/**
 * Retorna true se o usuário atual estiver logado como administrador.
 */
function apoiar_is_admin(): bool
{
    return (!empty($_SESSION['loggedin']) && (int)($_SESSION['admin_status'] ?? 0) === 1);
}

/**
 * Controla a visibilidade do módulo de apoio (restrito a admins enquanto APOIAR_APENAS_ADMIN for true).
 */
function apoiar_usuario_pode_ver(): bool
{
    return !APOIAR_APENAS_ADMIN || apoiar_is_admin();
}

/**
 * Retorna a Secret Signature configurada para validação do webhook ou string vazia.
 */
function apoiar_get_webhook_secret(): string
{
    $source = apoiar_get_webhook_secret_source();
    if ($source === 'env') {
        $envSecret = getenv('MP_WEBHOOK_SECRET');
        if ($envSecret === false) {
            $envSecret = $_ENV['MP_WEBHOOK_SECRET'] ?? ($_SERVER['MP_WEBHOOK_SECRET'] ?? '');
        }
        return trim((string)$envSecret);
    }
    if ($source === 'fallback') {
        return trim((string)APOIAR_MP_WEBHOOK_SECRET_FALLBACK);
    }
    return '';
}

/**
 * Valida a assinatura HMAC-SHA256 (x-signature) enviada pelo webhook do Mercado Pago.
 */
function apoiar_validate_webhook_signature(string $xSignature, string $xRequestId, string $dataId, string $secret): bool
{
    if ($secret === '' || trim($xSignature) === '') {
        return false;
    }

    $ts = '';
    $v1 = '';
    foreach (explode(',', $xSignature) as $part) {
        if (strpos($part, '=') === false) {
            continue;
        }
        list($key, $val) = explode('=', trim($part), 2);
        $key = trim($key);
        $val = trim($val);
        if ($key === 'ts') {
            $ts = $val;
        } elseif ($key === 'v1') {
            $v1 = $val;
        }
    }

    if ($ts === '' || $v1 === '') {
        return false;
    }

    $manifest = '';
    $dataIdClean = trim($dataId);
    if ($dataIdClean !== '') {
        $manifest .= 'id:' . strtolower($dataIdClean) . ';';
    }
    $requestIdClean = trim($xRequestId);
    if ($requestIdClean !== '') {
        $manifest .= 'request-id:' . $requestIdClean . ';';
    }
    $manifest .= 'ts:' . $ts . ';';

    $expected = hash_hmac('sha256', $manifest, $secret);
    return hash_equals($expected, strtolower($v1));
}

/**
 * Gera um UUID v4 seguro usando random_bytes.
 */
function apoiar_generate_uuid_v4(): string
{
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

/**
 * Executa uma chamada HTTP na Orders API do Mercado Pago usando cURL puro.
 */
function apoiar_curl_mp(string $method, string $url, ?array $payload = null, ?string $idempotencyKey = null, ?array $extraHeaders = null): array
{
    $token = apoiar_get_mp_token();
    if ($token === '') {
        return [
            'ok' => false,
            'http_code' => 0,
            'data' => null,
            'error' => 'Access Token do Mercado Pago não configurado.'
        ];
    }

    if (!function_exists('curl_init')) {
        return [
            'ok' => false,
            'http_code' => 0,
            'data' => null,
            'error' => 'Extensão cURL do PHP não está habilitada no servidor.'
        ];
    }

    $headers = [
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json',
        'Accept: application/json'
    ];

    if ($idempotencyKey !== null && $idempotencyKey !== '') {
        $headers[] = 'X-Idempotency-Key: ' . $idempotencyKey;
    }

    if (is_array($extraHeaders)) {
        foreach ($extraHeaders as $h) {
            $hStr = trim((string)$h);
            if ($hStr !== '') {
                $headers[] = $hStr;
            }
        }
    }

    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 20
    ];

    if ($payload !== null) {
        $jsonBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($jsonBody === false) {
            curl_close($ch);
            return [
                'ok' => false,
                'http_code' => 0,
                'data' => null,
                'error' => 'Falha ao serializar payload JSON.'
            ];
        }
        $opts[CURLOPT_POSTFIELDS] = $jsonBody;
    }

    curl_setopt_array($ch, $opts);
    $rawBody = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($rawBody === false || $curlErr !== '') {
        return [
            'ok' => false,
            'http_code' => $httpCode,
            'data' => null,
            'error' => $curlErr !== '' ? $curlErr : 'Erro de comunicação cURL.'
        ];
    }

    $decoded = json_decode((string)$rawBody, true);
    if (!is_array($decoded)) {
        $decoded = null;
    }

    $ok = ($httpCode >= 200 && $httpCode < 300 && is_array($decoded));
    $errorMsg = null;
    if (!$ok) {
        if (is_array($decoded)) {
            if (!empty($decoded['errors'][0]['message'])) {
                $errorMsg = (string)$decoded['errors'][0]['message'];
            } elseif (!empty($decoded['message'])) {
                $errorMsg = (string)$decoded['message'];
            }
        }
        if ($errorMsg === null) {
            $errorMsg = 'Erro na API do Mercado Pago (HTTP ' . $httpCode . ').';
        }
    }

    return [
        'ok' => $ok,
        'http_code' => $httpCode,
        'data' => $decoded,
        'error' => $errorMsg
    ];
}

/**
 * Garante a existência das tabelas no MySQL e semeia os custos iniciais se estiverem vazios.
 */
function apoiar_ensure_schema(PDO $db): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }

    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS `apoio_contribuicoes` (
              `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `order_id` VARCHAR(100) NOT NULL,
              `amount` DECIMAL(10,2) NOT NULL,
              `user_id` INT UNSIGNED NULL DEFAULT NULL,
              `user_label` VARCHAR(160) NOT NULL DEFAULT '',
              `paid_at` DATETIME NOT NULL,
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uq_apoio_order_id` (`order_id`),
              KEY `idx_apoio_paid_at` (`paid_at`),
              KEY `idx_apoio_user_id` (`user_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        if ($db->query("SHOW COLUMNS FROM `apoio_contribuicoes` LIKE 'user_id'")->fetch() === false) {
            $db->exec("ALTER TABLE `apoio_contribuicoes` ADD COLUMN `user_id` INT UNSIGNED NULL DEFAULT NULL AFTER `amount`, ADD KEY `idx_apoio_user_id` (`user_id`)");
        }
        if ($db->query("SHOW COLUMNS FROM `apoio_contribuicoes` LIKE 'user_label'")->fetch() === false) {
            $db->exec("ALTER TABLE `apoio_contribuicoes` ADD COLUMN `user_label` VARCHAR(160) NOT NULL DEFAULT '' AFTER `user_id`");
        }

        $db->exec("
            CREATE TABLE IF NOT EXISTS `apoio_orders_pendentes` (
              `order_id` VARCHAR(100) NOT NULL,
              `user_id` INT UNSIGNED NULL DEFAULT NULL,
              `user_label` VARCHAR(160) NOT NULL DEFAULT '',
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`order_id`),
              KEY `idx_apoio_pend_created` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $db->exec("
            CREATE TABLE IF NOT EXISTS `apoio_custos` (
              `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `nome` VARCHAR(120) NOT NULL,
              `descricao` VARCHAR(255) NOT NULL DEFAULT '',
              `valor_mensal` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
              `ativo` TINYINT(1) NOT NULL DEFAULT 1,
              `ordem` INT UNSIGNED NOT NULL DEFAULT 0,
              `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $db->exec("
            CREATE TABLE IF NOT EXISTS `apoio_vigencias` (
              `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `inicio` CHAR(7) NOT NULL,
              `valor_mensal` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
              `nota` VARCHAR(255) NOT NULL DEFAULT '',
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uq_apoio_vigencia_inicio` (`inicio`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $db->exec("
            CREATE TABLE IF NOT EXISTS `apoio_webhook_logs` (
              `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `event_type` VARCHAR(50) NOT NULL DEFAULT '',
              `order_id` VARCHAR(100) NOT NULL DEFAULT '',
              `signature_status` VARCHAR(30) NOT NULL DEFAULT '',
              `order_status` VARCHAR(50) NOT NULL DEFAULT '',
              `http_code` SMALLINT UNSIGNED NOT NULL DEFAULT 200,
              `details` VARCHAR(255) NOT NULL DEFAULT '',
              `received_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `idx_apoio_wh_received` (`received_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $qtdVigencias = (int)$db->query("SELECT COUNT(*) FROM apoio_vigencias")->fetchColumn();
        if ($qtdVigencias === 0) {
            $qtdCustos = (int)$db->query("SELECT COUNT(*) FROM apoio_custos")->fetchColumn();
            if ($qtdCustos === 0) {
                $stmtCusto = $db->prepare("
                    INSERT INTO apoio_custos (nome, descricao, valor_mensal, ativo, ordem)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmtCusto->execute([
                    'Hospedagem',
                    'Servidor web e banco de dados do CONFUSA.top',
                    24.00,
                    1,
                    1
                ]);
                $stmtCusto->execute([
                    'Domínio',
                    'Manutenção mensal do domínio confusa.top',
                    2.00,
                    1,
                    2
                ]);
            }

            $stmtVig = $db->prepare("
                INSERT IGNORE INTO apoio_vigencias (inicio, valor_mensal, nota)
                VALUES (?, ?, ?)
            ");
            $stmtVig->execute([
                APOIAR_INICIO_PADRAO,
                26.00,
                'Custos iniciais (Hospedagem R$ 24 + Domínio R$ 2) — pago até 06/2027'
            ]);
        }

        $ensured = true;
    } catch (PDOException $e) {
        error_log('[CONFUSA Apoio] Erro ao garantir schema MySQL: ' . $e->getMessage());
    }
}

/**
 * Obtém conexão PDO reutilizando $GLOBALS['db'] quando disponível ou conectando via .env.
 * Nunca chama die() com HTML, permitindo respostas JSON limpas caso o banco falhe.
 */
function apoiar_get_db(): ?PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        apoiar_ensure_schema($pdo);
        return $pdo;
    }

    if (isset($GLOBALS['db']) && $GLOBALS['db'] instanceof PDO) {
        $pdo = $GLOBALS['db'];
        apoiar_ensure_schema($pdo);
        return $pdo;
    }

    apoiar_load_env();

    $host = getenv('DB_HOST') ?: ($_ENV['DB_HOST'] ?? ($_SERVER['DB_HOST'] ?? 'localhost:3307'));
    $dbName = getenv('DB_NAME') ?: ($_ENV['DB_NAME'] ?? ($_SERVER['DB_NAME'] ?? 'confusa_trn'));
    $user = getenv('DB_USER') ?: ($_ENV['DB_USER'] ?? ($_SERVER['DB_USER'] ?? 'root'));
    $passEnv = getenv('DB_PASS');
    $pass = ($passEnv !== false) ? $passEnv : ($_ENV['DB_PASS'] ?? ($_SERVER['DB_PASS'] ?? ''));

    try {
        date_default_timezone_set('America/Sao_Paulo');
        $conn = new PDO(
            "mysql:host={$host};dbname={$dbName};charset=utf8mb4",
            $user,
            $pass,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
            ]
        );
        $conn->exec("SET time_zone = '-03:00';");
        $pdo = $conn;
        apoiar_ensure_schema($pdo);
        return $pdo;
    } catch (PDOException $e) {
        error_log('[CONFUSA Apoio] Falha ao conectar no MySQL: ' . $e->getMessage());
        return null;
    }
}

/**
 * Verifica se um order_id já foi registrado em apoio_contribuicoes.
 */
function apoiar_order_exists(string $orderId): bool
{
    $orderId = trim($orderId);
    if ($orderId === '') {
        return false;
    }

    $db = apoiar_get_db();
    if ($db === null) {
        return false;
    }

    try {
        $stmt = $db->prepare("SELECT 1 FROM apoio_contribuicoes WHERE order_id = ? LIMIT 1");
        $stmt->execute([$orderId]);
        return $stmt->fetchColumn() !== false;
    } catch (PDOException $e) {
        error_log('[CONFUSA Apoio] Erro em apoiar_order_exists: ' . $e->getMessage());
        return false;
    }
}

/**
 * Estrutura padrão de saldo (usada como fallback seguro se o banco estiver indisponível).
 */
function apoiar_default_saldo(): array
{
    return [
        'total' => 0.0,
        'quantidade' => 0,
        'historico' => []
    ];
}

/**
 * Normaliza um array de saldo (mantido também para testes em memória).
 */
function apoiar_normalize_saldo(?array $raw): array
{
    $default = apoiar_default_saldo();
    if (!is_array($raw)) {
        return $default;
    }

    $historico = [];
    if (isset($raw['historico']) && is_array($raw['historico'])) {
        foreach ($raw['historico'] as $entry) {
            if (is_array($entry) && !empty($entry['order_id'])) {
                $historico[] = [
                    'order_id' => (string)$entry['order_id'],
                    'amount' => round((float)($entry['amount'] ?? 0), 2),
                    'paid_at' => (string)($entry['paid_at'] ?? '')
                ];
            }
        }
    }

    return [
        'total' => round((float)($raw['total'] ?? 0), 2),
        'quantidade' => isset($raw['quantidade']) ? (int)$raw['quantidade'] : count($historico),
        'historico' => $historico
    ];
}

/**
 * Lê os totais e últimas contribuições registradas no MySQL.
 */
function apoiar_read_saldo(int $limitHistorico = 50): array
{
    $db = apoiar_get_db();
    if ($db === null) {
        return apoiar_default_saldo();
    }

    try {
        $row = $db->query("SELECT COALESCE(SUM(amount), 0) AS total, COUNT(*) AS qtd FROM apoio_contribuicoes")->fetch(PDO::FETCH_ASSOC);
        $total = round((float)($row['total'] ?? 0), 2);
        $quantidade = (int)($row['qtd'] ?? 0);

        $historico = [];
        if ($limitHistorico > 0) {
            $limitInt = max(1, min(500, (int)$limitHistorico));
            $stmt = $db->query("SELECT order_id, amount, user_id, user_label, paid_at FROM apoio_contribuicoes ORDER BY paid_at DESC, id DESC LIMIT {$limitInt}");
            while ($tx = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $historico[] = [
                    'order_id' => (string)$tx['order_id'],
                    'amount' => round((float)$tx['amount'], 2),
                    'user_id' => isset($tx['user_id']) ? (int)$tx['user_id'] : null,
                    'user_label' => (string)($tx['user_label'] ?? ''),
                    'paid_at' => (string)$tx['paid_at']
                ];
            }
        }

        return [
            'total' => $total,
            'quantidade' => $quantidade,
            'historico' => $historico
        ];
    } catch (PDOException $e) {
        error_log('[CONFUSA Apoio] Erro em apoiar_read_saldo: ' . $e->getMessage());
        return apoiar_default_saldo();
    }
}

/**
 * Extrai user_id e nome de exibição da sessão atual, se o usuário estiver logado.
 */
function apoiar_get_current_user_meta(): array
{
    if (empty($_SESSION['loggedin'])) {
        return ['user_id' => null, 'user_label' => ''];
    }

    $userId = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
    $nome = trim((string)($_SESSION['nomereal'] ?? ''));
    $user = trim((string)($_SESSION['username'] ?? ''));

    if ($nome !== '' && $user !== '' && $nome !== $user) {
        $label = $nome . ' (@' . $user . ')';
    } elseif ($nome !== '') {
        $label = $nome;
    } elseif ($user !== '') {
        $label = '@' . $user;
    } elseif ($userId !== null && $userId > 0) {
        $label = 'Usuário #' . $userId;
    } else {
        $label = '';
    }

    return [
        'user_id' => ($userId !== null && $userId > 0) ? $userId : null,
        'user_label' => substr($label, 0, 160)
    ];
}

/**
 * Registra o usuário que gerou uma order Pix para vinculação automática quando o webhook/polling confirmar.
 */
function apoiar_register_order_owner(string $orderId, ?int $userId, string $userLabel): void
{
    $orderId = trim($orderId);
    if ($orderId === '' || ($userId === null && trim($userLabel) === '')) {
        return;
    }

    $db = apoiar_get_db();
    if ($db === null) {
        return;
    }

    try {
        $stmt = $db->prepare("
            INSERT INTO apoio_orders_pendentes (order_id, user_id, user_label)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE
                user_id = VALUES(user_id),
                user_label = VALUES(user_label)
        ");
        $stmt->execute([$orderId, $userId, substr(trim($userLabel), 0, 160)]);
    } catch (PDOException $e) {
        error_log('[CONFUSA Apoio] Erro ao registrar dono da order ' . $orderId . ': ' . $e->getMessage());
    }
}

/**
 * Credita uma order aprovada no MySQL de forma idempotente (UNIQUE KEY em order_id).
 */
function apoiar_credit_order(string $orderId, float $amount): array
{
    $orderId = trim($orderId);
    $amount = round($amount, 2);

    if ($orderId === '' || $amount <= 0) {
        return [
            'ok' => true,
            'credited' => false,
            'already_processed' => false,
            'total' => apoiar_read_saldo(0)['total']
        ];
    }

    $db = apoiar_get_db();
    if ($db === null) {
        return [
            'ok' => false,
            'credited' => false,
            'already_processed' => false,
            'total' => 0.0,
            'error' => 'Banco de dados indisponível.'
        ];
    }

    try {
        $userId = null;
        $userLabel = '';
        $stmtPend = $db->prepare("SELECT user_id, user_label FROM apoio_orders_pendentes WHERE order_id = ? LIMIT 1");
        $stmtPend->execute([$orderId]);
        $pend = $stmtPend->fetch(PDO::FETCH_ASSOC);
        if (is_array($pend)) {
            $userId = isset($pend['user_id']) ? (int)$pend['user_id'] : null;
            $userLabel = (string)($pend['user_label'] ?? '');
        }

        $stmt = $db->prepare("
            INSERT IGNORE INTO apoio_contribuicoes (order_id, amount, user_id, user_label, paid_at)
            VALUES (?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$orderId, number_format($amount, 2, '.', ''), $userId, substr($userLabel, 0, 160)]);
        $credited = ($stmt->rowCount() > 0);

        if ($pend !== false) {
            $stmtDel = $db->prepare("DELETE FROM apoio_orders_pendentes WHERE order_id = ?");
            $stmtDel->execute([$orderId]);
        }

        $total = (float)$db->query("SELECT COALESCE(SUM(amount), 0) FROM apoio_contribuicoes")->fetchColumn();

        return [
            'ok' => true,
            'credited' => $credited,
            'already_processed' => !$credited,
            'total' => round($total, 2)
        ];
    } catch (PDOException $e) {
        error_log('[CONFUSA Apoio] Erro ao creditar order ' . $orderId . ': ' . $e->getMessage());
        return [
            'ok' => false,
            'credited' => false,
            'already_processed' => false,
            'total' => 0.0,
            'error' => 'Erro ao registrar contribuição no banco de dados.'
        ];
    }
}

/**
 * Registra uma notificação de webhook recebida para diagnóstico no painel admin.
 */
function apoiar_log_webhook(string $eventType, string $orderId, string $signatureStatus, string $orderStatus, int $httpCode, string $details = ''): void
{
    $db = apoiar_get_db();
    if ($db === null) {
        return;
    }

    try {
        $stmt = $db->prepare("
            INSERT INTO apoio_webhook_logs (event_type, order_id, signature_status, order_status, http_code, details)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            substr($eventType, 0, 50),
            substr($orderId, 0, 100),
            substr($signatureStatus, 0, 30),
            substr($orderStatus, 0, 50),
            $httpCode,
            substr($details, 0, 255)
        ]);
    } catch (PDOException $e) {
        error_log('[CONFUSA Apoio] Erro ao gravar log de webhook: ' . $e->getMessage());
    }
}

/**
 * Lê os últimos registros de webhook recebidos para exibição no painel admin.
 */
function apoiar_read_webhook_logs(int $limit = 25): array
{
    $db = apoiar_get_db();
    if ($db === null) {
        return [];
    }

    $limitInt = max(1, min(200, (int)$limit));
    try {
        $stmt = $db->query("
            SELECT event_type, order_id, signature_status, order_status, http_code, details, received_at
            FROM apoio_webhook_logs
            ORDER BY id DESC
            LIMIT {$limitInt}
        ");
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (PDOException $e) {
        error_log('[CONFUSA Apoio] Erro em apoiar_read_webhook_logs: ' . $e->getMessage());
        return [];
    }
}

/**
 * Estrutura padrão de custos recorrentes (fallback caso o banco esteja indisponível).
 */
function apoiar_default_custos(?string $mesPadrao = null): array
{
    $mes = ($mesPadrao !== null && preg_match('/^\d{4}-\d{2}$/', $mesPadrao)) ? $mesPadrao : APOIAR_INICIO_PADRAO;
    return [
        'inicio' => $mes,
        'itens' => [
            [
                'id' => '1',
                'nome' => 'Hospedagem',
                'descricao' => 'Servidor web e banco de dados do CONFUSA.top',
                'valor_mensal' => 24.00,
                'ativo' => true
            ],
            [
                'id' => '2',
                'nome' => 'Domínio',
                'descricao' => 'Manutenção mensal do domínio confusa.top',
                'valor_mensal' => 2.00,
                'ativo' => true
            ]
        ],
        'vigencias' => [
            [
                'inicio' => $mes,
                'valor_mensal' => 26.00,
                'nota' => 'Custos iniciais (Hospedagem R$ 24 + Domínio R$ 2)'
            ]
        ]
    ];
}

/**
 * Normaliza a estrutura de custos (usado nos cálculos e testes em memória).
 */
function apoiar_normalize_custos(?array $raw, ?string $mesPadrao = null): array
{
    $mesAtual = ($mesPadrao !== null && preg_match('/^\d{4}-\d{2}$/', $mesPadrao)) ? $mesPadrao : date('Y-m');
    if (!is_array($raw)) {
        return ['data' => apoiar_default_custos($mesAtual), 'changed' => true];
    }

    $changed = false;
    $itens = [];
    $somaAtivos = 0.0;
    if (isset($raw['itens']) && is_array($raw['itens'])) {
        foreach ($raw['itens'] as $idx => $item) {
            if (!is_array($item)) {
                continue;
            }
            $nome = trim((string)($item['nome'] ?? ''));
            if ($nome === '') {
                continue;
            }
            $valor = round(max(0.0, (float)($item['valor_mensal'] ?? 0)), 2);
            $ativo = !isset($item['ativo']) ? true : (bool)$item['ativo'];
            $id = trim((string)($item['id'] ?? ''));
            if ($id === '') {
                $id = 'custo_' . ($idx + 1);
            }
            $itens[] = [
                'id' => $id,
                'nome' => $nome,
                'descricao' => trim((string)($item['descricao'] ?? '')),
                'valor_mensal' => $valor,
                'ativo' => $ativo
            ];
            if ($ativo) {
                $somaAtivos += $valor;
            }
        }
    }
    $somaAtivos = round($somaAtivos, 2);

    $vigenciasMap = [];
    if (isset($raw['vigencias']) && is_array($raw['vigencias'])) {
        foreach ($raw['vigencias'] as $vig) {
            if (!is_array($vig)) {
                continue;
            }
            $vigInicio = trim((string)($vig['inicio'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}$/', $vigInicio)) {
                $vigInicio = $mesAtual;
                $changed = true;
            }
            $vigenciasMap[$vigInicio] = [
                'inicio' => $vigInicio,
                'valor_mensal' => round(max(0.0, (float)($vig['valor_mensal'] ?? 0)), 2),
                'nota' => trim((string)($vig['nota'] ?? ''))
            ];
        }
    }

    if (empty($vigenciasMap)) {
        $vigenciasMap[$mesAtual] = [
            'inicio' => $mesAtual,
            'valor_mensal' => $somaAtivos > 0 ? $somaAtivos : (float)APOIAR_META_MENSAL_FALLBACK,
            'nota' => 'Vigência inicial'
        ];
        $changed = true;
    }

    ksort($vigenciasMap, SORT_STRING);
    $vigencias = array_values($vigenciasMap);

    $inicio = trim((string)($raw['inicio'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}$/', $inicio)) {
        $inicio = $vigencias[0]['inicio'];
        $changed = true;
    }

    return [
        'data' => [
            'inicio' => $inicio,
            'itens' => $itens,
            'vigencias' => $vigencias
        ],
        'changed' => $changed
    ];
}

/**
 * Lê os custos recorrentes e vigências mensais do MySQL.
 */
function apoiar_read_custos(): array
{
    $db = apoiar_get_db();
    if ($db === null) {
        return apoiar_default_custos();
    }

    try {
        $itens = [];
        $stmtItens = $db->query("SELECT id, nome, descricao, valor_mensal, ativo FROM apoio_custos ORDER BY ordem ASC, id ASC");
        while ($row = $stmtItens->fetch(PDO::FETCH_ASSOC)) {
            $itens[] = [
                'id' => (string)$row['id'],
                'nome' => (string)$row['nome'],
                'descricao' => (string)$row['descricao'],
                'valor_mensal' => round((float)$row['valor_mensal'], 2),
                'ativo' => ((int)$row['ativo'] === 1)
            ];
        }

        $vigencias = [];
        $stmtVig = $db->query("SELECT inicio, valor_mensal, nota FROM apoio_vigencias ORDER BY inicio ASC");
        while ($row = $stmtVig->fetch(PDO::FETCH_ASSOC)) {
            $vigencias[] = [
                'inicio' => (string)$row['inicio'],
                'valor_mensal' => round((float)$row['valor_mensal'], 2),
                'nota' => (string)$row['nota']
            ];
        }

        if (empty($vigencias)) {
            $mesAtual = date('Y-m');
            $vigencias[] = [
                'inicio' => $mesAtual,
                'valor_mensal' => (float)APOIAR_META_MENSAL_FALLBACK,
                'nota' => 'Vigência inicial'
            ];
        }

        return [
            'inicio' => $vigencias[0]['inicio'],
            'itens' => $itens,
            'vigencias' => $vigencias
        ];
    } catch (PDOException $e) {
        error_log('[CONFUSA Apoio] Erro em apoiar_read_custos: ' . $e->getMessage());
        return apoiar_default_custos();
    }
}

/**
 * Salva os itens de custo e aplica o total ativo como vigência a partir do mês informado.
 */
function apoiar_save_custos_e_vigencia(array $itens, string $vigenciaMes, string $vigenciaNota): array
{
    if (!preg_match('/^\d{4}-\d{2}$/', $vigenciaMes)) {
        return ['ok' => false, 'soma_ativos' => 0.0, 'error' => 'Mês de vigência inválido.'];
    }

    $db = apoiar_get_db();
    if ($db === null) {
        return ['ok' => false, 'soma_ativos' => 0.0, 'error' => 'Banco de dados indisponível.'];
    }

    $somaAtivos = 0.0;
    foreach ($itens as $item) {
        if (!empty($item['ativo'])) {
            $somaAtivos += round(max(0.0, (float)($item['valor_mensal'] ?? 0)), 2);
        }
    }
    $somaAtivos = round($somaAtivos, 2);
    $notaFinal = trim($vigenciaNota) !== '' ? trim($vigenciaNota) : 'Atualização pelo painel admin';

    try {
        $db->beginTransaction();

        $db->exec("DELETE FROM apoio_custos");

        $stmtInsert = $db->prepare("
            INSERT INTO apoio_custos (nome, descricao, valor_mensal, ativo, ordem)
            VALUES (?, ?, ?, ?, ?)
        ");
        $ordem = 1;
        foreach ($itens as $item) {
            $nome = trim((string)($item['nome'] ?? ''));
            if ($nome === '') {
                continue;
            }
            $descricao = trim((string)($item['descricao'] ?? ''));
            $valor = round(max(0.0, (float)($item['valor_mensal'] ?? 0)), 2);
            $ativo = !empty($item['ativo']) ? 1 : 0;
            $stmtInsert->execute([
                $nome,
                $descricao,
                number_format($valor, 2, '.', ''),
                $ativo,
                $ordem++
            ]);
        }

        $stmtVig = $db->prepare("
            INSERT INTO apoio_vigencias (inicio, valor_mensal, nota)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE
                valor_mensal = VALUES(valor_mensal),
                nota = VALUES(nota)
        ");
        $stmtVig->execute([
            $vigenciaMes,
            number_format($somaAtivos, 2, '.', ''),
            $notaFinal
        ]);

        $db->commit();
        return ['ok' => true, 'soma_ativos' => $somaAtivos];
    } catch (PDOException $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('[CONFUSA Apoio] Erro ao salvar custos/vigência: ' . $e->getMessage());
        return ['ok' => false, 'soma_ativos' => 0.0, 'error' => 'Erro ao gravar custos no banco de dados.'];
    }
}

/**
 * Insere ou atualiza diretamente uma vigência mensal (YYYY-MM).
 */
function apoiar_upsert_vigencia(string $inicio, float $valorMensal, string $nota): bool
{
    if (!preg_match('/^\d{4}-\d{2}$/', $inicio)) {
        return false;
    }

    $db = apoiar_get_db();
    if ($db === null) {
        return false;
    }

    $valorMensal = round(max(0.0, $valorMensal), 2);
    $notaFinal = trim($nota) !== '' ? trim($nota) : 'Ajuste de vigência';

    try {
        $stmt = $db->prepare("
            INSERT INTO apoio_vigencias (inicio, valor_mensal, nota)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE
                valor_mensal = VALUES(valor_mensal),
                nota = VALUES(nota)
        ");
        $stmt->execute([$inicio, number_format($valorMensal, 2, '.', ''), $notaFinal]);
        return true;
    } catch (PDOException $e) {
        error_log('[CONFUSA Apoio] Erro em apoiar_upsert_vigencia: ' . $e->getMessage());
        return false;
    }
}

/**
 * Remove uma vigência mensal mantendo pelo menos 1 registro base.
 */
function apoiar_delete_vigencia(string $inicio): array
{
    $inicio = trim($inicio);
    if (!preg_match('/^\d{4}-\d{2}$/', $inicio)) {
        return ['ok' => false, 'error' => 'Mês de vigência inválido.'];
    }

    $db = apoiar_get_db();
    if ($db === null) {
        return ['ok' => false, 'error' => 'Banco de dados indisponível.'];
    }

    try {
        $count = (int)$db->query("SELECT COUNT(*) FROM apoio_vigencias")->fetchColumn();
        if ($count <= 1) {
            return ['ok' => false, 'error' => 'É necessário manter pelo menos uma vigência mensal cadastrada.'];
        }

        $stmt = $db->prepare("DELETE FROM apoio_vigencias WHERE inicio = ?");
        $stmt->execute([$inicio]);
        if ($stmt->rowCount() === 0) {
            return ['ok' => false, 'error' => 'Vigência não encontrada.'];
        }

        return ['ok' => true];
    } catch (PDOException $e) {
        error_log('[CONFUSA Apoio] Erro em apoiar_delete_vigencia: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Erro ao remover vigência no banco de dados.'];
    }
}

/**
 * Calcula o resumo financeiro completo de transparência contínua.
 */
function apoiar_calcular_resumo_financeiro(?array $custos = null, ?array $saldo = null, ?string $mesAtual = null): array
{
    $mesRef = ($mesAtual !== null && preg_match('/^\d{4}-\d{2}$/', $mesAtual)) ? $mesAtual : date('Y-m');

    if ($custos === null) {
        $custosData = apoiar_read_custos();
    } else {
        $custosData = apoiar_normalize_custos($custos, $mesRef)['data'];
    }

    if ($saldo === null) {
        $saldoData = apoiar_read_saldo(0);
    } else {
        $saldoData = apoiar_normalize_saldo($saldo);
    }

    $custoMensal = 0.0;
    $itensAtivos = [];
    foreach ($custosData['itens'] as $item) {
        if (!empty($item['ativo'])) {
            $custoMensal += (float)$item['valor_mensal'];
            $itensAtivos[] = $item;
        }
    }
    $custoMensal = round($custoMensal, 2);

    $vigencias = $custosData['vigencias'];
    usort($vigencias, function ($a, $b) {
        return strcmp((string)$a['inicio'], (string)$b['inicio']);
    });

    $mesInicio = (string)$custosData['inicio'];
    $dtInicio = DateTimeImmutable::createFromFormat('!Y-m', $mesInicio);
    $dtAtual = DateTimeImmutable::createFromFormat('!Y-m', $mesRef);
    if ($dtInicio === false || $dtAtual === false) {
        $dtAtual = DateTimeImmutable::createFromFormat('!Y-m', date('Y-m'));
        $dtInicio = $dtAtual;
        $mesInicio = $dtInicio->format('Y-m');
        $mesRef = $mesInicio;
    }

    $aguardandoInicio = ($dtInicio > $dtAtual);
    $pagoAte = null;
    $custoAcumulado = 0.0;
    $mesesContabilizados = 0;
    $totalArrecadado = round((float)$saldoData['total'], 2);

    if ($aguardandoInicio) {
        $pagoAte = $dtInicio->modify('-1 month')->format('Y-m');
        $balanco = $totalArrecadado;
        $faltaParaCobrir = 0.0;
        $excedente = $totalArrecadado;
        $mesesReserva = $custoMensal > 0 ? round($excedente / $custoMensal, 1) : 0.0;

        $metaReferencia = !empty($vigencias) ? round((float)$vigencias[0]['valor_mensal'], 2) : $custoMensal;
        if ($metaReferencia <= 0) {
            $metaReferencia = $custoMensal;
        }
        $percentualReal = $metaReferencia > 0 ? round(($totalArrecadado / $metaReferencia) * 100, 1) : 0.0;
        $percentualCobertura = min(100.0, max(0.0, $percentualReal));
    } else {
        $fallbackVigencia = !empty($vigencias) ? (float)$vigencias[0]['valor_mensal'] : $custoMensal;

        $cursor = $dtInicio;
        while ($cursor <= $dtAtual) {
            $ym = $cursor->format('Y-m');
            $valorMes = $fallbackVigencia;
            foreach ($vigencias as $vig) {
                if ((string)$vig['inicio'] <= $ym) {
                    $valorMes = (float)$vig['valor_mensal'];
                }
            }
            $custoAcumulado += $valorMes;
            $mesesContabilizados++;
            $cursor = $cursor->modify('+1 month');
        }

        $custoAcumulado = round($custoAcumulado, 2);
        $balanco = round($totalArrecadado - $custoAcumulado, 2);
        $faltaParaCobrir = round(max(0.0, $custoAcumulado - $totalArrecadado), 2);
        $excedente = round(max(0.0, $totalArrecadado - $custoAcumulado), 2);
        $mesesReserva = $custoMensal > 0 ? round($excedente / $custoMensal, 1) : 0.0;
        $metaReferencia = $custoAcumulado;

        if ($custoAcumulado > 0) {
            $percentualReal = round(($totalArrecadado / $custoAcumulado) * 100, 1);
        } else {
            $percentualReal = $totalArrecadado > 0 ? 100.0 : 0.0;
        }
        $percentualCobertura = min(100.0, max(0.0, $percentualReal));
    }

    return [
        'total_arrecadado' => $totalArrecadado,
        'custo_mensal' => $custoMensal,
        'custo_acumulado' => $custoAcumulado,
        'mes_inicio' => $mesInicio,
        'mes_atual' => $mesRef,
        'aguardando_inicio' => $aguardandoInicio,
        'pago_ate' => $pagoAte,
        'meta_referencia' => $metaReferencia,
        'meses_contabilizados' => $mesesContabilizados,
        'balanco' => $balanco,
        'falta_para_cobrir' => $faltaParaCobrir,
        'excedente' => $excedente,
        'meses_reserva' => $mesesReserva,
        'percentual_cobertura' => $percentualCobertura,
        'percentual_real' => $percentualReal,
        'itens_ativos' => $itensAtivos,
        'vigencias' => $vigencias
    ];
}

/**
 * Formata um valor numérico em moeda brasileira (R$ 1.234,56).
 */
function apoiar_format_brl(float $valor): string
{
    return 'R$ ' . number_format($valor, 2, ',', '.');
}

/**
 * Formata YYYY-MM para MM/YYYY.
 */
function apoiar_format_ym(string $ym): string
{
    if (preg_match('/^(\d{4})-(\d{2})$/', $ym, $m)) {
        return $m[2] . '/' . $m[1];
    }
    return $ym;
}
