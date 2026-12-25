<?php

/**
 * Remove the plugin's data on uninstall. Käsin lisätyt kohteet and
 * kategoriat are kept (see Vfd_Uninstaller).
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-vfd-logger.php';
require_once __DIR__ . '/includes/class-vfd-settings.php';
require_once __DIR__ . '/includes/class-vfd-client.php';
require_once __DIR__ . '/includes/class-vfd-lang.php';
require_once __DIR__ . '/includes/enum-vfd-source.php';
require_once __DIR__ . '/includes/class-vfd-fields.php';
require_once __DIR__ . '/includes/class-vfd-store.php';
require_once __DIR__ . '/includes/class-vfd-categories.php';
require_once __DIR__ . '/includes/class-vfd-images.php';
require_once __DIR__ . '/includes/class-vfd-translator.php';
require_once __DIR__ . '/includes/class-vfd-translations.php';
require_once __DIR__ . '/includes/enum-vfd-sync-mode.php';
require_once __DIR__ . '/includes/enum-vfd-sync-step.php';
require_once __DIR__ . '/includes/class-vfd-sync.php';
require_once __DIR__ . '/includes/class-vfd-travel-page.php';
require_once __DIR__ . '/includes/class-vfd-upgrade.php';
require_once __DIR__ . '/includes/class-vfd-uninstaller.php';

// get_field() and update_field() may be gone with ACF; the uninstaller only reads post meta.
Vfd_Store::register();
Vfd_Uninstaller::run();
