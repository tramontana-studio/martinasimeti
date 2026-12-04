<?php
/**
 * Martina Simeti theme.
 *
 * Everything lives in the theme, with no plugins:
 *   inc/      content model: post types, taxonomies, fields, relationships,
 *             queries, block bindings, request form, admin screens
 *   blocks/   two small server-rendered blocks (related content, request form)
 *   templates/, parts/, theme.json   presentation
 *
 * Note: post types and fields are registered by this theme, so they only exist
 * while it is active. Content stays in the database if you switch themes.
 */

defined( 'ABSPATH' ) || exit;

define( 'MS_CORE_VERSION', '0.3.0' );
define( 'MS_CORE_DIR', get_template_directory() . '/' );

add_action(
	'after_setup_theme',
	static function (): void {
		add_theme_support( 'post-thumbnails' );
		add_theme_support( 'responsive-embeds' );
		add_theme_support( 'html5', array( 'search-form', 'gallery', 'caption', 'style', 'script' ) );
		add_editor_style( 'style.css' );
	}
);

// Block themes do not load style.css by themselves.
add_action(
	'wp_enqueue_scripts',
	static function (): void {
		wp_enqueue_style( 'martinasimeti', get_stylesheet_uri(), array(), MS_CORE_VERSION );
	}
);

require_once MS_CORE_DIR . 'inc/helpers.php';
require_once MS_CORE_DIR . 'inc/post-types.php';
require_once MS_CORE_DIR . 'inc/taxonomies.php';
require_once MS_CORE_DIR . 'inc/fields.php';
require_once MS_CORE_DIR . 'inc/relations.php';
require_once MS_CORE_DIR . 'inc/queries.php';
require_once MS_CORE_DIR . 'inc/bindings.php';
require_once MS_CORE_DIR . 'inc/blocks.php';
require_once MS_CORE_DIR . 'inc/artist-sections.php';
require_once MS_CORE_DIR . 'inc/requests.php';

if ( is_admin() ) {
	require_once MS_CORE_DIR . 'inc/admin.php';
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once MS_CORE_DIR . 'inc/cli.php';
}

/**
 * Rewrite rules: flushed when the theme is activated, and again whenever the
 * version above changes, so pulling new code never leaves stale URLs.
 */
add_action(
	'after_switch_theme',
	static function (): void {
		ms_register_post_types();
		ms_register_taxonomies();
		ms_register_shop_rewrite();
		flush_rewrite_rules();
		update_option( 'ms_core_rewrite_version', MS_CORE_VERSION );
	}
);

add_action(
	'init',
	static function (): void {
		if ( get_option( 'ms_core_rewrite_version' ) !== MS_CORE_VERSION ) {
			flush_rewrite_rules( false );
			update_option( 'ms_core_rewrite_version', MS_CORE_VERSION );
		}
	},
	99
);
