# Changelog

All notable changes to `gpdf` will be documented in this file

## 1.0.11 - 2026-12-30

Security hardening.

- **Upgrade note:** `isRemoteEnabled` now defaults to `false`, so dompdf no longer fetches remote images, fonts or stylesheets referenced in the HTML. This closes a server-side request forgery risk when user-controlled HTML is rendered ([#21](https://github.com/omaralalwi/Gpdf/pull/21), thanks [@sucloudflare](https://github.com/sucloudflare)). If your templates load assets by URL, set `GpdfSettingKeys::IS_REMOTE_ENABLED => true` in your config and list the hosts you trust in `allowedRemoteHosts`.
- New `base_url` config option for the URL of files stored with the local driver. When it is set, the returned `ObjectURL` no longer depends on the request `Host` header. Laravel apps use `app.url` when `base_url` is empty, so make sure `APP_URL` is correct; other apps should set `base_url` explicitly.
- When no base URL is configured, the `Host` header is validated before it is used, and an invalid one throws an `InvalidArgumentException`.
- Directories created by the local driver use mode `0755` instead of `0777`.
- README: the local storage example now uses a path relative to the application root.

## 1.0.10 - 2026-12-30

Security release.

- File names and destination paths containing `..` segments or NUL bytes are rejected with an `InvalidArgumentException` in `generateWithStore()`, `generateWithStoreToS3()` and the storage services. Before this, an application forwarding untrusted input as the file name or path could have `.pdf` files written, overwritten or deleted outside the destination directory.
- The local driver rejects directory separators in the file name. Put sub-directories in the destination path instead. The S3 driver still accepts `/` in the file name as a key prefix.
- An invalid file name or path now throws from `generateWithStore()` and `generateWithStoreToS3()` instead of printing an error message.

Thanks to Ugur Celik (ucsurf, [@ucsurf](https://github.com/ucsurf)) for reporting the issue.

## 1.0.9 - 2026-08-28

Arabic shaping bugfixes:

- The Arabic percent sign `٪` (U+066A), and its neighbours up to U+066D, no longer emit a broken glyph entity that hid the text around them ([#13](https://github.com/omaralalwi/Gpdf/issues/13)).
- Numbers keep their reading order. A decimal or thousands separator used to split a number into two runs that came out reversed, and Arabic-Indic digits were reversed along with the surrounding letters — `١٠.٥٧` rendered as `٧٥.٠١` ([#12](https://github.com/omaralalwi/Gpdf/issues/12)).
- `showNumbersAsHindi` now returns Arabic-Indic digits in reading order, including for numbers that stand on their own.
- Arabic typed on a Persian or Urdu keyboard renders correctly. Letters such as `ھ` (U+06BE) and `ی` (U+06CC) used to split a sentence into fragments that were each reversed on their own ([#11](https://github.com/omaralalwi/Gpdf/issues/11)).

No public API or configuration changes.

## 1.0.0 - 201X-XX-XX

- initial release
