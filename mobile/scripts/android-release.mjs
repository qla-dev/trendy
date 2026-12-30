// Builds the signed production bundle for Google Play: npm run android:release
import { execFileSync } from 'node:child_process';
import { copyFileSync, existsSync, mkdirSync, readFileSync } from 'node:fs';
import { homedir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../', import.meta.url));
const windows = process.platform === 'win32';
const signing = process.env.ENALOG_ANDROID_SIGNING || join(homedir(), '.enalog', 'android-upload.properties');
if (!existsSync(signing)) throw new Error('Nema ključa za potpisivanje. Prvo pokreni: npm run android:keystore');
const env = {
  ...process.env, NODE_ENV: 'production', EXPO_NO_DOTENV: '1', ENALOG_OTA_CHANNEL: 'production',
  EXPO_PUBLIC_API_BACKEND: 'production', EXPO_PUBLIC_PREVIEW: '0',
};
delete env.EXPO_PUBLIC_API_URL;
const run = (command, args, cwd) => execFileSync(command, args,
  { cwd, env, stdio: 'inherit', shell: windows && command.endsWith('.bat') });

run(process.execPath, ['node_modules/expo/bin/cli', 'prebuild', '--platform', 'android', '--clean', '--no-install'], root);
run(windows ? '.\\gradlew.bat' : './gradlew',
  [':app:bundleRelease', '-PreactNativeArchitectures=armeabi-v7a,arm64-v8a,x86_64', ...process.argv.slice(2)], join(root, 'android'));

const { version, android: { versionCode } } = JSON.parse(readFileSync(join(root, 'app.json'), 'utf8')).expo;
mkdirSync(join(root, 'dist'), { recursive: true });
const target = join(root, 'dist', `enalog-${version}-${versionCode}.aab`);
copyFileSync(join(root, 'android/app/build/outputs/bundle/release/app-release.aab'), target);
console.log(`Gotovo: ${target}`);
