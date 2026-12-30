// Creates the Play upload key once, outside the repository. Passwords are never printed.
import { execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { existsSync, mkdirSync, writeFileSync } from 'node:fs';
import { homedir } from 'node:os';
import { join } from 'node:path';

const dir = join(homedir(), '.enalog');
const store = join(dir, 'android-upload.jks');
const properties = join(dir, 'android-upload.properties');
if (existsSync(store) || existsSync(properties)) {
  console.error(`Ključ već postoji u ${dir}. Ne pravi se novi.`);
  process.exit(1);
}
mkdirSync(dir, { recursive: true, mode: 0o700 });
const password = randomBytes(24).toString('hex');
execFileSync('keytool', ['-genkeypair', '-keystore', store, '-storetype', 'PKCS12', '-alias', 'upload',
  '-keyalg', 'RSA', '-keysize', '4096', '-validity', '10950', '-dname', 'CN=eNalog, O=qla.dev, C=BA',
  '-storepass:env', 'ENALOG_KEY_PASSWORD', '-keypass:env', 'ENALOG_KEY_PASSWORD'],
{ env: { ...process.env, ENALOG_KEY_PASSWORD: password }, stdio: ['ignore', 'ignore', 'inherit'] });
writeFileSync(properties, [
  `storeFile=${store.replaceAll('\\', '/')}`, `storePassword=${password}`,
  'keyAlias=upload', `keyPassword=${password}`, '',
].join('\n'), { mode: 0o600 });
console.log(`Napravljeni ${store} i ${properties}. Sačuvaj sigurnosnu kopiju oba fajla.`);
