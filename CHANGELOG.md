# Changelog

All notable changes to `pipe/response`.

## Unreleased (planned 0.2.0)

### Breaking
- Build-then-send lifecycle: `html()` and `json()` no longer send immediately; call `send()` once.
- `send()` throws `LogicException` when called twice or after output has started.
- `$headers`, `$content` and `$status` are no longer public; use `getHeaders()`, `getContent()`, `getStatus()`, `getHeader()`.
- `sendHeaders()` and `sendContent()` were removed (use `send()`).
- `header()` takes a string value and its 4th `$code` argument was removed (use `status()`).

### Added
- `text()`, `noContent()`, `removeHeader()`, `isSent()`, `send(bool $withBody)` for HEAD requests.
- `header(..., replace: false)` keeps several values of one header (e.g. `Set-Cookie`).

### Fixed
- `json()` throws `JsonException` instead of sending an empty 200 body when encoding fails.
- `redirect()` is consistent with the other builders (sent by `send()`), validates a 3xx status and clears the body.
- Headers are stored by case-insensitive name, so setting `Content-Type` twice replaces it.
- Header names and values are validated (no CR/LF/NUL header injection).
- `text/html` responses declare `charset=UTF-8`; no body is sent for 1xx, 204 and 304.

### Maintenance
- Requires PHP 8.2 or newer (`require.php` is now declared). Tested on PHP 8.2, 8.3, 8.4 and 8.5.
- Tests run on Pest 3 / PHPUnit 11 and fail on warnings, notices and deprecations; GitHub Actions CI added.
- README documents the full public API.
