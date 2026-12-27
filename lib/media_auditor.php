<?php

class MediaAuditor
{
    private $docRoot;
    private $quarantineRoot;
    private $manifestPath;
    private $auditLogPath;
    private $sqliteDir;

    private $mainDb;
    private $octaDb;
    private $mainDbError;
    private $octaDbError;

    private $schemaMaps = [];
    private $extraSchemaCache = [];
    private $discoveredExtraColumns = [
        'main' => [],
        'octamotor' => [],
    ];
    private $sqliteResult = null;
    private $sobreTextoRefs = null;
    private $referenceCache = [];

    private $allowedExtensions = ['png', 'jpg', 'jpeg', 'webp', 'gif', 'svg', 'avif'];

    public function __construct($mainDb = null, $octaDb = null, $docRoot = null, $mainDbError = '', $octaDbError = '')
    {
        if ($docRoot === null || $docRoot === '') {
            $docRoot = !empty($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : dirname(__DIR__);
        }
        $this->docRoot = rtrim(str_replace('\\', '/', $docRoot), '/');
        $this->quarantineRoot = $this->docRoot . '/_quarentena_midia';
        $this->manifestPath = $this->quarantineRoot . '/manifest.json';
        $this->auditLogPath = $this->quarantineRoot . '/audit.log';
        $this->sqliteDir = $this->docRoot . '/competicoes/databases';

        $this->mainDb = $mainDb;
        $this->octaDb = $octaDb;
        $this->mainDbError = (string)$mainDbError;
        $this->octaDbError = (string)$octaDbError;
    }

    public function getDocRoot()
    {
        return $this->docRoot;
    }

    public function getQuarantineRoot()
    {
        return $this->quarantineRoot;
    }

    public function getCategories()
    {
        return [
            // ================= FUTEBOL =================
            'escudos' => [
                'key' => 'escudos',
                'group' => 'futebol',
                'label' => 'Escudos de Clubes',
                'rel_dir' => 'images/escudos',
                'web_prefix' => '/images/escudos/',
                'db_source' => 'main',
                'primary_sources' => [
                    ['clube', 'Escudo'],
                ],
                'secondary_sources' => [
                    ['clube_historico', 'escudo'],
                    ['poltrona_teams', 'logo_url'],
                    ['poltrona_matches', 'home_logo'],
                    ['poltrona_matches', 'away_logo'],
                ],
                'scan_sobre_texto' => true,
                'scan_sqlite' => true,
                'sqlite_columns' => ['Escudo', 'escudo'],
                'whitelist' => ['0.png', 'EscudoPadrao.png', 'EscudoPadrao.PNG', 'placeholder.png', 'default.png'],
            ],
            'uniformes' => [
                'key' => 'uniformes',
                'group' => 'futebol',
                'label' => 'Uniformes',
                'rel_dir' => 'images/uniformes',
                'web_prefix' => '/images/uniformes/',
                'db_source' => 'main',
                'primary_sources' => [
                    ['clube', 'Uniforme1'],
                    ['clube', 'Uniforme2'],
                ],
                'secondary_sources' => [
                    ['clube_historico', 'uniforme1'],
                    ['clube_historico', 'uniforme2'],
                ],
                'scan_sobre_texto' => true,
                'scan_sqlite' => true,
                'sqlite_columns' => ['Uniforme1', 'Uniforme2', 'uniforme1', 'uniforme2'],
                'whitelist' => ['0.png', 'UniformePadrao.png', 'UniformePadrao.PNG', 'placeholder.png'],
            ],
            'jogadores' => [
                'key' => 'jogadores',
                'group' => 'futebol',
                'label' => 'Fotos de Jogadores',
                'rel_dir' => 'images/jogadores',
                'web_prefix' => '/images/jogadores/',
                'db_source' => 'main',
                'primary_sources' => [
                    ['jogador', 'foto'],
                ],
                'secondary_sources' => [],
                'scan_sobre_texto' => true,
                'scan_sqlite' => false,
                'sqlite_columns' => [],
                'whitelist' => ['0.png', 'avatar.png', 'default.png', 'placeholder.png'],
            ],
            'tecnicos' => [
                'key' => 'tecnicos',
                'group' => 'futebol',
                'label' => 'Fotos de Técnicos',
                'rel_dir' => 'images/tecnicos',
                'web_prefix' => '/images/tecnicos/',
                'db_source' => 'main',
                'primary_sources' => [
                    ['tecnico', 'foto'],
                ],
                'secondary_sources' => [],
                'scan_sobre_texto' => true,
                'scan_sqlite' => false,
                'sqlite_columns' => [],
                'whitelist' => ['0.png', 'avatar.png', 'default.png', 'placeholder.png'],
            ],
            'estadios' => [
                'key' => 'estadios',
                'group' => 'futebol',
                'label' => 'Estádios',
                'rel_dir' => 'images/estadios',
                'web_prefix' => '/images/estadios/',
                'db_source' => 'main',
                'primary_sources' => [
                    ['estadio', 'foto'],
                ],
                'secondary_sources' => [],
                'scan_sobre_texto' => true,
                'scan_sqlite' => false,
                'sqlite_columns' => [],
                'whitelist' => ['0.png', 'placeholder.png', 'default.png'],
            ],
            'ligas' => [
                'key' => 'ligas',
                'group' => 'futebol',
                'label' => 'Logos de Ligas',
                'rel_dir' => 'images/ligas',
                'web_prefix' => '/images/ligas/',
                'db_source' => 'main',
                'primary_sources' => [
                    ['liga', 'logo'],
                ],
                'secondary_sources' => [],
                'scan_sobre_texto' => true,
                'scan_sqlite' => false,
                'sqlite_columns' => [],
                'whitelist' => ['0.png', 'placeholder.png', 'default.png'],
            ],
            'competicoes' => [
                'key' => 'competicoes',
                'group' => 'futebol',
                'label' => 'Logos de Competições',
                'rel_dir' => 'images/competicoes',
                'web_prefix' => '/images/competicoes/',
                'db_source' => 'main',
                'primary_sources' => [
                    ['competicao_lista', 'logo'],
                ],
                'secondary_sources' => [
                    ['campeonatos', 'logo'],
                    ['campeonatos_clube', 'logo'],
                ],
                'scan_sobre_texto' => true,
                'scan_sqlite' => false,
                'sqlite_columns' => [],
                'whitelist' => ['0.png', 'listatimes.webp', 'opcoes.webp', 'listajogos.webp', 'estatisticas.webp', 'placeholder.png'],
            ],
            'trofeus' => [
                'key' => 'trofeus',
                'group' => 'futebol',
                'label' => 'Troféus',
                'rel_dir' => 'images/trofeus',
                'web_prefix' => '/images/trofeus/',
                'db_source' => 'main',
                'primary_sources' => [
                    ['competicao_lista', 'trofeu'],
                    ['liga', 'trofeu'],
                ],
                'secondary_sources' => [
                    ['campeonatos_clube', 'trofeu'],
                ],
                'scan_sobre_texto' => true,
                'scan_sqlite' => false,
                'sqlite_columns' => [],
                'whitelist' => ['0.png', 'placeholder.png'],
            ],
            'mascotes' => [
                'key' => 'mascotes',
                'group' => 'futebol',
                'label' => 'Mascotes',
                'rel_dir' => 'images/mascotes',
                'web_prefix' => '/images/mascotes/',
                'db_source' => 'main',
                'primary_sources' => [
                    ['clube', 'mascote'],
                ],
                'secondary_sources' => [
                    ['clube_historico', 'mascote'],
                ],
                'scan_sobre_texto' => true,
                'scan_sqlite' => false,
                'sqlite_columns' => [],
                'whitelist' => ['0.png', 'placeholder.png'],
            ],
            'destaques' => [
                'key' => 'destaques',
                'group' => 'futebol',
                'label' => 'Destaques de Clubes',
                'rel_dir' => 'images/destaques',
                'web_prefix' => '/images/destaques/',
                'db_source' => 'main',
                'primary_sources' => [
                    ['clube', 'foto_destaque'],
                ],
                'secondary_sources' => [],
                'scan_sobre_texto' => true,
                'scan_sqlite' => false,
                'sqlite_columns' => [],
                'whitelist' => ['0.png', 'placeholder.png'],
            ],
            'bandeiras' => [
                'key' => 'bandeiras',
                'group' => 'futebol',
                'label' => 'Bandeiras de Países',
                'rel_dir' => 'images/bandeiras',
                'web_prefix' => '/images/bandeiras/',
                'db_source' => 'main',
                'primary_sources' => [
                    ['paises', 'bandeira'],
                ],
                'secondary_sources' => [
                    ['poltrona_teams', 'logo_url'],
                    ['poltrona_matches', 'home_logo'],
                    ['poltrona_matches', 'away_logo'],
                ],
                'scan_sobre_texto' => true,
                'scan_sqlite' => true,
                'sqlite_columns' => ['Escudo', 'escudo'],
                'whitelist' => ['0.png', 'placeholder.png'],
            ],
            'avatars' => [
                'key' => 'avatars',
                'group' => 'futebol',
                'label' => 'Avatares de Usuários',
                'rel_dir' => 'images/avatars',
                'web_prefix' => '/images/avatars/',
                'db_source' => 'main',
                'primary_sources' => [
                    ['usuarios', 'avatar'],
                ],
                'secondary_sources' => [],
                'scan_sobre_texto' => false,
                'scan_sqlite' => false,
                'sqlite_columns' => [],
                'whitelist' => ['default-user.png', '0.png', 'placeholder.png'],
            ],

            // ================= OCTAMOTOR =================
            'octa_car' => [
                'key' => 'octa_car',
                'group' => 'octamotor',
                'label' => 'Octamotor: Carros',
                'rel_dir' => 'octamotor/images/car',
                'web_prefix' => '/octamotor/images/car/',
                'db_source' => 'octamotor',
                'primary_sources' => [
                    ['car', 'picture'],
                ],
                'secondary_sources' => [],
                'scan_sobre_texto' => false,
                'scan_sqlite' => false,
                'sqlite_columns' => [],
                'whitelist' => ['default-car.png', 'default-car2.png'],
            ],
            'octa_car_logo' => [
                'key' => 'octa_car_logo',
                'group' => 'octamotor',
                'label' => 'Octamotor: Logos de Equipes',
                'rel_dir' => 'octamotor/images/car_logo',
                'web_prefix' => '/octamotor/images/car_logo/',
                'db_source' => 'octamotor',
                'primary_sources' => [
                    ['car', 'logo'],
                ],
                'secondary_sources' => [],
                'scan_sobre_texto' => false,
                'scan_sqlite' => false,
                'sqlite_columns' => [],
                'whitelist' => ['default-car-logo.png'],
            ],
            'octa_suit' => [
                'key' => 'octa_suit',
                'group' => 'octamotor',
                'label' => 'Octamotor: Macacões',
                'rel_dir' => 'octamotor/images/suit',
                'web_prefix' => '/octamotor/images/suit/',
                'db_source' => 'octamotor',
                'primary_sources' => [
                    ['car', 'suit'],
                ],
                'secondary_sources' => [],
                'scan_sobre_texto' => false,
                'scan_sqlite' => false,
                'sqlite_columns' => [],
                'whitelist' => ['default-suit.png'],
            ],
            'octa_picture' => [
                'key' => 'octa_picture',
                'group' => 'octamotor',
                'label' => 'Octamotor: Fotos de Pilotos',
                'rel_dir' => 'octamotor/images/picture',
                'web_prefix' => '/octamotor/images/picture/',
                'db_source' => 'octamotor',
                'primary_sources' => [
                    ['driver', 'photo'],
                ],
                'secondary_sources' => [],
                'scan_sobre_texto' => false,
                'scan_sqlite' => false,
                'sqlite_columns' => [],
                'whitelist' => ['default-photo.png'],
            ],
            'octa_helmet' => [
                'key' => 'octa_helmet',
                'group' => 'octamotor',
                'label' => 'Octamotor: Capacetes',
                'rel_dir' => 'octamotor/images/helmet',
                'web_prefix' => '/octamotor/images/helmet/',
                'db_source' => 'octamotor',
                'primary_sources' => [
                    ['driver', 'helmet'],
                ],
                'secondary_sources' => [],
                'scan_sobre_texto' => false,
                'scan_sqlite' => false,
                'sqlite_columns' => [],
                'whitelist' => ['default-helmet.png', 'default-helmet2.png'],
            ],
            'octa_competition' => [
                'key' => 'octa_competition',
                'group' => 'octamotor',
                'label' => 'Octamotor: Competições',
                'rel_dir' => 'octamotor/images/competition',
                'web_prefix' => '/octamotor/images/competition/',
                'db_source' => 'octamotor',
                'primary_sources' => [
                    ['competition', 'logo'],
                ],
                'secondary_sources' => [],
                'scan_sobre_texto' => false,
                'scan_sqlite' => false,
                'sqlite_columns' => [],
                'whitelist' => ['default-logo.png', '23-FOCA logo 27783.png'],
            ],
            'octa_track' => [
                'key' => 'octa_track',
                'group' => 'octamotor',
                'label' => 'Octamotor: Circuitos',
                'rel_dir' => 'octamotor/images/track',
                'web_prefix' => '/octamotor/images/track/',
                'db_source' => 'octamotor',
                'primary_sources' => [
                    ['track', 'image'],
                ],
                'secondary_sources' => [],
                'scan_sobre_texto' => false,
                'scan_sqlite' => false,
                'sqlite_columns' => [],
                'whitelist' => ['default-image.png'],
            ],
        ];
    }

    public function getCategory($key)
    {
        $cats = $this->getCategories();
        return isset($cats[$key]) ? $cats[$key] : null;
    }

    public function isValidImageExtension($filename)
    {
        $ext = strtolower(pathinfo((string)$filename, PATHINFO_EXTENSION));
        return $ext !== '' && in_array($ext, $this->allowedExtensions, true);
    }

    public function extractBasename($value)
    {
        $val = trim((string)$value);
        if ($val === '' || strtolower($val) === 'null' || $val === '0') {
            return null;
        }

        // Remove query string and fragment
        $qPos = strpos($val, '?');
        if ($qPos !== false) {
            $val = substr($val, 0, $qPos);
        }
        $hPos = strpos($val, '#');
        if ($hPos !== false) {
            $val = substr($val, 0, $hPos);
        }

        $val = trim(rawurldecode($val));
        $val = str_replace('\\', '/', $val);

        if ($val === '' || $val === '0' || strtolower($val) === 'null') {
            return null;
        }

        // Ignore external URLs unless they explicitly point to local /images/ or /octamotor/images/
        if (preg_match('#^(https?:)?//#i', $val)) {
            $lower = strtolower($val);
            if (strpos($lower, '/images/') === false && strpos($lower, '/octamotor/images/') === false) {
                return null;
            }
        }

        $base = basename($val);
        if ($base === '' || $base === '.' || $base === '..' || $base === '0' || strtolower($base) === 'null') {
            return null;
        }

        return $base;
    }

    private function addRefToSet(&$set, $basename)
    {
        if ($basename === null || $basename === '') {
            return;
        }
        $set[$basename] = true;
        $set[strtolower($basename)] = true;
    }

    private function hasRefInSet($set, $filename)
    {
        return isset($set[$filename]) || isset($set[strtolower($filename)]);
    }

    private function getDbForSource($dbSource)
    {
        return $dbSource === 'octamotor' ? $this->octaDb : $this->mainDb;
    }

    private function getDbErrorForSource($dbSource)
    {
        return $dbSource === 'octamotor' ? $this->octaDbError : $this->mainDbError;
    }

    private function quoteIdentifier($pdo, $identifier)
    {
        $driver = '';
        try {
            $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        } catch (Exception $e) {
            $driver = 'mysql';
        }
        $clean = str_replace(['`', '"'], '', (string)$identifier);
        if ($driver === 'mysql') {
            return '`' . $clean . '`';
        }
        return '"' . $clean . '"';
    }

    public function loadSchemaMap($dbSource)
    {
        if (isset($this->schemaMaps[$dbSource])) {
            return $this->schemaMaps[$dbSource];
        }

        $pdo = $this->getDbForSource($dbSource);
        if (!$pdo instanceof PDO) {
            $this->schemaMaps[$dbSource] = null;
            return null;
        }

        $map = [];
        try {
            $driver = strtolower((string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            if ($driver === 'mysql') {
                $stmt = $pdo->query("SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE()");
                if ($stmt) {
                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        $tReal = (string)$row['TABLE_NAME'];
                        $cReal = (string)$row['COLUMN_NAME'];
                        $dType = strtolower((string)$row['DATA_TYPE']);
                        $tKey = strtolower($tReal);
                        $cKey = strtolower($cReal);
                        if (!isset($map[$tKey])) {
                            $map[$tKey] = [
                                'real_name' => $tReal,
                                'columns' => [],
                            ];
                        }
                        $map[$tKey]['columns'][$cKey] = [
                            'real_name' => $cReal,
                            'data_type' => $dType,
                        ];
                    }
                }
            } elseif ($driver === 'sqlite') {
                $tblStmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");
                if ($tblStmt) {
                    while ($tRow = $tblStmt->fetch(PDO::FETCH_ASSOC)) {
                        $tReal = (string)$tRow['name'];
                        $tKey = strtolower($tReal);
                        $map[$tKey] = [
                            'real_name' => $tReal,
                            'columns' => [],
                        ];
                        $colStmt = $pdo->query("PRAGMA table_info(" . $this->quoteIdentifier($pdo, $tReal) . ")");
                        if ($colStmt) {
                            while ($cRow = $colStmt->fetch(PDO::FETCH_ASSOC)) {
                                $cReal = (string)$cRow['name'];
                                $cType = strtolower((string)($cRow['type'] ?? 'text'));
                                $map[$tKey]['columns'][strtolower($cReal)] = [
                                    'real_name' => $cReal,
                                    'data_type' => $cType,
                                ];
                            }
                        }
                    }
                }
            }
        } catch (Exception $e) {
            $this->schemaMaps[$dbSource] = null;
            return null;
        }

        $this->schemaMaps[$dbSource] = $map;
        return $map;
    }

    private function resolveTableColumn($schemaMap, $table, $column)
    {
        if (!is_array($schemaMap)) {
            return null;
        }
        $tKey = strtolower($table);
        $cKey = strtolower($column);
        if (!isset($schemaMap[$tKey]) || !isset($schemaMap[$tKey]['columns'][$cKey])) {
            return null;
        }
        return [
            'table' => $schemaMap[$tKey]['real_name'],
            'column' => $schemaMap[$tKey]['columns'][$cKey]['real_name'],
        ];
    }

    private function queryColumnReferences($pdo, $realTable, $realColumn)
    {
        $refs = [];
        $qTable = $this->quoteIdentifier($pdo, $realTable);
        $qCol = $this->quoteIdentifier($pdo, $realColumn);
        $sql = "SELECT DISTINCT {$qCol} AS val FROM {$qTable} WHERE {$qCol} IS NOT NULL AND {$qCol} != ''";
        $stmt = $pdo->query($sql);
        if ($stmt) {
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $base = $this->extractBasename($row['val']);
                if ($base !== null) {
                    $this->addRefToSet($refs, $base);
                }
            }
        }
        return $refs;
    }

    public function discoverUnmappedImageColumns($dbSource)
    {
        if (isset($this->extraSchemaCache[$dbSource])) {
            return $this->extraSchemaCache[$dbSource];
        }

        $refs = [];
        $discovered = [];
        $pdo = $this->getDbForSource($dbSource);
        $schemaMap = $this->loadSchemaMap($dbSource);

        if (!$pdo instanceof PDO || !is_array($schemaMap)) {
            $this->discoveredExtraColumns[$dbSource] = [];
            $this->extraSchemaCache[$dbSource] = $refs;
            return $refs;
        }

        // Build set of explicitly mapped table.column pairs for this db_source
        $mappedPairs = [];
        foreach ($this->getCategories() as $cat) {
            if ($cat['db_source'] !== $dbSource) {
                continue;
            }
            foreach (array_merge($cat['primary_sources'], $cat['secondary_sources']) as $pair) {
                $mappedPairs[strtolower($pair[0]) . '.' . strtolower($pair[1])] = true;
            }
        }
        if ($dbSource === 'main') {
            $mappedPairs['clube.sobre_texto'] = true;
        }

        $textTypes = ['varchar', 'char', 'text', 'mediumtext', 'longtext', 'tinytext'];
        $namePattern = '/(escudo|uniforme|foto|logo|trofeu|bandeira|mascote|imagem|img|avatar|picture|helmet|suit|track|banner|thumb|destaque)/i';

        foreach ($schemaMap as $tKey => $tInfo) {
            foreach ($tInfo['columns'] as $cKey => $cInfo) {
                $pairKey = $tKey . '.' . $cKey;
                if (isset($mappedPairs[$pairKey])) {
                    continue;
                }
                $dType = $cInfo['data_type'];
                $isTextType = in_array($dType, $textTypes, true)
                    || strpos($dType, 'varchar') !== false
                    || strpos($dType, 'text') !== false
                    || strpos($dType, 'char') !== false;
                if (!$isTextType) {
                    continue;
                }
                if (!preg_match($namePattern, $cInfo['real_name'])) {
                    continue;
                }

                try {
                    $qTable = $this->quoteIdentifier($pdo, $tInfo['real_name']);
                    $qCol = $this->quoteIdentifier($pdo, $cInfo['real_name']);
                    $stmt = $pdo->query("SELECT DISTINCT {$qCol} AS val FROM {$qTable} WHERE {$qCol} IS NOT NULL AND {$qCol} != ''");
                    $colRefCount = 0;
                    if ($stmt) {
                        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                            $raw = trim((string)$row['val']);
                            if ($raw === '') {
                                continue;
                            }
                            if (preg_match_all('#/(?:octamotor/)?images/[a-zA-Z0-9_]+/([^\s"\'<>?\#]+)#i', $raw, $mAll)) {
                                foreach ($mAll[1] as $matchFile) {
                                    $base = $this->extractBasename($matchFile);
                                    if ($base !== null && $this->isValidImageExtension($base)) {
                                        $this->addRefToSet($refs, $base);
                                        $colRefCount++;
                                    }
                                }
                            } else {
                                $base = $this->extractBasename($raw);
                                if ($base !== null && $this->isValidImageExtension($base)) {
                                    $this->addRefToSet($refs, $base);
                                    $colRefCount++;
                                }
                            }
                        }
                    }
                    $discovered[] = [
                        'table' => $tInfo['real_name'],
                        'column' => $cInfo['real_name'],
                        'refs_count' => $colRefCount,
                    ];
                } catch (Exception $e) {
                    // Record silently in discovered info with error note, do not fail the whole pass
                    $discovered[] = [
                        'table' => $tInfo['real_name'],
                        'column' => $cInfo['real_name'],
                        'refs_count' => 0,
                        'error' => $e->getMessage(),
                    ];
                }
            }
        }

        $this->discoveredExtraColumns[$dbSource] = $discovered;
        $this->extraSchemaCache[$dbSource] = $refs;
        return $refs;
    }

    public function getDiscoveredExtraColumns()
    {
        return $this->discoveredExtraColumns;
    }

    private function collectSobreTextoReferences()
    {
        if ($this->sobreTextoRefs !== null) {
            return $this->sobreTextoRefs;
        }

        $byFolder = [];
        if (!$this->mainDb instanceof PDO) {
            $this->sobreTextoRefs = $byFolder;
            return $byFolder;
        }

        $schemaMap = $this->loadSchemaMap('main');
        $resolved = $this->resolveTableColumn($schemaMap, 'clube', 'sobre_texto');
        if ($resolved === null) {
            $this->sobreTextoRefs = $byFolder;
            return $byFolder;
        }

        try {
            $qTable = $this->quoteIdentifier($this->mainDb, $resolved['table']);
            $qCol = $this->quoteIdentifier($this->mainDb, $resolved['column']);
            $stmt = $this->mainDb->query("SELECT {$qCol} AS html FROM {$qTable} WHERE {$qCol} IS NOT NULL AND {$qCol} != ''");
            if ($stmt) {
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $html = (string)$row['html'];
                    if (preg_match_all('#/(?:octamotor/)?images/([a-zA-Z0-9_]+)/([^\s"\'<>?\#]+)#i', $html, $matches, PREG_SET_ORDER)) {
                        foreach ($matches as $m) {
                            $folder = strtolower($m[1]);
                            $base = $this->extractBasename($m[2]);
                            if ($base !== null) {
                                if (!isset($byFolder[$folder])) {
                                    $byFolder[$folder] = [];
                                }
                                $this->addRefToSet($byFolder[$folder], $base);
                            }
                        }
                    }
                }
            }
        } catch (Exception $e) {
            // Keep empty; primary queries handle fatal failures separately
        }

        $this->sobreTextoRefs = $byFolder;
        return $byFolder;
    }

    public function collectSqliteReferences()
    {
        if ($this->sqliteResult !== null) {
            return $this->sqliteResult;
        }

        $res = [
            'files_total' => 0,
            'files_ok' => 0,
            'errors' => [],
            'blocked' => false,
            'refs_by_col' => [
                'escudo' => [],
                'uniforme' => [],
            ],
        ];

        if (!is_dir($this->sqliteDir)) {
            $this->sqliteResult = $res;
            return $res;
        }

        $files = glob($this->sqliteDir . '/*-database.db3');
        if ($files === false) {
            $res['errors'][] = 'Falha ao listar arquivos .db3 em competicoes/databases.';
            $res['blocked'] = true;
            $this->sqliteResult = $res;
            return $res;
        }

        $res['files_total'] = count($files);
        if ($res['files_total'] === 0) {
            $this->sqliteResult = $res;
            return $res;
        }

        $drivers = PDO::getAvailableDrivers();
        if (!in_array('sqlite', $drivers, true)) {
            $res['errors'][] = 'Driver PDO SQLite indisponível no PHP para ler os ' . $res['files_total'] . ' bancos .db3.';
            $res['blocked'] = true;
            $this->sqliteResult = $res;
            return $res;
        }

        foreach ($files as $file) {
            $bName = basename($file);
            try {
                $pdo = new PDO('sqlite:' . $file);
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

                $tblStmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND LOWER(name) = 'clube' LIMIT 1");
                $tableName = $tblStmt ? $tblStmt->fetchColumn() : false;
                if (!$tableName) {
                    // Valid .db3 without clube table
                    $res['files_ok']++;
                    $pdo = null;
                    continue;
                }

                $colStmt = $pdo->query("PRAGMA table_info(" . $this->quoteIdentifier($pdo, $tableName) . ")");
                $cols = [];
                if ($colStmt) {
                    while ($cRow = $colStmt->fetch(PDO::FETCH_ASSOC)) {
                        $cols[strtolower((string)$cRow['name'])] = (string)$cRow['name'];
                    }
                }

                $targetCols = [];
                foreach (['escudo', 'uniforme1', 'uniforme2'] as $wanted) {
                    if (isset($cols[$wanted])) {
                        $targetCols[$wanted] = $cols[$wanted];
                    }
                }

                if (!empty($targetCols)) {
                    $selectParts = [];
                    foreach ($targetCols as $alias => $realCol) {
                        $selectParts[] = $this->quoteIdentifier($pdo, $realCol) . ' AS ' . $alias;
                    }
                    $sql = 'SELECT ' . implode(', ', $selectParts) . ' FROM ' . $this->quoteIdentifier($pdo, $tableName);
                    $rowsStmt = $pdo->query($sql);
                    if ($rowsStmt) {
                        while ($row = $rowsStmt->fetch(PDO::FETCH_ASSOC)) {
                            if (isset($row['escudo'])) {
                                $base = $this->extractBasename($row['escudo']);
                                if ($base !== null) {
                                    $this->addRefToSet($res['refs_by_col']['escudo'], $base);
                                }
                            }
                            foreach (['uniforme1', 'uniforme2'] as $uKey) {
                                if (isset($row[$uKey])) {
                                    $base = $this->extractBasename($row[$uKey]);
                                    if ($base !== null) {
                                        $this->addRefToSet($res['refs_by_col']['uniforme'], $base);
                                    }
                                }
                            }
                        }
                    }
                }

                $res['files_ok']++;
                $pdo = null;
            } catch (Exception $e) {
                $res['errors'][] = $bName . ': ' . $e->getMessage();
                $res['blocked'] = true;
            }
        }

        $this->sqliteResult = $res;
        return $res;
    }

    private function collectCategoryReferences($categoryKey)
    {
        if (isset($this->referenceCache[$categoryKey])) {
            return $this->referenceCache[$categoryKey];
        }

        $cat = $this->getCategory($categoryKey);
        if (!$cat) {
            return null;
        }

        $dbSource = $cat['db_source'];
        $pdo = $this->getDbForSource($dbSource);
        $dbErr = $this->getDbErrorForSource($dbSource);

        $result = [
            'status' => 'ok',
            'error_reason' => '',
            'primary' => [],
            'history' => [],
            'sqlite' => [],
            'extra_schema' => [],
            'whitelist' => [],
        ];

        foreach ($cat['whitelist'] as $w) {
            $this->addRefToSet($result['whitelist'], $w);
        }

        if (!$pdo instanceof PDO) {
            $result['status'] = 'blocked';
            $result['error_reason'] = $dbErr !== '' ? $dbErr : ('Conexão com banco "' . $dbSource . '" indisponível.');
            $this->referenceCache[$categoryKey] = $result;
            return $result;
        }

        $schemaMap = $this->loadSchemaMap($dbSource);
        if (!is_array($schemaMap)) {
            $result['status'] = 'error';
            $result['error_reason'] = 'Falha ao ler metadados de schema (INFORMATION_SCHEMA) do banco "' . $dbSource . '".';
            $this->referenceCache[$categoryKey] = $result;
            return $result;
        }

        // Primary sources (FAIL-CLOSED if table/column missing or query fails)
        foreach ($cat['primary_sources'] as $pair) {
            list($tbl, $col) = $pair;
            $resolved = $this->resolveTableColumn($schemaMap, $tbl, $col);
            if ($resolved === null) {
                $result['status'] = 'error';
                $result['error_reason'] = "Tabela/coluna obrigatória não encontrada no banco: {$tbl}.{$col}.";
                $this->referenceCache[$categoryKey] = $result;
                return $result;
            }
            try {
                $refs = $this->queryColumnReferences($pdo, $resolved['table'], $resolved['column']);
                foreach ($refs as $k => $v) {
                    $result['primary'][$k] = true;
                }
            } catch (Exception $e) {
                $result['status'] = 'error';
                $result['error_reason'] = "Erro ao consultar {$tbl}.{$col}: " . $e->getMessage();
                $this->referenceCache[$categoryKey] = $result;
                return $result;
            }
        }

        // Secondary / History sources (optional if table absent, fail-closed if table exists and query errors)
        foreach ($cat['secondary_sources'] as $pair) {
            list($tbl, $col) = $pair;
            $resolved = $this->resolveTableColumn($schemaMap, $tbl, $col);
            if ($resolved === null) {
                continue;
            }
            try {
                $refs = $this->queryColumnReferences($pdo, $resolved['table'], $resolved['column']);
                foreach ($refs as $k => $v) {
                    $result['history'][$k] = true;
                }
            } catch (Exception $e) {
                $result['status'] = 'error';
                $result['error_reason'] = "Erro ao consultar fonte secundária {$tbl}.{$col}: " . $e->getMessage();
                $this->referenceCache[$categoryKey] = $result;
                return $result;
            }
        }

        // sobre_texto inline image URLs
        if (!empty($cat['scan_sobre_texto'])) {
            $sobre = $this->collectSobreTextoReferences();
            $folderKey = strtolower(basename($cat['rel_dir']));
            if (isset($sobre[$folderKey])) {
                foreach ($sobre[$folderKey] as $k => $v) {
                    $result['history'][$k] = true;
                }
            }
        }

        // SQLite .db3 references (FAIL-CLOSED if any .db3 fails)
        if (!empty($cat['scan_sqlite'])) {
            $sqlite = $this->collectSqliteReferences();
            if (!empty($sqlite['blocked'])) {
                $result['status'] = 'blocked';
                $result['error_reason'] = 'Leitura de bancos .db3 falhou (proteção fail-closed): ' . implode(' | ', $sqlite['errors']);
                $this->referenceCache[$categoryKey] = $result;
                return $result;
            }
            if ($categoryKey === 'escudos' || $categoryKey === 'bandeiras') {
                foreach ($sqlite['refs_by_col']['escudo'] as $k => $v) {
                    $result['sqlite'][$k] = true;
                }
            } elseif ($categoryKey === 'uniformes') {
                foreach ($sqlite['refs_by_col']['uniforme'] as $k => $v) {
                    $result['sqlite'][$k] = true;
                }
            }
        }

        // Discovered extra columns from INFORMATION_SCHEMA
        $result['extra_schema'] = $this->discoverUnmappedImageColumns($dbSource);

        $this->referenceCache[$categoryKey] = $result;
        return $result;
    }

    public function auditCategory($categoryKey, array $options = [])
    {
        $cat = $this->getCategory($categoryKey);
        if (!$cat) {
            return null;
        }

        $minAgeMonths = isset($options['min_age_months']) ? max(0, (int)$options['min_age_months']) : 6;
        $graceDays = isset($options['grace_days']) ? max(0, (int)$options['grace_days']) : 7;
        $minSizeKb = isset($options['min_size_kb']) ? max(0, (int)$options['min_size_kb']) : 0;
        $search = isset($options['search']) ? trim((string)$options['search']) : '';
        $sort = isset($options['sort']) ? (string)$options['sort'] : 'oldest';

        $dirPath = $this->docRoot . '/' . $cat['rel_dir'];
        $dirExists = is_dir($dirPath);

        $refData = $this->collectCategoryReferences($categoryKey);

        $summary = [
            'key' => $cat['key'],
            'group' => $cat['group'],
            'label' => $cat['label'],
            'rel_dir' => $cat['rel_dir'],
            'web_prefix' => $cat['web_prefix'],
            'db_source' => $cat['db_source'],
            'dir_exists' => $dirExists,
            'status' => $refData['status'],
            'error_reason' => $refData['error_reason'],
            'can_quarantine' => ($refData['status'] === 'ok' && $dirExists),
            'total_disk_count' => 0,
            'total_disk_bytes' => 0,
            'used_whitelist' => 0,
            'used_mysql' => 0,
            'used_history' => 0,
            'used_sqlite' => 0,
            'used_extra_schema' => 0,
            'used_total' => 0,
            'recent_protected_count' => 0,
            'orphans_total_count' => 0,
            'orphans_total_bytes' => 0,
            'eligible_count' => 0,
            'eligible_bytes' => 0,
            'eligible_orphans' => [],
            'raw_orphans_map' => [],
        ];

        if (!$dirExists) {
            return $summary;
        }

        // Fail-closed: if DB/SQLite verification is blocked or errored, do NOT classify anything as orphan
        if ($refData['status'] !== 'ok') {
            try {
                $it = new DirectoryIterator($dirPath);
                foreach ($it as $fileinfo) {
                    if ($fileinfo->isDot() || !$fileinfo->isFile()) {
                        continue;
                    }
                    $fname = $fileinfo->getFilename();
                    if (substr($fname, 0, 1) === '.' || !$this->isValidImageExtension($fname)) {
                        continue;
                    }
                    $summary['total_disk_count']++;
                    $summary['total_disk_bytes'] += (int)$fileinfo->getSize();
                }
            } catch (Exception $e) {
                $summary['error_reason'] .= ' | Erro ao ler diretório: ' . $e->getMessage();
            }
            return $summary;
        }

        $now = time();
        $minAgeSeconds = $minAgeMonths * 30 * 86400;
        $graceSeconds = $graceDays * 86400;
        $searchLower = strtolower($search);

        $eligible = [];

        try {
            $it = new DirectoryIterator($dirPath);
            foreach ($it as $fileinfo) {
                if ($fileinfo->isDot() || !$fileinfo->isFile()) {
                    continue;
                }
                $fname = $fileinfo->getFilename();
                if (substr($fname, 0, 1) === '.' || !$this->isValidImageExtension($fname)) {
                    continue;
                }

                $size = (int)$fileinfo->getSize();
                $mtime = (int)$fileinfo->getMTime();
                $summary['total_disk_count']++;
                $summary['total_disk_bytes'] += $size;

                if ($this->hasRefInSet($refData['whitelist'], $fname)) {
                    $summary['used_whitelist']++;
                    $summary['used_total']++;
                    continue;
                }
                if ($this->hasRefInSet($refData['primary'], $fname)) {
                    $summary['used_mysql']++;
                    $summary['used_total']++;
                    continue;
                }
                if ($this->hasRefInSet($refData['history'], $fname)) {
                    $summary['used_history']++;
                    $summary['used_total']++;
                    continue;
                }
                if ($this->hasRefInSet($refData['sqlite'], $fname)) {
                    $summary['used_sqlite']++;
                    $summary['used_total']++;
                    continue;
                }
                if ($this->hasRefInSet($refData['extra_schema'], $fname)) {
                    $summary['used_extra_schema']++;
                    $summary['used_total']++;
                    continue;
                }

                // File is unreferenced (raw orphan)
                $summary['orphans_total_count']++;
                $summary['orphans_total_bytes'] += $size;

                $ageSeconds = max(0, $now - $mtime);
                $ageDays = (int)floor($ageSeconds / 86400);
                $relPath = $cat['rel_dir'] . '/' . $fname;

                $summary['raw_orphans_map'][$relPath] = [
                    'rel_path' => $relPath,
                    'filename' => $fname,
                    'size_bytes' => $size,
                    'mtime' => $mtime,
                    'age_days' => $ageDays,
                ];

                if ($graceDays > 0 && $ageSeconds < $graceSeconds) {
                    $summary['recent_protected_count']++;
                    continue;
                }

                if ($minAgeMonths > 0 && $ageSeconds < $minAgeSeconds) {
                    continue;
                }

                if ($minSizeKb > 0 && ($size / 1024) < $minSizeKb) {
                    continue;
                }

                if ($searchLower !== '' && strpos(strtolower($fname), $searchLower) === false) {
                    continue;
                }

                $eligible[] = [
                    'category' => $cat['key'],
                    'group' => $cat['group'],
                    'filename' => $fname,
                    'rel_path' => $relPath,
                    'web_url' => $cat['web_prefix'] . rawurlencode($fname),
                    'size_bytes' => $size,
                    'size_kb' => round($size / 1024, 2),
                    'mtime' => $mtime,
                    'mtime_iso' => date('Y-m-d H:i:s', $mtime),
                    'mtime_br' => date('d/m/Y H:i', $mtime),
                    'age_days' => $ageDays,
                    'age_months' => (int)floor($ageDays / 30),
                ];
            }
        } catch (Exception $e) {
            $summary['status'] = 'error';
            $summary['can_quarantine'] = false;
            $summary['error_reason'] = 'Erro ao iterar diretório: ' . $e->getMessage();
            $summary['eligible_orphans'] = [];
            $summary['raw_orphans_map'] = [];
            return $summary;
        }

        usort($eligible, function ($a, $b) use ($sort) {
            if ($sort === 'newest') {
                return $b['mtime'] <=> $a['mtime'];
            }
            if ($sort === 'largest') {
                if ($b['size_bytes'] === $a['size_bytes']) {
                    return $a['mtime'] <=> $b['mtime'];
                }
                return $b['size_bytes'] <=> $a['size_bytes'];
            }
            if ($sort === 'name') {
                return strcasecmp($a['filename'], $b['filename']);
            }
            // default: oldest first
            if ($a['mtime'] === $b['mtime']) {
                return strcasecmp($a['filename'], $b['filename']);
            }
            return $a['mtime'] <=> $b['mtime'];
        });

        $eligibleBytes = 0;
        foreach ($eligible as $item) {
            $eligibleBytes += $item['size_bytes'];
        }

        $summary['eligible_count'] = count($eligible);
        $summary['eligible_bytes'] = $eligibleBytes;
        $summary['eligible_orphans'] = $eligible;

        return $summary;
    }

    public function auditAll(array $options = [])
    {
        $categories = $this->getCategories();
        $results = [];
        $totals = [
            'futebol' => [
                'disk_count' => 0,
                'disk_bytes' => 0,
                'orphans_total_count' => 0,
                'orphans_total_bytes' => 0,
                'eligible_count' => 0,
                'eligible_bytes' => 0,
            ],
            'octamotor' => [
                'disk_count' => 0,
                'disk_bytes' => 0,
                'orphans_total_count' => 0,
                'orphans_total_bytes' => 0,
                'eligible_count' => 0,
                'eligible_bytes' => 0,
            ],
            'all' => [
                'disk_count' => 0,
                'disk_bytes' => 0,
                'orphans_total_count' => 0,
                'orphans_total_bytes' => 0,
                'eligible_count' => 0,
                'eligible_bytes' => 0,
                'recent_protected_count' => 0,
            ],
        ];

        foreach ($categories as $key => $meta) {
            $res = $this->auditCategory($key, $options);
            // Strip heavy arrays in summary mode if requested
            if (!empty($options['summary_only'])) {
                $res['eligible_orphans'] = [];
                $res['raw_orphans_map'] = [];
            }
            $results[$key] = $res;
            $grp = $meta['group'];
            $totals[$grp]['disk_count'] += $res['total_disk_count'];
            $totals[$grp]['disk_bytes'] += $res['total_disk_bytes'];
            $totals[$grp]['orphans_total_count'] += $res['orphans_total_count'];
            $totals[$grp]['orphans_total_bytes'] += $res['orphans_total_bytes'];
            $totals[$grp]['eligible_count'] += $res['eligible_count'];
            $totals[$grp]['eligible_bytes'] += $res['eligible_bytes'];

            $totals['all']['disk_count'] += $res['total_disk_count'];
            $totals['all']['disk_bytes'] += $res['total_disk_bytes'];
            $totals['all']['orphans_total_count'] += $res['orphans_total_count'];
            $totals['all']['orphans_total_bytes'] += $res['orphans_total_bytes'];
            $totals['all']['eligible_count'] += $res['eligible_count'];
            $totals['all']['eligible_bytes'] += $res['eligible_bytes'];
            $totals['all']['recent_protected_count'] += $res['recent_protected_count'];
        }

        $sqlite = $this->collectSqliteReferences();
        $quarantineSummary = $this->getQuarantineSummary();

        return [
            'categories' => $results,
            'totals' => $totals,
            'sqlite' => [
                'files_total' => $sqlite['files_total'],
                'files_ok' => $sqlite['files_ok'],
                'blocked' => $sqlite['blocked'],
                'errors' => $sqlite['errors'],
            ],
            'db_status' => [
                'main_ok' => ($this->mainDb instanceof PDO),
                'main_error' => $this->mainDbError,
                'octamotor_ok' => ($this->octaDb instanceof PDO),
                'octamotor_error' => $this->octaDbError,
            ],
            'discovered_extra_columns' => $this->discoveredExtraColumns,
            'quarantine' => $quarantineSummary,
        ];
    }

    public function validateCategoryRelativePath($relPath)
    {
        $raw = (string)$relPath;
        if (strpos($raw, "\0") !== false) {
            return null;
        }
        $clean = ltrim(str_replace('\\', '/', trim($raw)), '/');
        if ($clean === '' || strpos($clean, '..') !== false) {
            return null;
        }

        foreach ($this->getCategories() as $key => $cat) {
            $prefix = $cat['rel_dir'] . '/';
            if (strpos($clean, $prefix) === 0) {
                $rest = substr($clean, strlen($prefix));
                if ($rest === '' || strpos($rest, '/') !== false || $rest === '.' || $rest === '..' || substr($rest, 0, 1) === '.') {
                    return null;
                }
                if (!$this->isValidImageExtension($rest)) {
                    return null;
                }
                return [
                    'category' => $key,
                    'group' => $cat['group'],
                    'rel_dir' => $cat['rel_dir'],
                    'rel_path' => $clean,
                    'filename' => $rest,
                    'full_path' => $this->docRoot . '/' . $clean,
                    'quarantine_path' => $this->quarantineRoot . '/' . $clean,
                ];
            }
        }

        return null;
    }

    public function ensureQuarantineDir()
    {
        if (!is_dir($this->quarantineRoot)) {
            if (!@mkdir($this->quarantineRoot, 0755, true) && !is_dir($this->quarantineRoot)) {
                throw new RuntimeException('Não foi possível criar o diretório de quarentena: ' . $this->quarantineRoot);
            }
        }

        $htaccess = $this->quarantineRoot . '/.htaccess';
        if (!file_exists($htaccess)) {
            $rules = "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n";
            @file_put_contents($htaccess, $rules);
        }

        if (!file_exists($this->manifestPath)) {
            @file_put_contents($this->manifestPath, json_encode(['items' => []], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }
    }

    private function withManifestLock(callable $callback)
    {
        $this->ensureQuarantineDir();
        $fp = fopen($this->manifestPath, 'c+');
        if (!$fp) {
            throw new RuntimeException('Não foi possível abrir o manifesto de quarentena.');
        }

        try {
            if (!flock($fp, LOCK_EX)) {
                throw new RuntimeException('Falha ao obter lock no manifesto de quarentena.');
            }
            rewind($fp);
            $raw = stream_get_contents($fp);
            $data = json_decode((string)$raw, true);
            if (!is_array($data) || !isset($data['items']) || !is_array($data['items'])) {
                $data = ['items' => []];
            }

            $result = $callback($data);

            $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            rewind($fp);
            ftruncate($fp, 0);
            fwrite($fp, $encoded);
            fflush($fp);
            flock($fp, LOCK_UN);
            fclose($fp);

            return $result;
        } catch (Exception $e) {
            @flock($fp, LOCK_UN);
            @fclose($fp);
            throw $e;
        }
    }

    private function readManifestItems()
    {
        if (!file_exists($this->manifestPath)) {
            return [];
        }
        $raw = @file_get_contents($this->manifestPath);
        $data = json_decode((string)$raw, true);
        if (!is_array($data) || !isset($data['items']) || !is_array($data['items'])) {
            return [];
        }
        return $data['items'];
    }

    private function appendAuditLog($action, $actorName, $actorId, $relPath, $details = '')
    {
        $this->ensureQuarantineDir();
        $line = sprintf(
            "[%s] [%s] [User:%s#%s] %s%s\n",
            date('Y-m-d H:i:s'),
            strtoupper((string)$action),
            (string)$actorName,
            (string)$actorId,
            (string)$relPath,
            $details !== '' ? (' | ' . $details) : ''
        );
        @file_put_contents($this->auditLogPath, $line, FILE_APPEND | LOCK_EX);
    }

    public function quarantineFiles(array $relPaths, $actorName = 'admin', $actorId = 0, $maxBatch = 200, $graceDays = 7)
    {
        $effectiveGraceDays = max(7, (int)$graceDays);
        $uniquePaths = array_values(array_unique(array_filter(array_map('strval', $relPaths))));
        if (empty($uniquePaths)) {
            return ['moved' => [], 'skipped' => [], 'errors' => ['Nenhum arquivo selecionado.'], 'moved_bytes' => 0];
        }
        if (count($uniquePaths) > $maxBatch) {
            return [
                'moved' => [],
                'skipped' => [],
                'errors' => ["Limite máximo de {$maxBatch} arquivos por lote excedido (enviados: " . count($uniquePaths) . ")."],
                'moved_bytes' => 0,
            ];
        }

        $grouped = [];
        $skipped = [];
        $errors = [];

        foreach ($uniquePaths as $rawPath) {
            $parsed = $this->validateCategoryRelativePath($rawPath);
            if ($parsed === null) {
                $errors[] = "Caminho inválido ou fora das categorias permitidas: {$rawPath}";
                continue;
            }
            $grouped[$parsed['category']][] = $parsed;
        }

        $auditsByCat = [];
        foreach (array_keys($grouped) as $catKey) {
            $auditsByCat[$catKey] = $this->auditCategory($catKey, [
                'min_age_months' => 0,
                'grace_days' => $effectiveGraceDays,
            ]);
        }

        $toMove = [];
        foreach ($grouped as $catKey => $items) {
            $audit = $auditsByCat[$catKey];
            if (!$audit || $audit['status'] !== 'ok' || empty($audit['can_quarantine'])) {
                $reason = $audit ? $audit['error_reason'] : 'Categoria inválida.';
                foreach ($items as $it) {
                    $errors[] = "{$it['rel_path']}: bloqueado pela auditoria ({$reason})";
                }
                continue;
            }

            foreach ($items as $it) {
                $rel = $it['rel_path'];
                if (!isset($audit['raw_orphans_map'][$rel])) {
                    $skipped[] = "{$rel}: protegido (em uso no banco/whitelist ou não encontrado).";
                    continue;
                }
                $meta = $audit['raw_orphans_map'][$rel];
                if ($meta['age_days'] < $effectiveGraceDays) {
                    $skipped[] = "{$rel}: protegido pela carência de {$effectiveGraceDays} dias ({$meta['age_days']}d).";
                    continue;
                }
                $it['meta'] = $meta;
                $toMove[] = $it;
            }
        }

        if (empty($toMove)) {
            return [
                'moved' => [],
                'skipped' => $skipped,
                'errors' => $errors,
                'moved_bytes' => 0,
            ];
        }

        $moved = [];
        $movedBytes = 0;

        $this->withManifestLock(function (&$data) use ($toMove, $actorName, $actorId, &$moved, &$movedBytes, &$skipped, &$errors) {
            foreach ($toMove as $it) {
                $src = $it['full_path'];
                $dst = $it['quarantine_path'];
                $rel = $it['rel_path'];

                if (!file_exists($src) || !is_file($src)) {
                    $skipped[] = "{$rel}: arquivo original não encontrado.";
                    continue;
                }

                $dstDir = dirname($dst);
                if (!is_dir($dstDir)) {
                    if (!@mkdir($dstDir, 0755, true) && !is_dir($dstDir)) {
                        $errors[] = "{$rel}: falha ao criar pasta na quarentena.";
                        continue;
                    }
                }

                if (file_exists($dst)) {
                    $errors[] = "{$rel}: já existe um arquivo com este nome na quarentena.";
                    continue;
                }

                if (!@rename($src, $dst)) {
                    $errors[] = "{$rel}: falha ao mover arquivo (permissão ou lock).";
                    continue;
                }

                $nowTs = time();
                $data['items'][$rel] = [
                    'rel_path' => $rel,
                    'category' => $it['category'],
                    'group' => $it['group'],
                    'filename' => $it['filename'],
                    'size_bytes' => $it['meta']['size_bytes'],
                    'file_mtime' => $it['meta']['mtime'],
                    'quarantined_at' => date('Y-m-d H:i:s', $nowTs),
                    'quarantined_ts' => $nowTs,
                    'quarantined_by' => (string)$actorName,
                    'quarantined_by_id' => (int)$actorId,
                ];

                $moved[] = $rel;
                $movedBytes += (int)$it['meta']['size_bytes'];
                $this->appendAuditLog('QUARANTINE', $actorName, $actorId, $rel, 'size=' . $it['meta']['size_bytes']);
            }
            return true;
        });

        return [
            'moved' => $moved,
            'skipped' => $skipped,
            'errors' => $errors,
            'moved_bytes' => $movedBytes,
        ];
    }

    private function scanAllQuarantinePhysicalItems()
    {
        $manifestItems = $this->readManifestItems();
        $items = [];
        $now = time();

        if (!is_dir($this->quarantineRoot)) {
            return $items;
        }

        foreach ($this->getCategories() as $key => $cat) {
            $qDir = $this->quarantineRoot . '/' . $cat['rel_dir'];
            if (!is_dir($qDir)) {
                continue;
            }
            try {
                $it = new DirectoryIterator($qDir);
                foreach ($it as $fileinfo) {
                    if ($fileinfo->isDot() || !$fileinfo->isFile()) {
                        continue;
                    }
                    $fname = $fileinfo->getFilename();
                    if (substr($fname, 0, 1) === '.' || !$this->isValidImageExtension($fname)) {
                        continue;
                    }
                    $relPath = $cat['rel_dir'] . '/' . $fname;
                    $size = (int)$fileinfo->getSize();
                    $mtime = (int)$fileinfo->getMTime();
                    $m = isset($manifestItems[$relPath]) && is_array($manifestItems[$relPath]) ? $manifestItems[$relPath] : null;
                    $qTs = $m && !empty($m['quarantined_ts']) ? (int)$m['quarantined_ts'] : $mtime;
                    $qDays = (int)floor(max(0, $now - $qTs) / 86400);

                    $items[] = [
                        'rel_path' => $relPath,
                        'category' => $key,
                        'category_label' => $cat['label'],
                        'group' => $cat['group'],
                        'filename' => $fname,
                        'size_bytes' => $size,
                        'size_kb' => round($size / 1024, 2),
                        'file_mtime' => $m && !empty($m['file_mtime']) ? (int)$m['file_mtime'] : $mtime,
                        'file_mtime_br' => date('d/m/Y H:i', $m && !empty($m['file_mtime']) ? (int)$m['file_mtime'] : $mtime),
                        'quarantined_ts' => $qTs,
                        'quarantined_at' => $m && !empty($m['quarantined_at']) ? $m['quarantined_at'] : date('Y-m-d H:i:s', $qTs),
                        'quarantined_br' => date('d/m/Y H:i', $qTs),
                        'quarantined_days' => $qDays,
                        'quarantined_by' => $m && !empty($m['quarantined_by']) ? $m['quarantined_by'] : 'sistema',
                    ];
                }
            } catch (Exception $e) {
                continue;
            }
        }

        return $items;
    }

    public function getQuarantineSummary()
    {
        $all = $this->scanAllQuarantinePhysicalItems();
        $totalBytes = 0;
        $byCat = [];
        foreach ($all as $item) {
            $totalBytes += $item['size_bytes'];
            $k = $item['category'];
            if (!isset($byCat[$k])) {
                $byCat[$k] = ['count' => 0, 'bytes' => 0];
            }
            $byCat[$k]['count']++;
            $byCat[$k]['bytes'] += $item['size_bytes'];
        }
        return [
            'count' => count($all),
            'bytes' => $totalBytes,
            'by_category' => $byCat,
        ];
    }

    public function listQuarantined(array $filters = [])
    {
        $category = isset($filters['category']) ? trim((string)$filters['category']) : 'all';
        $minDays = isset($filters['min_quarantine_days']) ? max(0, (int)$filters['min_quarantine_days']) : 0;
        $search = isset($filters['search']) ? strtolower(trim((string)$filters['search'])) : '';
        $sort = isset($filters['sort']) ? (string)$filters['sort'] : 'q_newest';
        $page = isset($filters['page']) ? max(1, (int)$filters['page']) : 1;
        $perPage = isset($filters['per_page']) ? max(1, min(200, (int)$filters['per_page'])) : 50;

        $all = $this->scanAllQuarantinePhysicalItems();
        $filtered = [];
        $filteredBytes = 0;

        foreach ($all as $it) {
            if ($category !== '' && $category !== 'all' && $it['category'] !== $category) {
                continue;
            }
            if ($minDays > 0 && $it['quarantined_days'] < $minDays) {
                continue;
            }
            if ($search !== '' && strpos(strtolower($it['filename']), $search) === false && strpos(strtolower($it['rel_path']), $search) === false) {
                continue;
            }
            $filtered[] = $it;
            $filteredBytes += $it['size_bytes'];
        }

        usort($filtered, function ($a, $b) use ($sort) {
            if ($sort === 'q_oldest') {
                return $a['quarantined_ts'] <=> $b['quarantined_ts'];
            }
            if ($sort === 'largest') {
                return $b['size_bytes'] <=> $a['size_bytes'];
            }
            if ($sort === 'name') {
                return strcasecmp($a['filename'], $b['filename']);
            }
            return $b['quarantined_ts'] <=> $a['quarantined_ts'];
        });

        $totalFiltered = count($filtered);
        $totalPages = max(1, (int)ceil($totalFiltered / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;
        $pageItems = array_slice($filtered, $offset, $perPage);

        return [
            'total_all' => count($all),
            'total_filtered' => $totalFiltered,
            'total_filtered_bytes' => $filteredBytes,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
            'items' => $pageItems,
        ];
    }

    public function restoreFiles(array $relPaths, $actorName = 'admin', $actorId = 0)
    {
        $uniquePaths = array_values(array_unique(array_filter(array_map('strval', $relPaths))));
        if (empty($uniquePaths)) {
            return ['restored' => [], 'skipped' => [], 'errors' => ['Nenhum arquivo selecionado para restauração.'], 'restored_bytes' => 0];
        }

        $restored = [];
        $skipped = [];
        $errors = [];
        $restoredBytes = 0;

        $this->withManifestLock(function (&$data) use ($uniquePaths, $actorName, $actorId, &$restored, &$skipped, &$errors, &$restoredBytes) {
            $qRootReal = realpath($this->quarantineRoot);
            foreach ($uniquePaths as $rawPath) {
                $parsed = $this->validateCategoryRelativePath($rawPath);
                if ($parsed === null) {
                    $errors[] = "Caminho inválido: {$rawPath}";
                    continue;
                }

                $qPath = $parsed['quarantine_path'];
                $origPath = $parsed['full_path'];
                $rel = $parsed['rel_path'];

                if (!file_exists($qPath) || !is_file($qPath)) {
                    $skipped[] = "{$rel}: não encontrado na quarentena.";
                    continue;
                }

                $qReal = realpath($qPath);
                if ($qRootReal === false || $qReal === false || strpos(str_replace('\\', '/', $qReal), str_replace('\\', '/', $qRootReal) . '/') !== 0) {
                    $errors[] = "{$rel}: verificação de caminho da quarentena falhou.";
                    continue;
                }

                if (file_exists($origPath)) {
                    $errors[] = "{$rel}: destino original já existe (restauração bloqueada para evitar sobrescrita).";
                    continue;
                }

                $origDir = dirname($origPath);
                if (!is_dir($origDir)) {
                    if (!@mkdir($origDir, 0755, true) && !is_dir($origDir)) {
                        $errors[] = "{$rel}: falha ao recriar diretório original.";
                        continue;
                    }
                }

                $size = (int)@filesize($qPath);
                if (!@rename($qPath, $origPath)) {
                    $errors[] = "{$rel}: falha ao restaurar arquivo.";
                    continue;
                }

                unset($data['items'][$rel]);
                $restored[] = $rel;
                $restoredBytes += $size;
                $this->appendAuditLog('RESTORE', $actorName, $actorId, $rel, 'size=' . $size);
            }
            return true;
        });

        return [
            'restored' => $restored,
            'skipped' => $skipped,
            'errors' => $errors,
            'restored_bytes' => $restoredBytes,
        ];
    }

    public function purgeQuarantined(array $relPaths, $actorName = 'admin', $actorId = 0, $minQuarantineDays = 0)
    {
        $uniquePaths = array_values(array_unique(array_filter(array_map('strval', $relPaths))));
        if (empty($uniquePaths)) {
            return ['deleted' => [], 'skipped' => [], 'errors' => ['Nenhum arquivo selecionado para exclusão definitiva.'], 'deleted_bytes' => 0];
        }

        $minDays = max(0, (int)$minQuarantineDays);
        $now = time();
        $deleted = [];
        $skipped = [];
        $errors = [];
        $deletedBytes = 0;

        $this->withManifestLock(function (&$data) use ($uniquePaths, $actorName, $actorId, $minDays, $now, &$deleted, &$skipped, &$errors, &$deletedBytes) {
            $qRootReal = realpath($this->quarantineRoot);
            foreach ($uniquePaths as $rawPath) {
                $parsed = $this->validateCategoryRelativePath($rawPath);
                if ($parsed === null) {
                    $errors[] = "Caminho inválido: {$rawPath}";
                    continue;
                }

                $qPath = $parsed['quarantine_path'];
                $rel = $parsed['rel_path'];

                if (!file_exists($qPath) || !is_file($qPath)) {
                    $skipped[] = "{$rel}: não encontrado na quarentena.";
                    unset($data['items'][$rel]);
                    continue;
                }

                $qReal = realpath($qPath);
                if ($qRootReal === false || $qReal === false || strpos(str_replace('\\', '/', $qReal), str_replace('\\', '/', $qRootReal) . '/') !== 0) {
                    $errors[] = "{$rel}: exclusão fora da pasta de quarentena bloqueada.";
                    continue;
                }

                $m = isset($data['items'][$rel]) ? $data['items'][$rel] : null;
                $qTs = ($m && !empty($m['quarantined_ts'])) ? (int)$m['quarantined_ts'] : (int)@filemtime($qPath);
                $qDays = (int)floor(max(0, $now - $qTs) / 86400);

                if ($minDays > 0 && $qDays < $minDays) {
                    $skipped[] = "{$rel}: na quarentena há {$qDays}d (mínimo exigido: {$minDays}d).";
                    continue;
                }

                $size = (int)@filesize($qPath);
                if (!@unlink($qPath)) {
                    $errors[] = "{$rel}: falha ao excluir arquivo definitivamente.";
                    continue;
                }

                unset($data['items'][$rel]);
                $deleted[] = $rel;
                $deletedBytes += $size;
                $this->appendAuditLog('PURGE', $actorName, $actorId, $rel, 'size=' . $size);
            }
            return true;
        });

        return [
            'deleted' => $deleted,
            'skipped' => $skipped,
            'errors' => $errors,
            'deleted_bytes' => $deletedBytes,
        ];
    }

    public function getQuarantinePreviewFile($relPath)
    {
        $parsed = $this->validateCategoryRelativePath($relPath);
        if ($parsed === null) {
            return null;
        }
        if (!is_dir($this->quarantineRoot)) {
            return null;
        }
        $qRootReal = realpath($this->quarantineRoot);
        $qReal = realpath($parsed['quarantine_path']);
        if ($qRootReal === false || $qReal === false || !is_file($qReal)) {
            return null;
        }
        $normRoot = str_replace('\\', '/', $qRootReal) . '/';
        $normFile = str_replace('\\', '/', $qReal);
        if (strpos($normFile, $normRoot) !== 0) {
            return null;
        }

        $ext = strtolower(pathinfo($qReal, PATHINFO_EXTENSION));
        $mimeMap = [
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'svg' => 'image/svg+xml',
            'avif' => 'image/avif',
        ];
        if (!isset($mimeMap[$ext])) {
            return null;
        }

        return [
            'path' => $qReal,
            'mime' => $mimeMap[$ext],
            'filename' => $parsed['filename'],
        ];
    }
}
