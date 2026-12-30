const { withAppBuildGradle } = require('expo/config-plugins');

// Signs local release builds with the Play upload key. The keystore and its passwords stay in
// ~/.enalog (see scripts/android-keystore.mjs), never in the repository. Without that file the
// generated project keeps its default signing, which EAS replaces with its own credentials.
const loader = `
def enalogSigningFile = new File(System.getenv('ENALOG_ANDROID_SIGNING') ?: "\${System.getProperty('user.home')}/.enalog/android-upload.properties")
def enalogSigning = new Properties()
if (enalogSigningFile.exists()) {
    enalogSigningFile.withInputStream { enalogSigning.load(it) }
}

android {`;

const signingConfig = `signingConfigs {
        if (enalogSigningFile.exists()) {
            enalogUpload {
                storeFile file(enalogSigning['storeFile'])
                storePassword enalogSigning['storePassword']
                keyAlias enalogSigning['keyAlias']
                keyPassword enalogSigning['keyPassword']
            }
        }`;

function replaceOnce(source, pattern, value) {
  if (!pattern.test(source)) throw new Error(`with-release-signing: ${pattern} nije pronađen u build.gradle.`);
  return source.replace(pattern, () => value);
}

module.exports = config => withAppBuildGradle(config, result => {
  let gradle = result.modResults.contents;
  if (gradle.includes('enalogSigningFile')) return result;
  gradle = replaceOnce(gradle, /\nandroid \{/, loader);
  gradle = replaceOnce(gradle, /signingConfigs \{/, signingConfig);
  gradle = gradle.replace(/(buildTypes \{[\s\S]*?\n {8}release \{[\s\S]*?)signingConfig signingConfigs\.debug/,
    '$1signingConfig enalogSigningFile.exists() ? signingConfigs.enalogUpload : signingConfigs.debug');
  if (!gradle.includes('signingConfigs.enalogUpload :')) {
    throw new Error('with-release-signing: release signingConfig nije pronađen u build.gradle.');
  }
  result.modResults.contents = gradle;
  return result;
});
