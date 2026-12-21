// Increment this revision when native code changes without an app version bump.
const revision = 1;

module.exports = function otaConfig(version, channel = 'production') {
  if (channel === 'off') return { updates: { enabled: false } };
  if (!['staging', 'production'].includes(channel)) throw new Error('Unknown ENALOG_OTA_CHANNEL');
  return {
    runtimeVersion: `enalog-${version}-selfhost-${channel}.${revision}`,
    updates: {
      enabled: true,
      url: 'https://enalog.app/api/ota/manifest',
      requestHeaders: { 'x-enalog-ota-channel': channel },
      checkAutomatically: 'ON_LOAD',
      fallbackToCacheTimeout: 0,
      codeSigningCertificate: './ota-certificate.pem',
      codeSigningMetadata: { keyid: 'root', alg: 'rsa-v1_5-sha256' },
    },
  };
};
