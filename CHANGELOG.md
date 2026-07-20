# Changelog

## Version 1.00 (2026-05-05)

- Fixed: Format dropdown was being ignored on second submission because the download form was nested inside the dashboard form (HTML doesn't allow nested forms — the outer form was silently closed). Download now uses a JavaScript-built standalone form.
- Changed: Settings page renamed "Excluded Tables" → "Available Tables" (checkbox semantic flipped to match user intent: checked = appears on dashboard). Existing saved selections are migrated automatically.
- Improved: Larger, more prominent Copy to Clipboard button at the top of the output area. Clicking the output textarea now selects all. Copy uses the modern Clipboard API with a fallback for older browsers.

- Initial release
- Dashboard with table picker, format selector, options panel, and live output
- Nine output formats: JSON (compact + pretty), Markdown, CSV, XML, YAML, SQL INSERT, HTML, Plain Text
- Per-export options: skip system fields, skip upload fields, skip hidden records, strip HTML, include schema summary, include public URLs, AI Prompt mode
- Settings page with available-table picker (check what you want exportable), default format/options, and customizable AI prompt preamble
- Download endpoint with proper MIME types and dated filenames, guarded by CMS Builder's `_csrf` token (`security_dieOnInvalidCsrfToken()`)
- Token count + size estimates for each generated export
- Help page with format and option reference
