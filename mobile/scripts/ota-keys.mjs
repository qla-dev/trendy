import { existsSync, mkdirSync, writeFileSync } from 'node:fs';
import { homedir } from 'node:os';
import { dirname, join } from 'node:path';
import certificates from '@expo/code-signing-certificates';

const keyFile = join(homedir(), '.enalog', 'ota-private.pem');
const publicFile = new URL('../ota-certificate.pem', import.meta.url);
if (existsSync(keyFile) || existsSync(publicFile)) {
  throw new Error('Signing identity already exists. Restore the matching private key from backup.');
}
const keyPair = certificates.generateKeyPair();
const certificate = certificates.generateSelfSignedCodeSigningCertificate({
  keyPair,
  commonName: 'eNalog OTA',
  validityNotBefore: new Date(Date.now() - 86400000),
  validityNotAfter: new Date(Date.now() + 10 * 365 * 86400000),
});
certificates.validateSelfSignedCertificate(certificate, keyPair);
mkdirSync(dirname(keyFile), { recursive: true, mode: 0o700 });
writeFileSync(keyFile, certificates.convertKeyPairToPEM(keyPair).privateKeyPEM, { flag: 'wx', mode: 0o600 });
writeFileSync(publicFile, certificates.convertCertificateToCertificatePEM(certificate).replaceAll('\r\n', '\n'), { flag: 'wx' });
console.log('Created the public OTA certificate. Back up ~/.enalog/ota-private.pem securely.');
