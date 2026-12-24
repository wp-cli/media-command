<?php

if ( ! class_exists( 'WP_CLI' ) ) {
	return;
}

$wpcli_media_autoloader = __DIR__ . '/vendor/autoload.php';
if ( file_exists( $wpcli_media_autoloader ) ) {
	require_once $wpcli_media_autoloader;
}

/**
 * Check for Imagick and GD extensions availability.
 *
 * @throws \WP_CLI\ExitException
 */
$wpcli_media_assert_image_editor_support = function () {
	if ( ! wp_image_editor_supports() ) {
		WP_CLI::error(
			'No support for generating images found. '
			. 'Please install the Imagick or GD PHP extensions.'
		);
	}
};

WP_CLI::add_command( 'media', 'Media_Command' );

// Keep the image editor check on existing subcommands; `find-orphans` is read-only.
foreach ( [ 'fix-orientation', 'image-size', 'import', 'prune', 'regenerate', 'replace' ] as $wpcli_media_subcommand ) {
	WP_CLI::add_hook( "before_invoke:media {$wpcli_media_subcommand}", $wpcli_media_assert_image_editor_support );
}
