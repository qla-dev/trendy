# eNalog OTA

The installed app checks `https://enalog.app/api/ota/manifest` at startup and loads the last usable bundle immediately. A compatible update downloads in the background for the next cold start. The [Expo Updates v1](https://docs.expo.dev/technical-specs/expo-updates-1/) endpoint returns HTTP 204 when there is no matching update or the device already has it.

| EAS build profile | OTA channel |
| --- | --- |
| `development`, `simulator` | Disabled |
| `preview`, `custom-staging` | `staging` |
| `production` | `production` |

Both channels use the production eNalog API. Install one new native build per channel to adopt this URL and certificate. For a native dependency, permission, signing certificate or other incompatible change, bump the app version or the revision in `mobile/ota.config.js` and distribute a new build. Keep the public certificate in `mobile/ota-certificate.pem` available to Laravel.

## Publish an update

1. Use the source and native dependencies that match the installed build. From `mobile`, run `npm ci` and `npm run ota:staging`. The exporter ignores local dotenv files. Supply any required public app configuration from the matching build environment.
2. The script signs iOS and Android manifests locally. Review and commit `ota/releases` and the referenced `ota/assets` together, then push and deploy the backend. Existing files may still be in use. Keep them available for ongoing downloads.
3. Launch an internal build, let it download, fully quit and reopen. After testing, run `npm run ota:production` from the same source and deploy the newly generated release as in step 2.
4. To roll back, repackage the last working compatible source with a fresh timestamp. Removing a release file stops future downloads. Clients that have already applied it need the new release.

Keep a secure backup of `~/.enalog/ota-private.pem` outside the repository and server. To use another signing location, set `ENALOG_OTA_PRIVATE_KEY`. The `ota:keys` command is for initial setup only. Losing the key requires new builds with a new [signing certificate](https://docs.expo.dev/eas-update/code-signing/).

For a local dry run, set `ENALOG_OTA_OUTPUT_DIR` to an empty directory outside `ota` before exporting. No command here uploads anything automatically.
