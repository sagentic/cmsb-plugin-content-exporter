<?php

/**
 * Content Exporter Plugin - Admin UI Pages
 *
 * @package ContentExporter
 */


/**
 * Plugin navigation bar
 */
function contentExporter_getPluginNav(string $currentPage): string
{
	$pages = [
		'dashboard' => ['label' => t('Dashboard'), 'action' => 'contentExporter_adminDashboard'],
		'settings'  => ['label' => t('Settings'),  'action' => 'contentExporter_adminSettings'],
		'help'      => ['label' => t('Help'),      'action' => 'contentExporter_adminHelp'],
	];

	$html = '<nav aria-label="' . t('Content Exporter plugin navigation') . '"><div class="btn-group" role="group" style="margin-bottom:20px">';
	foreach ($pages as $key => $page) {
		$isActive    = ($key === $currentPage);
		$btnClass    = $isActive ? 'btn btn-primary' : 'btn btn-default';
		$ariaCurrent = $isActive ? ' aria-current="page"' : '';
		$html .= '<a href="?_pluginAction=' . urlencode($page['action']) . '" class="' . $btnClass . '"' . $ariaCurrent . '>' . $page['label'] . '</a>';
	}
	$html .= '</div></nav>';

	return $html;
}

/**
 * Dashboard page — main exporter UI
 */
function contentExporter_adminDashboard(): void
{
	$settings = contentExporter_loadSettings();
	$formats  = contentExporter_getFormats();

	// Build the list of tables the user is allowed to choose from
	$availableTables = contentExporter_getAvailableTables();

	// State that drives the form
	$selectedTables = $_REQUEST['selectedTables'] ?? [];
	if (!is_array($selectedTables)) {
		$selectedTables = [];
	}
	$selectedTables = array_values(array_intersect($selectedTables, $availableTables));

	$selectedFormat = $_REQUEST['format'] ?? $settings['defaultFormat'];
	if (!isset($formats[$selectedFormat])) {
		$selectedFormat = 'json-pretty';
	}

	$recordLimit = max(0, intval($_REQUEST['recordLimit'] ?? $settings['defaultRecordLimit']));

	// Effective settings — dashboard checkboxes can override the defaults per-export
	$effective = $settings;
	$isPost    = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
	if ($isPost) {
		// Form submitted — read the per-export overrides
		$effective['stripSystemFields']  = !empty($_POST['stripSystemFields']);
		$effective['stripUploadFields']  = !empty($_POST['stripUploadFields']);
		$effective['stripHiddenRecords'] = !empty($_POST['stripHiddenRecords']);
		$effective['stripHtml']          = !empty($_POST['stripHtml']);
		$effective['includeSchema']      = !empty($_POST['includeSchema']);
		$effective['includeRecordUrls']  = !empty($_POST['includeRecordUrls']);
		$effective['aiPromptMode']       = !empty($_POST['aiPromptMode']);
	}

	// Generate output if user submitted with at least one table
	$exportText  = '';
	$exportSize  = 0;
	$exportTokens = 0;
	$generated   = false;
	if ($isPost && !empty($selectedTables)) {
		$data       = contentExporter_buildExportData($selectedTables, $effective, $recordLimit);
		$exportText = contentExporter_format($selectedFormat, $data, $effective);
		if (!empty($effective['aiPromptMode']) && in_array($selectedFormat, ['markdown', 'text', 'json-pretty', 'json'], true)) {
			$exportText = contentExporter_wrapAiPrompt($exportText, $data, $effective);
		}
		$exportSize   = strlen($exportText);
		$exportTokens = contentExporter_estimateTokens($exportText);
		$generated    = true;
	}

	// --- Render the page ---
	$adminUI = [
		'PAGE_TITLE' => [
			t("Plugins") => '?menu=admin&action=plugins',
			t("Content Exporter"),
		],
		'FORM' => [
			'name'         => 'contentExporterForm',
			'autocomplete' => 'off',
		],
		'HIDDEN_FIELDS' => [
			['name' => '_pluginAction', 'value' => 'contentExporter_adminDashboard'],
		],
		'BUTTONS' => [
			['name' => '_action=generate', 'label' => t('Generate Export')],
			['name' => 'back_to_plugins', 'label' => 'Back to Plugins &gt;&gt;', 'onclick' => 'window.location="?menu=admin&action=plugins";', 'type' => 'button'],
		],
	];

	$content = contentExporter_getPluginNav('dashboard');

	// Intro box
	$content .= '<div class="alert alert-info"><h4 style="margin-top:0"><i class="fa-duotone fa-solid fa-file-export" aria-hidden="true"></i> ' . t('Content Exporter') . '</h4>';
	$content .= '<p>' . t('Pick the tables you want, choose a format, and copy or download the result. Use this when you need to hand a section (or the whole site) to Claude or another developer fast.') . '</p></div>';

	// Selection section
	$content .= '<div class="separator"><div>' . t('1. Choose Tables') . '</div></div>';

	if (empty($availableTables)) {
		$content .= '<div class="alert alert-warning">' . t('No tables are currently available. Visit the Settings page to adjust which tables are excluded.') . '</div>';
	} else {
		$content .= '<div style="margin-bottom:10px">';
		$content .= '<button type="button" class="btn btn-sm btn-primary" onclick="contentExporter_selectAll(true)" style="margin-right:5px">' . t('Select All') . '</button>';
		$content .= '<button type="button" class="btn btn-sm btn-default" onclick="contentExporter_selectAll(false)">' . t('Select None') . '</button>';
		$content .= '<input type="text" id="contentExporter_filter" class="form-control" placeholder="' . t('Filter tables…') . '" style="display:inline-block;width:240px;margin-left:10px" oninput="contentExporter_filterTables(this.value)">';
		$content .= '</div>';

		$content .= '<div class="table-responsive">';
		$content .= '<table class="table table-hover" id="contentExporter_tables">';
		$content .= '<thead><tr>';
		$content .= '<th scope="col" style="width:50px" class="text-center">' . t('Pick') . '</th>';
		$content .= '<th scope="col">' . t('Section Name') . '</th>';
		$content .= '<th scope="col">' . t('Table') . '</th>';
		$content .= '<th scope="col" class="text-right">' . t('Records') . '</th>';
		$content .= '</tr></thead><tbody>';

		foreach ($availableTables as $tableName) {
			$count   = function_exists('mysql_count') ? @mysql_count($tableName) : 0;
			$label   = contentExporter_getTableLabel($tableName);
			$checked = in_array($tableName, $selectedTables, true) ? ' checked' : '';
			$content .= '<tr>';
			$content .= '<td class="text-center"><input type="checkbox" class="contentExporter_tableCb" name="selectedTables[]" value="' . htmlencode($tableName) . '"' . $checked . '></td>';
			$content .= '<td><strong>' . htmlencode($label) . '</strong></td>';
			$content .= '<td><code>' . htmlencode($tableName) . '</code></td>';
			$content .= '<td class="text-right">' . intval($count) . '</td>';
			$content .= '</tr>';
		}
		$content .= '</tbody></table></div>';
	}

	// Format + options
	$content .= '<div class="separator" style="margin-top:20px"><div>' . t('2. Choose Format & Options') . '</div></div>';

	$content .= '<div class="form-horizontal">';

	// Format
	$content .= '<div class="form-group">';
	$content .= '<label for="format" class="col-sm-2 control-label">' . t('Format') . '</label>';
	$content .= '<div class="col-sm-10">';
	$content .= '<select name="format" id="format" class="form-control" style="width:300px">';
	foreach ($formats as $key => $info) {
		$sel = ($key === $selectedFormat) ? ' selected' : '';
		$content .= '<option value="' . htmlencode($key) . '"' . $sel . '>' . htmlencode($info['label']) . '</option>';
	}
	$content .= '</select>';
	$content .= '<p class="help-block">' . t('JSON for structured use, Markdown for AI prompts, CSV for spreadsheets, SQL to recreate data, etc.') . '</p>';
	$content .= '</div></div>';

	// Record limit
	$content .= '<div class="form-group">';
	$content .= '<label for="recordLimit" class="col-sm-2 control-label">' . t('Record Limit') . '</label>';
	$content .= '<div class="col-sm-10">';
	$content .= '<input type="number" min="0" name="recordLimit" id="recordLimit" class="form-control" style="width:160px" value="' . intval($recordLimit) . '">';
	$content .= '<p class="help-block">' . t('Per-table cap. Leave 0 for no limit.') . '</p>';
	$content .= '</div></div>';

	// Filter checkboxes
	$cbRows = [
		['name' => 'stripHiddenRecords', 'label' => t('Skip hidden records'),                    'help' => t('Excludes records flagged hidden in CMS Builder.')],
		['name' => 'stripSystemFields',  'label' => t('Skip system fields'),                     'help' => t('Excludes num, createdDate, updatedDate, createdByUserNum, etc.')],
		['name' => 'stripUploadFields',  'label' => t('Skip upload fields'),                     'help' => t('Excludes file/image upload metadata.')],
		['name' => 'stripHtml',          'label' => t('Strip HTML from content fields'),         'help' => t('Converts wysiwyg/textbox HTML to plain text — easier for AI to read.')],
		['name' => 'includeSchema',      'label' => t('Include schema summary'),                 'help' => t('Adds a brief field-type map at the top so the consumer knows the structure.')],
		['name' => 'includeRecordUrls',  'label' => t('Include public URL when available'),      'help' => t('Adds _publicUrl to records that have a permalink.')],
		['name' => 'aiPromptMode',       'label' => t('AI Prompt mode (wraps output)'),          'help' => t('Adds a preamble (configurable in Settings) for direct paste into Claude/ChatGPT.')],
	];

	foreach ($cbRows as $row) {
		$checked  = !empty($effective[$row['name']]) ? ' checked' : '';
		$content .= '<div class="form-group" style="margin-bottom:8px">';
		$content .= '<div class="col-sm-2 control-label">&nbsp;</div>';
		$content .= '<div class="col-sm-10">';
		$content .= '<div class="checkbox" style="margin:0">';
		$content .= '<label><input type="hidden" name="' . htmlencode($row['name']) . '" value="0">';
		$content .= '<input type="checkbox" name="' . htmlencode($row['name']) . '" value="1"' . $checked . '> ';
		$content .= htmlencode($row['label']) . '</label>';
		$content .= ' <small class="text-muted">— ' . htmlencode($row['help']) . '</small>';
		$content .= '</div></div></div>';
	}

	$content .= '</div>'; // form-horizontal

	// Output
	$content .= '<div class="separator" style="margin-top:20px"><div>' . t('3. Output') . '</div></div>';

	if (!$generated) {
		$content .= '<p class="help-block">' . t('Choose tables above and click "Generate Export" — output will appear here.') . '</p>';
	} else {
		// Stat row
		$content .= '<div class="row g-3 mb-3" style="margin-bottom:15px">';
		$stat = function ($label, $value, $color) {
			return '<div class="col-6 col-lg-3" style="padding:0 8px;margin-bottom:10px"><div class="border rounded-3 p-3 h-100 text-center" style="border:1px solid #dee2e6!important;padding:12px"><div class="text-uppercase small fw-semibold mb-1" style="font-weight:600;font-size:11px;letter-spacing:0.5px">' . htmlencode($label) . '</div><div class="fs-3 fw-bold" style="color:' . $color . ';font-weight:700">' . htmlencode($value) . '</div></div></div>';
		};
		$totalRecords = 0;
		foreach ($selectedTables as $t) {
			$totalRecords += function_exists('mysql_count') ? @mysql_count($t) : 0;
		}
		$content .= $stat(t('Tables'),         (string)count($selectedTables),                                       '#0275d8');
		$content .= $stat(t('Records'),        (string)$totalRecords,                                                '#28a745');
		$content .= $stat(t('Output Size'),    contentExporter_formatBytes($exportSize),                             '#6c757d');
		$content .= $stat(t('Approx. Tokens'), number_format($exportTokens),                                         '#fd7e14');
		$content .= '</div>';

		// Big, obvious copy button — primary action right above the output
		// Download uses a JS-built form (not a nested <form>) so the outer form stays valid.
		$content .= '<div style="margin-bottom:12px;display:flex;align-items:center;flex-wrap:wrap;gap:8px">';
		$content .= '<button type="button" id="contentExporter_copyBtn" class="btn btn-outline-info btn-copy btn-lg" onclick="contentExporter_copyOutput()" style="font-weight:600">';
		$content .= '<i class="fa-duotone fa-solid fa-copy" aria-hidden="true"></i> ' . t('Copy to Clipboard');
		$content .= '</button>';
		$content .= '<button type="button" class="btn btn-default btn-lg" onclick="contentExporter_downloadFile()">';
		$content .= '<i class="fa-duotone fa-solid fa-download" aria-hidden="true"></i> ' . t('Download File');
		$content .= '</button>';
		$content .= '<span id="contentExporter_copiedMsg" style="display:none;color:#28a745;font-weight:600"><i class="fa-duotone fa-solid fa-check"></i> ' . t('Copied to clipboard!') . '</span>';
		$content .= '</div>';

		// Click-anywhere-on-textarea selects all (extra ergonomic shortcut)
		$content .= '<textarea id="contentExporter_output" class="form-control" rows="22" spellcheck="false" autocorrect="off" autocapitalize="off" readonly onclick="this.select()" style="font-family:Menlo,Consolas,\'Courier New\',monospace;font-size:12px;white-space:pre;tab-size:4;cursor:text" title="' . t('Click to select all') . '">' . htmlencode($exportText) . '</textarea>';
		$content .= '<p class="help-block" style="margin-top:6px"><i class="fa-duotone fa-solid fa-circle-info" aria-hidden="true"></i> ' . t('Tip: click anywhere in the output box to select all, or just hit "Copy to Clipboard" above.') . '</p>';
	}

	// JS
	$content .= '<script>
function contentExporter_selectAll(checked) {
	document.querySelectorAll(".contentExporter_tableCb").forEach(function(cb) {
		var tr = cb.closest("tr");
		if (tr && tr.style.display !== "none") {
			cb.checked = checked;
		}
	});
}
function contentExporter_filterTables(value) {
	var v = value.toLowerCase();
	document.querySelectorAll("#contentExporter_tables tbody tr").forEach(function(tr) {
		var text = tr.textContent.toLowerCase();
		tr.style.display = text.indexOf(v) === -1 ? "none" : "";
	});
}
function contentExporter_flashCopied() {
	var msg = document.getElementById("contentExporter_copiedMsg");
	if (msg) {
		msg.style.display = "inline";
		setTimeout(function() { msg.style.display = "none"; }, 2500);
	}
}
function contentExporter_copyOutput() {
	var ta = document.getElementById("contentExporter_output");
	if (!ta) return;
	var text = ta.value;
	// Modern Clipboard API (works on https / localhost)
	if (navigator.clipboard && window.isSecureContext) {
		navigator.clipboard.writeText(text).then(contentExporter_flashCopied, function() {
			contentExporter_legacyCopy(ta);
		});
		return;
	}
	contentExporter_legacyCopy(ta);
}
function contentExporter_legacyCopy(ta) {
	try {
		ta.removeAttribute("readonly");
		ta.select();
		ta.setSelectionRange(0, ta.value.length);
		var ok = document.execCommand("copy");
		ta.setAttribute("readonly", "readonly");
		if (ok) { contentExporter_flashCopied(); }
		else { alert("Copy failed — please select the text and copy manually."); }
	} catch (e) {
		alert("Copy failed — please select the text and copy manually.");
	}
}
function contentExporter_downloadFile() {
	// Build a fresh <form> outside the page-level adminUI form so we can post
	// to the download endpoint without nested-form issues. Pull values from
	// the visible dashboard form so they always reflect what was just exported.
	var src = document.querySelector("form[name=\'contentExporterForm\']");
	if (!src) { alert("Could not find form."); return; }
	var dl = document.createElement("form");
	dl.method = "post";
	dl.action = "?_pluginAction=contentExporter_download";
	dl.style.display = "none";
	var fd = new FormData(src);
	fd.forEach(function(value, key) {
		// Skip the outer form\'s _pluginAction — we already point at the download endpoint
		if (key === "_pluginAction") return;
		var i = document.createElement("input");
		i.type = "hidden";
		i.name = key;
		i.value = value;
		dl.appendChild(i);
	});
	document.body.appendChild(dl);
	dl.submit();
}
</script>';

	$adminUI['CONTENT'] = $content;
	adminUI($adminUI);
}

/**
 * Direct download endpoint — streams the export with the right MIME / filename
 */
function contentExporter_download(): void
{
	// Runs only from a post with the CSRF token: contentExporter_downloadFile() copies the dashboard form, _csrf included.
	// (The old check compared an unset _CSRFToken session value with itself, so it always passed.)
	security_dieOnInvalidCsrfToken();

	$settings = contentExporter_loadSettings();
	$formats  = contentExporter_getFormats();

	$selectedTables = $_REQUEST['selectedTables'] ?? [];
	if (!is_array($selectedTables)) {
		$selectedTables = [];
	}
	$selectedTables = array_values(array_intersect($selectedTables, contentExporter_getAvailableTables()));

	if (empty($selectedTables)) {
		http_response_code(400);
		echo 'No tables selected.';
		exit;
	}

	$format = $_REQUEST['format'] ?? $settings['defaultFormat'];
	if (!isset($formats[$format])) {
		$format = 'json-pretty';
	}

	$recordLimit = max(0, intval($_REQUEST['recordLimit'] ?? 0));

	$effective = $settings;
	foreach (['stripSystemFields', 'stripUploadFields', 'stripHiddenRecords', 'stripHtml', 'includeSchema', 'includeRecordUrls', 'aiPromptMode'] as $opt) {
		$effective[$opt] = !empty($_REQUEST[$opt]);
	}

	$data = contentExporter_buildExportData($selectedTables, $effective, $recordLimit);
	$body = contentExporter_format($format, $data, $effective);
	if (!empty($effective['aiPromptMode']) && in_array($format, ['markdown', 'text', 'json-pretty', 'json'], true)) {
		$body = contentExporter_wrapAiPrompt($body, $data, $effective);
	}

	$siteSlug = contentExporter_slugify((string)($data['site'] ?? 'site'));
	$dateSlug = date('Y-m-d');
	$ext      = $formats[$format]['ext'];
	$filename = $siteSlug . '-content-' . $dateSlug . '.' . $ext;

	header('Content-Type: ' . $formats[$format]['mime'] . '; charset=utf-8');
	header('Content-Disposition: attachment; filename="' . $filename . '"');
	header('Content-Length: ' . strlen($body));
	echo $body;
	exit;
}

/**
 * Settings page
 */
function contentExporter_adminSettings(): void
{
	$settings = contentExporter_loadSettings();
	$message     = '';
	$messageType = 'info';

	// Handle save
	if (($_REQUEST['saveSettings'] ?? '')) {
		security_dieOnInvalidCsrfToken();

		$formats     = contentExporter_getFormats();
		$newDefault  = $_POST['defaultFormat'] ?? 'json-pretty';
		if (!isset($formats[$newDefault])) {
			$newDefault = 'json-pretty';
		}

		$enabledTables = $_POST['enabledTables'] ?? [];
		if (!is_array($enabledTables)) {
			$enabledTables = [];
		}
		$enabledTables = array_values(array_unique(array_filter(array_map('strval', $enabledTables))));

		$settings['enabledTables']      = $enabledTables;
		$settings['defaultFormat']      = $newDefault;
		$settings['defaultRecordLimit'] = max(0, intval($_POST['defaultRecordLimit'] ?? 0));
		$settings['stripSystemFields']  = !empty($_POST['stripSystemFields']);
		$settings['stripUploadFields']  = !empty($_POST['stripUploadFields']);
		$settings['stripHiddenRecords'] = !empty($_POST['stripHiddenRecords']);
		$settings['stripHtml']          = !empty($_POST['stripHtml']);
		$settings['includeSchema']      = !empty($_POST['includeSchema']);
		$settings['includeRecordUrls']  = !empty($_POST['includeRecordUrls']);
		$settings['aiPromptMode']       = !empty($_POST['aiPromptMode']);
		$settings['aiPromptPreamble']   = trim((string)($_POST['aiPromptPreamble'] ?? ''));

		if (contentExporter_saveSettings($settings)) {
			$message     = t('Settings saved successfully.');
			$messageType = 'success';
			$settings    = contentExporter_loadSettings();
		} else {
			$message     = t('Failed to save settings. Check file permissions on contentExporter_settings.json.');
			$messageType = 'danger';
		}
	}

	$allTables = contentExporter_getAllSchemaTables();
	$formats   = contentExporter_getFormats();

	$adminUI = [
		'PAGE_TITLE' => [
			t("Plugins")           => '?menu=admin&action=plugins',
			t("Content Exporter")  => '?_pluginAction=contentExporter_adminDashboard',
			t("Settings"),
		],
		'FORM' => ['name' => 'contentExporterSettingsForm', 'autocomplete' => 'off'],
		'HIDDEN_FIELDS' => [
			['name' => 'saveSettings',  'value' => '1'],
			['name' => '_pluginAction', 'value' => 'contentExporter_adminSettings'],
		],
		'BUTTONS' => [
			['name' => '_action=save', 'label' => t('Save Settings')],
		],
	];

	$content = contentExporter_getPluginNav('settings');

	if ($message) {
		$content .= '<div class="alert alert-' . $messageType . '" role="alert">' . htmlencode($message) . '</div>';
	}

	// Defaults section
	$content .= '<div class="separator"><div>' . t('Default Export Options') . '</div></div>';
	$content .= '<p class="help-block">' . t('These choices preselect the dashboard each time you open it. They can still be overridden per-export.') . '</p>';

	$content .= '<div class="form-horizontal">';

	// Default format
	$content .= '<div class="form-group">';
	$content .= '<label for="defaultFormat" class="col-sm-3 control-label">' . t('Default Format') . '</label>';
	$content .= '<div class="col-sm-9">';
	$content .= '<select name="defaultFormat" id="defaultFormat" class="form-control" style="width:300px">';
	foreach ($formats as $key => $info) {
		$sel = ($key === $settings['defaultFormat']) ? ' selected' : '';
		$content .= '<option value="' . htmlencode($key) . '"' . $sel . '>' . htmlencode($info['label']) . '</option>';
	}
	$content .= '</select>';
	$content .= '</div></div>';

	// Default record limit
	$content .= '<div class="form-group">';
	$content .= '<label for="defaultRecordLimit" class="col-sm-3 control-label">' . t('Default Record Limit') . '</label>';
	$content .= '<div class="col-sm-9">';
	$content .= '<input type="number" min="0" name="defaultRecordLimit" id="defaultRecordLimit" class="form-control" style="width:160px" value="' . intval($settings['defaultRecordLimit']) . '">';
	$content .= '<p class="help-block">' . t('Per-table cap. Leave 0 for no limit.') . '</p>';
	$content .= '</div></div>';

	// Default option toggles
	$cbRows = [
		['name' => 'stripHiddenRecords', 'label' => t('Skip hidden records by default')],
		['name' => 'stripSystemFields',  'label' => t('Skip system fields by default')],
		['name' => 'stripUploadFields',  'label' => t('Skip upload fields by default')],
		['name' => 'stripHtml',          'label' => t('Strip HTML from content fields by default')],
		['name' => 'includeSchema',      'label' => t('Include schema summary by default')],
		['name' => 'includeRecordUrls',  'label' => t('Include public URLs by default')],
		['name' => 'aiPromptMode',       'label' => t('Wrap output in AI Prompt preamble by default')],
	];
	foreach ($cbRows as $row) {
		$checked = !empty($settings[$row['name']]) ? ' checked' : '';
		$content .= '<div class="form-group" style="margin-bottom:8px">';
		$content .= '<div class="col-sm-3 control-label">&nbsp;</div>';
		$content .= '<div class="col-sm-9">';
		$content .= '<div class="checkbox" style="margin:0">';
		$content .= '<label><input type="hidden" name="' . htmlencode($row['name']) . '" value="0">';
		$content .= '<input type="checkbox" name="' . htmlencode($row['name']) . '" value="1"' . $checked . '> ';
		$content .= htmlencode($row['label']) . '</label>';
		$content .= '</div></div></div>';
	}

	$content .= '</div>'; // form-horizontal

	// AI preamble
	$content .= '<div class="separator" style="margin-top:20px"><div>' . t('AI Prompt Preamble') . '</div></div>';
	$content .= '<p class="help-block">' . t('Used when "AI Prompt mode" is enabled. Placeholders: {site}, {date}.') . '</p>';
	$content .= '<textarea name="aiPromptPreamble" class="form-control" rows="4" style="font-family:Menlo,Consolas,monospace;font-size:13px">' . htmlencode((string)$settings['aiPromptPreamble']) . '</textarea>';

	// Available tables — checked = appears on the dashboard for export
	$content .= '<div class="separator" style="margin-top:20px"><div>' . t('Available Tables') . '</div></div>';
	$content .= '<p class="help-block">' . t('Check the tables you want to appear on the dashboard. Defaults select every content table and skip system tables (sessions, logs, accounts, plugin internals, etc.).') . '</p>';

	$content .= '<div style="margin-bottom:10px">';
	$content .= '<button type="button" class="btn btn-sm btn-default" onclick="contentExporter_enabledAll(true)" style="margin-right:5px">' . t('Check All') . '</button>';
	$content .= '<button type="button" class="btn btn-sm btn-default" onclick="contentExporter_enabledAll(false)">' . t('Uncheck All') . '</button>';
	$content .= '<button type="button" class="btn btn-sm btn-default" style="margin-left:10px" onclick="contentExporter_enabledDefaults()">' . t('Restore Defaults') . '</button>';
	$content .= '<input type="text" id="contentExporter_enabledFilter" class="form-control" placeholder="' . t('Filter…') . '" style="display:inline-block;width:240px;margin-left:10px" oninput="contentExporter_filterEnabled(this.value)">';
	$content .= '</div>';

	// If the user has not yet saved a custom list, fall back to the auto-default
	$enabledList = $settings['enabledTables'];
	if (!is_array($enabledList)) {
		$enabledList = contentExporter_getDefaultEnabledTables();
	}
	$enabledLower = array_map('strtolower', $enabledList);

	$content .= '<div class="table-responsive"><table class="table table-hover" id="contentExporter_enabledTable">';
	$content .= '<thead><tr><th style="width:50px" class="text-center">' . t('Include') . '</th><th>' . t('Table') . '</th><th>' . t('Section Name') . '</th><th>' . t('Type') . '</th></tr></thead><tbody>';
	foreach ($allTables as $t) {
		$schema   = @loadSchema($t);
		$label    = $schema['menuName'] ?? $t;
		$type     = $schema['menuType'] ?? '';
		$checked  = in_array(strtolower($t), $enabledLower, true) ? ' checked' : '';
		$content .= '<tr>';
		$content .= '<td class="text-center"><input type="checkbox" class="contentExporter_enabledCb" name="enabledTables[]" value="' . htmlencode($t) . '"' . $checked . '></td>';
		$content .= '<td><code>' . htmlencode($t) . '</code></td>';
		$content .= '<td>' . htmlencode((string)$label) . '</td>';
		$content .= '<td><small class="text-muted">' . htmlencode((string)$type) . '</small></td>';
		$content .= '</tr>';
	}
	$content .= '</tbody></table></div>';

	$defaultsJson = json_encode(contentExporter_getDefaultEnabledTables());

	$content .= '<script>
function contentExporter_enabledAll(checked) {
	document.querySelectorAll(".contentExporter_enabledCb").forEach(function(cb) {
		var tr = cb.closest("tr");
		if (tr && tr.style.display !== "none") cb.checked = checked;
	});
}
function contentExporter_enabledDefaults() {
	var defaults = ' . $defaultsJson . ';
	document.querySelectorAll(".contentExporter_enabledCb").forEach(function(cb) {
		cb.checked = defaults.indexOf(cb.value) !== -1;
	});
}
function contentExporter_filterEnabled(value) {
	var v = value.toLowerCase();
	document.querySelectorAll("#contentExporter_enabledTable tbody tr").forEach(function(tr) {
		tr.style.display = tr.textContent.toLowerCase().indexOf(v) === -1 ? "none" : "";
	});
}
</script>';

	$adminUI['CONTENT'] = $content;
	adminUI($adminUI);
}

/**
 * Help page
 */
function contentExporter_adminHelp(): void
{
	$adminUI = [
		'PAGE_TITLE' => [
			t("Plugins")           => '?menu=admin&action=plugins',
			t("Content Exporter")  => '?_pluginAction=contentExporter_adminDashboard',
			t("Help"),
		],
	];

	$c  = contentExporter_getPluginNav('help');

	$c .= '<div class="panel panel-default">';
	$c .= '<div class="panel-heading"><i class="fa-duotone fa-solid fa-circle-info" aria-hidden="true"></i> ' . t('Overview') . '</div>';
	$c .= '<div class="panel-body">';
	$c .= '<p>' . t('Content Exporter reads your CMS Builder database directly and outputs your content in formats developers and AI assistants can actually use. No remote API hops, no extra display files — just log in, pick what you want, and copy/download.') . '</p>';
	$c .= '<p>' . t('Common uses:') . '</p>';
	$c .= '<ul>';
	$c .= '<li>' . t('Hand a single section (FAQs, Services, Articles) to Claude when answering questions about that area.') . '</li>';
	$c .= '<li>' . t('Snapshot the whole site as Markdown to seed an AI conversation about the entire codebase or content.') . '</li>';
	$c .= '<li>' . t('Export to CSV/JSON when migrating or sharing content with another developer.') . '</li>';
	$c .= '<li>' . t('Generate SQL INSERTs to recreate content in another environment.') . '</li>';
	$c .= '</ul>';
	$c .= '</div></div>';

	$c .= '<div class="panel panel-default">';
	$c .= '<div class="panel-heading"><i class="fa-duotone fa-solid fa-list" aria-hidden="true"></i> ' . t('Format Guide') . '</div>';
	$c .= '<div class="panel-body"><dl class="dl-horizontal" style="margin-bottom:0">';
	foreach (contentExporter_getFormats() as $key => $info) {
		$desc = match ($key) {
			'json-pretty' => t('Best general-purpose format. Easy to skim, parses cleanly into Claude.'),
			'json'        => t('Compact JSON when token count matters more than readability.'),
			'markdown'    => t('Section headers per table, record-by-record breakdown. Best for AI conversational input.'),
			'csv'         => t('One block per table. Open in Excel/Sheets. Multi-table outputs are concatenated.'),
			'xml'         => t('Useful for legacy tooling that expects XML.'),
			'yaml'        => t('Readable structured format — good middle ground between JSON and Markdown.'),
			'sql'         => t('INSERT statements you can replay against another CMSB database. No table prefix is added — adjust if needed.'),
			'html'        => t('Self-contained HTML page with simple tables — preview-friendly.'),
			'text'        => t('Plain text dump with separators. Smallest token cost when format does not matter.'),
			default       => '',
		};
		$c .= '<dt><code>' . htmlencode($info['label']) . '</code></dt><dd>' . htmlencode((string)$desc) . '</dd>';
	}
	$c .= '</dl></div></div>';

	$c .= '<div class="panel panel-default">';
	$c .= '<div class="panel-heading"><i class="fa-duotone fa-solid fa-gear" aria-hidden="true"></i> ' . t('Options Explained') . '</div>';
	$c .= '<div class="panel-body"><dl style="margin-bottom:0">';
	$c .= '<dt>' . t('Skip hidden records') . '</dt><dd>' . t('Excludes records with the CMSB hidden flag set.') . '</dd>';
	$c .= '<dt>' . t('Skip system fields') . '</dt><dd>' . t('Removes num, createdDate, updatedDate, createdByUserNum, updatedByUserNum, dragSortOrder.') . '</dd>';
	$c .= '<dt>' . t('Skip upload fields') . '</dt><dd>' . t('Removes file/image upload metadata so the output focuses on content text.') . '</dd>';
	$c .= '<dt>' . t('Strip HTML from content fields') . '</dt><dd>' . t('Converts wysiwyg/textbox HTML into plain text. Good for AI prompts.') . '</dd>';
	$c .= '<dt>' . t('Include schema summary') . '</dt><dd>' . t('Adds a brief field-type/label map at the top so the consumer knows the structure.') . '</dd>';
	$c .= '<dt>' . t('Include public URLs') . '</dt><dd>' . t('Adds _publicUrl when a record has a permalink field.') . '</dd>';
	$c .= '<dt>' . t('AI Prompt mode') . '</dt><dd>' . t('Adds a configurable preamble to the top — paste straight into Claude or ChatGPT and ask your question.') . '</dd>';
	$c .= '</dl></div></div>';

	$c .= '<div class="panel panel-default">';
	$c .= '<div class="panel-heading"><i class="fa-duotone fa-solid fa-table" aria-hidden="true"></i> ' . t('Available Tables') . '</div>';
	$c .= '<div class="panel-body">';
	$c .= '<p>' . t('The Settings page controls which tables appear on the dashboard. Check the boxes for every section you want exportable; uncheck the rest. The defaults include all content tables and skip system tables (sessions, logs, accounts, plugin internals).') . '</p>';
	$c .= '</div></div>';

	$c .= '<div class="panel panel-default">';
	$c .= '<div class="panel-heading"><i class="fa-duotone fa-solid fa-shield" aria-hidden="true"></i> ' . t('Security Note') . '</div>';
	$c .= '<div class="panel-body">';
	$c .= '<p>' . t('This plugin is admin-only. It runs entirely server-side using your existing CMS Builder login — there is no API endpoint, no external token, and downloads include a CSRF token check. Anyone who can read the database via the CMS can already see the data this exposes.') . '</p>';
	$c .= '</div></div>';

	$adminUI['CONTENT'] = $c;
	adminUI($adminUI);
}
