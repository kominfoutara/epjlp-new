<?php

namespace Tests\Unit;

use App\Support\UserAgentParser;
use PHPUnit\Framework\TestCase;

class UserAgentParserTest extends TestCase
{
    public function test_parses_windows_chrome_user_agent_from_screenshot(): void
    {
        $ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36';
        $parsed = UserAgentParser::parse($ua);

        $this->assertSame('Desktop', $parsed['device_type']);
        $this->assertSame('Windows 10/11', $parsed['os']);
        $this->assertSame('Google Chrome 152', $parsed['browser']);
        $this->assertSame('Google Chrome 152 • Windows 10/11', $parsed['summary']);
        $this->assertSame($ua, $parsed['raw']);
    }

    public function test_parses_edge_android_iphone_ipad_and_bots_accurately(): void
    {
        $edge = UserAgentParser::parse('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0');
        $this->assertSame('Desktop', $edge['device_type']);
        $this->assertSame('Microsoft Edge 131', $edge['browser']);

        $androidMobile = UserAgentParser::parse('Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36');
        $this->assertSame('Mobile', $androidMobile['device_type']);
        $this->assertSame('Android 14', $androidMobile['os']);
        $this->assertSame('Google Chrome 130', $androidMobile['browser']);

        $iphone = UserAgentParser::parse('Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Mobile/15E148 Safari/604.1');
        $this->assertSame('Mobile', $iphone['device_type']);
        $this->assertSame('iOS 17.4 (iPhone)', $iphone['os']);
        $this->assertSame('Apple Safari 17.4', $iphone['browser']);

        $ipad = UserAgentParser::parse('Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1');
        $this->assertSame('Tablet', $ipad['device_type']);
        $this->assertSame('iPadOS 17.0', $ipad['os']);

        $cli = UserAgentParser::parse('curl/8.4.0');
        $this->assertSame('Bot/CLI', $cli['device_type']);
        $this->assertSame('curl 8.4.0', $cli['browser']);
    }

    public function test_classifies_network_ip_labels(): void
    {
        $this->assertSame('Localhost (Server Lokal)', UserAgentParser::networkLabel('127.0.0.1'));
        $this->assertSame('Jaringan Kantor / LAN', UserAgentParser::networkLabel('10.130.56.7'));
        $this->assertSame('Jaringan Publik / Internet', UserAgentParser::networkLabel('8.8.8.8'));
        $this->assertSame('-', UserAgentParser::networkLabel(null));
    }

    public function test_parses_client_hints_for_windows_11_and_android_model_and_custom_browsers(): void
    {
        $ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
        $win11 = UserAgentParser::parse($ua, [
            'platform' => 'Windows',
            'platform_version' => '15.0.0',
            'browser' => 'Google Chrome',
            'browser_version' => '131.0.6778.86',
        ]);
        $this->assertSame('Windows 11', $win11['os']);
        $this->assertSame('Google Chrome 131', $win11['browser']);
        $this->assertSame('Google Chrome 131 • Windows 11', $win11['summary']);

        $androidReduced = UserAgentParser::parse(
            'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36',
            [
                'platform' => 'Android',
                'platform_version' => '14.0.0',
                'model' => 'SM-S918B',
                'mobile' => true,
            ]
        );
        $this->assertSame('Mobile', $androidReduced['device_type']);
        $this->assertSame('Android 14.0.0', $androidReduced['os']);
        $this->assertSame('SM-S918B', $androidReduced['device_model']);
        $this->assertStringContainsString('SM-S918B', $androidReduced['summary']);

        $xiaomi = UserAgentParser::parse('Mozilla/5.0 (Linux; U; Android 13; id-id; 22101316G Build/TP1A) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/112.0.0.0 Mobile Safari/537.36 XiaoMi/MiuiBrowser/13.40.2-gn');
        $this->assertSame('Xiaomi Browser 13', $xiaomi['browser']);
        $this->assertSame('22101316G', $xiaomi['device_model']);
    }

    public function test_resolves_detailed_network_name_and_connection_metadata(): void
    {
        $wifiLan = UserAgentParser::resolveNetworkInfo('192.168.10.25', [
            'network' => [
                'connection_type' => 'wifi',
                'effective_type' => '4g',
                'downlink_mbps' => 42.5,
                'rtt_ms' => 18,
            ],
        ]);
        $this->assertSame('Wi-Fi', $wifiLan['short_badge']);
        $this->assertSame('Wi-Fi (4G) • Intranet Kantor / LAN (192.168.10.0/24)', $wifiLan['name']);
        $this->assertSame('192.168.10.0/24', $wifiLan['subnet']);

        $cellularPublic = UserAgentParser::resolveNetworkInfo('114.124.130.5', [
            'network' => [
                'connection_type' => 'cellular',
                'effective_type' => '4g',
                'country' => 'ID',
            ],
        ]);
        $this->assertSame('Seluler 4G', $cellularPublic['short_badge']);
        $this->assertSame('Jaringan Seluler (4G) • Internet / Publik (ID)', $cellularPublic['name']);

        $localhostHost = UserAgentParser::resolveNetworkInfo('127.0.0.1', [
            'network' => [
                'connection_type' => 'ethernet',
                'host' => 'epjlp-new-system.test',
            ],
        ]);
        $this->assertSame('Ethernet', $localhostHost['short_badge']);
        $this->assertSame('Kabel Ethernet / LAN • Localhost (epjlp-new-system.test)', $localhostHost['name']);
    }

    public function test_ignores_chromium_grease_brand_like_not_a_brand_and_resolves_real_browser(): void
    {
        $uaChromeAndroid = 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36';
        $parsed = UserAgentParser::parse($uaChromeAndroid, [
            'browser' => 'Not-A.Brand',
            'browser_version' => '99',
            'platform' => 'Android',
            'platform_version' => '14.0.0',
            'model' => 'CPH2773',
            'mobile' => true,
        ]);

        $this->assertSame('Google Chrome 130', $parsed['browser']);
        $this->assertSame('Android 14.0.0', $parsed['os']);
        $this->assertSame('Mobile', $parsed['device_type']);
        $this->assertSame('CPH2773', $parsed['device_model']);

        $uaOppoAndroid = 'Mozilla/5.0 (Linux; Android 14; CPH2773) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Mobile Safari/537.36 HeyTapBrowser/45.10.2.1';
        $parsedOppo = UserAgentParser::parse($uaOppoAndroid, [
            'browser' => 'Not;A=Brand',
            'browser_version' => '24',
            'platform' => 'Android',
            'platform_version' => '14.0.0',
            'model' => 'CPH2773',
            'mobile' => true,
        ]);

        $this->assertSame('OPPO Browser 45', $parsedOppo['browser']);
    }
}
