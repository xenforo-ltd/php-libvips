<?php
// Minimal FastCGI client for scripts/fpm-check.sh --herd (no cgi-fcgi on macOS by default).
// usage: php scripts/fcgi-get.php <port|unix://socket> <script-file> <workload>[,<workload>...] <count>
//            [<NAME>=<value> ...]
// Each NAME=value is sent as one more FastCGI parameter with every request (PHP_ADMIN_VALUE, say).
// Prints one JSON line: {"ok":n,"bad":n,"pids":{pid:count},"first":{...first response...}}.
declare(strict_types=1);

function rec(int $type, string $content): string
{
    return pack('CCnnCC', 1, $type, 1, strlen($content), 0, 0) . $content;
}

function nv(string $k, string $v): string
{
    $len = static fn(int $n): string => $n < 128 ? chr($n) : pack('N', $n | 0x80000000);
    return $len(strlen($k)) . $len(strlen($v)) . $k . $v;
}

[, $port, $script, $workloads, $count] = $argv;
$extra = '';
foreach (array_slice($argv, 5) as $param) {
    [$name, $value] = explode('=', $param, 2) + [1 => ''];
    $extra .= nv($name, $value);
}
$workloads = explode(',', $workloads);
$address = str_starts_with($port, 'unix://') ? $port : "tcp://127.0.0.1:$port";
$ok = $bad = 0;
$pids = [];
$first = null;
for ($i = 0; $i < (int) $count; $i++) {
    $w = $workloads[$i % count($workloads)];
    $s = stream_socket_client($address, $errno, $errstr, 10);
    if ($s === false) {
        $bad++;
        continue;
    }
    stream_set_timeout($s, 10);
    $params = nv('SCRIPT_FILENAME', $script) . nv('REQUEST_METHOD', 'GET') . nv('QUERY_STRING', "w=$w")
        . nv('SERVER_PROTOCOL', 'HTTP/1.1') . nv('GATEWAY_INTERFACE', 'CGI/1.1') . $extra;
    fwrite($s, rec(1, pack('nCx5', 1, 0)) . rec(4, $params) . rec(4, '') . rec(5, ''));
    $out = '';
    while (!feof($s)) {
        $h = fread($s, 8);
        if ($h === false || strlen($h) < 8) {
            break;
        }
        $x = unpack('Cver/Ctype/nid/nlen/Cpad/Cres', $h);
        $d = $x['len'] ? stream_get_contents($s, $x['len']) : '';
        if ($x['pad']) {
            fread($s, $x['pad']);
        }
        if ($x['type'] === 6) {
            $out .= $d;
        } elseif ($x['type'] === 3) {
            break;
        }
    }
    fclose($s);
    [$head, $body] = array_pad(explode("\r\n\r\n", $out, 2), 2, '');
    $j = json_decode($body, true);
    $status200 = !str_starts_with($head, 'Status: ') || str_starts_with($head, 'Status: 200');
    if (!$status200 || !is_array($j) || isset($j['error'])) {
        $bad++;
        fwrite(STDERR, "bad response for w=$w: " . substr($out, 0, 1024) . "\n");
        continue;
    }
    $ok++;
    $pids[$j['pid']] = ($pids[$j['pid']] ?? 0) + 1;
    $first ??= $j;
}
echo json_encode(['ok' => $ok, 'bad' => $bad, 'pids' => $pids, 'first' => $first]), "\n";
exit($bad === 0 && $ok > 0 ? 0 : 1);
