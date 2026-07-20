<?php

/**
 * Content Exporter Plugin - Helper Functions
 *
 * @package ContentExporter
 */


/**
 * Get the path to the settings JSON file
 */
function contentExporter_getSettingsFilePath(): string
{
	return __DIR__ . '/contentExporter_settings.json';
}

/**
 * Get default plugin settings
 *
 * `enabledTables` defaults to null, which means "auto-pick all content tables"
 * (see contentExporter_getDefaultEnabledTables). Once the user saves a list,
 * only those tables appear on the dashboard.
 *
 * @return array
 */
function contentExporter_getDefaultSettings(): array
{
	return [
		'enabledTables'         => null,
		'defaultFormat'         => 'json-pretty',
		'defaultRecordLimit'    => 0,                  // 0 = no limit
		'stripSystemFields'     => false,
		'stripUploadFields'     => false,
		'stripHiddenRecords'    => true,
		'stripHtml'             => false,
		'includeSchema'         => false,
		'includeRecordUrls'     => true,
		'aiPromptMode'          => false,
		'aiPromptPreamble'      => "Below is content exported from {site}. Please use this as the source of truth when answering questions about the site.",
	];
}

/**
 * Tables hidden from the auto-default enabled list (system, plugin internals,
 * and other tables that don't represent user-facing site content).
 *
 * @return array<string>
 */
function contentExporter_getAutoExcludedTables(): array
{
	return [
		'accounts',
		'convert_to_webp',
		'counters',
		'hashtags',
		'indexnow',
		'indexnow_log',
		'linkchecker_results',
		'linkchecker_scans',
		'contentexporter',  // this plugin's own menu entry
	];
}

/**
 * Auto-derived "enabled" list — every non-system content table the plugin
 * thinks is worth exporting by default. Used when the user has not yet saved
 * a custom selection (and as the target of the "Restore Defaults" button).
 *
 * @return array<string>
 */
function contentExporter_getDefaultEnabledTables(): array
{
	$tables = function_exists('getSchemaTables') ? getSchemaTables() : [];
	$auto   = array_map('strtolower', contentExporter_getAutoExcludedTables());
	$out    = [];

	foreach ($tables as $t) {
		// CMSB convention: underscore-prefix means system table
		if (str_starts_with($t, '_')) {
			continue;
		}
		if (in_array(strtolower($t), $auto, true)) {
			continue;
		}
		$schema = @loadSchema($t);
		$type   = $schema['menuType'] ?? '';
		// Skip menu groups / pure links — they have no records of their own
		if (in_array($type, ['menugroup', 'link', 'separator'], true)) {
			continue;
		}
		$out[] = $t;
	}

	sort($out);
	return $out;
}

/**
 * Load plugin settings (merged with defaults)
 *
 * @return array
 */
function contentExporter_loadSettings(): array
{
	$file     = contentExporter_getSettingsFilePath();
	$defaults = contentExporter_getDefaultSettings();

	if (!file_exists($file) || !is_readable($file)) {
		return $defaults;
	}

	$content = @file_get_contents($file);
	if ($content === false) {
		return $defaults;
	}

	$settings = @json_decode($content, true);
	if (!is_array($settings)) {
		return $defaults;
	}

	// Migrate legacy "excludedTables" → "enabledTables".
	// The pre-1.0 release used "excludedTables" with a UI labelled the same way,
	// but real users treated the checkbox as "include this table". Accept their
	// saved list as the intended enabled list and drop the legacy key.
	if (!array_key_exists('enabledTables', $settings) && array_key_exists('excludedTables', $settings) && is_array($settings['excludedTables'])) {
		$settings['enabledTables'] = array_values(array_filter(array_map('strval', $settings['excludedTables'])));
		unset($settings['excludedTables']);
	}

	return array_merge($defaults, $settings);
}

/**
 * Save plugin settings
 *
 * @param array $settings
 * @return bool
 */
function contentExporter_saveSettings(array $settings): bool
{
	$file = contentExporter_getSettingsFilePath();
	$json = json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
	return @file_put_contents($file, $json) !== false;
}

/**
 * Return list of supported export formats with metadata
 *
 * @return array<string, array{label:string, mime:string, ext:string}>
 */
function contentExporter_getFormats(): array
{
	return [
		'json-pretty' => ['label' => 'JSON (Pretty)',           'mime' => 'application/json',  'ext' => 'json'],
		'json'        => ['label' => 'JSON (Compact)',          'mime' => 'application/json',  'ext' => 'json'],
		'markdown'    => ['label' => 'Markdown (AI-friendly)',  'mime' => 'text/markdown',     'ext' => 'md'],
		'csv'         => ['label' => 'CSV (One file per table)','mime' => 'text/csv',          'ext' => 'csv'],
		'xml'         => ['label' => 'XML',                     'mime' => 'application/xml',   'ext' => 'xml'],
		'yaml'        => ['label' => 'YAML',                    'mime' => 'text/yaml',         'ext' => 'yaml'],
		'sql'         => ['label' => 'SQL (INSERT statements)', 'mime' => 'application/sql',   'ext' => 'sql'],
		'html'        => ['label' => 'HTML',                    'mime' => 'text/html',         'ext' => 'html'],
		'text'        => ['label' => 'Plain Text',              'mime' => 'text/plain',        'ext' => 'txt'],
	];
}

/**
 * Tables the dashboard should let the user pick from.
 *
 * If the user has saved a custom enabled list, use that. Otherwise fall back
 * to the auto-default (every non-system content table).
 *
 * @return array<string>
 */
function contentExporter_getAvailableTables(): array
{
	$settings = contentExporter_loadSettings();
	$enabled  = $settings['enabledTables'] ?? null;

	if (!is_array($enabled)) {
		return contentExporter_getDefaultEnabledTables();
	}

	// Ignore any saved entries that no longer exist as schema tables
	$allTables = function_exists('getSchemaTables') ? getSchemaTables() : [];
	$valid     = array_map('strtolower', $allTables);
	$out       = [];
	foreach ($enabled as $t) {
		if (in_array(strtolower((string)$t), $valid, true)) {
			$out[] = (string)$t;
		}
	}
	sort($out);
	return $out;
}

/**
 * Get all schema tables (no exclusions) — for the settings page picker.
 *
 * @return array<string>
 */
function contentExporter_getAllSchemaTables(): array
{
	$tables = function_exists('getSchemaTables') ? getSchemaTables() : [];
	sort($tables);
	return $tables;
}

/**
 * Build a simple human-friendly section name for a table
 *
 * @param string $tableName
 * @return string
 */
function contentExporter_getTableLabel(string $tableName): string
{
	$schema = @loadSchema($tableName);
	$label  = $schema['menuName'] ?? '';
	if (trim($label) === '') {
		$label = $tableName;
	}
	return $label;
}

/**
 * Build a list of "exportable" field names for a table, applying schema-aware filters
 *
 * @param string $tableName
 * @param array  $settings
 * @return array<string>
 */
function contentExporter_getExportFields(string $tableName, array $settings): array
{
	$schema       = @loadSchema($tableName);
	$systemFields = ['num', 'createdDate', 'updatedDate', 'createdByUserNum', 'updatedByUserNum', 'dragSortOrder'];
	$fields       = [];

	if (!is_array($schema)) {
		return $fields;
	}

	foreach ($schema as $name => $def) {
		// Skip non-field schema entries (like menuName, _tableName, etc.)
		if (!is_array($def)) {
			continue;
		}

		$type = $def['type'] ?? '';

		// Always skip purely visual fields
		if (in_array($type, ['separator', 'tabGroup', 'relatedRecords'], true)) {
			continue;
		}

		// Optional strip system fields
		if (!empty($settings['stripSystemFields']) && in_array($name, $systemFields, true)) {
			continue;
		}

		// Optional strip upload fields
		if (!empty($settings['stripUploadFields']) && $type === 'upload') {
			continue;
		}

		$fields[] = $name;
	}

	return $fields;
}

/**
 * Apply per-record cleanup before exporting (strip HTML, etc.)
 *
 * @param array $record
 * @param string $tableName
 * @param array $settings
 * @return array
 */
function contentExporter_processRecord(array $record, string $tableName, array $settings): array
{
	$schema = @loadSchema($tableName);
	$fields = contentExporter_getExportFields($tableName, $settings);
	$out    = [];

	foreach ($fields as $name) {
		if (!array_key_exists($name, $record)) {
			continue;
		}
		$value = $record[$name];

		$type = $schema[$name]['type'] ?? '';

		// Strip HTML if requested (for wysiwyg/textbox fields)
		if (!empty($settings['stripHtml']) && in_array($type, ['wysiwyg', 'textbox', 'textfield'], true) && is_string($value)) {
			$value = trim(html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '<br/>', '<br />'], "\n", (string)$value)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
		}

		$out[$name] = $value;
	}

	// Optional: include public URL for the record
	if (!empty($settings['includeRecordUrls'])) {
		$url = contentExporter_getRecordUrl($tableName, $record);
		if ($url !== '') {
			$out['_publicUrl'] = $url;
		}
	}

	return $out;
}

/**
 * Try to compute a record's public URL using common detail-page patterns
 *
 * @param string $tableName
 * @param array  $record
 * @return string Empty string if no URL can be determined
 */
function contentExporter_getRecordUrl(string $tableName, array $record): string
{
	$schema = @loadSchema($tableName);
	if (!is_array($schema) || !isset($record['num'])) {
		return '';
	}

	// Permalinks plugin support — its records expose `_url` via runtime; we can't access here without running viewer
	// For a best-effort URL, look for a 'permalink' field, or build /tableName/num
	$base = contentExporter_getBaseUrl();
	if (!empty($record['permalink']) && is_string($record['permalink'])) {
		$slug = ltrim((string)$record['permalink'], '/');
		return rtrim($base, '/') . '/' . $slug;
	}

	// Fallback: do not guess — return empty so output is honest
	return '';
}

/**
 * Get the site base URL
 *
 * @return string
 */
function contentExporter_getBaseUrl(): string
{
	$proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
	$host  = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost';
	return $proto . '://' . $host;
}

/**
 * Fetch records for a table honoring the user's options (limit, hidden filter)
 *
 * @param string $tableName
 * @param array  $settings
 * @param int    $limitOverride Per-request limit (0 = use settings default)
 * @return array<int, array>
 */
function contentExporter_fetchRecords(string $tableName, array $settings, int $limitOverride = 0): array
{
	if (!function_exists('mysql_select')) {
		return [];
	}

	$where = '1=1';

	// Hidden flag — most CMSB tables use `hidden` (0/1) or `isHidden`
	if (!empty($settings['stripHiddenRecords'])) {
		$schema = @loadSchema($tableName);
		if (isset($schema['hidden'])) {
			$where .= " AND (`hidden` IS NULL OR `hidden` = '' OR `hidden` = '0')";
		}
	}

	$where .= ' ORDER BY `num` ASC';

	$limit = $limitOverride > 0 ? $limitOverride : intval($settings['defaultRecordLimit'] ?? 0);
	if ($limit > 0) {
		$where .= ' LIMIT ' . $limit;
	}

	$records = @mysql_select($tableName, $where);
	return is_array($records) ? $records : [];
}

/**
 * Estimate token count from a string (rough — char/4)
 *
 * @param string $text
 * @return int
 */
function contentExporter_estimateTokens(string $text): int
{
	return (int) ceil(strlen($text) / 4);
}

/**
 * Format a byte size for display (KB / MB / etc.)
 *
 * @param int $bytes
 * @return string
 */
function contentExporter_formatBytes(int $bytes): string
{
	if ($bytes < 1024) {
		return $bytes . ' B';
	}
	if ($bytes < 1048576) {
		return number_format($bytes / 1024, 1) . ' KB';
	}
	return number_format($bytes / 1048576, 2) . ' MB';
}

/**
 * Build a brief schema summary used when "Include schema" is on
 *
 * @param string $tableName
 * @param array  $settings
 * @return array<string, array{type:string, label:string, options?:array}>
 */
function contentExporter_getSchemaSummary(string $tableName, array $settings): array
{
	$schema = @loadSchema($tableName);
	$fields = contentExporter_getExportFields($tableName, $settings);
	$out    = [];

	foreach ($fields as $name) {
		$def = $schema[$name] ?? null;
		if (!is_array($def)) {
			continue;
		}
		$entry = [
			'type'  => $def['type']  ?? 'text',
			'label' => $def['label'] ?? $name,
		];
		// Include list options if present (helpful for AI to understand value sets)
		if (!empty($def['optionsType']) && !empty($def['optionsText'])) {
			$entry['options'] = $def['optionsText'];
		}
		$out[$name] = $entry;
	}

	return $out;
}

/**
 * Build a safe filename (slug) for downloads
 *
 * @param string $base
 * @return string
 */
function contentExporter_slugify(string $base): string
{
	$base = strtolower($base);
	$base = preg_replace('/[^a-z0-9]+/', '-', $base);
	$base = trim($base, '-');
	return $base !== '' ? $base : 'export';
}
