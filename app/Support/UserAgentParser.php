<?php

namespace App\Support;

use Illuminate\Http\Request;

class UserAgentParser
{
    private const ALLOWED_CONNECTION_TYPES = [
        'wifi',
        'cellular',
        'ethernet',
        'bluetooth',
        'wimax',
        'other',
        'none',
        'unknown',
    ];

    private const ALLOWED_EFFECTIVE_TYPES = [
        '4g',
        '3g',
        '2g',
        'slow-2g',
    ];

    /**
     * Ekstrak konteks jaringan & client hints secara aman dari Request HTTP & payload frontend.
     *
     * @return array{network: array<string, mixed>, client: array<string, mixed>}
     */
    public static function extractRequestContext(?Request $request): array
    {
        if (! $request) {
            return ['network' => [], 'client' => []];
        }

        $rawPayload = $request->input('client_context');
        if (is_string($rawPayload)) {
            $decoded = json_decode($rawPayload, true);
            $rawPayload = is_array($decoded) ? $decoded : [];
        } elseif (! is_array($rawPayload)) {
            $rawPayload = [];
        }

        $payloadNet = is_array($rawPayload['network'] ?? null) ? $rawPayload['network'] : [];
        $payloadClient = is_array($rawPayload['client'] ?? null) ? $rawPayload['client'] : [];

        // Client Hints HTTP header sebagai sumber fallback/verifikasi saat browser tidak mengirim JS payload
        $chPlatform = self::cleanHintString($request->header('Sec-CH-UA-Platform'));
        $chPlatformVersion = self::cleanHintString($request->header('Sec-CH-UA-Platform-Version'));
        $chModel = self::cleanHintString($request->header('Sec-CH-UA-Model'));
        $chMobile = $request->header('Sec-CH-UA-Mobile');
        $chBrands = self::cleanHintString(
            $request->header('Sec-CH-UA-Full-Version-List') ?: $request->header('Sec-CH-UA'),
            300
        );

        $connectionType = strtolower(self::cleanHintString((string) ($payloadNet['type'] ?? ''), 20));
        if (! in_array($connectionType, self::ALLOWED_CONNECTION_TYPES, true)) {
            $connectionType = '';
        }

        $effectiveType = strtolower(self::cleanHintString((string) ($payloadNet['effective_type'] ?? ''), 15));
        if (! in_array($effectiveType, self::ALLOWED_EFFECTIVE_TYPES, true)) {
            $effectiveType = '';
        }

        $downlink = isset($payloadNet['downlink']) && is_numeric($payloadNet['downlink'])
            ? round(min(10000, max(0, (float) $payloadNet['downlink'])), 2)
            : null;
        $rtt = isset($payloadNet['rtt']) && is_numeric($payloadNet['rtt'])
            ? (int) min(60000, max(0, (int) $payloadNet['rtt']))
            : null;

        $country = strtoupper(self::cleanHintString((string) $request->header('CF-IPCountry'), 8));
        if ($country === 'XX' || $country === 'T1') {
            $country = '';
        }

        $host = self::cleanHintString((string) $request->getHost(), 120);

        $network = array_filter([
            'connection_type' => $connectionType !== '' ? $connectionType : null,
            'effective_type' => $effectiveType !== '' ? $effectiveType : null,
            'downlink_mbps' => $downlink,
            'rtt_ms' => $rtt,
            'host' => $host !== '' ? $host : null,
            'country' => $country !== '' ? $country : null,
        ], static fn ($value) => $value !== null && $value !== '');

        $platform = self::cleanHintString((string) ($payloadClient['platform'] ?? $chPlatform), 60);
        $platformVersion = self::cleanHintString((string) ($payloadClient['platform_version'] ?? $chPlatformVersion), 40);
        $model = self::cleanHintString((string) ($payloadClient['model'] ?? $chModel), 80);
        if (strtoupper($model) === 'K') {
            $model = '';
        }

        $browser = self::cleanHintString((string) ($payloadClient['browser'] ?? ''), 60);
        $browserVersion = self::cleanHintString((string) ($payloadClient['browser_version'] ?? ''), 30);
        $screen = self::cleanHintString((string) ($payloadClient['screen'] ?? ''), 25);

        $mobile = null;
        if (array_key_exists('mobile', $payloadClient) && is_bool($payloadClient['mobile'])) {
            $mobile = $payloadClient['mobile'];
        } elseif (is_string($chMobile) && $chMobile !== '') {
            $mobile = str_contains($chMobile, '?1');
        }

        $client = array_filter([
            'platform' => $platform !== '' ? $platform : null,
            'platform_version' => $platformVersion !== '' ? $platformVersion : null,
            'model' => $model !== '' ? $model : null,
            'browser' => $browser !== '' ? $browser : null,
            'browser_version' => $browserVersion !== '' ? $browserVersion : null,
            'mobile' => $mobile,
            'screen' => $screen !== '' ? $screen : null,
            'brands_hint' => $chBrands !== '' ? $chBrands : null,
        ], static fn ($value) => $value !== null && $value !== '');

        return [
            'network' => $network,
            'client' => $client,
        ];
    }

    /**
     * Ubah string User-Agent mentah (+ Client Hints opsional) menjadi metadata perangkat dan browser yang terbaca manusia.
     *
     * @param  array<string, mixed>  $clientContext
     * @return array{device_type: string, os: string, browser: string, device_model: ?string, summary: string, raw: string}
     */
    public static function parse(?string $userAgent, array $clientContext = []): array
    {
        $raw = trim((string) $userAgent);
        $hasClientHints = ! empty($clientContext['browser']) || ! empty($clientContext['platform']) || ! empty($clientContext['model']);

        if ($raw === '' && ! $hasClientHints) {
            return [
                'device_type' => 'Tidak Diketahui',
                'os' => 'Tidak Diketahui',
                'browser' => 'Tidak Diketahui',
                'device_model' => null,
                'summary' => 'Perangkat Tidak Diketahui',
                'raw' => '',
            ];
        }

        $isBot = $raw !== '' && self::isBotOrCli($raw);
        $os = $isBot ? 'Layanan / CLI' : self::detectOs($raw, $clientContext);
        $browser = self::detectBrowser($raw, $isBot, $clientContext);
        $deviceModel = $isBot ? null : self::detectDeviceModel($raw, $clientContext);
        $deviceType = $isBot ? 'Bot/CLI' : self::detectDeviceType($raw, $os, $clientContext);

        $osWithModel = $os;
        if ($deviceModel !== null && $os !== 'Tidak Diketahui' && ! str_contains($os, $deviceModel)) {
            $osWithModel = "{$os} ({$deviceModel})";
        } elseif ($deviceModel !== null && $os === 'Tidak Diketahui') {
            $osWithModel = $deviceModel;
        }

        $summaryParts = array_values(array_filter([
            $browser !== 'Tidak Diketahui' ? $browser : null,
            $osWithModel !== 'Tidak Diketahui' && $osWithModel !== 'Layanan / CLI' ? $osWithModel : null,
        ]));

        $summary = $summaryParts !== []
            ? implode(' • ', $summaryParts)
            : ($isBot ? $browser : 'Browser Web');

        return [
            'device_type' => $deviceType,
            'os' => $os,
            'browser' => $browser,
            'device_model' => $deviceModel,
            'summary' => $summary,
            'raw' => $raw,
        ];
    }

    /**
     * Kategorikan scope jaringan dari alamat IP untuk memudahkan audit keamanan.
     */
    public static function networkLabel(?string $ip): string
    {
        $cleanIp = trim((string) $ip);
        if ($cleanIp === '') {
            return '-';
        }

        if ($cleanIp === '127.0.0.1' || $cleanIp === '::1') {
            return 'Localhost (Server Lokal)';
        }

        if (filter_var($cleanIp, FILTER_VALIDATE_IP) === false) {
            return 'Alamat IP Tidak Standar';
        }

        if (self::isPrivateOrLocalIp($cleanIp)) {
            return 'Jaringan Kantor / LAN';
        }

        return 'Jaringan Publik / Internet';
    }

    /**
     * Resolusi metadata koneksi & nama jaringan secara lengkap dan non-blocking.
     *
     * @param  array<string, mixed>|null  $properties
     * @return array<string, mixed>
     */
    public static function resolveNetworkInfo(?string $ip, ?array $properties = null): array
    {
        $cleanIp = trim((string) $ip);
        $label = self::networkLabel($cleanIp);
        $netProps = is_array($properties['network'] ?? null) ? $properties['network'] : [];

        $connectionType = isset($netProps['connection_type']) ? strtolower((string) $netProps['connection_type']) : null;
        $effectiveType = isset($netProps['effective_type']) ? strtolower((string) $netProps['effective_type']) : null;
        $downlinkMbps = isset($netProps['downlink_mbps']) && is_numeric($netProps['downlink_mbps'])
            ? (float) $netProps['downlink_mbps']
            : null;
        $rttMs = isset($netProps['rtt_ms']) && is_numeric($netProps['rtt_ms'])
            ? (int) $netProps['rtt_ms']
            : null;
        $host = isset($netProps['host']) ? (string) $netProps['host'] : null;
        $country = isset($netProps['country']) ? (string) $netProps['country'] : null;

        $connectionLabel = self::formatConnectionLabel($connectionType, $effectiveType);
        $subnet = self::extractSubnet($cleanIp);

        if ($cleanIp === '' || filter_var($cleanIp, FILTER_VALIDATE_IP) === false) {
            $category = $cleanIp === '' ? 'unknown' : 'invalid';
            $scopeName = $label;
        } elseif ($cleanIp === '127.0.0.1' || $cleanIp === '::1') {
            $category = 'localhost';
            $scopeName = $host && ! in_array(strtolower($host), ['127.0.0.1', 'localhost'], true)
                ? "Localhost ({$host})"
                : 'Localhost (Server Lokal)';
        } elseif (self::isCgnatIp($cleanIp)) {
            $category = 'lan';
            $scopeName = $subnet ? "Jaringan Operator / VPN ({$subnet})" : 'Jaringan Operator / VPN (CGNAT)';
        } elseif (self::isPrivateOrLocalIp($cleanIp)) {
            $category = 'lan';
            $scopeName = $subnet ? "Intranet Kantor / LAN ({$subnet})" : 'Jaringan Kantor / LAN';
        } else {
            $category = 'public';
            $scopeName = $country ? "Internet / Publik ({$country})" : 'Internet / Publik';
        }

        $networkName = $connectionLabel
            ? ($scopeName !== '-' ? "{$connectionLabel} • {$scopeName}" : $connectionLabel)
            : $scopeName;

        $shortBadge = match (true) {
            $connectionType === 'wifi' => 'Wi-Fi',
            $connectionType === 'ethernet' => 'Ethernet',
            $connectionType === 'cellular' => $effectiveType ? 'Seluler ' . strtoupper($effectiveType) : 'Seluler',
            $connectionType === 'bluetooth' => 'Tethering',
            $category === 'localhost' => 'Lokal',
            $category === 'lan' => 'LAN',
            $category === 'public' => 'Publik',
            default => '-',
        };

        return [
            'ip' => $cleanIp !== '' ? $cleanIp : '-',
            'name' => $networkName,
            'label' => $label,
            'short_badge' => $shortBadge,
            'category' => $category,
            'connection_type' => $connectionType,
            'connection_label' => $connectionLabel ?: 'Standar HTTP',
            'effective_type' => $effectiveType,
            'downlink_mbps' => $downlinkMbps,
            'rtt_ms' => $rttMs,
            'subnet' => $subnet,
            'host' => $host,
            'country' => $country,
        ];
    }

    protected static function formatConnectionLabel(?string $connectionType, ?string $effectiveType): ?string
    {
        $eff = $effectiveType ? strtoupper($effectiveType) : '';

        return match ($connectionType) {
            'wifi' => $eff !== '' ? "Wi-Fi ({$eff})" : 'Wi-Fi',
            'ethernet' => 'Kabel Ethernet / LAN',
            'cellular' => $eff !== '' ? "Jaringan Seluler ({$eff})" : 'Jaringan Seluler',
            'bluetooth' => 'Bluetooth Tethering',
            'wimax' => 'WiMAX',
            default => $eff !== '' ? "Broadband / Koneksi ({$eff})" : null,
        };
    }

    protected static function extractSubnet(string $ip): ?string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return null;
        }

        if ($ip === '127.0.0.1') {
            return '127.0.0.0/8';
        }

        $octets = explode('.', $ip);
        if (count($octets) !== 4) {
            return null;
        }

        return "{$octets[0]}.{$octets[1]}.{$octets[2]}.0/24";
    }

    protected static function isCgnatIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return false;
        }

        $long = ip2long($ip);
        if ($long === false) {
            return false;
        }

        return $long >= ip2long('100.64.0.0') && $long <= ip2long('100.127.255.255');
    }

    protected static function isPrivateOrLocalIp(string $ip): bool
    {
        if ($ip === '127.0.0.1' || $ip === '::1') {
            return true;
        }

        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) === false;
    }

    protected static function cleanHintString(?string $value, int $maxLength = 100): string
    {
        $clean = trim(str_replace(['"', "'", "\r", "\n"], '', (string) $value));
        $clean = preg_replace('/[\x00-\x1F\x7F]/u', '', $clean) ?? '';

        return mb_substr(trim($clean), 0, $maxLength);
    }

    protected static function isBotOrCli(string $ua): bool
    {
        return (bool) preg_match(
            '/(curl\/|wget\/|postmanruntime|guzzlehttp|symfony|phpunit|python-requests|bot\b|crawler|spider)/i',
            $ua
        );
    }

    protected static function detectOs(string $ua, array $clientContext = []): string
    {
        $hintPlatform = (string) ($clientContext['platform'] ?? '');
        $hintVersion = (string) ($clientContext['platform_version'] ?? '');
        $majorHint = (int) explode('.', $hintVersion)[0];

        if ($hintPlatform !== '') {
            if (stripos($hintPlatform, 'Windows') !== false) {
                if ($majorHint >= 13) {
                    return 'Windows 11';
                }
                if ($majorHint >= 1) {
                    return 'Windows 10';
                }
            }

            if (stripos($hintPlatform, 'Android') !== false) {
                return $hintVersion !== '' ? "Android {$hintVersion}" : 'Android';
            }

            if (stripos($hintPlatform, 'macOS') !== false && $hintVersion !== '') {
                return "macOS {$hintVersion}";
            }

            if (stripos($hintPlatform, 'Chrome OS') !== false || stripos($hintPlatform, 'CrOS') !== false) {
                return 'ChromeOS';
            }
        }

        if (preg_match('/Android(?:\s+([0-9]+(?:\.[0-9]+)?))?/i', $ua, $m)) {
            return 'Android' . (! empty($m[1]) ? ' ' . $m[1] : '');
        }

        if (str_contains($ua, 'iPhone') || str_contains($ua, 'iPod')) {
            if (preg_match('/OS\s+([0-9]+_[0-9]+(?:_[0-9]+)?)/i', $ua, $m)) {
                return 'iOS ' . str_replace('_', '.', $m[1]) . ' (iPhone)';
            }

            return 'iOS (iPhone)';
        }

        if (str_contains($ua, 'iPad')) {
            if (preg_match('/OS\s+([0-9]+_[0-9]+(?:_[0-9]+)?)/i', $ua, $m)) {
                return 'iPadOS ' . str_replace('_', '.', $m[1]);
            }

            return 'iPadOS';
        }

        $windowsMap = [
            'Windows NT 10.0' => 'Windows 10/11',
            'Windows NT 6.3' => 'Windows 8.1',
            'Windows NT 6.2' => 'Windows 8',
            'Windows NT 6.1' => 'Windows 7',
        ];
        foreach ($windowsMap as $needle => $label) {
            if (stripos($ua, $needle) !== false) {
                return $label;
            }
        }
        if (stripos($ua, 'Windows') !== false) {
            return 'Windows';
        }

        if (str_contains($ua, 'CrOS')) {
            return 'ChromeOS';
        }

        if (preg_match('/Mac OS X(?:\s+([0-9]+_[0-9]+(?:_[0-9]+)?))?/i', $ua, $m)) {
            return ! empty($m[1]) ? 'macOS ' . str_replace('_', '.', $m[1]) : 'macOS';
        }

        if (stripos($ua, 'Ubuntu') !== false) {
            return 'Ubuntu Linux';
        }

        if (stripos($ua, 'Linux') !== false) {
            return 'Linux';
        }

        return 'Tidak Diketahui';
    }

    protected static function detectBrowser(string $ua, bool $isBot, array $clientContext = []): string
    {
        if ($isBot) {
            if (preg_match('/(PostmanRuntime|curl|GuzzleHttp|Symfony|Wget|python-requests)\/?([0-9.]+)?/i', $ua, $m)) {
                return trim($m[1] . (! empty($m[2]) ? ' ' . $m[2] : ''));
            }

            return 'Klien Otomatis / Bot';
        }

        $hintBrowser = trim((string) ($clientContext['browser'] ?? ''));
        $hintVersion = trim((string) ($clientContext['browser_version'] ?? ''));
        $brandsHint = (string) ($clientContext['brands_hint'] ?? '');

        if ($hintBrowser !== '' && ! preg_match('/not[^a-z0-9]*a[^a-z0-9]*brand|^chromium$/i', $hintBrowser)) {
            $major = $hintVersion !== '' ? explode('.', $hintVersion)[0] : '';

            return $major !== '' && ! str_contains($hintBrowser, $major)
                ? "{$hintBrowser} {$major}"
                : $hintBrowser;
        }

        if ($brandsHint !== '' && preg_match('/(Brave|Microsoft Edge|Opera|Vivaldi|Samsung Internet|Google Chrome);v=([0-9]+)/i', $brandsHint, $bm)) {
            return "{$bm[1]} {$bm[2]}";
        }

        $rules = [
            '/(?:Edg|EdgA|EdgiOS|Edge)\/([0-9]+)/i' => 'Microsoft Edge',
            '/(?:OPR|Opera)\/([0-9]+)/i' => 'Opera',
            '/Vivaldi\/([0-9]+)/i' => 'Vivaldi',
            '/MiuiBrowser\/([0-9]+)/i' => 'Xiaomi Browser',
            '/HeyTapBrowser\/([0-9]+)/i' => 'OPPO Browser',
            '/HuaweiBrowser\/([0-9]+)/i' => 'Huawei Browser',
            '/VivoBrowser\/([0-9]+)/i' => 'Vivo Browser',
            '/DuckDuckGo\/([0-9]+)/i' => 'DuckDuckGo',
            '/SamsungBrowser\/([0-9]+)/i' => 'Samsung Internet',
            '/UCBrowser\/([0-9]+)/i' => 'UC Browser',
            '/(?:Firefox|FxiOS)\/([0-9]+)/i' => 'Mozilla Firefox',
            '/(?:Chrome|CriOS)\/([0-9]+)/i' => 'Google Chrome',
        ];

        foreach ($rules as $pattern => $name) {
            if (preg_match($pattern, $ua, $m)) {
                return "{$name} {$m[1]}";
            }
        }

        if (stripos($ua, 'Safari/') !== false && preg_match('/Version\/([0-9]+(?:\.[0-9]+)?)/i', $ua, $m)) {
            return "Apple Safari {$m[1]}";
        }

        if (stripos($ua, 'Mozilla/') !== false) {
            return 'Browser Web';
        }

        return 'Tidak Diketahui';
    }

    protected static function detectDeviceModel(string $ua, array $clientContext = []): ?string
    {
        $hintModel = trim((string) ($clientContext['model'] ?? ''));
        if ($hintModel !== '' && strtoupper($hintModel) !== 'K') {
            return $hintModel;
        }

        if (preg_match('/Android\s+[0-9.]+;\s*(?:[a-z]{2}-[a-z]{2};\s*)?([^;)]+?)(?:\s+Build\/|[;)])/i', $ua, $m)) {
            $candidate = trim($m[1]);
            $ignore = ['K', 'Mobile', 'Linux', 'Android', 'U', 'wv', 'arm64-v8a'];
            if ($candidate !== '' && ! in_array($candidate, $ignore, true) && strlen($candidate) <= 45) {
                return $candidate;
            }
        }

        if (str_contains($ua, 'iPhone')) {
            return 'iPhone';
        }

        if (str_contains($ua, 'iPad')) {
            return 'iPad';
        }

        return null;
    }

    protected static function detectDeviceType(string $ua, string $os, array $clientContext = []): string
    {
        if (
            str_contains($os, 'iPadOS')
            || stripos($ua, 'Tablet') !== false
            || (stripos($ua, 'Android') !== false && stripos($ua, 'Mobile') === false && ($clientContext['mobile'] ?? null) !== true)
        ) {
            return 'Tablet';
        }

        if (
            ($clientContext['mobile'] ?? null) === true
            || stripos($ua, 'Mobile') !== false
            || str_contains($os, 'iPhone')
            || str_contains($os, 'Android')
        ) {
            return 'Mobile';
        }

        if ($os !== 'Tidak Diketahui') {
            return 'Desktop';
        }

        return 'Tidak Diketahui';
    }
}
