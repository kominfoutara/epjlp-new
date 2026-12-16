<?php

namespace App\Services\Fingerprint;

use Exception;
use Illuminate\Support\Facades\Log;

class FingerprintSoapService
{
    protected string $ip;
    protected int $port;
    protected int $key;
    protected ?string $lastError = null;

    public function __construct()
    {
        $this->ip = (string) config('services.fingerprint.ip', env('FINGERPRINT_IP', env('ekin_ip_wilayah', '10.130.56.7')));
        $this->port = (int) config('services.fingerprint.port', env('FINGERPRINT_PORT', 80));
        $this->key = (int) config('services.fingerprint.key', env('FINGERPRINT_KEY', 101));
    }

    public function getIp(): string
    {
        return $this->ip;
    }

    public function getPort(): int
    {
        return $this->port;
    }

    public function getKey(): int
    {
        return $this->key;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    /**
     * Normalisasi format IP dan port dari input pengguna / konfigurasi.
     * Membersihkan schema http/https, trailing slash, dan ekstraksi port jika ada.
     *
     * @return array{0: string, 1: int} [targetIp, targetPort]
     */
    public function resolveTargetEndpoint(?string $ip = null): array
    {
        $raw = trim((string) ($ip ?: $this->ip));
        if ($raw === '') {
            $raw = '10.130.56.7';
        }

        // Hilangkan skema http:// atau https:// jika dimasukkan pengguna
        $raw = preg_replace('#^https?://#i', '', $raw);
        $raw = trim(rtrim($raw, '/'));
        $port = $this->port;

        // Ekstraksi port jika ditulis dalam format 10.130.56.7:80
        if (str_contains($raw, ':')) {
            $parts = explode(':', $raw, 2);
            $raw = trim($parts[0]);
            $portCandidate = isset($parts[1]) ? trim(rtrim($parts[1], '/')) : '';
            if ($portCandidate !== '' && is_numeric($portCandidate)) {
                $port = (int) $portCandidate;
            }
        }

        return [$raw, $port];
    }

    /**
     * Uji koneksi ke mesin fingerprint secara mendalam (SOAP GetDate & Port Socket).
     */
    public function testConnection(?string $ip = null): array
    {
        $this->lastError = null;
        [$targetIp, $targetPort] = $this->resolveTargetEndpoint($ip);

        if (empty($targetIp) || !filter_var($targetIp, FILTER_VALIDATE_IP) || $targetIp === '169.254.169.254') {
            $this->lastError = "Alamat IP mesin fingerprint ({$targetIp}) tidak valid atau dilarang.";
            return [
                'success' => false,
                'message' => $this->lastError,
            ];
        }

        // 1. Uji koneksi socket TCP ke target port (default 80)
        $connect = @fsockopen($targetIp, $targetPort, $errno, $errstr, 3);
        if (!$connect) {
            // Jika port 80 gagal, coba cek port 4370 (protokol ZK binary bawaan)
            if ($targetPort === 80) {
                $connect4370 = @fsockopen($targetIp, 4370, $errno4370, $errstr4370, 2);
                if ($connect4370) {
                    fclose($connect4370);
                    return [
                        'success' => true,
                        'message' => "Mesin fingerprint terdeteksi aktif pada port 4370 (ZK Protocol) di IP {$targetIp}.",
                        'ip' => $targetIp,
                        'port' => 4370,
                    ];
                }
            }

            $errorMsg = trim($errstr . ($errno ? " ({$errno})" : ''));
            $this->lastError = "Gagal terhubung ke mesin absensi {$targetIp}:{$targetPort}. " . ($errorMsg ?: 'Koneksi timeout. Pastikan mesin menyala dan berada dalam satu jaringan LAN.');
            return [
                'success' => false,
                'message' => $this->lastError,
            ];
        }

        stream_set_timeout($connect, 3);

        // 2. Kirim request tes SOAP GetDate ke mesin dengan deteksi comm key otomatis (prioritas: key config, 101, 0, 1)
        $candidateKeys = array_values(array_unique([$this->key, 101, 0, 1]));
        $detectedKey = $this->key;
        $machineTime = null;
        $isSoapSuccess = false;

        foreach ($candidateKeys as $testKey) {
            $testRequest = "<GetDate><ArgComKey xsi:type=\"xsd:integer\">{$testKey}</ArgComKey></GetDate>";
            $newLine = "\r\n";
            fputs($connect, "POST /iWsService HTTP/1.0" . $newLine);
            fputs($connect, "Content-Type: text/xml" . $newLine);
            fputs($connect, "Content-Length: " . strlen($testRequest) . $newLine . $newLine);
            fputs($connect, $testRequest . $newLine);

            $response = '';
            while (!feof($connect)) {
                $chunk = fread($connect, 4096);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                $response .= $chunk;
                if (str_contains($chunk, '</GetDateResponse>')) {
                    break;
                }
            }

            if (str_contains($response, '<GetDateResponse>')) {
                $isSoapSuccess = true;
                $detectedKey = $testKey;
                preg_match('/<Date>(.*?)<\/Date>/', $response, $dMatch);
                preg_match('/<Time>(.*?)<\/Time>/', $response, $tMatch);
                if (!empty($dMatch[1]) && !empty($tMatch[1])) {
                    $machineTime = trim($dMatch[1]) . ' ' . trim($tMatch[1]);
                }
                break;
            }
        }
        fclose($connect);

        $msg = "Koneksi ke mesin fingerprint ({$targetIp}:{$targetPort}) BERHASIL!";
        if ($machineTime) {
            $msg .= " (Waktu Mesin: {$machineTime}, Comm Key: {$detectedKey})";
        }

        return [
            'success' => true,
            'message' => $msg,
            'machine_time' => $machineTime,
            'ip' => $targetIp,
            'port' => $targetPort,
            'key' => $detectedKey,
        ];
    }

    /**
     * Tarik log absensi mentah dari mesin via SOAP/XML iWsService.
     * Mengembalikan array associative: [['pin' => '...', 'datetime' => '...', 'status' => '...'], ...]
     */
    public function fetchAttendanceLogs(?string $ip = null): array
    {
        $this->lastError = null;
        [$targetIp, $targetPort] = $this->resolveTargetEndpoint($ip);

        if (empty($targetIp) || !filter_var($targetIp, FILTER_VALIDATE_IP) || $targetIp === '169.254.169.254') {
            $this->lastError = "Fingerprint fetchAttendanceLogs rejected invalid target IP: {$targetIp}";
            Log::warning($this->lastError);
            return [];
        }

        // Cegah memory exhaustion dan execution timeout saat membaca log mesin yang besar
        @ini_set('memory_limit', '512M');
        @set_time_limit(180);

        // Kunci komunikasi: coba key aktif, lalu fallback ke 101, 0, 1
        $keysToTry = array_values(array_unique([$this->key, 101, 0, 1]));

        foreach ($keysToTry as $commKey) {
            // Format SOAP resmi ZKTeco/Solution untuk mengambil seluruh riwayat log
            $soapRequest = "<GetAttLog><ArgComKey xsi:type=\"xsd:integer\">{$commKey}</ArgComKey><Arg><PIN xsi:type=\"xsd:integer\">All</PIN></Arg></GetAttLog>";

            // 1. Coba koneksi via socket HTTP 1.0 (Metode SOAP ZKTeco/Solution utama dari epjlp-main)
            $buffer = $this->sendRawSocketRequest($targetIp, $targetPort, $soapRequest, 12);

            // 2. Fallback via cURL jika soket bermasalah
            if (empty($buffer)) {
                $buffer = $this->sendHttpRequest($targetIp, $targetPort, $soapRequest, 15);
            }

            if (!empty($buffer)) {
                $rows = $this->parseAttendanceRows($buffer);
                if (!empty($rows)) {
                    Log::info("Fingerprint fetchAttendanceLogs succeeded: retrieved " . count($rows) . " raw logs with comm key {$commKey} from {$targetIp}:{$targetPort}");
                    return $rows;
                }
            }
        }

        // 3. Fallback ke endpoint Solution HTTP (/cdata & /attlog) persis seperti SolutionFingerprint di epjlp-main
        $rows = $this->fetchSolutionHttpLogs($targetIp, $targetPort);
        if (!empty($rows)) {
            Log::info("Fingerprint fetchAttendanceLogs succeeded via Solution HTTP fallback: retrieved " . count($rows) . " raw logs from {$targetIp}:{$targetPort}");
            return $rows;
        }

        if (!$this->lastError) {
            $this->lastError = "Mesin absensi ({$targetIp}:{$targetPort}) tidak mengembalikan rekaman data log atau koneksi ditolak.";
        }

        return [];
    }

    /**
     * Fallback tarik log dari endpoint HTTP Solution (/cdata dan /attlog)
     * diadopsi langsung dari SolutionFingerprint::getAttendanceData() di epjlp-main.
     */
    public function fetchSolutionHttpLogs(string $targetIp, int $targetPort = 80): array
    {
        $endpoints = ['/cdata', '/attlog'];
        foreach ($endpoints as $endpoint) {
            $url = "http://{$targetIp}:{$targetPort}{$endpoint}";
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 6);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
            $response = curl_exec($ch);
            curl_close($ch);

            if (is_string($response) && trim($response) !== '') {
                $parsed = $this->parseSolutionHttpData($response);
                if (!empty($parsed)) {
                    return $parsed;
                }
            }
        }

        return [];
    }

    /**
     * Parsing format teks/tab-separated dari mesin Solution (diadopsi dari SolutionFingerprint.php di epjlp-main).
     */
    protected function parseSolutionHttpData(string $rawData): array
    {
        $records = [];
        $lines = explode("\n", trim($rawData));

        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line) || str_starts_with($line, 'SN') || str_starts_with($line, 'User')) {
                continue;
            }

            // Tab delimiter
            $parts = explode("\t", $line);
            if (count($parts) >= 2) {
                $pin = trim($parts[0]);
                $dateTime = trim($parts[1]);
                $status = isset($parts[3]) ? trim($parts[3]) : '0';

                if (is_numeric($pin) && strtotime($dateTime) !== false) {
                    $records[] = [
                        'pin' => $pin,
                        'datetime' => $dateTime,
                        'status' => $status,
                    ];
                }
                continue;
            }

            // Space delimiter
            if (preg_match('/^(\d+)\s+(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})/', $line, $matches)) {
                $records[] = [
                    'pin' => $matches[1],
                    'datetime' => $matches[2],
                    'status' => '0',
                ];
            }
        }

        return $records;
    }

    /**
     * Kirim permintaan langsung melalui raw socket HTTP 1.0 dengan optimasi pembacaan cepat.
     */
    protected function sendRawSocketRequest(string $targetIp, int $targetPort, string $payload, int $timeout = 12): ?string
    {
        $connect = @fsockopen($targetIp, $targetPort, $errno, $errstr, 4);
        if (!$connect) {
            $this->lastError = "Gagal membuka socket ke {$targetIp}:{$targetPort} - {$errstr} ({$errno})";
            Log::warning($this->lastError);
            return null;
        }

        stream_set_timeout($connect, $timeout);

        $newLine = "\r\n";
        fputs($connect, "POST /iWsService HTTP/1.0" . $newLine);
        fputs($connect, "Content-Type: text/xml" . $newLine);
        fputs($connect, "Content-Length: " . strlen($payload) . $newLine . $newLine);
        fputs($connect, $payload . $newLine);

        $buffer = '';
        while (!feof($connect)) {
            $chunk = fread($connect, 16384);
            if ($chunk === false || $chunk === '') {
                $meta = stream_get_meta_data($connect);
                if ($meta['timed_out']) {
                    Log::warning("Socket timeout saat membaca log absensi dari {$targetIp}:{$targetPort}");
                    break;
                }
                if (feof($connect)) {
                    break;
                }
            }
            $buffer .= $chunk;
            // Deteksi penutup respon SOAP resmi ZKTeco untuk langsung keluar tanpa menunggu timeout
            if (str_contains($chunk, '</GetAttLogResponse>') || str_contains($buffer, '</GetAttLogResponse>')) {
                break;
            }
        }
        fclose($connect);

        return $buffer !== '' ? $buffer : null;
    }

    /**
     * Fallback pengiriman melalui cURL HTTP POST.
     */
    protected function sendHttpRequest(string $targetIp, int $targetPort, string $xmlPayload, int $timeout = 15): ?string
    {
        $url = "http://{$targetIp}:{$targetPort}/iWsService";

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $xmlPayload);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: text/xml; charset=utf-8',
            'Content-Length: ' . strlen($xmlPayload),
        ]);

        $response = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            $this->lastError = "cURL error ({$targetIp}:{$targetPort}): {$error}";
            Log::error($this->lastError);
            return null;
        }

        return is_string($response) ? $response : null;
    }

    /**
     * Ekstrak data log dari respon XML buffer mesin.
     */
    public function parseAttendanceRows(string $buffer): array
    {
        $start = strpos($buffer, '<GetAttLogResponse>');
        $end = strpos($buffer, '</GetAttLogResponse>');
        if ($start !== false && $end !== false) {
            $buffer = substr($buffer, $start, ($end - $start) + strlen('</GetAttLogResponse>'));
        }

        $rows = [];
        if (preg_match_all('/<Row>(.*?)<\/Row>/s', $buffer, $matches)) {
            foreach ($matches[1] as $chunk) {
                preg_match('/<PIN>(.*?)<\/PIN>/', $chunk, $pMatch);
                preg_match('/<DateTime>(.*?)<\/DateTime>/', $chunk, $dMatch);
                preg_match('/<Status>(.*?)<\/Status>/', $chunk, $sMatch);
                preg_match('/<Verified>(.*?)<\/Verified>/', $chunk, $vMatch);

                $pin = isset($pMatch[1]) ? trim($pMatch[1]) : '';
                $dateTime = isset($dMatch[1]) ? trim($dMatch[1]) : '';
                $status = isset($sMatch[1]) && $sMatch[1] !== '' ? trim($sMatch[1]) : (isset($vMatch[1]) ? trim($vMatch[1]) : '0');

                if ($pin !== '' && $dateTime !== '') {
                    $rows[] = [
                        'pin' => $pin,
                        'datetime' => $dateTime,
                        'status' => $status,
                    ];
                }
            }
        }

        return $rows;
    }
}
