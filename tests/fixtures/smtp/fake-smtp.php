<?php
// Minimaler SMTP-Empfänger für Tests: gibt den Port auf stdout aus und hängt jede
// empfangene Nachricht (DATA) an die Datei aus argv[1] an. Kein TLS, keine Auth.
declare(strict_types=1);

$ziel = $argv[1] ?? '';
$srv = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if (!$srv || $ziel === '') { fwrite(STDERR, "fake-smtp: $errstr\n"); exit(1); }
$name = (string) stream_socket_get_name($srv, false);
echo substr($name, strrpos($name, ':') + 1), "\n";
fflush(STDOUT);

while ($c = @stream_socket_accept($srv, 60)) {
    fwrite($c, "220 fake-smtp\r\n");
    while (($zeile = fgets($c)) !== false) {
        $befehl = strtoupper(substr(trim($zeile), 0, 4));
        if ($befehl === 'EHLO' || $befehl === 'HELO') fwrite($c, "250-fake-smtp\r\n250 OK\r\n");
        elseif ($befehl === 'DATA') {
            fwrite($c, "354 weiter\r\n");
            $daten = '';
            while (($l = fgets($c)) !== false && rtrim($l, "\r\n") !== '.') $daten .= $l;
            file_put_contents($ziel, $daten . "\n--ENDE--\n", FILE_APPEND);
            fwrite($c, "250 angenommen\r\n");
        } elseif ($befehl === 'QUIT') { fwrite($c, "221 tschuess\r\n"); break; }
        else fwrite($c, "250 OK\r\n");
    }
    fclose($c);
}
