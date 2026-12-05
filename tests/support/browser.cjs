async function baselineBrowserUrl(expectedOrigin = process.env.STRYKE_BASELINE_URL) {
    const origin = process.env.STRYKE_BASELINE_URL || '';
    const key = process.env.STRYKE_BASELINE_HTTP_KEY || '';
    if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(origin) || expectedOrigin !== origin || !/^[a-f0-9]{32}$/.test(key)) {
        throw new Error('BaselineBlocked: browser target is not an isolated test server.');
    }
    const response = await fetch(origin + '/__baseline', { redirect: 'error', signal: AbortSignal.timeout(3000) });
    if (!response.ok || await response.text() !== key) {
        throw new Error('BaselineBlocked: browser target did not identify itself.');
    }
    return origin;
}

module.exports = { baselineBrowserUrl };
