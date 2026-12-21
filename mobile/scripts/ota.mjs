import { execFileSync } from 'node:child_process';
import { createPrivateKey, X509Certificate } from 'node:crypto';
import { cpSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { homedir, tmpdir } from 'node:os';
import { basename, dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { packageUpdate } from './package-update.mjs';

const root = fileURLToPath(new URL('../', import.meta.url));
const server = resolve(root, '../ota');
const output = resolve(process.env.ENALOG_OTA_OUTPUT_DIR || server);
const types = JSON.parse(readFileSync(join(server, 'content-types.json'), 'utf8'));
const channel = process.argv[2];
if (!['staging', 'production'].includes(channel)) throw new Error('Select staging or production.');
const keyPath = process.env.ENALOG_OTA_PRIVATE_KEY || join(homedir(), '.enalog', 'ota-private.pem');
const privateKey = createPrivateKey(readFileSync(keyPath));
const certificate = new X509Certificate(readFileSync(join(root, 'ota-certificate.pem')));
if (!certificate.checkPrivateKey(privateKey)) {
  throw new Error('The signing identity must match the eNalog OTA certificate.');
}
const env = {
  ...process.env, NODE_ENV: 'production', EXPO_NO_DOTENV: '1', ENALOG_OTA_CHANNEL: channel,
  EXPO_PUBLIC_API_BACKEND: 'production', EXPO_PUBLIC_PREVIEW: '0',
};
delete env.EXPO_PUBLIC_API_URL;
delete env.ENALOG_OTA_PRIVATE_KEY;
const cli = join(root, 'node_modules/expo/bin/cli');
const client = JSON.parse(execFileSync(process.execPath, [cli, 'config', '--type', 'public', '--json'],
  { cwd: root, env, encoding: 'utf8' }));
const temp = resolve(tmpdir());
const work = mkdtempSync(join(temp, 'enalog-ota-'));
const dist = join(work, 'dist');
env.TMP = env.TEMP = env.TMPDIR = work;
try {
  // Run one Hermes compiler at a time on memory-constrained release machines.
  const fileMetadata = {};
  for (const platform of ['ios', 'android']) {
    const dir = join(work, platform);
    execFileSync(process.execPath, [cli, 'export', '--platform', platform,
      '--max-workers', '1', '--output-dir', dir], { cwd: root, env, stdio: 'inherit' });
    fileMetadata[platform] = JSON.parse(readFileSync(join(dir, 'metadata.json'), 'utf8')).fileMetadata[platform];
    cpSync(dir, dist, { recursive: true });
  }
  writeFileSync(join(dist, 'metadata.json'), JSON.stringify({ fileMetadata }));
  const releases = packageUpdate({ dist, output, channel, client, privateKey, certificate, types });
  for (const { platform, manifest } of releases) {
    console.log(channel, platform, client.runtimeVersion, JSON.parse(manifest).id);
  }
  console.log('Prepared signed files in', output, 'for the next backend deployment.');
} finally {
  if (dirname(work) === temp && basename(work).startsWith('enalog-ota-')) {
    rmSync(work, { recursive: true, force: true, maxRetries: 3 });
  }
}
