import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createHash, generateKeyPairSync, verify, X509Certificate } from 'node:crypto';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { basename, dirname, join, resolve } from 'node:path';
import otaConfig from '../ota.config.js';
import { packageUpdate } from '../scripts/package-update.mjs';

const load = name => JSON.parse(readFileSync(new URL('../' + name, import.meta.url), 'utf8'));
const { build } = load('eas.json');
const { version } = load('app.json').expo;

test('production and internal builds use distinct self-hosted update runtimes', () => {
  assert.equal(build['custom-staging'].extends, 'preview');
  assert.equal(otaConfig(version, build.simulator.env.ENALOG_OTA_CHANNEL).updates.enabled, false);
  assert.equal(otaConfig(version, build.development.env.ENALOG_OTA_CHANNEL).updates.enabled, false);
  assert.throws(() => otaConfig(version, 'unknown'), /ENALOG_OTA_CHANNEL/);
  for (const [profile, channel] of [[build.production, 'production'], [build.preview, 'staging']]) {
    const { updates, runtimeVersion } = otaConfig(version, profile.env.ENALOG_OTA_CHANNEL);
    assert.equal(profile.env.EXPO_PUBLIC_API_BACKEND, 'production');
    assert.equal(profile.channel, undefined);
    assert.ok(runtimeVersion.startsWith('enalog-' + version + '-selfhost-' + channel + '.'));
    assert.equal(updates.requestHeaders['x-enalog-ota-channel'], channel);
    assert.equal(updates.url, 'https://enalog.app/api/ota/manifest');
    assert.equal(updates.checkAutomatically, 'ON_LOAD');
    assert.equal(updates.fallbackToCacheTimeout, 0);
    assert.deepEqual(updates.codeSigningMetadata, { keyid: 'root', alg: 'rsa-v1_5-sha256' });
    const pem = readFileSync(new URL('../' + updates.codeSigningCertificate, import.meta.url), 'utf8');
    assert.ok(!pem.includes('PRIVATE KEY'));
    const certificate = new X509Certificate(pem);
    assert.ok(certificate.verify(certificate.publicKey));
    assert.equal(certificate.publicKey.asymmetricKeyType, 'rsa');
  }
});

test('packaging validates both exports before writing and signs the exact manifest bytes', t => {
  const temp = resolve(tmpdir());
  const dist = mkdtempSync(join(temp, 'enalog-ota-test-'));
  t.after(() => {
    if (dirname(dist) === temp && basename(dist).startsWith('enalog-ota-test-')) {
      rmSync(dist, { recursive: true, force: true });
    }
  });
  const output = join(dist, 'output');
  const channel = 'staging';
  const client = { ...load('app.json').expo, ...otaConfig(version, channel) };
  const { privateKey, publicKey } = generateKeyPairSync('rsa', { modulusLength: 2048 });
  const certificate = {
    checkPrivateKey: key => key === privateKey,
    validFrom: '2020-01-01',
    validTo: '2099-01-01',
  };
  const types = { hbc: 'application/javascript', png: 'image/png' };
  const options = { dist, output, channel, client, privateKey, certificate, types };
  const fileMetadata = {};
  const path = 'assets/' + 'a'.repeat(32);
  mkdirSync(join(dist, 'assets'));
  writeFileSync(join(dist, path), 'shared asset');
  for (const platform of ['android', 'ios']) {
    const bundle = '_expo/static/js/' + platform + '/entry-1234.hbc';
    fileMetadata[platform] = { bundle, assets: [{ path, ext: 'png' }] };
    mkdirSync(dirname(join(dist, bundle)), { recursive: true });
    writeFileSync(join(dist, bundle), platform);
  }
  const metadata = join(dist, 'metadata.json');
  fileMetadata.ios.assets[0].ext = 'unsupported';
  writeFileSync(metadata, JSON.stringify({ fileMetadata }));
  assert.throws(() => packageUpdate(options), /asset type/);
  assert.equal(existsSync(output), false);
  fileMetadata.ios.assets[0].ext = 'png';
  writeFileSync(metadata, JSON.stringify({ fileMetadata }));
  assert.throws(() => packageUpdate({ ...options, channel: 'production' }), /channel/);
  assert.throws(() => packageUpdate({ ...options, privateKey: null }), /identity/);
  const releases = packageUpdate(options);
  assert.equal(releases.length, 2);
  for (const { platform, manifest, signature } of releases) {
    const saved = join(output, 'releases', client.runtimeVersion, platform + '.json');
    assert.deepEqual(JSON.parse(readFileSync(saved, 'utf8')), { manifest, signature });
    assert.ok(verify('sha256', Buffer.from(manifest), publicKey, Buffer.from(signature, 'base64')));
    const parsed = JSON.parse(manifest);
    assert.deepEqual(parsed.metadata, { channel, platform });
    for (const asset of [parsed.launchAsset, ...parsed.assets]) {
      assert.ok(asset.url.startsWith('https://enalog.app/api/ota/assets/'));
      const bytes = readFileSync(join(output, 'assets', basename(asset.url)));
      assert.equal(createHash('sha256').update(bytes).digest('base64url'), asset.hash);
    }
  }
});
