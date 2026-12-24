<?php

/**
 * Plugin Name:       CircleOne DataHub-matkailukohteet
 * Plugin URI:        https://github.com/CircleOneFI/circleone-datahub
 * Description:       Tuo kunnan matkailukohteet Visit Finland DataHubista sivustolle, sallii käsin lisätyt kohteet ja näyttää kohteet matkailusivun alasivuina.
 * Version:           0.7.4
 * Requires at least: 7.2
 * Requires PHP:      8.4
 * Author:            CircleOne
 * Author URI:        https://circleone.fi/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       circleone-datahub
 * Update URI:        https://github.com/CircleOneFI/circleone-datahub
 *
 * Copyright (C) 2026 CircleOne / Teemu Jönkkäri
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'VFD_VERSION', '0.7.4' );
define( 'VFD_FILE', __FILE__ );
define( 'VFD_DIR', __DIR__ );

require_once VFD_DIR . '/includes/class-vfd-logger.php';
require_once VFD_DIR . '/includes/class-vfd-settings.php';
require_once VFD_DIR . '/includes/class-vfd-client.php';
require_once VFD_DIR . '/includes/class-vfd-lang.php';
require_once VFD_DIR . '/includes/enum-vfd-source.php';
require_once VFD_DIR . '/includes/class-vfd-fields.php';
require_once VFD_DIR . '/includes/class-vfd-store.php';
require_once VFD_DIR . '/includes/class-vfd-categories.php';
require_once VFD_DIR . '/includes/class-vfd-images.php';
require_once VFD_DIR . '/includes/class-vfd-translator.php';
require_once VFD_DIR . '/includes/class-vfd-translations.php';
require_once VFD_DIR . '/includes/enum-vfd-sync-mode.php';
require_once VFD_DIR . '/includes/enum-vfd-sync-step.php';
require_once VFD_DIR . '/includes/class-vfd-sync.php';
require_once VFD_DIR . '/includes/class-vfd-travel-page.php';
require_once VFD_DIR . '/includes/class-vfd-tree.php';
require_once VFD_DIR . '/includes/class-vfd-editor.php';
require_once VFD_DIR . '/includes/class-vfd-admin.php';
require_once VFD_DIR . '/includes/functions.php';
require_once VFD_DIR . '/includes/class-vfd-updater.php';
require_once VFD_DIR . '/includes/class-vfd-markdown.php';

// Updates come from the releases of the public GitHub repository, without a token.
( new Vfd_Updater( __FILE__, 'CircleOneFI/circleone-datahub' ) )->register();

/**
 * ACF Pro provides the field storage (repeaters, gallery). Without it the
 * plugin only shows a notice: nothing else is hooked, so nothing can fatal.
 */
function vfd_has_acf_pro(): bool {
	return defined( 'ACF_PRO' ) && ACF_PRO && function_exists( 'acf_add_local_field_group' ) && function_exists( 'update_field' );
}

function vfd_boot(): void {
	load_plugin_textdomain( 'circleone-datahub', false, dirname( plugin_basename( VFD_FILE ) ) . '/languages' );
	if ( ! vfd_has_acf_pro() ) {
		add_action( 'admin_notices', array( 'Vfd_Admin', 'acf_missing_notice' ) );
		return;
	}

	add_action( 'init', array( 'Vfd_Store', 'register' ) );
	add_action( 'init', array( 'Vfd_Sync', 'register_hooks' ) );
	add_action( 'init', array( 'Vfd_Travel_Page', 'register' ), 20 );
	add_action( 'acf/include_fields', array( 'Vfd_Fields', 'register' ) );
	add_filter( 'pll_get_post_types', array( 'Vfd_Store', 'polylang_post_types' ), 10, 2 );
	add_filter( 'pll_get_taxonomies', array( 'Vfd_Store', 'polylang_taxonomies' ), 10, 2 );
	Vfd_Tree::register();
	Vfd_Translations::register();
	Vfd_Lang::register();
	Vfd_Images::register();
	Vfd_Markdown::register();
	Vfd_Editor::register();
	Vfd_Admin::register();

	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		require_once VFD_DIR . '/includes/class-vfd-cli.php';
		WP_CLI::add_command( 'vfd', 'Vfd_Cli' );
	}
}
add_action( 'plugins_loaded', 'vfd_boot' );

function vfd_activate(): void {
	if ( ! vfd_has_acf_pro() ) {
		return;
	}
	Vfd_Sync::activate();
	Vfd_Store::register();
	Vfd_Travel_Page::refresh_paths();
	flush_rewrite_rules( false );
}
register_activation_hook( __FILE__, 'vfd_activate' );

function vfd_deactivate(): void {
	Vfd_Sync::deactivate();
	flush_rewrite_rules( false );
}
register_deactivation_hook( __FILE__, 'vfd_deactivate' );
