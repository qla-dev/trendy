const fs = require('fs');
const path = require('path');
const { withDangerousMod, withGradleProperties, withProjectBuildGradle } = require('expo/config-plugins');

// Local Android builds on Windows: the C++ libraries (Worklets, Reanimated codegen, Nitro) produce
// object paths past 260 characters. The default CMake 3.22.1 ships ninja 1.10, which cannot handle
// those; CMake 3.31.6 ships ninja 1.12, which is long-path aware (with LongPathsEnabled=1 in
// Windows). Each library's CMake staging folder also moves to C:/en to keep paths short.
// Only applies on Windows, so EAS and macOS/Linux builds are unchanged.
//
// The app module itself is configured before this block runs, so it picks CMake 3.31.6 from
// android/local.properties instead: cmake.dir=C\:\\Users\\<you>\\Android\\Sdk\\cmake\\3.31.6
const MARKER = '// windows-short-cxx-path';

const BLOCK = `
${MARKER}
if (System.getProperty('os.name').toLowerCase().contains('windows')) {
  subprojects { sub ->
    sub.plugins.withId('com.android.library') {
      sub.android.externalNativeBuild.cmake.version = '3.31.6'
      sub.android.externalNativeBuild.cmake.buildStagingDirectory = new File("C:/en/\${sub.name}")
    }
  }
}
`;

// R8 on the release build runs out of the default 2 GB Gradle heap.
const JVM_ARGS = '-Xmx4g -XX:MaxMetaspaceSize=1g';

const withShortCxxPath = config =>
  withProjectBuildGradle(config, mod => {
    const contents = mod.modResults.contents;
    const start = contents.indexOf(MARKER);
    mod.modResults.contents = (start === -1 ? contents : contents.slice(0, start).trimEnd() + '\n') + BLOCK;
    return mod;
  });

const withGradleHeap = config =>
  withGradleProperties(config, mod => {
    const entry = mod.modResults.find(item => item.type === 'property' && item.key === 'org.gradle.jvmargs');
    if (entry) entry.value = JVM_ARGS;
    else mod.modResults.push({ type: 'property', key: 'org.gradle.jvmargs', value: JVM_ARGS });
    return mod;
  });

// The app module reads its CMake from local.properties (see above). Written only on Windows,
// only when the SDK location is known and CMake 3.31.6 is installed in it.
const withLocalCmakeDir = config =>
  withDangerousMod(config, [
    'android',
    async mod => {
      const sdk = process.env.ANDROID_HOME || process.env.ANDROID_SDK_ROOT;
      if (process.platform !== 'win32' || !sdk) return mod;
      const cmake = path.join(sdk, 'cmake', '3.31.6');
      if (!fs.existsSync(cmake)) return mod;
      const escape = p => p.replace(/\\/g, '\\\\').replace(/:/g, '\\:');
      const file = path.join(mod.modRequest.platformProjectRoot, 'local.properties');
      const lines = (fs.existsSync(file) ? fs.readFileSync(file, 'utf8').split(/\r?\n/) : [])
        .filter(line => line && !line.startsWith('sdk.dir=') && !line.startsWith('cmake.dir='));
      lines.push(`sdk.dir=${escape(sdk)}`, `cmake.dir=${escape(cmake)}`);
      fs.writeFileSync(file, lines.join('\n') + '\n');
      return mod;
    },
  ]);

module.exports = config => withLocalCmakeDir(withGradleHeap(withShortCxxPath(config)));
