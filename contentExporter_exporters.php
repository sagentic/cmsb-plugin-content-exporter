<?php

/**
 * Content Exporter Plugin - Format Exporters
 *
 * Each formatter takes a normalized $data structure and returns a string.
 *
 * $data shape:
 *   [
 *     'site'    => 'example.com',
 *     'date'    => '2026-05-05 12:00:00',
 *     'tables'  => [
 *       'tableName' => [
 *         'label'   => 'Section Label',
 *         'schema'  => [...]    // present when includeSchema
 *         'records' => [ [ ... ], [ ... ] ],
 *       ],
 *     ],
 *   ]
 *
 * @package ContentExporter
 */


/**
 * Top-level formatter dispatcher
 *
 * @param string $format
 * @param array  $data
 * @param array  $settings
 * @return string
 */
function contentExporter_format(string $format, array $data, array $settings): string
{
	switch ($format) {
		case 'json':
			return contentExporter_formatJson($data, false);
		case 'json-pretty':
			return contentExporter_formatJson($data, true);
		case 'markdown':
			return contentExporter_formatMarkdown($data, $settings);
		case 'csv':
			return contentExporter_formatCsv($data);
		case 'xml':
			return contentExporter_formatXml($data);
		case 'yaml':
			return contentExporter_formatYaml($data);
		case 'sql':
			return contentExporter_formatSql($data);
		case 'html':
			return contentExporter_formatHtml($data);
		case 'text':
			return contentExporter_formatText($data);
	}
	return contentExporter_formatJson($data, true);
}

/**
 * JSON formatter
 */
function contentExporter_formatJson(array $data, bool $pretty): string
{
	$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
	if ($pretty) {
		$flags |= JSON_PRETTY_PRINT;
	}
	return (string) json_encode($data, $flags);
}

/**
 * Markdown formatter — optimized for AI consumption
 */
function contentExporter_formatMarkdown(array $data, array $settings): string
{
	$out = '';
	$out .= "# Content Export — " . ($data['site'] ?? '') . "\n\n";
	$out .= "_Exported: " . ($data['date'] ?? '') . "_\n\n";

	foreach (($data['tables'] ?? []) as $tableName => $info) {
		$label = $info['label'] ?? $tableName;
		$out .= "## " . $label . " (`" . $tableName . "`)\n\n";

		if (!empty($info['schema'])) {
			$out .= "**Schema:**\n\n";
			foreach ($info['schema'] as $field => $meta) {
				$out .= "- `" . $field . "` (" . ($meta['type'] ?? 'text') . "): " . ($meta['label'] ?? $field) . "\n";
			}
			$out .= "\n";
		}

		$records = $info['records'] ?? [];
		if (empty($records)) {
			$out .= "_No records._\n\n";
			continue;
		}

		foreach ($records as $i => $rec) {
			$num = $rec['num'] ?? ($i + 1);
			$out .= "### Record #" . $num . "\n\n";
			foreach ($rec as $key => $value) {
				if ($key === 'num') {
					continue;
				}
				$out .= "**" . $key . ":** ";
				if (is_array($value)) {
					$out .= "\n\n```json\n" . json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n```\n\n";
				} elseif (is_string($value) && (str_contains($value, "\n") || strlen($value) > 200)) {
					$out .= "\n\n" . $value . "\n\n";
				} else {
					$out .= (string)$value . "\n\n";
				}
			}
			$out .= "---\n\n";
		}
	}

	return $out;
}

/**
 * CSV formatter — concatenates per-table CSV blocks separated by blank lines
 */
function contentExporter_formatCsv(array $data): string
{
	$out = '';
	foreach (($data['tables'] ?? []) as $tableName => $info) {
		$out .= "# " . ($info['label'] ?? $tableName) . " (" . $tableName . ")\n";
		$records = $info['records'] ?? [];
		if (empty($records)) {
			$out .= "(no records)\n\n";
			continue;
		}

		// Determine header from union of keys (records may have different fields)
		$headers = [];
		foreach ($records as $rec) {
			foreach (array_keys($rec) as $k) {
				$headers[$k] = true;
			}
		}
		$headers = array_keys($headers);

		$out .= contentExporter_csvRow($headers);
		foreach ($records as $rec) {
			$row = [];
			foreach ($headers as $h) {
				$v = $rec[$h] ?? '';
				if (is_array($v)) {
					$v = json_encode($v, JSON_UNESCAPED_SLASHES);
				}
				$row[] = (string)$v;
			}
			$out .= contentExporter_csvRow($row);
		}
		$out .= "\n";
	}
	return $out;
}

/**
 * Encode a single CSV row (RFC 4180-ish)
 */
function contentExporter_csvRow(array $values): string
{
	$escaped = [];
	foreach ($values as $v) {
		$v = (string)$v;
		if (preg_match('/[",\r\n]/', $v)) {
			$v = '"' . str_replace('"', '""', $v) . '"';
		}
		$escaped[] = $v;
	}
	return implode(',', $escaped) . "\n";
}

/**
 * XML formatter
 */
function contentExporter_formatXml(array $data): string
{
	$out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
	$out .= '<contentExport site="' . htmlspecialchars((string)($data['site'] ?? ''), ENT_QUOTES | ENT_XML1) . '" date="' . htmlspecialchars((string)($data['date'] ?? ''), ENT_QUOTES | ENT_XML1) . '">' . "\n";
	foreach (($data['tables'] ?? []) as $tableName => $info) {
		$out .= '  <table name="' . htmlspecialchars($tableName, ENT_QUOTES | ENT_XML1) . '" label="' . htmlspecialchars((string)($info['label'] ?? ''), ENT_QUOTES | ENT_XML1) . '">' . "\n";
		foreach (($info['records'] ?? []) as $rec) {
			$out .= '    <record>' . "\n";
			foreach ($rec as $k => $v) {
				$tag = preg_replace('/[^a-zA-Z0-9_-]/', '_', $k);
				if (is_array($v)) {
					$v = json_encode($v, JSON_UNESCAPED_SLASHES);
				}
				$out .= '      <' . $tag . '><![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', (string)$v) . ']]></' . $tag . '>' . "\n";
			}
			$out .= '    </record>' . "\n";
		}
		$out .= '  </table>' . "\n";
	}
	$out .= '</contentExport>' . "\n";
	return $out;
}

/**
 * YAML formatter (lightweight — uses indentation; not a full YAML emitter)
 */
function contentExporter_formatYaml(array $data): string
{
	$out  = "site: " . contentExporter_yamlScalar((string)($data['site'] ?? '')) . "\n";
	$out .= "date: " . contentExporter_yamlScalar((string)($data['date'] ?? '')) . "\n";
	$out .= "tables:\n";
	foreach (($data['tables'] ?? []) as $tableName => $info) {
		$out .= "  " . $tableName . ":\n";
		$out .= "    label: " . contentExporter_yamlScalar((string)($info['label'] ?? '')) . "\n";
		$out .= "    records:\n";
		foreach (($info['records'] ?? []) as $rec) {
			$first = true;
			foreach ($rec as $k => $v) {
				$prefix = $first ? "      - " : "        ";
				$first  = false;
				if (is_array($v)) {
					$v = json_encode($v, JSON_UNESCAPED_SLASHES);
				}
				$out .= $prefix . $k . ": " . contentExporter_yamlScalar((string)$v) . "\n";
			}
			if ($first) {
				// empty record
				$out .= "      - {}\n";
			}
		}
	}
	return $out;
}

function contentExporter_yamlScalar(string $value): string
{
	// Multi-line: use literal block
	if (str_contains($value, "\n")) {
		$lines = explode("\n", $value);
		$out   = "|\n";
		foreach ($lines as $line) {
			$out .= "          " . $line . "\n";
		}
		return rtrim($out);
	}
	// Quote anything with risky chars
	if (preg_match('/[:\#\&\*\!\|\>\'"%@`,\[\]\{\}]/', $value) || $value === '' || trim($value) !== $value) {
		return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
	}
	return $value;
}

/**
 * SQL formatter — generates INSERT statements (without table prefix for portability)
 */
function contentExporter_formatSql(array $data): string
{
	$out = "-- Content Export from " . ($data['site'] ?? '') . " — " . ($data['date'] ?? '') . "\n\n";
	foreach (($data['tables'] ?? []) as $tableName => $info) {
		$records = $info['records'] ?? [];
		if (empty($records)) {
			$out .= "-- " . $tableName . ": (no records)\n\n";
			continue;
		}
		$out .= "-- " . ($info['label'] ?? $tableName) . " (" . $tableName . ")\n";
		foreach ($records as $rec) {
			$cols = [];
			$vals = [];
			foreach ($rec as $k => $v) {
				if ($k === '_publicUrl') {
					continue;
				}
				$cols[] = '`' . $k . '`';
				if ($v === null) {
					$vals[] = 'NULL';
				} elseif (is_int($v) || is_float($v)) {
					$vals[] = (string)$v;
				} elseif (is_array($v)) {
					$vals[] = "'" . contentExporter_sqlEscape(json_encode($v, JSON_UNESCAPED_SLASHES)) . "'";
				} else {
					$vals[] = "'" . contentExporter_sqlEscape((string)$v) . "'";
				}
			}
			$out .= "INSERT INTO `" . $tableName . "` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n";
		}
		$out .= "\n";
	}
	return $out;
}

function contentExporter_sqlEscape(string $value): string
{
	return str_replace(
		["\\", "'", "\0", "\n", "\r", "\x1a"],
		["\\\\", "\\'", "\\0", "\\n", "\\r", "\\Z"],
		$value
	);
}

/**
 * HTML formatter
 */
function contentExporter_formatHtml(array $data): string
{
	$site = htmlspecialchars((string)($data['site'] ?? ''));
	$date = htmlspecialchars((string)($data['date'] ?? ''));
	$out  = "<!doctype html>\n<html><head><meta charset=\"utf-8\"><title>Content Export — {$site}</title>";
	$out .= "<style>body{font-family:system-ui,sans-serif;max-width:960px;margin:24px auto;padding:0 16px;color:#222}h1{margin-top:0}h2{border-bottom:1px solid #ddd;padding-bottom:4px;margin-top:28px}table{border-collapse:collapse;width:100%;margin-bottom:16px}th,td{border:1px solid #ddd;padding:6px 8px;vertical-align:top;font-size:13px}th{background:#f5f5f5;text-align:left}</style></head><body>\n";
	$out .= "<h1>Content Export — {$site}</h1><p><em>Exported: {$date}</em></p>\n";

	foreach (($data['tables'] ?? []) as $tableName => $info) {
		$label = htmlspecialchars((string)($info['label'] ?? $tableName));
		$out  .= "<h2>{$label} <small style=\"color:#888;font-weight:normal\">(" . htmlspecialchars($tableName) . ")</small></h2>\n";
		$records = $info['records'] ?? [];
		if (empty($records)) {
			$out .= "<p><em>No records.</em></p>\n";
			continue;
		}

		$headers = [];
		foreach ($records as $rec) {
			foreach (array_keys($rec) as $k) {
				$headers[$k] = true;
			}
		}
		$headers = array_keys($headers);

		$out .= "<table><thead><tr>";
		foreach ($headers as $h) {
			$out .= "<th>" . htmlspecialchars($h) . "</th>";
		}
		$out .= "</tr></thead><tbody>";
		foreach ($records as $rec) {
			$out .= "<tr>";
			foreach ($headers as $h) {
				$v = $rec[$h] ?? '';
				if (is_array($v)) {
					$v = json_encode($v, JSON_UNESCAPED_SLASHES);
				}
				$out .= "<td>" . htmlspecialchars((string)$v) . "</td>";
			}
			$out .= "</tr>";
		}
		$out .= "</tbody></table>\n";
	}
	$out .= "</body></html>";
	return $out;
}

/**
 * Plain text formatter
 */
function contentExporter_formatText(array $data): string
{
	$out  = "Content Export — " . ($data['site'] ?? '') . "\n";
	$out .= "Exported: " . ($data['date'] ?? '') . "\n";
	$out .= str_repeat("=", 70) . "\n\n";

	foreach (($data['tables'] ?? []) as $tableName => $info) {
		$out .= ($info['label'] ?? $tableName) . " (" . $tableName . ")\n";
		$out .= str_repeat("-", 70) . "\n";
		$records = $info['records'] ?? [];
		if (empty($records)) {
			$out .= "(no records)\n\n";
			continue;
		}
		foreach ($records as $rec) {
			$num = $rec['num'] ?? '';
			$out .= "Record #{$num}\n";
			foreach ($rec as $k => $v) {
				if ($k === 'num') {
					continue;
				}
				if (is_array($v)) {
					$v = json_encode($v, JSON_UNESCAPED_SLASHES);
				}
				$out .= "  " . $k . ": " . (string)$v . "\n";
			}
			$out .= "\n";
		}
	}
	return $out;
}

/**
 * Build a normalized export data structure for the chosen tables/options
 *
 * @param array $selectedTables List of table names
 * @param array $settings       Effective settings (after dashboard overrides)
 * @param int   $recordLimit    Per-request limit (0 = use settings default)
 * @return array Data structure consumed by contentExporter_format()
 */
function contentExporter_buildExportData(array $selectedTables, array $settings, int $recordLimit = 0): array
{
	$data = [
		'site'   => $_SERVER['HTTP_HOST'] ?? 'localhost',
		'date'   => date('Y-m-d H:i:s'),
		'tables' => [],
	];

	foreach ($selectedTables as $tableName) {
		$tableName = trim((string)$tableName);
		if ($tableName === '') {
			continue;
		}

		$entry = [
			'label'   => contentExporter_getTableLabel($tableName),
			'records' => [],
		];

		if (!empty($settings['includeSchema'])) {
			$entry['schema'] = contentExporter_getSchemaSummary($tableName, $settings);
		}

		$rawRecords = contentExporter_fetchRecords($tableName, $settings, $recordLimit);
		foreach ($rawRecords as $rec) {
			$entry['records'][] = contentExporter_processRecord($rec, $tableName, $settings);
		}

		$data['tables'][$tableName] = $entry;
	}

	return $data;
}

/**
 * Wrap an export with an "AI prompt" preamble (used for the AI Prompt mode)
 *
 * @param string $content
 * @param array  $data
 * @param array  $settings
 * @return string
 */
function contentExporter_wrapAiPrompt(string $content, array $data, array $settings): string
{
	$preamble = (string)($settings['aiPromptPreamble'] ?? '');
	$preamble = strtr($preamble, [
		'{site}' => (string)($data['site'] ?? ''),
		'{date}' => (string)($data['date'] ?? ''),
	]);

	$tableList = implode(', ', array_keys($data['tables'] ?? []));
	return $preamble . "\n\nTables included: " . $tableList . "\n\n" . $content;
}
