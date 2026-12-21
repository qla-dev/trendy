import { createHash, randomUUID, sign } from 'node:crypto';
import { mkdirSync, readFileSync, renameSync, writeFileSync } from 'node:fs';
import { basename, dirname, join } from 'node:path';
import otaConfig from '../ota.config.js';

function storeFile(path, bytes) {
  mkdirSync(dirname(path), { recursive: true });
  const temp = path + '.' + randomUUID() + '.tmp';
  writeFileSync(temp, bytes, { flag: 'wx' });
  renameSync(temp, path);
}

export function packageUpdate({ dist, output, channel, client, privateKey, certificate, types }) {
  const { runtimeVersion, updates } = otaConfig(client.version, channel);
  if (client.slug !== 'enalog' || client.ios?.bundleIdentifier !== 'enalog.qla.dev'
      || client.android?.package !== 'enalog.qla.dev' || !runtimeVersion
      || client.runtimeVersion !== runtimeVersion || client.updates.url !== updates.url
      || client.updates.requestHeaders['x-enalog-ota-channel'] !== channel) {
    throw new Error('The export does not match the requested channel and runtime.');
  }
  if (!certificate.checkPrivateKey(privateKey) || Date.parse(certificate.validTo) <= Date.now()
      || Date.parse(certificate.validFrom) > Date.now()) throw new Error('Invalid OTA signing identity.');
  const { fileMetadata } = JSON.parse(readFileSync(join(dist, 'metadata.json'), 'utf8'));
  const assetBase = new URL('assets/', updates.url);
  const createdAt = new Date().toISOString();
  const files = new Map();

  function asset(path, ext, launch = false) {
    const relative = path.replaceAll('\\', '/');
    if (!Object.hasOwn(types, ext)) throw new Error('Unknown Expo asset type: ' + ext);
    if (!relative.match(launch
      ? /^_expo\/static\/js\/(ios|android)\/entry-[a-f0-9]+\.hbc$/
      : /^assets\/[a-f0-9]{32}$/)) throw new Error('Unexpected Expo asset: ' + relative);
    const bytes = readFileSync(join(dist, relative));
    if (!bytes.length) throw new Error('Empty Expo asset: ' + relative);
    const hash = createHash('sha256').update(bytes).digest('base64url');
    const filename = hash + '.' + ext;
    files.set(filename, bytes);
    return {
      hash, key: launch ? 'bundle-' + hash : basename(relative),
      contentType: types[ext], url: new URL(filename, assetBase).href,
      ...(!launch && { fileExtension: '.' + ext }),
    };
  }

  const releases = ['android', 'ios'].map(platform => {
    const { bundle, assets } = fileMetadata[platform];
    if (!bundle.replaceAll('\\', '/').startsWith('_expo/static/js/' + platform + '/')) {
      throw new Error('Unexpected bundle platform');
    }
    const manifest = JSON.stringify({
      id: randomUUID(), createdAt, runtimeVersion,
      launchAsset: asset(bundle, 'hbc', true),
      assets: assets.map(({ path, ext }) => asset(path, ext)),
      metadata: { channel, platform },
      extra: { expoClient: client, eas: client.extra.eas },
    });
    const signature = sign('sha256', Buffer.from(manifest), privateKey).toString('base64');
    return { platform, manifest, signature };
  });

  // Only publish manifests after the two complete exports and all assets are ready.
  for (const [filename, bytes] of files) storeFile(join(output, 'assets', filename), bytes);
  for (const { platform, ...release } of releases) {
    storeFile(join(output, 'releases', runtimeVersion, platform + '.json'), JSON.stringify(release) + '\n');
  }
  return releases;
}
