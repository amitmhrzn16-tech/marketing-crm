# Mobile app (Android APK)

The CRM ships as an Android app by wrapping the existing React SPA in a
[Capacitor](https://capacitorjs.com) WebView shell. The app loads its UI from
assets bundled inside the APK and talks to the deployed Laravel API over HTTPS.

- **App id:** `com.packrs.crm`
- **App name:** Packrs CRM
- **API base baked into the build:** `https://marketing.packrscourier.com.np/api`
  (override with the `VITE_API_URL` env var at build time)

## Prerequisites

- Node + npm (already used for the web frontend)
- JDK 17 (`/usr/libexec/java_home -v 17`)
- Android SDK with platform `android-35` and build-tools `35.0.0`
  (installed at `/opt/homebrew/share/android-commandlinetools`;
  pinned for Gradle in `android/local.properties`)

## Build a debug APK

```bash
npm run apk
```

That runs three steps (see `package.json`):

1. `build:mobile` — `vite build --mode mobile` → outputs to `dist-mobile/`
   with a relative asset base and the deployed API URL baked in.
2. `cap sync android` — copies `dist-mobile/` into the native project and
   updates plugins.
3. `./gradlew assembleDebug` — compiles the APK.

Output: `android/app/build/outputs/apk/debug/app-debug.apk`

Copy it to a phone and install (enable "Install unknown apps" for the file
manager). The debug APK is signed with the Android debug keystore.

### Point the app at a different backend

```bash
VITE_API_URL=https://staging.example.com/api npm run apk
```

## Release build (signed, for Play Store / distribution)

Signing is already wired up. `android/app/build.gradle` reads
`android/keystore.properties` and signs the `release` build type with it.

```bash
npm run cap:sync && cd android && ./gradlew assembleRelease   # signed APK
# or, for the Play Store:
./gradlew bundleRelease                                        # signed AAB
```

Outputs:
- `android/app/build/outputs/apk/release/app-release.apk`
- `android/app/build/outputs/bundle/release/app-release.aab`

### ⚠️ Back up the keystore — this is critical

Two files were generated and are **git-ignored** (never committed):
- `android/packrs-crm-release.keystore` — the signing key
- `android/keystore.properties` — its passwords (storePassword / keyPassword,
  alias `packrs`)

**Copy both to secure, offsite storage (password manager / encrypted backup).**
Once the app is published, every future update MUST be signed with this exact
keystore. If it's lost there is no recovery — you can't update the listing and
must publish a brand-new app. (Google Play App Signing can mitigate this if you
enrol when first publishing.)

To regenerate from scratch (only safe **before** first publish):
```bash
cd android
keytool -genkeypair -v -keystore packrs-crm-release.keystore \
  -alias packrs -keyalg RSA -keysize 2048 -validity 10000
# then update the passwords in android/keystore.properties
```

## Open in Android Studio (for icons, emulator, debugging)

```bash
npm run cap:sync
npx cap open android
```

## Notes

- The web build (`npm run build`) is unchanged — it still outputs to
  `public/build/` for Laravel to serve. Only `--mode mobile` changes the base
  path and API URL.
- App icon / splash: generated from source art in `assets/` (the Packrs cube
  mark for the adaptive icon, the full wordmark on brand navy `#0f172a` for the
  splash). To regenerate after editing those sources:
  ```bash
  npx @capacitor/assets generate --android \
    --iconBackgroundColor '#0f172a' --iconBackgroundColorDark '#0f172a' \
    --splashBackgroundColor '#0f172a' --splashBackgroundColorDark '#0f172a'
  ```
- The mobile UI is fully responsive (collapsible drawer nav, horizontally
  scrollable tables, stacked stat grids, full-width dialogs, safe-area insets).
