<?php
/*
Plugin Name: Content Exporter
Description: Export website content directly from the database in multiple formats (JSON, Markdown, CSV, XML, YAML, SQL, HTML, Text) for use with developers and AI assistants.
Version: 1.00
CMS Version Required: 3.50
Author: Sagentic Web Design
Author URI: https://www.sagentic.com
*/

// Don't run from command-line
if (inCLI()) {
	return;
}

// Plugin constants
$GLOBALS['CONTENTEXPORTER_PLUGIN']  = true;
$GLOBALS['CONTENTEXPORTER_VERSION'] = '1.00';

// Load helper files
require_once __DIR__ . '/contentExporter_functions.php';
require_once __DIR__ . '/contentExporter_exporters.php';

// Admin UI - only load when in admin area
if (defined('IS_CMS_ADMIN')) {
	require_once __DIR__ . '/contentExporter_admin.php';

	// Register plugin menu pages
	pluginAction_addHandlerAndLink(t('Dashboard'), 'contentExporter_adminDashboard', 'admins');
	pluginAction_addHandlerAndLink(t('Settings'), 'contentExporter_adminSettings', 'admins');
	pluginAction_addHandlerAndLink(t('Help'), 'contentExporter_adminHelp', 'admins');

	// Internal action handlers (not in main menu)
	pluginAction_addHandler('contentExporter_download', 'admins');
}
