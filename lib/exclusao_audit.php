<?php

if (!function_exists('exclusaoAuditGetDriver')) {
    function exclusaoAuditGetDriver($db)
    {
        try {
            return strtolower((string)$db->getAttribute(PDO::ATTR_DRIVER_NAME));
        } catch (Exception $e) {
            return 'mysql';
        }
    }
}

if (!function_exists('tabelaExisteNoBanco')) {
    function tabelaExisteNoBanco($db, $tableName)
    {
        if (!$db instanceof PDO) {
            return false;
        }
        $cleanName = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$tableName);
        if ($cleanName === '') {
            return false;
        }

        $driver = exclusaoAuditGetDriver($db);
        try {
            if ($driver === 'sqlite') {
                $stmt = $db->prepare("SELECT name FROM sqlite_master WHERE type='table' AND LOWER(name) = LOWER(?) LIMIT 1");
                $stmt->execute([$cleanName]);
                return $stmt->fetchColumn() !== false;
            }
            $stmt = $db->prepare("SHOW TABLES LIKE ?");
            $stmt->execute([$cleanName]);
            return $stmt->fetchColumn() !== false;
        } catch (Exception $e) {
            error_log("Erro ao verificar existencia da tabela {$cleanName}: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('ensureLogExclusoesTable')) {
    function ensureLogExclusoesTable($db)
    {
        static $ensured = [];
        if (!$db instanceof PDO) {
            return false;
        }
        $objKey = spl_object_hash($db);
        if (!empty($ensured[$objKey])) {
            return true;
        }
        if ($db->inTransaction()) {
            return false;
        }
        $driver = exclusaoAuditGetDriver($db);
        try {
            if ($driver === 'sqlite') {
                $db->exec("CREATE TABLE IF NOT EXISTS log_exclusoes (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    entidade TEXT NOT NULL,
                    entidade_id INTEGER NOT NULL,
                    nome_registro TEXT DEFAULT NULL,
                    snapshot_json TEXT,
                    user_id INTEGER DEFAULT 0,
                    username TEXT DEFAULT NULL,
                    created_at TEXT DEFAULT CURRENT_TIMESTAMP
                )");
                $db->exec("CREATE INDEX IF NOT EXISTS idx_log_exclusoes_entidade ON log_exclusoes (entidade, entidade_id)");
            } else {
                $db->exec("CREATE TABLE IF NOT EXISTS log_exclusoes (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    entidade VARCHAR(40) NOT NULL,
                    entidade_id INT NOT NULL,
                    nome_registro VARCHAR(255) DEFAULT NULL,
                    snapshot_json LONGTEXT,
                    user_id INT DEFAULT 0,
                    username VARCHAR(120) DEFAULT NULL,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_entidade (entidade, entidade_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            }
            $ensured[$objKey] = true;
            return true;
        } catch (Exception $e) {
            error_log("Erro ao garantir tabela log_exclusoes: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('registrarExclusaoAudit')) {
    function registrarExclusaoAudit($db, $entidade, $entidadeId, $nomeRegistro, array $snapshot, $userId = 0, $username = '')
    {
        if (!$db instanceof PDO) {
            return false;
        }
        try {
            ensureLogExclusoesTable($db);
            $json = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json === false) {
                $json = '{}';
            }
            $stmt = $db->prepare("INSERT INTO log_exclusoes (entidade, entidade_id, nome_registro, snapshot_json, user_id, username) VALUES (?, ?, ?, ?, ?, ?)");
            return $stmt->execute([
                (string)$entidade,
                (int)$entidadeId,
                $nomeRegistro !== null && $nomeRegistro !== '' ? (string)$nomeRegistro : null,
                $json,
                (int)$userId,
                $username !== '' ? (string)$username : null,
            ]);
        } catch (Exception $e) {
            error_log("Erro ao registrar log de exclusao ({$entidade} #{$entidadeId}): " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('getExclusaoCsrfToken')) {
    function getExclusaoCsrfToken()
    {
        if (empty($_SESSION['exclusao_csrf_token']) || !is_string($_SESSION['exclusao_csrf_token'])) {
            $_SESSION['exclusao_csrf_token'] = bin2hex(random_bytes(24));
        }
        return $_SESSION['exclusao_csrf_token'];
    }
}

if (!function_exists('validarExclusaoCsrfToken')) {
    function validarExclusaoCsrfToken()
    {
        $expected = isset($_SESSION['exclusao_csrf_token']) ? (string)$_SESSION['exclusao_csrf_token'] : '';
        $provided = '';
        if (!empty($_POST['csrf_token'])) {
            $provided = (string)$_POST['csrf_token'];
        } elseif (!empty($_SERVER['HTTP_X_CSRF_TOKEN'])) {
            $provided = (string)$_SERVER['HTTP_X_CSRF_TOKEN'];
        }

        return ($expected !== '' && $provided !== '' && hash_equals($expected, $provided));
    }
}

if (!function_exists('formatarErroExclusaoSql')) {
    function formatarErroExclusaoSql($e)
    {
        if (!$e instanceof Throwable && !$e instanceof Exception) {
            return 'Erro desconhecido no banco de dados.';
        }
        $msg = (string)$e->getMessage();
        $code = (string)$e->getCode();
        $isFk = ($code === '23000')
            || (stripos($msg, '1451') !== false)
            || (stripos($msg, 'FOREIGN KEY') !== false)
            || (stripos($msg, 'Integrity constraint violation') !== false);
        if ($isFk) {
            return 'Registro referenciado em outra tabela do banco de dados (restrição de chave estrangeira): ' . $msg;
        }
        return $msg !== '' ? $msg : 'Erro ao executar exclusão no banco de dados.';
    }
}
