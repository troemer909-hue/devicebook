<?php

/**
 * Spike DB-005: Feldmodell für dynamische Gerätefelder (ADR 0001).
 * Vergleicht drei Modelle unter gleichen Daten und Abfragen:
 *   A = Hybrid  (feste Spalten + JSON-Spalte + Index-Tabelle nur für filterbare Felder)
 *   B = EAV     (alle Felder als Zeilen)
 *   C = JSON    (alle Felder nur in JSON, ohne Index)
 * Aufruf: php run.php --devices=5000 [--noise=2] [--runs=9]
 * Umgebung: SPIKE_DSN, SPIKE_USER, SPIKE_PASS (Standard: SQLite-Datei im Temp-Verzeichnis).
 * Wegwerfcode: gehört nicht zur Anwendung und wird nach der Entscheidung entfernt.
 */
$opt = getopt('', ['devices:', 'noise::', 'runs::']);
$devices = (int) ($opt['devices'] ?? 5000);
$noise = (int) ($opt['noise'] ?? 2);       // Fremdmandanten gleicher Größe
$runs = (int) ($opt['runs'] ?? 9);

$dsn = getenv('SPIKE_DSN') ?: 'sqlite:'.sys_get_temp_dir().'/spike_fields.sqlite';
$pdo = new PDO($dsn, getenv('SPIKE_USER') ?: null, getenv('SPIKE_PASS') ?: null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
if ($sqlite) {
    $pdo->exec('PRAGMA journal_mode=OFF; PRAGMA synchronous=OFF;');
}
$TEXT = $sqlite ? 'TEXT' : 'LONGTEXT';

mt_srand(42);
const FIELDS = 20;
// Felder 1..13 Text (inkl. 3 = Datum), 14..20 Zahl; 2 und 4 sind ebenfalls Zahl, 3 ist Datum.
function ftype(int $f): string
{
    return match (true) {
        $f === 2, $f === 4, $f >= 14 => 'num',
        $f === 3 => 'date',
        default => 'str',
    };
}
const FILTERABLE = [1, 2, 3, 4, 5];   // im Hybridmodell indiziert

foreach (['dev_a', 'idx_a', 'dev_b', 'eav_b', 'dev_c'] as $t) {
    $pdo->exec("DROP TABLE IF EXISTS $t");
}
foreach (['a', 'b', 'c'] as $m) {
    $pdo->exec("CREATE TABLE dev_$m (id BIGINT PRIMARY KEY, tenant_id INT NOT NULL, organization_id INT NOT NULL,
        manufacturer VARCHAR(40) NOT NULL, model VARCHAR(40) NOT NULL, serial VARCHAR(30) NOT NULL, status VARCHAR(20) NOT NULL".
        ($m !== 'b' ? ", custom $TEXT NOT NULL" : '').')');
}
foreach (['idx_a', 'eav_b'] as $t) {
    $pdo->exec("CREATE TABLE $t (device_id BIGINT NOT NULL, tenant_id INT NOT NULL, field_id SMALLINT NOT NULL,
        v_str VARCHAR(100) NULL, v_num DECIMAL(18,4) NULL, v_date DATE NULL)");
}

function bulk(PDO $pdo, string $table, array $cols, array $rows): void
{
    if (! $rows) {
        return;
    }
    $ph = '('.implode(',', array_fill(0, count($cols), '?')).')';
    foreach (array_chunk($rows, 400) as $chunk) {
        $stmt = $pdo->prepare("INSERT INTO $table (".implode(',', $cols).') VALUES '.implode(',', array_fill(0, count($chunk), $ph)));
        $stmt->execute(array_merge(...array_map('array_values', $chunk)));
    }
}

$t0 = microtime(true);
$id = 0;
$tenants = 1 + $noise;
$mfrs = array_map(fn ($i) => "Hersteller $i", range(1, 30));
for ($tenant = 1; $tenant <= $tenants; $tenant++) {
    $pdo->beginTransaction();
    $rowsDev = ['a' => [], 'b' => [], 'c' => []];
    $rowsIdx = [];
    $rowsEav = [];
    for ($n = 0; $n < $devices; $n++) {
        $id++;
        $vals = [];
        for ($f = 1; $f <= FIELDS; $f++) {
            $vals[$f] = match (true) {
                $f === 1 => 'K'.mt_rand(0, 9),
                $f === 2 => mt_rand(0, 10000),
                $f === 3 => date('Y-m-d', 1577836800 + mt_rand(0, 2000) * 86400),
                $f === 4 => mt_rand(0, 100000) / 100,
                $f === 5 => 'SN'.str_pad((string) $id, 7, '0', STR_PAD_LEFT),
                ftype($f) === 'str' => 'V'.mt_rand(0, 19),
                default => mt_rand(0, 100000) / 100,
            };
        }
        $base = ['id' => $id, 'tenant_id' => $tenant, 'organization_id' => mt_rand(1, 20), 'manufacturer' => $mfrs[array_rand($mfrs)],
            'model' => 'M'.mt_rand(1, 200), 'serial' => 'S'.$id, 'status' => 'aktiv'];
        $json = json_encode(array_combine(array_map(fn ($f) => "f$f", array_keys($vals)), $vals));
        $rowsDev['a'][] = $base + ['custom' => $json];
        $rowsDev['b'][] = $base;
        $rowsDev['c'][] = $base + ['custom' => $json];
        foreach ($vals as $f => $v) {
            $row = ['device_id' => $id, 'tenant_id' => $tenant, 'field_id' => $f, 'v_str' => null, 'v_num' => null, 'v_date' => null];
            $row[match (ftype($f)) { 'str' => 'v_str', 'num' => 'v_num', 'date' => 'v_date'}] = $v;
            $rowsEav[] = $row;
            if (in_array($f, FILTERABLE, true)) {
                $rowsIdx[] = $row;
            }
        }
    }
    $devCols = array_keys($rowsDev['a'][0]);
    bulk($pdo, 'dev_a', $devCols, $rowsDev['a']);
    bulk($pdo, 'dev_b', array_keys($rowsDev['b'][0]), $rowsDev['b']);
    bulk($pdo, 'dev_c', $devCols, $rowsDev['c']);
    $idxCols = ['device_id', 'tenant_id', 'field_id', 'v_str', 'v_num', 'v_date'];
    bulk($pdo, 'idx_a', $idxCols, $rowsIdx);
    bulk($pdo, 'eav_b', $idxCols, $rowsEav);
    $pdo->commit();
}
$loadSec = microtime(true) - $t0;

// Indizes nach dem Laden (je Modell sinnvolle Menge)
$ddl = [
    'CREATE INDEX a_t_mfr ON dev_a (tenant_id, manufacturer)',
    'CREATE INDEX a_i_str ON idx_a (tenant_id, field_id, v_str, device_id)',
    'CREATE INDEX a_i_num ON idx_a (tenant_id, field_id, v_num, device_id)',
    'CREATE INDEX a_i_dat ON idx_a (tenant_id, field_id, v_date, device_id)',
    'CREATE INDEX a_i_dev ON idx_a (device_id, field_id)',
    'CREATE INDEX b_t_mfr ON dev_b (tenant_id, manufacturer)',
    'CREATE INDEX b_i_str ON eav_b (tenant_id, field_id, v_str, device_id)',
    'CREATE INDEX b_i_num ON eav_b (tenant_id, field_id, v_num, device_id)',
    'CREATE INDEX b_i_dat ON eav_b (tenant_id, field_id, v_date, device_id)',
    'CREATE INDEX b_i_dev ON eav_b (device_id, field_id)',
    'CREATE INDEX c_t_mfr ON dev_c (tenant_id, manufacturer)',
];
$t1 = microtime(true);
foreach ($ddl as $s) {
    $pdo->exec($s);
}
$idxSec = microtime(true) - $t1;
foreach (['dev_a', 'idx_a', 'dev_b', 'eav_b', 'dev_c'] as $t) {
    $pdo->query($sqlite ? "ANALYZE $t" : "ANALYZE TABLE $t")->fetchAll();
}

// JSON-Zugriff je Datenbank
$jv = fn (int $f) => $sqlite ? "json_extract(d.custom,'$.f$f')" : "JSON_VALUE(d.custom,'$.f$f')";
$jn = fn (int $f) => $sqlite ? "CAST(json_extract(d.custom,'$.f$f') AS REAL)" : "CAST(JSON_VALUE(d.custom,'$.f$f') AS DECIMAL(18,4))";

$T = 1; // gemessener Mandant
// Je Modell: Join-Bausteine für "Feld f erfüllt Bedingung"
$join = function (string $m, string $d, int $f, string $cond, string $alias) {
    $tbl = $m === 'a' ? 'idx_a' : 'eav_b';

    return "JOIN $tbl $alias ON $alias.device_id=$d.id AND $alias.tenant_id=$d.tenant_id AND $alias.field_id=$f AND $alias.$cond";
};
$queries = [];
$queries['Q1 Filter 1 Feld (Text) – Anzahl'] = fn (string $m) => $m === 'c'
    ? ["SELECT COUNT(*) FROM dev_c d WHERE d.tenant_id=$T AND {$jv(1)}='K3'"]
    : ["SELECT COUNT(*) FROM dev_$m d {$join($m,'d',1,"v_str='K3'",'i')} WHERE d.tenant_id=$T"];
$queries['Q1b Filter 1 Feld (Text) – Seite 50'] = fn (string $m) => $m === 'c'
    ? ["SELECT d.* FROM dev_c d WHERE d.tenant_id=$T AND {$jv(1)}='K3' ORDER BY d.id LIMIT 50"]
    : ["SELECT d.* FROM dev_$m d {$join($m,'d',1,"v_str='K3'",'i')} WHERE d.tenant_id=$T ORDER BY d.id LIMIT 50"];
$queries['Q2 Filter 2 Felder (Text + Zahlbereich) – Anzahl'] = fn (string $m) => $m === 'c'
    ? ["SELECT COUNT(*) FROM dev_c d WHERE d.tenant_id=$T AND {$jv(1)}='K3' AND {$jn(2)} BETWEEN 1000 AND 2000"]
    : ["SELECT COUNT(*) FROM dev_$m d {$join($m,'d',1,"v_str='K3'",'i1')} {$join($m,'d',2,'v_num BETWEEN 1000 AND 2000','i2')} WHERE d.tenant_id=$T"];
$queries['Q3 Sortierung nach Zahlfeld (Seite 50)'] = fn (string $m) => $m === 'c'
    ? ["SELECT d.id FROM dev_c d WHERE d.tenant_id=$T ORDER BY {$jn(2)} DESC LIMIT 50"]
    : ["SELECT d.id FROM dev_$m d JOIN ".($m === 'a' ? 'idx_a' : 'eav_b')." i ON i.device_id=d.id AND i.tenant_id=d.tenant_id AND i.field_id=2 WHERE d.tenant_id=$T ORDER BY i.v_num DESC LIMIT 50"];
$queries['Q4 Festes Feld + dynamisches Zahlfeld'] = fn (string $m) => $m === 'c'
    ? ["SELECT COUNT(*) FROM dev_c d WHERE d.tenant_id=$T AND d.manufacturer='Hersteller 7' AND {$jn(4)} > 500"]
    : ["SELECT COUNT(*) FROM dev_$m d {$join($m,'d',4,'v_num > 500','i')} WHERE d.tenant_id=$T AND d.manufacturer='Hersteller 7'"];
$queries['Q5 Suche Präfix (Textfeld)'] = fn (string $m) => $m === 'c'
    ? ["SELECT d.id FROM dev_c d WHERE d.tenant_id=$T AND {$jv(5)} LIKE 'SN00012%' LIMIT 50"]
    : ["SELECT d.id FROM dev_$m d {$join($m,'d',5,"v_str LIKE 'SN00012%'",'i')} WHERE d.tenant_id=$T LIMIT 50"];
$queries['Q6 Filter auf nicht indiziertes Feld (Anzahl)'] = fn (string $m) => $m === 'b'
    ? ["SELECT COUNT(*) FROM dev_b d {$join('b','d',12,"v_str='V3'",'i')} WHERE d.tenant_id=$T"]
    : ["SELECT COUNT(*) FROM dev_$m d WHERE d.tenant_id=$T AND {$jv(12)}='V3'"];

$results = [];
$median = function (array $v): float {
    sort($v);

    return $v[intdiv(count($v), 2)];
};
foreach ($queries as $name => $make) {
    foreach (['a', 'b', 'c'] as $m) {
        $sql = $make($m)[0];
        $times = [];
        $pdo->query($sql)->fetchAll(); // Aufwärmen
        for ($r = 0; $r < $runs; $r++) {
            $s = microtime(true);
            $pdo->query($sql)->fetchAll();
            $times[] = (microtime(true) - $s) * 1000;
        }
        $results[$name][$m] = $median($times);
    }
}
// Q7 Export aller Geräte des Mandanten mit allen 20 Feldern
$exports = ['a' => function () use ($pdo, $T) {
    $n = 0;
    foreach ($pdo->query("SELECT * FROM dev_a WHERE tenant_id=$T") as $row) {
        $n += count(json_decode($row['custom'], true));
    }

    return $n;
}, 'b' => function () use ($pdo, $T) {
    $dev = [];
    foreach ($pdo->query("SELECT * FROM dev_b WHERE tenant_id=$T") as $row) {
        $dev[$row['id']] = $row;
    }
    $n = 0;
    foreach ($pdo->query("SELECT device_id, field_id, v_str, v_num, v_date FROM eav_b WHERE tenant_id=$T ORDER BY device_id, field_id") as $row) {
        $dev[$row['device_id']]['f'.$row['field_id']] = $row['v_str'] ?? $row['v_num'] ?? $row['v_date'];
        $n++;
    }

    return $n;
}, 'c' => function () use ($pdo, $T) {
    $n = 0;
    foreach ($pdo->query("SELECT * FROM dev_c WHERE tenant_id=$T") as $row) {
        $n += count(json_decode($row['custom'], true));
    }

    return $n;
}];
foreach ($exports as $m => $fn) {
    $times = [];
    $fn();
    for ($r = 0; $r < max(3, intdiv($runs, 3)); $r++) {
        $s = microtime(true);
        $fn();
        $times[] = (microtime(true) - $s) * 1000;
    }
    $results['Q7 Export aller Geräte mit 20 Feldern'][$m] = $median($times);
}

// Speicherbedarf
$sizes = [];
if (! $sqlite) {
    $db = $pdo->query('SELECT DATABASE()')->fetchColumn();
    foreach ($pdo->query("SELECT table_name t, ROUND((data_length+index_length)/1048576,1) mb, table_rows r FROM information_schema.tables WHERE table_schema='$db'") as $r) {
        $sizes[$r['t']] = [$r['mb'], $r['r']];
    }
}

$out = "### Feldmodell-Spike: $devices Geräte im Mandanten (".($devices * $tenants)." in der Datenbank), Datenbank: ".($sqlite ? 'SQLite' : $pdo->query('SELECT VERSION()')->fetchColumn())."\n\n";
$out .= '| Abfrage | A Hybrid (ms) | B EAV (ms) | C JSON (ms) |'."\n| --- | ---: | ---: | ---: |\n";
foreach ($results as $name => $r) {
    $out .= sprintf("| %s | %.1f | %.1f | %.1f |\n", $name, $r['a'], $r['b'], $r['c']);
}
$out .= sprintf("\nLadezeit %.1f s, Indexaufbau %.1f s, Läufe je Abfrage: %d (Median)\n", $loadSec, $idxSec, $runs);
if ($sizes) {
    $out .= "\n| Tabelle | Größe MB | Zeilen (ca.) |\n| --- | ---: | ---: |\n";
    foreach ($sizes as $t => [$mb, $rows]) {
        $out .= "| $t | $mb | $rows |\n";
    }
}
echo $out;
if ($f = getenv('GITHUB_STEP_SUMMARY')) {
    file_put_contents($f, $out."\n", FILE_APPEND);
}
file_put_contents(__DIR__."/result-$devices.md", $out);
