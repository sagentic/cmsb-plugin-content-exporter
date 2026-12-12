# Content Exporter

> **Note:** This plugin only works with CMS Builder, available for download at https://www.interactivetools.com/download/

Export content directly from your CMS Builder database in nine formats — JSON, Markdown, CSV, XML, YAML, SQL, HTML, or plain text — for use with developers and AI assistants.

When you need to hand a section (FAQs, Articles, Services, etc.) — or your whole site — to Claude, ChatGPT, or another developer, this plugin reads the database directly inside your existing admin login and gives you formatted output you can copy or download.

## Features

- **Nine output formats** — pick the one that fits the task: JSON for structured use, Markdown for AI prompts, CSV for spreadsheets, SQL INSERTs for migrations, etc.
- **Pick any combination of tables** — single section, multiple sections, or the whole site.
- **Per-export filters** — skip hidden records, system fields, upload metadata; strip HTML to make wysiwyg content AI-friendly.
- **Schema summary** — include a brief field-type/label map so the consumer knows the structure.
- **AI Prompt mode** — wrap the output in a customizable preamble (`{site}`, `{date}` placeholders) for direct paste into Claude/ChatGPT.
- **Public URL injection** — adds `_publicUrl` to records that have a permalink so AI can cite/link.
- **Token count + size estimate** so you know if the output will fit a context window before pasting.
- **Copy or download** — one-click clipboard copy or `.json` / `.md` / `.csv` etc. download with a dated filename.
- **Available-table picker** in Settings — check the tables you want to appear on the dashboard. Defaults pre-check every content table and skip system tables, sessions, logs, accounts, and plugin internals.

## Installation

1. Upload the `contentExporter/` folder to: `/cmsb/plugins/contentExporter/`
2. Copy the menu schema:
   ```
   /cmsb/plugins/contentExporter/contentexporter_menu.schema.php  →  /cmsb/data/schema/contentexporter.schema.php
   ```
3. Activate the plugin in **Admin → Plugins**.
4. Open **Plugins → Content Exporter** and start exporting.

> `/cmsb/` represents your CMS Builder installation directory — the path varies by host.

## Usage

### Dashboard

1. **Choose tables** — checkbox the section(s) you want. Filter the list with the search box.
2. **Choose format & options** — JSON Pretty by default; flip on AI Prompt mode if you're heading to Claude.
3. **Generate Export** — output appears in the textarea. Hit **Copy to Clipboard** or **Download File**.

### Settings

- **Default format** and **default record limit** preselect the dashboard each time.
- **Default option toggles** for skip-hidden, strip-system, strip-HTML, include-schema, include-URLs, AI prompt mode.
- **AI Prompt preamble** — the wrapper text used in AI Prompt mode. `{site}` and `{date}` placeholders supported.
- **Available tables** — checked tables show up on the dashboard for export. Use **Restore Defaults** to pre-check every content table.

## Security

- Admin-only — entire UI lives behind `admins`-role plugin actions and the standard CMSB login.
- All form submissions require a CSRF token via `adminUI()`'s built-in form handling.
- The download endpoint validates the CMS Builder `_csrf` token before streaming.
- No external API, no token files. Anyone who can already use the CMS to read the database has the same access.

## Compatibility

- CMS Builder 3.84 or higher (CMS Builder 4.0 supported)
- PHP 8.0+ (uses `match`, `str_starts_with`, `str_contains`, `array_intersect`, etc.)

## License

MIT — see [LICENSE](LICENSE).
