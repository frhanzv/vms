# VMS GXO Kiosk v1

Android visitor-management kiosk source. The `app` module contains the GXO kiosk UI, registration and optional invitation/card flows, device approval, offline registration sync, and shared error dialogs. This branch does not include the Guard app or web backend.

## Local setup

1. Open this project in Android Studio with Android SDK 35 and the bundled JDK. The Gradle wrapper is included.
2. Let Android Studio create `local.properties` for your local Android SDK path.
3. Obtain the authorised Firebase Android client configuration for `com.safeg` and place it at `app/google-services.json`. This local configuration is intentionally not committed. Firebase device approval must also be configured for the intended environment.
4. Configure the backend server URL and client in the kiosk setup screen. Ensure the device can reach that backend.
5. Use the authorised signing key for updates to an existing installation. Signing keys are not included in this repository.

## Build and tests

```powershell
.\gradlew.bat :app:assembleDebug :app:testDebugUnitTest
```

The debug APK is generated under `app/build/outputs/apk/debug/`. Generated APKs, caches, local SDK paths, and signing keys are excluded from Git.

## Error handling

Error dialogs use a shared layout with a 24sp title, 20sp message and buttons, and GXO orange actions. Technical API/SDK details are kept out of visitor messages. Retry actions are attached to appropriate operations; registration is not automatically resubmitted by its error dialog. Disabled features remain disabled according to backend configuration.

Hardware flows, production API responses, and final popup readability should be verified on the target kiosk before deployment.
