/**
 * Kumpulkan metadata koneksi & Client Hints perangkat/browser secara ringan (non-blocking)
 * saat pengguna melakukan aksi autentikasi (Login / Log-out).
 */
export async function collectClientContext(timeoutMs = 80) {
    if (typeof window === 'undefined' || typeof navigator === 'undefined') {
        return {};
    }

    const network = {};
    const conn = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
    if (conn) {
        if (typeof conn.type === 'string' && conn.type) {
            network.type = conn.type;
        }
        if (typeof conn.effectiveType === 'string' && conn.effectiveType) {
            network.effective_type = conn.effectiveType;
        }
        if (typeof conn.downlink === 'number' && Number.isFinite(conn.downlink)) {
            network.downlink = conn.downlink;
        }
        if (typeof conn.rtt === 'number' && Number.isFinite(conn.rtt)) {
            network.rtt = conn.rtt;
        }
    }

    const client = {};
    if (window.screen?.width && window.screen?.height) {
        client.screen = `${window.screen.width}x${window.screen.height}`;
    }

    const pickPrimaryBrand = (brands) => {
        if (!Array.isArray(brands) || brands.length === 0) return null;
        const cleaned = brands.filter((b) => {
            if (!b || typeof b.brand !== 'string') return false;
            const name = b.brand.trim();
            if (!name) return false;
            if (/not[^a-z0-9]*a[^a-z0-9]*brand/i.test(name)) return false;
            return !/^chromium$/i.test(name);
        });

        return cleaned[0] || null;
    };

    const uad = navigator.userAgentData;
    if (uad) {
        if (typeof uad.mobile === 'boolean') {
            client.mobile = uad.mobile;
        }
        if (typeof uad.platform === 'string' && uad.platform) {
            client.platform = uad.platform;
        }

        const initialBrand = pickPrimaryBrand(uad.brands);
        if (initialBrand) {
            client.browser = initialBrand.brand;
            if (initialBrand.version) {
                client.browser_version = String(initialBrand.version);
            }
        }

        if (typeof uad.getHighEntropyValues === 'function') {
            try {
                const highEntropy = await Promise.race([
                    uad.getHighEntropyValues([
                        'platform',
                        'platformVersion',
                        'model',
                        'fullVersionList',
                    ]),
                    new Promise((resolve) => setTimeout(() => resolve(null), timeoutMs)),
                ]);

                if (highEntropy && typeof highEntropy === 'object') {
                    if (highEntropy.platform) client.platform = String(highEntropy.platform);
                    if (highEntropy.platformVersion) client.platform_version = String(highEntropy.platformVersion);
                    if (highEntropy.model && highEntropy.model !== 'K') {
                        client.model = String(highEntropy.model);
                    }
                    const fullBrand = pickPrimaryBrand(highEntropy.fullVersionList);
                    if (fullBrand) {
                        client.browser = fullBrand.brand;
                        if (fullBrand.version) {
                            client.browser_version = String(fullBrand.version);
                        }
                    }
                }
            } catch {
                // Abaikan jika browser memblokir high-entropy client hints
            }
        }
    }

    return {
        network,
        client,
    };
}
