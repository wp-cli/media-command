<?php

use WP_CLI\Utils;
use WP_CLI\Path;

/**
 * Imports files as attachments, regenerates thumbnails, replaces existing attachment files, or lists registered image sizes.
 *
 * ## EXAMPLES
 *
 *     # Re-generate all thumbnails, without confirmation.
 *     $ wp media regenerate --yes
 *     Found 3 images to regenerate.
 *     1/3 Regenerated thumbnails for "Sydney Harbor Bridge" (ID 760).
 *     2/3 Regenerated thumbnails for "Boardwalk" (ID 757).
 *     3/3 Regenerated thumbnails for "Sunburst Over River" (ID 756).
 *     Success: Regenerated 3 of 3 images.
 *
 *     # Import a local image and set it to be the featured image for a post.
 *     $ wp media import ~/Downloads/image.png --post_id=123 --title="A downloaded picture" --featured_image
 *     Imported file '/home/person/Downloads/image.png' as attachment ID 1753 and attached to post 123 as featured image.
 *     Success: Imported 1 of 1 images.
 *
 *     # Import an image from STDIN.
 *     $ curl http://example.com/image.jpg | wp media import -
 *     Imported file 'STDIN' as attachment ID 1754.
 *     Success: Imported 1 of 1 items.
 *
 *     # List all registered image sizes
 *     $ wp media image-size
 *     +---------------------------+-------+--------+-------+
 *     | name                      | width | height | crop  |
 *     +---------------------------+-------+--------+-------+
 *     | full                      |       |        | N/A   |
 *     | twentyfourteen-full-width | 1038  | 576    | hard  |
 *     | large                     | 1024  | 1024   | soft  |
 *     | medium_large              | 768   | 0      | soft  |
 *     | medium                    | 300   | 300    | soft  |
 *     | thumbnail                 | 150   | 150    | hard  |
 *     +---------------------------+-------+--------+-------+
 *
 *     # Fix orientation for specific images.
 *     $ wp media fix-orientation 63
 *     1/1 Fixing orientation for "Portrait_6" (ID 63).
 *     Success: Fixed 1 of 1 images.
 *
 *     # Remove all generated thumbnails, without confirmation.
 *     $ wp media prune --yes
 *     Found 3 images to prune.
 *     1/3 Pruned thumbnails for "Sydney Harbor Bridge" (ID 760).
 *     2/3 Pruned thumbnails for "Boardwalk" (ID 757).
 *     3/3 Pruned thumbnails for "Sunburst Over River" (ID 756).
 *     Success: Pruned 3 of 3 images.
 *
 * @package wp-cli
 */
class Media_Command extends WP_CLI_Command {

	/**
	 * Clear the WP object cache after this many regenerations/imports.
	 *
	 * @var integer
	 */
	const WP_CLEAR_OBJECT_CACHE_INTERVAL = 500;

	/**
	 * @var string|null
	 */
	private $destination_dir;

	/**
	 * Regenerates thumbnails for one or more attachments.
	 *
	 * ## OPTIONS
	 *
	 * [<attachment-id>...]
	 * : One or more IDs of the attachments to regenerate.
	 *
	 * [--image_size=<image_size>...]
	 * : Name of the image size to regenerate. Repeat the flag to specify multiple. Only thumbnails of specified image size(s) will be regenerated, thumbnails of other image sizes will not.
	 *
	 * [--skip-delete]
	 * : Skip deletion of the original thumbnails. If your thumbnails are linked from sources outside your control, it's likely best to leave them around. Defaults to false.
	 *
	 * [--only-missing]
	 * : Only generate thumbnails for images missing image sizes. Implies --skip-delete.
	 *
	 * [--delete-unknown]
	 * : Only delete thumbnails for old unregistered image sizes. Cannot be combined with --only-missing, --image_size, --skip-delete, or --update-attachment-refs.
	 *
	 * [--update-attachment-refs]
	 * : Update references to regenerated thumbnails in post content.
	 *
	 * [--yes]
	 * : Answer yes to the confirmation message. Confirmation only shows when no IDs passed as arguments.
	 *
	 * ## EXAMPLES
	 *
	 *     # Regenerate thumbnails for given attachment IDs.
	 *     $ wp media regenerate 123 124 125
	 *     Found 3 images to regenerate.
	 *     1/3 Regenerated thumbnails for "Vertical Image" (ID 123).
	 *     2/3 Regenerated thumbnails for "Horizontal Image" (ID 124).
	 *     3/3 Regenerated thumbnails for "Beautiful Picture" (ID 125).
	 *     Success: Regenerated 3 of 3 images.
	 *
	 *     # Regenerate all thumbnails, without confirmation.
	 *     $ wp media regenerate --yes
	 *     Found 3 images to regenerate.
	 *     1/3 Regenerated thumbnails for "Sydney Harbor Bridge" (ID 760).
	 *     2/3 Regenerated thumbnails for "Boardwalk" (ID 757).
	 *     3/3 Regenerated thumbnails for "Sunburst Over River" (ID 756).
	 *     Success: Regenerated 3 of 3 images.
	 *
	 *     # Re-generate all thumbnails that have IDs between 1000 and 2000.
	 *     $ seq 1000 2000 | xargs wp media regenerate
	 *     Found 4 images to regenerate.
	 *     1/4 Regenerated thumbnails for "Vertical Featured Image" (ID 1027).
	 *     2/4 Regenerated thumbnails for "Horizontal Featured Image" (ID 1022).
	 *     3/4 Regenerated thumbnails for "Unicorn Wallpaper" (ID 1045).
	 *     4/4 Regenerated thumbnails for "I Am Worth Loving Wallpaper" (ID 1023).
	 *     Success: Regenerated 4 of 4 images.
	 *
	 *     # Re-generate only the thumbnails of "large" image size for all images.
	 *     $ wp media regenerate --image_size=large
	 *     Do you really want to regenerate the "large" image size for all images? [y/n] y
	 *     Found 3 images to regenerate.
	 *     1/3 Regenerated "large" thumbnail for "Sydney Harbor Bridge" (ID 760).
	 *     2/3 No "large" thumbnail regeneration needed for "Boardwalk" (ID 757).
	 *     3/3 Regenerated "large" thumbnail for "Sunburst Over River" (ID 756).
	 *     Success: Regenerated 3 of 3 images.
	 *
	 *     # Re-generate only the thumbnails of "large" and "medium" image sizes for all images.
	 *     $ wp media regenerate --image_size=large --image_size=medium
	 *     Do you really want to regenerate the "large", "medium" image sizes for all images? [y/n] y
	 *     Found 3 images to regenerate.
	 *     1/3 Regenerated "large", "medium" thumbnails for "Sydney Harbor Bridge" (ID 760).
	 *     2/3 No "large", "medium" thumbnail regeneration needed for "Boardwalk" (ID 757).
	 *     3/3 Regenerated "large", "medium" thumbnails for "Sunburst Over River" (ID 756).
	 *     Success: Regenerated 3 of 3 images.
	 *
	 * @param string[] $args Positional arguments.
	 * @param array{image_size?: string|string[], 'skip-delete'?: bool, 'only-missing'?: bool, 'delete-unknown'?: bool, 'update-attachment-refs'?: bool, yes?: bool} $assoc_args Associative arguments.
	 * @return void
	 */
	public function regenerate( $args, $assoc_args = array() ) {
		// Extract image_size separately as it may be a string or an array of strings.
		$image_size_raw = $assoc_args['image_size'] ?? null;
		unset( $assoc_args['image_size'] );

		// Normalize to an array: with WP-CLI 3.x and the ellipsis syntax, repeated flags yield an array.
		// With earlier versions a single string is returned.
		$image_sizes = array();
		if ( null !== $image_size_raw ) {
			$image_sizes = is_array( $image_size_raw ) ? $image_size_raw : [ $image_size_raw ];
		}

		if ( $image_sizes ) {
			$registered_sizes = get_intermediate_image_sizes();
			foreach ( $image_sizes as $size ) {
				if ( ! in_array( $size, $registered_sizes, true ) ) {
					WP_CLI::error( sprintf( 'Unknown image size "%s".', $size ) );
				}
			}
		}

		$only_missing           = Utils\get_flag_value( $assoc_args, 'only-missing', false );
		$delete_unknown         = Utils\get_flag_value( $assoc_args, 'delete-unknown', false );
		$skip_delete_flag       = Utils\get_flag_value( $assoc_args, 'skip-delete', false );
		$update_attachment_refs = Utils\get_flag_value( $assoc_args, 'update-attachment-refs', false );

		if ( $delete_unknown ) {
			$conflicts = array_filter(
				array(
					'--only-missing'           => $only_missing,
					'--image_size'             => (bool) $image_sizes,
					'--skip-delete'            => $skip_delete_flag,
					'--update-attachment-refs' => $update_attachment_refs,
				)
			);
			if ( $conflicts ) {
				WP_CLI::error( sprintf( '--delete-unknown cannot be used with %s.', implode( ', ', array_keys( $conflicts ) ) ) );
			}
		}

		// --only-missing is non-destructive: existing thumbnails must not be deleted before
		// only the missing sizes are generated.
		$skip_delete = $only_missing || $skip_delete_flag;

		if ( empty( $args ) ) {
			if ( $image_sizes ) {
				WP_CLI::confirm(
					sprintf(
						'Do you really want to regenerate the %s for all images?',
						$this->get_image_sizes_description( $image_sizes, 'image size' )
					),
					$assoc_args
				);
			} else {
				WP_CLI::confirm( 'Do you really want to regenerate all images?', $assoc_args );
			}
		}

		$additional_mime_types = array();

		if ( Utils\wp_version_compare( '4.7', '>=' ) ) {
			$additional_mime_types[] = 'application/pdf';
		}

		$images = $this->get_images( $args, $additional_mime_types );
		$posts  = $images->posts;
		$count  = $images->post_count;

		if ( ! $count || ! is_array( $posts ) ) {
			WP_CLI::warning( 'No images found.' );
			return;
		}

		WP_CLI::log(
			sprintf(
				'Found %1$d %2$s to regenerate.',
				$count,
				_n( 'image', 'images', $count )
			)
		);

		if ( $image_sizes ) {
			$image_size_filters = $this->add_image_size_filters( $image_sizes );
		}

		$number    = 0;
		$successes = 0;
		$errors    = 0;
		$skips     = 0;

		/**
		 * @var int $post_id
		 */
		foreach ( $posts as $post_id ) {
			++$number;
			if ( 0 === $number % self::WP_CLEAR_OBJECT_CACHE_INTERVAL ) {
				// @phpstan-ignore function.deprecated
				Utils\wp_clear_object_cache();
			}
			$this->process_regeneration( $post_id, $skip_delete, $only_missing, $delete_unknown, $image_sizes, $update_attachment_refs, $number . '/' . $count, $successes, $errors, $skips );
		}

		if ( isset( $image_size_filters ) ) {
			$this->remove_image_size_filters( $image_size_filters );
		}

		Utils\report_batch_operation_results( 'image', 'regenerate', $count, $successes, $errors, $skips );
	}

	/**
	 * Removes all generated image files for one or more attachments.
	 *
	 * Generated image files for registered sizes can be recreated with
	 * `wp media regenerate`. Thumbnails for image sizes that are no longer
	 * registered are kept by default because they cannot be regenerated; use
	 * `--remove-abandoned` to remove them as well.
	 *
	 * ## OPTIONS
	 *
	 * [<attachment-id>...]
	 * : One or more IDs of the attachments to prune.
	 *
	 * [--image_size=<image_size>...]
	 * : Name of the image size to remove. Repeat the flag to specify multiple. Only thumbnails of specified image size(s) will be removed, thumbnails of other image sizes will not.
	 *
	 * [--remove-abandoned]
	 * : Also remove thumbnails for image sizes that are no longer registered.
	 *
	 * [--yes]
	 * : Answer yes to the confirmation message. Confirmation only shows when no IDs passed as arguments.
	 *
	 * ## EXAMPLES
	 *
	 *     # Remove all generated thumbnails for all images, without confirmation.
	 *     $ wp media prune --yes
	 *     Found 3 images to prune.
	 *     1/3 Pruned thumbnails for "Sydney Harbor Bridge" (ID 760).
	 *     2/3 Pruned thumbnails for "Boardwalk" (ID 757).
	 *     3/3 Pruned thumbnails for "Sunburst Over River" (ID 756).
	 *     Success: Pruned 3 of 3 images.
	 *
	 *     # Remove only the "large" thumbnails for all images.
	 *     $ wp media prune --image_size=large
	 *     Do you really want to prune the "large" image size for all images? [y/n] y
	 *     Found 3 images to prune.
	 *     1/3 Pruned thumbnails for "Sydney Harbor Bridge" (ID 760).
	 *     2/3 Pruned thumbnails for "Boardwalk" (ID 757).
	 *     3/3 Pruned thumbnails for "Sunburst Over River" (ID 756).
	 *     Success: Pruned 3 of 3 images.
	 *
	 *     # Remove all thumbnails including those for unregistered sizes.
	 *     $ wp media prune --remove-abandoned --yes
	 *     Found 3 images to prune.
	 *     1/3 Pruned thumbnails for "Sydney Harbor Bridge" (ID 760).
	 *     2/3 Pruned thumbnails for "Boardwalk" (ID 757).
	 *     3/3 Pruned thumbnails for "Sunburst Over River" (ID 756).
	 *     Success: Pruned 3 of 3 images.
	 *
	 * @param string[] $args Positional arguments.
	 * @param array{image_size?: string|string[], 'remove-abandoned'?: bool, yes?: bool} $assoc_args Associative arguments.
	 * @return void
	 */
	public function prune( $args, $assoc_args = array() ) {
		// Extract image_size separately as it may be a string or an array of strings.
		$image_size_raw = $assoc_args['image_size'] ?? null;
		unset( $assoc_args['image_size'] );

		// Normalize to an array: with WP-CLI 3.x and the ellipsis syntax, repeated flags yield an array.
		// With earlier versions a single string is returned.
		$image_sizes = array();
		if ( null !== $image_size_raw ) {
			$image_sizes = is_array( $image_size_raw ) ? $image_size_raw : [ $image_size_raw ];
		}

		if ( $image_sizes ) {
			$registered_sizes = get_intermediate_image_sizes();
			foreach ( $image_sizes as $size ) {
				if ( ! in_array( $size, $registered_sizes, true ) ) {
					WP_CLI::error( sprintf( 'Unknown image size "%s".', $size ) );
				}
			}
		}

		$remove_abandoned = Utils\get_flag_value( $assoc_args, 'remove-abandoned', false );

		if ( empty( $args ) ) {
			if ( $image_sizes ) {
				WP_CLI::confirm(
					sprintf(
						'Do you really want to prune the %s for all images?',
						$this->get_image_sizes_description( $image_sizes, 'image size' )
					),
					$assoc_args
				);
			} else {
				WP_CLI::confirm( 'Do you really want to prune all images?', $assoc_args );
			}
		}

		$additional_mime_types = array();

		if ( Utils\wp_version_compare( '4.7', '>=' ) ) {
			$additional_mime_types[] = 'application/pdf';
		}

		$images = $this->get_images( $args, $additional_mime_types );
		$posts  = $images->posts;
		$count  = $images->post_count;

		if ( ! $count || ! is_array( $posts ) ) {
			WP_CLI::warning( 'No images found.' );
			return;
		}

		WP_CLI::log(
			sprintf(
				'Found %1$d %2$s to prune.',
				$count,
				_n( 'image', 'images', $count )
			)
		);

		$number    = 0;
		$successes = 0;
		$errors    = 0;
		$skips     = 0;

		/**
		 * @var int $post_id
		 */
		foreach ( $posts as $post_id ) {
			++$number;
			if ( 0 === $number % self::WP_CLEAR_OBJECT_CACHE_INTERVAL ) {
				// @phpstan-ignore function.deprecated
				Utils\wp_clear_object_cache();
			}
			$this->process_prune( $post_id, $image_sizes, $remove_abandoned, $number . '/' . $count, $successes, $errors, $skips );
		}

		Utils\report_batch_operation_results( 'image', 'prune', $count, $successes, $errors, $skips );
	}

	/**
	 * Creates attachments from local files or URLs.
	 *
	 * ## OPTIONS
	 *
	 * <file>...
	 * : Path to file or files to be imported. Supports the glob(3) capabilities of the current shell.
	 *     If file is recognized as a URL (for example, with a scheme of http or ftp), the file will be
	 *     downloaded to a temp file before being sideloaded.
	 *     Use '-' to read file data from STDIN.
	 *
	 * [--post_id=<post_id>]
	 * : ID of the post to attach the imported files to.
	 *
	 * [--post_name=<post_name>]
	 * : Name of the post to attach the imported files to.
	 *
	 * [--file_name=<name>]
	 * : Attachment name (post_name field).
	 *
	 * [--title=<title>]
	 * : Attachment title (post title field).
	 *
	 * [--caption=<caption>]
	 * : Caption for attachment (post excerpt field).
	 *
	 * [--alt=<alt_text>]
	 * : Alt text for image (saved as post meta).
	 *
	 * [--desc=<description>]
	 * : "Description" field (post content) of attachment post.
	 *
	 * [--skip-copy]
	 * : If set, media files (local only) are imported to the library but not moved on disk.
	 * File names will not be run through wp_unique_filename() with this set. When used, files
	 * will remain at their current location and will not be copied into any destination directory.
	 *
	 * [--destination-dir=<destination-dir>]
	 * : Path to the destination directory for uploaded imported files.
	 * Can be absolute or relative to ABSPATH. Ignored when used together with --skip-copy, as
	 * files are not moved on disk in that case.
	 *
	 * [--preserve-filetime]
	 * : Use the file modified time as the post published & modified dates.
	 * Remote files will always use the current time.
	 *
	 * [--featured_image]
	 * : If set, set the imported image as the Featured Image of the post it is attached to.
	 *
	 * [--skip-duplicates]
	 * : If set, media files that have already been imported will be skipped.
	 *
	 * [--porcelain[=<field>]]
	 * : Output a single field for each imported image. Defaults to attachment ID when used as flag.
	 * ---
	 * options:
	 *   - url
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # Import all jpgs in the current user's "Pictures" directory, not attached to any post.
	 *     $ wp media import ~/Pictures/**\/*.jpg
	 *     Imported file '/home/person/Pictures/landscape-photo.jpg' as attachment ID 1751.
	 *     Imported file '/home/person/Pictures/fashion-icon.jpg' as attachment ID 1752.
	 *     Success: Imported 2 of 2 items.
	 *
	 *     # Import a local image and set it to be the post thumbnail for a post.
	 *     $ wp media import ~/Downloads/image.png --post_id=123 --title="A downloaded picture" --featured_image
	 *     Imported file '/home/person/Downloads/image.png' as attachment ID 1753 and attached to post 123 as featured image.
	 *     Success: Imported 1 of 1 images.
	 *
	 *     # Import a local image, but set it as the featured image for all posts.
	 *     # 1. Import the image and get its attachment ID.
	 *     # 2. Assign the attachment ID as the featured image for all posts.
	 *     $ ATTACHMENT_ID="$(wp media import ~/Downloads/image.png --porcelain)"
	 *     $ wp post list --post_type=post --format=ids | xargs -d ' ' -I % wp post meta add % _thumbnail_id $ATTACHMENT_ID
	 *     Success: Added custom field.
	 *     Success: Added custom field.
	 *
	 *     # Import an image from the web.
	 *     $ wp media import http://s.wordpress.org/style/images/wp-header-logo.png --title='The WordPress logo' --alt="Semantic personal publishing"
	 *     Imported file 'http://s.wordpress.org/style/images/wp-header-logo.png' as attachment ID 1755.
	 *     Success: Imported 1 of 1 images.
	 *
	 *     # Get the URL for an attachment after import.
	 *     $ wp media import http://s.wordpress.org/style/images/wp-header-logo.png --porcelain | xargs -I {} wp post list --post__in={} --field=url --post_type=attachment
	 *     http://wordpress-develop.dev/wp-header-logo/
	 *
	 *     # Import an image from STDIN.
	 *     $ curl http://example.com/image.jpg | wp media import - --title="From STDIN"
	 *     Imported file 'STDIN' as attachment ID 1756.
	 *     Success: Imported 1 of 1 items.
	 *
	 * @param string[] $args Positional arguments.
	 * @param array{post_id?: string, post_name?: string, file_name?: string, title?: string, caption?: string, alt?: string, desc?: string, 'skip-copy'?: bool, 'destination-dir'?: string, 'preserve-filetime'?: bool, featured_image?: bool, 'skip-duplicates'?: bool, porcelain?: bool|string} $assoc_args Associative arguments.
	 * @return void
	 */
	public function import( $args, $assoc_args = array() ) {
		$assoc_args = wp_parse_args(
			$assoc_args,
			array(
				'file_name'       => '',
				'title'           => '',
				'caption'         => '',
				'alt'             => '',
				'desc'            => '',
				'post_name'       => '',
				'destination-dir' => '',
			)
		);

		// Assume the most generic term
		$noun = 'item';

		// Current site's timezone offset.

		// @phpstan-ignore cast.double
		$gmt_offset = (float) get_option( 'gmt_offset' );

		// Use the noun `image` when sure the media file is an image
		if ( Utils\get_flag_value( $assoc_args, 'featured_image' ) || $assoc_args['alt'] ) {
			$noun = 'image';
		}

		$porcelain = Utils\get_flag_value( $assoc_args, 'porcelain' );

		$post_id = 0;
		if ( isset( $assoc_args['post_id'] ) ) {
			$post_id = (int) $assoc_args['post_id'];
			if ( $post_id <= 0 || ! get_post( $post_id ) ) {
				WP_CLI::warning( 'Invalid --post_id' );
				$post_id = 0;
			}
		}

		$destdir               = Utils\get_flag_value( $assoc_args, 'destination-dir' );
		$this->destination_dir = $destdir;
		$filter_upload_dir     = function ( $uploads ) {
			return $this->filter_upload_dir( $uploads );
		};

		$number    = 0;
		$successes = 0;
		$errors    = 0;
		$skips     = 0;
		foreach ( $args as $file ) {
			++$number;
			if ( 0 === $number % self::WP_CLEAR_OBJECT_CACHE_INTERVAL ) {
				// @phpstan-ignore function.deprecated
				Utils\wp_clear_object_cache();
			}

			// Handle STDIN input
			if ( '-' === $file ) {
				if ( ! Utils\has_stdin() ) {
					WP_CLI::warning( 'Unable to import file from STDIN. Reason: No input provided.' );
					++$errors;
					continue;
				}

				// Read from STDIN and save to a temporary file
				// Stream STDIN directly to temp file to avoid memory issues with large files
				$stdin_handle = fopen( 'php://stdin', 'rb' );
				if ( false === $stdin_handle ) {
					WP_CLI::warning( 'Unable to import file from STDIN. Reason: Could not open STDIN.' );
					++$errors;
					continue;
				}

				// Create a temporary file to store STDIN content
				$tempfile = wp_tempnam( 'wp-media-import-' );
				if ( false === $tempfile ) {
					fclose( $stdin_handle );
					WP_CLI::warning( 'Unable to import file from STDIN. Reason: Could not create temporary file.' );
					++$errors;
					continue;
				}

				$temp_handle = fopen( $tempfile, 'wb' );
				if ( false === $temp_handle ) {
					fclose( $stdin_handle );
					WP_CLI::warning( 'Unable to import file from STDIN. Reason: Could not write to temporary file.' );
					++$errors;
					continue;
				}

				// Stream data from STDIN to temp file
				$bytes_copied = stream_copy_to_stream( $stdin_handle, $temp_handle );
				fclose( $stdin_handle );
				fclose( $temp_handle );

				if ( false === $bytes_copied || 0 === $bytes_copied ) {
					WP_CLI::warning( 'Unable to import file from STDIN. Reason: No input provided.' );
					++$errors;
					continue;
				}

				// Determine file extension from content
				$mimetype = function_exists( 'mime_content_type' ) ? mime_content_type( $tempfile ) : '';

				// Map MIME type to extension
				$ext = '';
				if ( $mimetype && function_exists( 'wp_get_mime_types' ) ) {
					$mime_types = wp_get_mime_types();
					foreach ( $mime_types as $exts => $mime ) {
						if ( $mime === $mimetype ) {
							$ext_array = explode( '|', $exts );
							$ext       = '.' . $ext_array[0];
							break;
						}
					}
				}

				// Generate filename with proper extension
				$name = 'stdin-' . time() . $ext;

				$orig_filename = 'STDIN';
				$file_time     = '';
			} else {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- parse_url will only be used in absence of wp_parse_url.
				$is_file_remote = function_exists( 'wp_parse_url' ) ? wp_parse_url( $file, PHP_URL_HOST ) : parse_url( $file, PHP_URL_HOST );
				$orig_filename  = $file;
				$file_time      = '';

				if ( empty( $is_file_remote ) ) {
					if ( ! file_exists( $file ) ) {
						WP_CLI::warning( "Unable to import file '$file'. Reason: File doesn't exist." );
						++$errors;
						continue;
					}
					// With --skip-copy the path is stored as-is, so a relative one would not resolve against the uploads directory.
					if ( Utils\get_flag_value( $assoc_args, 'skip-copy' ) && ! Path::is_absolute( $file ) ) {
						$file = $this->get_absolute_path( $file );
					}
					$src_basename = Path::basename( $file );
					if ( Utils\get_flag_value( $assoc_args, 'skip-duplicates' ) ) {
						$check_basename = $src_basename;
						if ( ! empty( $assoc_args['file_name'] ) ) {
							$resolved_name = $this->get_image_name( $src_basename, $assoc_args['file_name'] );
							if ( ! empty( $resolved_name ) ) {
								$check_basename = $resolved_name;
							}
						}
						$existing = $this->find_duplicate_attachment( $check_basename );
						if ( false !== $existing ) {
							if ( ! $porcelain ) {
								WP_CLI::log( "Skipped importing file '$orig_filename'. Reason: already exists as attachment ID $existing." );
							}
							++$skips;
							continue;
						}
					}
					if ( Utils\get_flag_value( $assoc_args, 'skip-copy' ) ) {
						$tempfile = $file;
					} else {
						$tempfile = $this->make_copy( $file );
					}
					$name = $src_basename;

					if ( Utils\get_flag_value( $assoc_args, 'preserve-filetime' ) ) {
						$file_time = @filemtime( $file );
					}
				} else {
					$src_basename = explode( '?', Path::basename( $file ), 2 )[0];
					if ( Utils\get_flag_value( $assoc_args, 'skip-duplicates' ) ) {
						$check_basename = $src_basename;
						if ( ! empty( $assoc_args['file_name'] ) ) {
							$resolved_name = $this->get_image_name( $src_basename, $assoc_args['file_name'] );
							if ( ! empty( $resolved_name ) ) {
								$check_basename = $resolved_name;
							}
						}
						$existing = $this->find_duplicate_attachment( $check_basename );
						if ( false !== $existing ) {
							if ( ! $porcelain ) {
								WP_CLI::log( "Skipped importing file '$orig_filename'. Reason: already exists as attachment ID $existing." );
							}
							++$skips;
							continue;
						}
					}
					$tempfile = download_url( $file );
					if ( is_wp_error( $tempfile ) ) {
						WP_CLI::warning(
							sprintf(
								"Unable to import file '%s'. Reason: %s",
								$file,
								implode( ', ', $tempfile->get_error_messages() )
							)
						);
						++$errors;
						continue;
					}
					$name = $src_basename;
				}
			}

			if ( ! empty( $assoc_args['file_name'] ) ) {
				$image_name = $this->get_image_name( $name, $assoc_args['file_name'] );
				$name       = ! empty( $image_name ) ? $image_name : $name;
			}

			$file_array = array(
				'tmp_name' => $tempfile,
				'name'     => $name,
			);

			$post_array = array(
				'post_title'   => $assoc_args['title'],
				'post_excerpt' => $assoc_args['caption'],
				'post_content' => $assoc_args['desc'],
				'post_name'    => $assoc_args['post_name'],
			);

			if ( ! empty( $file_time ) ) {
				$post_array['post_date']         = gmdate( 'Y-m-d H:i:s', (int) ( $file_time + ( $gmt_offset * HOUR_IN_SECONDS ) ) );
				$post_array['post_date_gmt']     = gmdate( 'Y-m-d H:i:s', $file_time );
				$post_array['post_modified']     = gmdate( 'Y-m-d H:i:s', (int) ( $file_time + ( $gmt_offset * HOUR_IN_SECONDS ) ) );
				$post_array['post_modified_gmt'] = gmdate( 'Y-m-d H:i:s', $file_time );
			}

			$post_array = wp_slash( $post_array );

			// use image exif/iptc data for title and caption defaults if possible
			if ( empty( $post_array['post_title'] ) || empty( $post_array['post_excerpt'] ) ) {
				// @codingStandardsIgnoreStart
				$image_meta = @wp_read_image_metadata( $tempfile );
				// @codingStandardsIgnoreEnd
				if ( ! empty( $image_meta ) ) {
					if ( empty( $post_array['post_title'] ) && trim( $image_meta['title'] ) && ! is_numeric( sanitize_title( $image_meta['title'] ) ) ) {
						$post_array['post_title'] = $image_meta['title'];
					}

					if ( empty( $post_array['post_excerpt'] ) && trim( $image_meta['caption'] ) ) {
						$post_array['post_excerpt'] = $image_meta['caption'];
					}
				}
			}

			if ( empty( $post_array['post_title'] ) ) {
				// For STDIN imports, use the generated filename instead of the '-' argument
				$title_source             = ( '-' === $file ) ? $name : $file;
				$post_array['post_title'] = preg_replace( '/\.[^.]+$/', '', Path::basename( $title_source ) );
			}

			if ( Utils\get_flag_value( $assoc_args, 'skip-copy' ) ) {
				$wp_filetype                  = wp_check_filetype( $file, null );
				$post_array['post_mime_type'] = $wp_filetype['type'];
				$post_array['post_status']    = 'inherit';

				$success = wp_insert_attachment( $post_array, $file, $post_id );
				if ( is_wp_error( $success ) ) {
					WP_CLI::warning(
						sprintf(
							"Unable to insert file '%s'. Reason: %s",
							$orig_filename,
							implode( ', ', $success->get_error_messages() )
						)
					);
					++$errors;
					continue;
				}
				wp_update_attachment_metadata( $success, wp_generate_attachment_metadata( $success, $file ) );
			} else {

				if ( ! empty( $destdir ) ) {
					add_filter( 'upload_dir', $filter_upload_dir, PHP_INT_MAX );
				}

				// Deletes the temporary file.

				$success = media_handle_sideload( $file_array, $post_id, $assoc_args['title'], $post_array );
				if ( is_wp_error( $success ) ) {
					WP_CLI::warning(
						sprintf(
							"Unable to import file '%s'. Reason: %s",
							$orig_filename,
							implode( ', ', $success->get_error_messages() )
						)
					);
					++$errors;
					continue;
				}
			}

			// Set alt text
			if ( $assoc_args['alt'] ) {
				update_post_meta( $success, '_wp_attachment_image_alt', wp_slash( $assoc_args['alt'] ) );
			}

			// Set as featured image, if --post_id and --featured_image are set
			if ( $post_id && Utils\get_flag_value( $assoc_args, 'featured_image' ) ) {
				update_post_meta( $post_id, '_thumbnail_id', $success );
			}

			$attachment_success_text = '';
			if ( $assoc_args['file_name'] ) {
				$attachment_success_text .= " with file name {$name}";
			}

			if ( $post_id ) {
				$attachment_success_text .= " and attached to post {$post_id}";
				if ( Utils\get_flag_value( $assoc_args, 'featured_image' ) ) {
					$attachment_success_text .= ' as featured image';
				}
			}

			if ( $porcelain ) {
				if ( is_string( $porcelain ) && 'url' === strtolower( $porcelain ) ) {
					$file_location = $this->get_real_attachment_url( $success );
					if ( $file_location ) {
						WP_CLI::line( $file_location );
					} else {
						// This should never happen.
						WP_CLI::error( 'Attachment URL not found' );
					}
				} else {
					WP_CLI::line( (string) $success );
				}
			} else {
				WP_CLI::log(
					sprintf(
						"Imported file '%s' as attachment ID %d%s.",
						$orig_filename,
						$success,
						$attachment_success_text
					)
				);
			}
			++$successes;
		}

		remove_filter( 'upload_dir', $filter_upload_dir, PHP_INT_MAX );

		// Report the result of the operation
		if ( ! Utils\get_flag_value( $assoc_args, 'porcelain' ) ) {
			Utils\report_batch_operation_results( $noun, 'import', count( $args ), $successes, $errors, Utils\get_flag_value( $assoc_args, 'skip-duplicates' ) ? $skips : null );
		} elseif ( $errors ) {
			WP_CLI::halt( 1 );
		}
	}

	/**
	 * Replaces the file for an existing attachment while preserving its identity.
	 *
	 * ## OPTIONS
	 *
	 * <attachment-id>
	 * : ID of the attachment whose file is to be replaced.
	 *
	 * <file>
	 * : Path to the replacement file. Supports local paths and URLs.
	 *
	 * [--skip-delete]
	 * : Skip deletion of old thumbnail files after replacement.
	 *
	 * [--porcelain]
	 * : Output just the attachment ID after replacement.
	 *
	 * ## EXAMPLES
	 *
	 *     # Replace an attachment file with a local file.
	 *     $ wp media replace 123 ~/new-image.jpg
	 *     Replaced file for attachment ID 123 with '/home/user/new-image.jpg'.
	 *     Success: Replaced 1 of 1 images.
	 *
	 *     # Replace an attachment file with a file from a URL.
	 *     $ wp media replace 123 'http://example.com/image.jpg'
	 *     Replaced file for attachment ID 123 with 'http://example.com/image.jpg'.
	 *     Success: Replaced 1 of 1 images.
	 *
	 *     # Replace and output just the attachment ID.
	 *     $ wp media replace 123 ~/new-image.jpg --porcelain
	 *     123
	 *
	 * @param string[] $args Positional arguments.
	 * @param array{'skip-delete'?: bool, porcelain?: bool} $assoc_args Associative arguments.
	 * @return void
	 */
	public function replace( $args, $assoc_args = array() ) {
		$attachment_id = (int) $args[0];
		$file          = $args[1];

		// Validate attachment exists.
		$attachment = get_post( $attachment_id );
		if ( ! $attachment || 'attachment' !== $attachment->post_type ) {
			WP_CLI::error( "Invalid attachment ID {$attachment_id}." );
		}

		// Handle remote vs local file (same pattern as import).
		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- parse_url will only be used in absence of wp_parse_url.
		$is_file_remote = function_exists( 'wp_parse_url' ) ? wp_parse_url( $file, PHP_URL_HOST ) : parse_url( $file, PHP_URL_HOST );
		$orig_filename  = $file;

		if ( empty( $is_file_remote ) ) {
			if ( ! file_exists( $file ) ) {
				WP_CLI::error( "Unable to replace attachment {$attachment_id} with file '{$file}'. Reason: File doesn't exist." );
			}
			$tempfile = $this->make_copy( $file );
			$name     = Path::basename( $file );
		} else {
			$tempfile = download_url( $file );
			if ( is_wp_error( $tempfile ) ) {
				WP_CLI::error(
					sprintf(
						"Unable to replace attachment %d with file '%s'. Reason: %s",
						$attachment_id,
						$file,
						implode( ', ', $tempfile->get_error_messages() )
					)
				);
			}
			$name = (string) strtok( Path::basename( $file ), '?' );
		}

		// Get old metadata before replacement for cleanup.
		$old_fullsizepath = $this->get_attached_file( $attachment_id );
		$old_metadata     = wp_get_attachment_metadata( $attachment_id );

		// Move the temp file into the uploads directory.
		$file_array = array(
			'name'     => $name,
			'tmp_name' => $tempfile,
		);

		$uploaded = wp_handle_sideload( $file_array, array( 'test_form' => false ) );

		if ( isset( $uploaded['error'] ) ) {
			if ( isset( $tempfile ) && is_string( $tempfile ) && file_exists( $tempfile ) ) {
				unlink( $tempfile );
			}
			WP_CLI::error( "Failed to process file '{$orig_filename}': {$uploaded['error']}" );
		}

		$new_file_path = $uploaded['file'];
		$new_mime_type = $uploaded['type'];

		// Delete old thumbnail files unless asked to skip.
		if ( ! Utils\get_flag_value( $assoc_args, 'skip-delete', false )
			&& false !== $old_fullsizepath
			&& is_array( $old_metadata )
		) {
			$this->remove_old_images( $old_metadata, $old_fullsizepath, array() );

			// Also delete the previous full-size file itself to avoid leaving an orphan.
			if ( $old_fullsizepath !== $new_file_path && file_exists( $old_fullsizepath ) ) {
				@unlink( $old_fullsizepath );
			}

			// For big-image scaling (WP 5.3+), delete the original image if present in metadata.
			$original_image = isset( $old_metadata['original_image'] ) ? (string) $old_metadata['original_image'] : '';
			if ( '' !== $original_image && ! empty( $old_metadata['file'] ) ) {
				$uploads = wp_get_upload_dir();
				if ( ! empty( $uploads['basedir'] ) ) {
					$dirname                = dirname( $old_metadata['file'] );
					$original_image_rel     = ( '.' === $dirname || '/' === $dirname ) ? $original_image : $dirname . '/' . $original_image;
					$original_image_abspath = $uploads['basedir'] . '/' . $original_image_rel;
					if ( $original_image_abspath !== $new_file_path && file_exists( $original_image_abspath ) ) {
						@unlink( $original_image_abspath );
					}
				}
			}
		}

		// Update the attachment's MIME type.
		$updated = wp_update_post(
			array(
				'ID'             => $attachment_id,
				'post_mime_type' => $new_mime_type,
			),
			true
		);
		if ( is_wp_error( $updated ) ) {
			WP_CLI::warning(
				sprintf( 'Failed to update MIME type for attachment %d: %s', $attachment_id, $updated->get_error_message() )
			);
		}

		// Update the attached file path.
		update_attached_file( $attachment_id, $new_file_path );

		// Generate and update new attachment metadata.
		$new_metadata = wp_generate_attachment_metadata( $attachment_id, $new_file_path );
		if ( is_array( $new_metadata ) && ! empty( $new_metadata ) ) {
			wp_update_attachment_metadata( $attachment_id, $new_metadata );
		} else {
			WP_CLI::warning(
				sprintf(
					'Failed to generate new attachment metadata for attachment ID %d. Existing metadata has been preserved.',
					$attachment_id
				)
			);
		}

		if ( Utils\get_flag_value( $assoc_args, 'porcelain' ) ) {
			WP_CLI::line( (string) $attachment_id );
		} else {
			WP_CLI::log(
				sprintf( "Replaced file for attachment ID %d with '%s'.", $attachment_id, $orig_filename )
			);
			Utils\report_batch_operation_results( 'attachment', 'replace', 1, 1, 0 );
		}
	}

	/**
	 * Lists image sizes registered with WordPress.
	 *
	 * ## OPTIONS
	 *
	 * [--fields=<fields>]
	 * : Limit the output to specific fields. Defaults to all fields.
	 *
	 * [--format=<format>]
	 * : Render output in a specific format
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 *   - count
	 * ---
	 *
	 * ## AVAILABLE FIELDS
	 *
	 * These fields will be displayed by default for each image size:
	 * * name
	 * * width
	 * * height
	 * * crop
	 * * ratio
	 *
	 * ## EXAMPLES
	 *
	 *     # List all registered image sizes
	 *     $ wp media image-size
	 *     +---------------------------+-------+--------+-------+-------+
	 *     | name                      | width | height | crop  | ratio |
	 *     +---------------------------+-------+--------+-------+-------+
	 *     | full                      |       |        | N/A   | N/A   |
	 *     | twentyfourteen-full-width | 1038  | 576    | hard  | 173:96|
	 *     | large                     | 1024  | 1024   | soft  | N/A   |
	 *     | medium_large              | 768   | 0      | soft  | N/A   |
	 *     | medium                    | 300   | 300    | soft  | N/A   |
	 *     | thumbnail                 | 150   | 150    | hard  | 1:1   |
	 *     +---------------------------+-------+--------+-------+-------+
	 *
	 * @subcommand image-size
	 *
	 * @param string[] $args Positional arguments. Unused.
	 * @param array{fields?: string, format: string} $assoc_args Associative arguments.
	 * @return void
	 */
	public function image_size( $args, $assoc_args ) {
		$assoc_args = array_merge(
			array(
				'fields' => 'name,width,height,crop,ratio',
			),
			$assoc_args
		);

		$sizes = $this->get_registered_image_sizes();

		usort(
			$sizes,
			function ( $a, $b ) {
				if ( $a['width'] === $b['width'] ) {
					return 0;
				}
				return ( $a['width'] < $b['width'] ) ? 1 : -1;
			}
		);
		array_unshift(
			$sizes,
			array(
				'name'   => 'full',
				'width'  => '',
				'height' => '',
				'crop'   => 'N/A',
				'ratio'  => 'N/A',
			)
		);
		WP_CLI\Utils\format_items( $assoc_args['format'], $sizes, explode( ',', $assoc_args['fields'] ) );
	}

	/**
	 * Get aspect ratio.
	 *
	 * @param int $width
	 * @param int $height
	 * @return string
	 */
	private function get_ratio( $width, $height ) {
		if ( 0 === $height ) {
			return "{$width}:0";
		}

		if ( 0 === $width ) {
			return "0:{$height}";
		}

		$gcd          = $this->gcd( $width, $height );
		$width_ratio  = $width / $gcd;
		$height_ratio = $height / $gcd;

		return "{$width_ratio}:{$height_ratio}";
	}

	/**
	 * Get the greatest common divisor.
	 *
	 * @param int $num1
	 * @param int $num2
	 * @return int
	 */
	private function gcd( $num1, $num2 ) {
		while ( 0 !== $num2 ) {
			$t    = $num1 % $num2;
			$num1 = $num2;
			$num2 = $t;
		}
		return $num1;
	}

	/**
	 * Make a temporary file copy.
	 *
	 * {@see wp_tempnam()} inexplicably forces a .tmp extension, which spoils MIME type detection.
	 *
	 * @param string $path
	 * @return string
	 */
	private function make_copy( $path ) {
		$dir      = get_temp_dir();
		$filename = Path::basename( $path );
		if ( empty( $filename ) ) {
			$filename = (string) time();
		}

		$filename = $dir . wp_unique_filename( $dir, $filename );
		if ( ! copy( $path, $filename ) ) {
			WP_CLI::error( "Could not create temporary file for $path." );
		}

		return $filename;
	}

	/**
	 * Finds an existing attachment whose basename matches the given filename.
	 *
	 * Searches the `_wp_attached_file` post meta, which stores the path relative to
	 * the uploads directory (e.g. '2026/03/image.jpg' or just 'image.jpg'). Also
	 * checks for the WP 5.3+ big-image scaled variant (e.g. 'image-scaled.jpg') so
	 * that re-importing a large file that was scaled on first import is correctly
	 * detected as a duplicate. Matches the first attachment found when multiple files
	 * share the same basename across different upload subdirectories.
	 *
	 * @param string $basename Filename basename to search for (e.g. 'image.jpg').
	 * @return int|false Attachment ID if found, false otherwise.
	 */
	private function find_duplicate_attachment( $basename ) {
		// WP 5.3+ big-image scaling renames 'image.jpg' → 'image-scaled.jpg' and
		// stores the scaled name in _wp_attached_file, so search for both variants.
		$ext             = pathinfo( $basename, PATHINFO_EXTENSION );
		$name            = pathinfo( $basename, PATHINFO_FILENAME );
		$scaled_basename = $name . '-scaled' . ( $ext ? '.' . $ext : '' );

		// Build OR meta query clauses matching exact basename or year/month-prefixed paths.
		$meta_clauses = array( 'relation' => 'OR' );
		foreach ( array( $basename, $scaled_basename ) as $variant ) {
			$meta_clauses[] = array(
				'key'     => '_wp_attached_file',
				'value'   => $variant,
				'compare' => '=',
			);
			$meta_clauses[] = array(
				'key'     => '_wp_attached_file',
				'value'   => '/' . $variant,
				'compare' => 'LIKE',
			);
		}

		$posts = get_posts(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'any',
				'posts_per_page'         => 1,
				'meta_query'             => $meta_clauses, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		if ( empty( $posts ) ) {
			return false;
		}

		return $posts[0];
	}

	/**
	 * Returns a human-readable description for one or more image size names.
	 *
	 * @param string[] $sizes           The size names.
	 * @param string   $noun            Noun in singular form (e.g. 'thumbnail'); pluralized automatically.
	 * @param string   $default_if_empty String to return when $sizes is empty.
	 * @return string
	 */
	private function get_image_sizes_description( array $sizes, $noun, $default_if_empty = '' ) {
		if ( empty( $sizes ) ) {
			return $default_if_empty;
		}
		return sprintf( '"%s" %s', implode( '", "', $sizes ), Utils\pluralize( $noun, count( $sizes ) ) );
	}

	/**
	 * Process media regeneration
	 *
	 * @param int $id Attachment ID.
	 * @param bool $skip_delete
	 * @param bool $only_missing
	 * @param bool $delete_unknown
	 * @param string[] $image_sizes
	 * @param bool $update_attachment_refs
	 * @param string $progress
	 * @param int $successes
	 * @param int $errors
	 * @param int $skips
	 * @param-out int $successes
	 * @param-out int $errors
	 * @param-out int $skips
	 * @return void
	 */
	private function process_regeneration( $id, $skip_delete, $only_missing, $delete_unknown, $image_sizes, $update_attachment_refs, $progress, &$successes, &$errors, &$skips ) {

		$title = get_the_title( $id );
		if ( '' === $title ) {
			// If audio or video cover art then the id is the sub attachment id, which has no title.
			if ( metadata_exists( 'post', $id, '_cover_hash' ) ) {
				// Unfortunately the only way to get the attachment title would be to do a non-indexed query against the meta value of `_thumbnail_id`. So don't.
				$att_desc = sprintf( 'cover attachment (ID %d)', $id );
			} else {
				$att_desc = sprintf( '"(no title)" (ID %d)', $id );
			}
		} else {
			$att_desc = sprintf( '"%1$s" (ID %2$d)', $title, $id );
		}
		$thumbnail_desc = $this->get_image_sizes_description( $image_sizes, 'thumbnail', 'thumbnail' );

		$fullsizepath = $this->get_attached_file( $id );

		if ( false === $fullsizepath || ! file_exists( $fullsizepath ) ) {
			WP_CLI::warning( "Can't find $att_desc." );
			++$errors;
			return;
		}

		$is_pdf = 'application/pdf' === get_post_mime_type( $id );

		$original_meta = wp_get_attachment_metadata( $id );

		$old_size_urls = array();
		if ( $update_attachment_refs && is_array( $original_meta ) && ! empty( $original_meta['sizes'] ) ) {
			$attachment_url = wp_get_attachment_url( $id );
			if ( $attachment_url ) {
				$dir_url        = trailingslashit( dirname( $attachment_url ) );
				$sizes_to_track = $image_sizes ?: array_keys( $original_meta['sizes'] );
				foreach ( $sizes_to_track as $size ) {
					if ( ! empty( $original_meta['sizes'][ $size ]['file'] ) ) {
						$old_size_urls[ $size ] = $dir_url . $original_meta['sizes'][ $size ]['file'];
					}
				}
			}
		}

		if ( $delete_unknown ) {
			$this->delete_unknown_image_sizes( $id, $fullsizepath );

			WP_CLI::log( "$progress Deleted unknown image sizes for $att_desc." );
			++$successes;
			return;
		}

		$needs_regeneration = $this->needs_regeneration( $id, $fullsizepath, $is_pdf, $image_sizes, $skip_delete, $skip_it );

		if ( $skip_it ) {
			WP_CLI::log( "$progress Skipped $thumbnail_desc regeneration for $att_desc: $skip_it" );
			++$skips;
			return;
		}

		if ( $only_missing && ! $needs_regeneration ) {
			WP_CLI::log( "$progress No $thumbnail_desc regeneration needed for $att_desc." );
			++$successes;
			return;
		}
		$site_icon_filter = $this->add_site_icon_filter( $id );

		// On WP 5.3+, for the --only-missing case (no specific image sizes, not a PDF, and not a
		// site-icon attachment), prefer wp_update_image_subsizes() which only generates sub-sizes
		// that are absent from the attachment metadata and saves metadata incrementally after each
		// sub-size, so partial progress is preserved if the server runs out of resources.
		$can_use_wp53_subsizes = $only_missing && ! $image_sizes && ! $is_pdf && ! $site_icon_filter
			&& function_exists( 'wp_get_missing_image_subsizes' ) && function_exists( 'wp_update_image_subsizes' );
		if ( $can_use_wp53_subsizes ) {
			$missing_sizes = wp_get_missing_image_subsizes( $id );
			if ( ! empty( $missing_sizes ) ) {
				$result = wp_update_image_subsizes( $id );
				if ( is_wp_error( $result ) ) {
					WP_CLI::warning( sprintf( '%s (ID %d)', $result->get_error_message(), $id ) );
					WP_CLI::log( "$progress Couldn't regenerate thumbnails for $att_desc." );
					++$errors;
					return;
				}
				WP_CLI::log( "$progress Regenerated thumbnails for $att_desc." );
				++$successes;
				return;
			}
			// $missing_sizes is empty but needs_regeneration() returned true, which means some
			// thumbnail files are physically missing from disk even though the metadata is intact.
			// Fall through to the wp_generate_attachment_metadata() path below.
		}

		// When regenerating specific image size(s), use the file that WordPress normally
		// serves (the scaled version for big images), not the original pre-scaled file.
		// This prevents wp_generate_attachment_metadata() from re-creating the scaled
		// version or auto-rotating the original during specific-size regeneration.
		$generate_file = $fullsizepath;
		if ( $image_sizes && ! $is_pdf ) {
			$wp_attached_file = \get_attached_file( $id );
			if ( $wp_attached_file && file_exists( $wp_attached_file ) ) {
				$generate_file = $wp_attached_file;
			}
		}

		$metadata = wp_generate_attachment_metadata( $id, $generate_file );

		if ( $site_icon_filter ) {
			remove_filter( 'intermediate_image_sizes_advanced', $site_icon_filter );
		}

		// Note it's possible for no metadata to be generated for PDFs if restricted to specific image size(s).
		if ( empty( $metadata ) && ! ( $is_pdf && $image_sizes ) ) {
			WP_CLI::warning( sprintf( 'No metadata. (ID %d)', $id ) );
			WP_CLI::log( "$progress Couldn't regenerate thumbnails for $att_desc." );
			++$errors;
			return;
		}

		// On read error, we might only get the filesize returned and nothing else.
		if ( 1 === count( $metadata ) && array_key_exists( 'filesize', $metadata ) && ! ( $is_pdf && $image_sizes ) ) {
			WP_CLI::warning( sprintf( 'Read error while retrieving metadata. (ID %d)', $id ) );
			WP_CLI::log( "$progress Couldn't regenerate thumbnails for $att_desc." );
			++$errors;
			return;
		}

		if ( $image_sizes ) {
			$regenerated_sizes = $this->update_attachment_metadata_for_image_size( $id, $metadata, $image_sizes, $original_meta );
			if ( $regenerated_sizes ) {
				WP_CLI::log( "$progress Regenerated {$this->get_image_sizes_description( $regenerated_sizes, 'thumbnail' )} for $att_desc." );
			} else {
				WP_CLI::log( "$progress No $thumbnail_desc regeneration needed for $att_desc." );
			}
		} else {
			wp_update_attachment_metadata( $id, $metadata );

			WP_CLI::log( "$progress Regenerated thumbnails for $att_desc." );
		}

		if ( $update_attachment_refs && ! empty( $old_size_urls ) && is_array( $metadata ) && ! empty( $metadata['sizes'] ) ) {
			$attachment_url = wp_get_attachment_url( $id );
			if ( $attachment_url ) {
				$dir_url = trailingslashit( dirname( $attachment_url ) );
				/**
				 * @var array<string, array<string, mixed>> $new_sizes
				 */
				$new_sizes        = is_array( $metadata['sizes'] ) ? $metadata['sizes'] : array();
				$url_replacements = array();
				foreach ( $old_size_urls as $size => $old_url ) {
					$size_data = $new_sizes[ $size ] ?? null;
					if ( ! is_array( $size_data ) || empty( $size_data['file'] ) ) {
						continue;
					}
					/**
					 * @var array{file: string} $size_data
					 */
					$new_url = $dir_url . $size_data['file'];
					if ( $old_url !== $new_url ) {
						$url_replacements[ $old_url ] = $new_url;
					}
				}
				if ( ! empty( $url_replacements ) ) {
					$this->update_post_content_for_attachment( $url_replacements );
				}
			}
		}

		++$successes;
	}

	/**
	 * Process pruning of generated thumbnails for an attachment.
	 *
	 * @param int      $id               Attachment ID.
	 * @param string[] $image_sizes      Specific image size names to prune; empty means all registered sizes.
	 * @param bool     $remove_abandoned Also remove thumbnails for unregistered (abandoned) image sizes.
	 * @param string   $progress         Current progress string (e.g. "1/5").
	 * @param int      $successes        Count of successes. Passed by reference.
	 * @param int      $errors           Count of errors. Passed by reference.
	 * @param int      $skips            Count of skips. Passed by reference.
	 * @param-out int $successes
	 * @param-out int $errors
	 * @param-out int $skips
	 * @return void
	 */
	private function process_prune( $id, $image_sizes, $remove_abandoned, $progress, &$successes, &$errors, &$skips ) {
		$title = get_the_title( $id );
		if ( '' === $title ) {
			if ( metadata_exists( 'post', $id, '_cover_hash' ) ) {
				$att_desc = sprintf( 'cover attachment (ID %d)', $id );
			} else {
				$att_desc = sprintf( '"(no title)" (ID %d)', $id );
			}
		} else {
			$att_desc = sprintf( '"%1$s" (ID %2$d)', $title, $id );
		}

		$fullsizepath = $this->get_attached_file( $id );

		if ( false === $fullsizepath || ! file_exists( $fullsizepath ) ) {
			WP_CLI::warning( "Can't find $att_desc." );
			++$errors;
			return;
		}

		$metadata = wp_get_attachment_metadata( $id );

		if ( ! is_array( $metadata ) || empty( $metadata['sizes'] ) ) {
			WP_CLI::log( "$progress No thumbnails to prune for $att_desc." );
			++$skips;
			return;
		}

		$registered_sizes = get_intermediate_image_sizes();
		$dir_path         = dirname( $fullsizepath ) . '/';
		$sizes_to_prune   = array();
		$failed_delete    = false;

		foreach ( $metadata['sizes'] as $size_name => $size_meta ) {
			// The 'full' size is not an intermediate size and should never be pruned.
			if ( 'full' === $size_name ) {
				continue;
			}
			$is_registered = in_array( $size_name, $registered_sizes, true );

			// Determine whether this size should be pruned.
			if ( $image_sizes ) {
				// Specific sizes requested: only prune if explicitly listed.
				$should_prune = in_array( $size_name, $image_sizes, true );
			} else {
				// No specific sizes: prune all registered sizes, plus abandoned if requested.
				$should_prune = $is_registered || $remove_abandoned;
			}

			if ( ! $should_prune ) {
				continue;
			}

			$intermediate_path = $dir_path . $size_meta['file'];

			// Never remove the full-size file.
			if ( $intermediate_path === $fullsizepath ) {
				continue;
			}

			if ( file_exists( $intermediate_path ) && ! unlink( $intermediate_path ) ) {
				WP_CLI::warning( "Could not delete thumbnail file '{$size_meta['file']}' for $att_desc." );
				$failed_delete = true;
				continue;
			}

			$sizes_to_prune[] = $size_name;
		}

		if ( empty( $sizes_to_prune ) ) {
			if ( $failed_delete ) {
				++$errors;
			} else {
				WP_CLI::log( "$progress No thumbnails to prune for $att_desc." );
				++$skips;
			}
			return;
		}

		foreach ( $sizes_to_prune as $size_name ) {
			unset( $metadata['sizes'][ $size_name ] );
		}
		wp_update_attachment_metadata( $id, $metadata );

		WP_CLI::log( "$progress Pruned thumbnails for $att_desc." );
		++$successes;
	}

	/**
	 * Removes old images.
	 *
	 * @param array $metadata
	 * @param string $fullsizepath
	 * @param string[] $image_sizes
	 * @return void
	 */
	private function remove_old_images( $metadata, $fullsizepath, $image_sizes ) {

		if ( empty( $metadata['sizes'] ) ) {
			return;
		}

		if ( $image_sizes ) {
			$metadata['sizes'] = array_intersect_key( $metadata['sizes'], array_flip( $image_sizes ) );
			if ( empty( $metadata['sizes'] ) ) {
				return;
			}
		}

		$dir_path = dirname( $fullsizepath ) . '/';

		foreach ( $metadata['sizes'] as $size_info ) {
			$intermediate_path = $dir_path . $size_info['file'];

			if ( $intermediate_path === $fullsizepath ) {
				continue;
			}

			if ( file_exists( $intermediate_path ) ) {
				unlink( $intermediate_path );
			}
		}
	}

	/**
	 * Whether the attachment needs regeneration.
	 *
	 * @param int $att_id
	 * @param string $fullsizepath
	 * @param bool $is_pdf
	 * @param string[] $image_sizes
	 * @param bool $skip_delete
	 * @param string|false $skip_it Reason string if skipping, false otherwise.
	 * @param-out string|false $skip_it
	 * @return bool
	 */
	private function needs_regeneration( $att_id, $fullsizepath, $is_pdf, $image_sizes, $skip_delete, &$skip_it ) {

		// Assume not skipping.
		$skip_it = false;

		// Note: zero-length string returned if no metadata, for instance if PDF or non-standard image (eg an SVG).
		$metadata = wp_get_attachment_metadata( $att_id );

		$attachment_sizes = $this->get_intermediate_image_sizes_for_attachment( $fullsizepath, $is_pdf, $metadata, $att_id );

		// First check if no applicable editor currently available (non-destructive - ie old thumbnails not removed).
		if ( is_wp_error( $attachment_sizes ) && 'image_no_editor' === $attachment_sizes->get_error_code() ) {
			// Warn unless PDF or non-standard image.
			if ( ! $is_pdf && is_array( $metadata ) && ! empty( $metadata['sizes'] ) ) {
				WP_CLI::warning( sprintf( '%s (ID %d)', $attachment_sizes->get_error_message(), $att_id ) );
			}
			$mime_type = get_post_mime_type( $att_id );
			$skip_it   = sprintf( 'no editor available for %s.', $mime_type ? $mime_type : 'this file type' );
			WP_CLI::debug( sprintf( 'Skipping attachment %d: %s.', $att_id, $skip_it ), 'media' );
			return false;
		}

		// If uploaded when applicable image editor such as Imagick unavailable, the metadata or sizes metadata may not exist.
		if ( ! is_array( $metadata ) ) {
			$metadata = array();
		}
		// If set `$metadata['sizes']` should be array but explicitly check as following code depends on it.
		if ( ! isset( $metadata['sizes'] ) || ! is_array( $metadata['sizes'] ) ) {
			$metadata['sizes'] = array();
		}

		// Remove any old thumbnails (so now destructive).
		if ( ! $skip_delete ) {
			$this->remove_old_images( $metadata, $fullsizepath, $image_sizes );
		}

		// Check for any other error (such as load error) apart from no editor available.
		if ( is_wp_error( $attachment_sizes ) ) {
			// Warn but assume it may be possible to regenerate and allow processing to continue and possibly fail.
			WP_CLI::warning( sprintf( '%s (ID %d)', $attachment_sizes->get_error_message(), $att_id ) );
			return true;
		}

		// Have sizes - check whether they're new ones or they've changed. Note that an attachment can have no sizes if it's on or below the thumbnail threshold.

		if ( $image_sizes ) {
			// Filter to only the requested sizes that are applicable to this attachment.
			$filtered_sizes = array_intersect_key( $attachment_sizes, array_flip( $image_sizes ) );

			if ( empty( $filtered_sizes ) ) {
				WP_CLI::debug( sprintf( 'Not regenerating attachment %d: no requested sizes apply to this attachment.', $att_id ), 'media' );
				return false;
			}

			// Check if any applicable requested size is missing from metadata.
			foreach ( array_keys( $filtered_sizes ) as $size ) {
				if ( empty( $metadata['sizes'][ $size ] ) ) {
					return true;
				}
			}

			/**
			 * @var array{width: int, height: int, file: string, image_meta: array, filesize: int, sizes: non-empty-array<string, array<string, mixed>>} $metadata
			 */

			// Filter metadata and attachment_sizes to only the applicable requested sizes.
			$metadata['sizes'] = array_intersect_key( $metadata['sizes'], $filtered_sizes );
			$attachment_sizes  = $filtered_sizes;
		}

		if ( $this->image_sizes_differ( $attachment_sizes, $metadata['sizes'] ) ) {
			WP_CLI::debug( sprintf( 'Regenerating attachment %d: image sizes have changed.', $att_id ), 'media' );
			return true;
		}

		$dir_path = dirname( $fullsizepath ) . '/';

		// Check that the thumbnail files exist.

		/**
		 * @var array{file: string} $size_info
		 */
		foreach ( $metadata['sizes'] as $size_info ) {
			$intermediate_path = $dir_path . $size_info['file'];

			if ( $intermediate_path === $fullsizepath ) {
				continue;
			}

			if ( ! file_exists( $intermediate_path ) ) {
				WP_CLI::debug( sprintf( 'Regenerating attachment %d: missing thumbnail file "%s".', $att_id, $size_info['file'] ), 'media' );
				return true;
			}
		}

		WP_CLI::debug( sprintf( 'Attachment %d: all thumbnails up to date.', $att_id ), 'media' );
		return false;
	}

	/**
	 * Whether there's new image sizes or the width/height of existing image sizes have changed.
	 *
	 * @param array<string, array> $image_sizes
	 * @param array<string, array> $meta_sizes
	 * @return bool
	 */
	private function image_sizes_differ( $image_sizes, $meta_sizes ) {
		// Check if have new image size(s).
		if ( array_diff( array_keys( $image_sizes ), array_keys( $meta_sizes ) ) ) {
			return true;
		}
		// Check if image sizes have changed.
		foreach ( $image_sizes as $name => $image_size ) {
			if ( $image_size['width'] !== $meta_sizes[ $name ]['width'] || $image_size['height'] !== $meta_sizes[ $name ]['height'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Returns image sizes for a given attachment.
	 *
	 * Like WP's get_intermediate_image_sizes(), but removes sizes that won't be generated for a particular attachment due to it being on or below their thresholds,
	 * and returns associative array with size name => width/height entries, resolved to crop values if applicable.
	 *
	 * @param string                     $fullsizepath Filepath of the attachment
	 * @param bool                       $is_pdf       Whether it is a PDF.
	 * @param array<string, mixed>|false $metadata     Attachment metadata.
	 * @param int                        $att_id       Attachment ID.
	 *
	 * @return array|WP_Error Image sizes on success, WP_Error instance otherwise.
	 */
	private function get_intermediate_image_sizes_for_attachment( $fullsizepath, $is_pdf, $metadata, $att_id ) {

		// Need to get width, height of attachment for image_resize_dimensions().
		$editor = wp_get_image_editor( $fullsizepath );
		if ( is_wp_error( $editor ) ) {
			return $editor;
		}
		$result = $editor->load();
		if ( is_wp_error( $result ) ) {
			unset( $editor );
			return $result;
		}
		list( $width, $height ) = array_values( $editor->get_size() );
		unset( $editor );

		$sizes = array();
		foreach ( $this->get_intermediate_sizes( $is_pdf, $metadata, $att_id ) as $name => $size ) {
			// Need to check destination and original width or height differ before calling image_resize_dimensions(), otherwise it will return non-false.
			$dims = image_resize_dimensions( $width, $height, $size['width'], $size['height'], $size['crop'] );
			if ( ( $width !== $size['width'] || $height !== $size['height'] ) && $dims ) {
				list( , , , , $dst_w, $dst_h ) = $dims;
				$sizes[ $name ]                = array(
					'width'  => $dst_w,
					'height' => $dst_h,
				);
			}
		}
		return $sizes;
	}

	/**
	 * Like WP's get_intermediate_image_sizes(), but returns associative array with name => size info entries (and caters for PDFs also).
	 *
	 * @param bool $is_pdf
	 * @param array<string, mixed>|false $metadata
	 * @param int $att_id
	 * @return array<string, array{width: int, height: int, crop: bool}>
	 */
	private function get_intermediate_sizes( $is_pdf, $metadata, $att_id ) {
		if ( $is_pdf ) {
			// Copied from wp_generate_attachment_metadata() in "wp-admin/includes/image.php".
			$fallback_sizes = array(
				'thumbnail',
				'medium',
				'large',
			);
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Calling native WordPress hook.
			$intermediate_image_sizes = apply_filters( 'fallback_intermediate_image_sizes', $fallback_sizes, $metadata );
		} else {
			$intermediate_image_sizes = get_intermediate_image_sizes();
		}

		// Adapted from wp_generate_attachment_metadata() in "wp-admin/includes/image.php".

		$_wp_additional_image_sizes = wp_get_additional_image_sizes();

		$sizes = array();
		foreach ( $intermediate_image_sizes as $s ) {
			if ( isset( $_wp_additional_image_sizes[ $s ]['width'] ) ) {
				$sizes[ $s ]['width'] = (int) $_wp_additional_image_sizes[ $s ]['width'];
			} else {
				// @phpstan-ignore cast.int
				$sizes[ $s ]['width'] = (int) get_option( "{$s}_size_w" );
			}

			if ( isset( $_wp_additional_image_sizes[ $s ]['height'] ) ) {
				$sizes[ $s ]['height'] = (int) $_wp_additional_image_sizes[ $s ]['height'];
			} else {
				// @phpstan-ignore cast.int
				$sizes[ $s ]['height'] = (int) get_option( "{$s}_size_h" );
			}

			if ( isset( $_wp_additional_image_sizes[ $s ]['crop'] ) ) {
				$sizes[ $s ]['crop'] = (bool) $_wp_additional_image_sizes[ $s ]['crop'];
				// Force PDF thumbnails to be soft crops.
			} elseif ( $is_pdf && 'thumbnail' === $s ) {
				$sizes[ $s ]['crop'] = false;
			} else {
				$sizes[ $s ]['crop'] = (bool) get_option( "{$s}_crop" );
			}
		}

		// Check here that not PDF (as filter not applied in core if is) and `$metadata` is array (as may not be and filter only applied in core when is).
		if ( ! $is_pdf && is_array( $metadata ) ) {
			if ( Utils\wp_version_compare( '5.3', '>=' ) ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Calling native WordPress hook.
				$sizes = apply_filters( 'intermediate_image_sizes_advanced', $sizes, $metadata, $att_id );
			} else {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Calling native WordPress hook.
				$sizes = apply_filters( 'intermediate_image_sizes_advanced', $sizes, $metadata );
			}
		}

		return $sizes;
	}

	/**
	 * Add filters to only process particular intermediate image sizes in wp_generate_attachment_metadata().
	 *
	 * @param string[] $image_sizes
	 * @return array<string, callable>
	 */
	private function add_image_size_filters( $image_sizes ) {
		$image_size_filters = array();

		// For images.
		$image_size_filters['intermediate_image_sizes_advanced'] = function ( $sizes ) use ( $image_sizes ) {
			// $sizes is associative array of name => size info entries.
			return array_intersect_key( $sizes, array_flip( $image_sizes ) );
		};

		// For PDF previews.
		$image_size_filters['fallback_intermediate_image_sizes'] = function ( $fallback_sizes ) use ( $image_sizes ) {
			// $fallback_sizes is indexed array of size names.
			return array_values( array_intersect( $fallback_sizes, $image_sizes ) );
		};

		foreach ( $image_size_filters as $name => $filter ) {
			add_filter( $name, $filter, PHP_INT_MAX );
		}

		return $image_size_filters;
	}

	/**
	 * Remove above intermediate image size filters.
	 *
	 * @param array<string, callable> $image_size_filters
	 * @return void
	 */
	private function remove_image_size_filters( $image_size_filters ) {
		foreach ( $image_size_filters as $name => $filter ) {
			remove_filter( $name, $filter, PHP_INT_MAX );
		}
	}

	/**
	 * Adds the WP_Site_Icon filter for site-icon attachments.
	 *
	 * @param int $id Attachment ID.
	 * @return callable|null The filter callback if added, null otherwise.
	 */
	private function add_site_icon_filter( $id ) {
		if ( 'site-icon' !== get_post_meta( $id, '_wp_attachment_context', true ) ) {
			return null;
		}

		if ( ! class_exists( 'WP_Site_Icon' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-site-icon.php';
		}

		$wp_site_icon = new WP_Site_Icon();
		$filter       = array( $wp_site_icon, 'additional_sizes' );
		add_filter( 'intermediate_image_sizes_advanced', $filter );

		return $filter;
	}

	/**
	 * Filters the uploads directory.
	 *
	 * @param array{path: string, url: string, subdir: string, basedir: string, baseurl: string, error: string|false} $uploads
	 * @return array{path: string, url: string, subdir: string, basedir: string, baseurl: string, error: string|false}
	 */
	private function filter_upload_dir( $uploads ) {
		if ( ! $this->destination_dir ) {
			return $uploads;
		}

		$upload_dir = $this->destination_dir;

		if ( 0 !== strpos( $this->destination_dir, ABSPATH ) ) {
			// $dir is absolute, $upload_dir is (maybe) relative to ABSPATH.
			// path_join() treats nonexistent stream paths as relative, so preserve them as-is.
			$dir = wp_is_stream( $this->destination_dir )
				? $this->destination_dir
				: path_join( ABSPATH, $this->destination_dir );
		} else {
			$dir = $this->destination_dir;
			// normalize $upload_dir.
			$upload_dir = substr( $this->destination_dir, strlen( ABSPATH ) );
		}

		// @phpstan-ignore cast.string
		$siteurl = (string) get_option( 'siteurl' );
		$url     = trailingslashit( $siteurl ) . $upload_dir;

		return [
			'path'    => $dir,
			'url'     => $url,
			'subdir'  => '',
			'basedir' => $dir,
			'baseurl' => $url,
			'error'   => false,
		];
	}

	/**
	 * Update attachment sizes metadata just for particular intermediate image sizes.
	 *
	 * @param int $id
	 * @param array $new_metadata
	 * @param string[] $image_sizes
	 * @param array{sizes?: array<string, mixed>, ...}|false $metadata
	 * @return string[] The sizes that were actually regenerated.
	 */
	private function update_attachment_metadata_for_image_size( $id, $new_metadata, $image_sizes, $metadata ) {

		if ( ! is_array( $metadata ) ) {
			return array();
		}

		$regenerated_sizes = array();
		$changed           = false;

		foreach ( $image_sizes as $image_size ) {
			// If have metadata for image_size.
			if ( ! empty( $new_metadata['sizes'][ $image_size ] ) ) {
				$metadata['sizes'][ $image_size ] = $new_metadata['sizes'][ $image_size ];
				$regenerated_sizes[]              = $image_size;
				$changed                          = true;
			} elseif ( ! empty( $metadata['sizes'][ $image_size ] ) ) {
				// Else remove unused metadata if any.
				unset( $metadata['sizes'][ $image_size ] );
				$changed = true;
				// Treat removing unused metadata as no change (don't add to $regenerated_sizes).
			}
		}

		if ( $changed ) {
			wp_update_attachment_metadata( $id, $metadata );
		}
		return $regenerated_sizes;
	}

	/**
	 * Get images from the installation.
	 *
	 * @param array $args                  The query arguments to use. Optional.
	 * @param array $additional_mime_types The additional mime types to search for. Optional.
	 *
	 * @return WP_Query The query result.
	 */
	private function get_images( $args = array(), $additional_mime_types = array() ) {
		$mime_types = array_merge( array( 'image' ), $additional_mime_types );

		$query_args = array(
			'post_type'              => 'attachment',
			'post__in'               => $args,
			'post_mime_type'         => $mime_types,
			'post_status'            => 'any',
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		return new WP_Query( $query_args );
	}

	/**
	 * Get all the registered image sizes along with their dimensions.
	 *
	 * @return array $image_sizes The image sizes
	 */
	private function get_registered_image_sizes() {
		$image_sizes = array();

		$all_sizes = $this->wp_get_registered_image_subsizes();

		foreach ( $all_sizes as $size => $size_args ) {
			$crop = filter_var( $size_args['crop'], FILTER_VALIDATE_BOOLEAN );

			// WordPress treats any non-empty crop value, including an array of
			// positions such as array( 'left', 'top' ), as a hard crop.
			if ( is_array( $size_args['crop'] ) ) {
				$crop = ! empty( $size_args['crop'] );
			}

			$image_sizes[] = array(
				'name'   => $size,
				'width'  => $size_args['width'],
				'height' => $size_args['height'],
				'crop'   => empty( $crop ) ? 'soft' : 'hard',
				'ratio'  => empty( $crop ) ? 'N/A' : $this->get_ratio( $size_args['width'], $size_args['height'] ),
			);
		}

		return $image_sizes;
	}

	/**
	* Returns a normalized list of all currently registered image sub-sizes.
	*
	* If exists, uses output of wp_get_registered_image_subsizes() function (introduced in WP 5.3).
	* Definition of this method is modified version of core function wp_get_registered_image_subsizes().
	*
	* @global array $_wp_additional_image_sizes
	*
	* @return array[] Associative array of arrays of image sub-size information, keyed by image size name.
	*/
	private function wp_get_registered_image_subsizes() {
		if ( Utils\wp_version_compare( '5.3', '>=' ) ) {
			return wp_get_registered_image_subsizes();
		}

		global $_wp_additional_image_sizes;

		$additional_sizes = $_wp_additional_image_sizes ? $_wp_additional_image_sizes : array();

		$all_sizes = array();

		foreach ( get_intermediate_image_sizes() as $size_name ) {
			$size_data = array();

			if ( isset( $additional_sizes[ $size_name ]['width'] ) ) {
				// For sizes added by plugins and themes.
				$size_data['width'] = (int) $additional_sizes[ $size_name ]['width'];
			} else {
				// For default sizes set in options.
				// @phpstan-ignore cast.int
				$size_data['width'] = (int) get_option( "{$size_name}_size_w" );
			}

			if ( isset( $additional_sizes[ $size_name ]['height'] ) ) {
				$size_data['height'] = (int) $additional_sizes[ $size_name ]['height'];
			} else {
				// @phpstan-ignore cast.int
				$size_data['height'] = (int) get_option( "{$size_name}_size_h" );
			}

			if ( empty( $size_data['width'] ) && empty( $size_data['height'] ) ) {
				// This size isn't set.
				continue;
			}

			if ( isset( $additional_sizes[ $size_name ]['crop'] ) ) {
				$size_data['crop'] = $additional_sizes[ $size_name ]['crop'];
			} else {
				$size_data['crop'] = get_option( "{$size_name}_crop" );
			}

			if ( ! is_array( $size_data['crop'] ) || empty( $size_data['crop'] ) ) {
				$size_data['crop'] = (bool) $size_data['crop'];
			}

			$all_sizes[ $size_name ] = $size_data;
		}

		return $all_sizes;
	}

	/**
	 * Fix image orientation for one or more attachments.
	 *
	 * ## OPTIONS
	 *
	 * [<attachment-id>...]
	 * : One or more IDs of the attachments to regenerate.
	 *
	 * [--dry-run]
	 * : Check images needing orientation without performing the operation.
	 *
	 * ## EXAMPLES
	 *
	 *     # Fix orientation for all images.
	 *     $ wp media fix-orientation
	 *     1/3 Fixing orientation for "Landscape_4" (ID 62).
	 *     2/3 Fixing orientation for "Landscape_3" (ID 61).
	 *     3/3 Fixing orientation for "Landscape_2" (ID 60).
	 *     Success: Fixed 3 of 3 images.
	 *
	 *     # Fix orientation dry run.
	 *     $ wp media fix-orientation 63 --dry-run
	 *     1/1 "Portrait_6" (ID 63) will be affected.
	 *     Success: 1 of 1 image will be affected.
	 *
	 *     # Fix orientation for specific images.
	 *     $ wp media fix-orientation 63
	 *     1/1 Fixing orientation for "Portrait_6" (ID 63).
	 *     Success: Fixed 1 of 1 images.
	 *
	 * @subcommand fix-orientation
	 *
	 * @param string[] $args Positional arguments.
	 * @param array{'dry-run'?: bool} $assoc_args Associative arguments.
	 * @return void
	 */
	public function fix_orientation( $args, $assoc_args ) {

		// EXIF is required to read image metadata for orientation.
		if ( ! extension_loaded( 'exif' ) ) {
			WP_CLI::error( "'EXIF' extension is not loaded, it is required for this operation." );
		} elseif ( ! function_exists( 'exif_read_data' ) ) {
			WP_CLI::error( "Function 'exif_read_data' does not exist, it is required for this operation." );
		}

		$images  = $this->get_images( $args );
		$posts   = $images->posts;
		$count   = $images->post_count;
		$dry_run = Utils\get_flag_value( $assoc_args, 'dry-run', false );

		if ( ! $count || ! is_array( $posts ) ) {
			WP_CLI::error( 'No images found.' );
		}

		$number    = 0;
		$successes = 0;
		$errors    = 0;

		/**
		 * @var int $post_id
		 */
		foreach ( $posts as $post_id ) {
			++$number;
			if ( 0 === $number % self::WP_CLEAR_OBJECT_CACHE_INTERVAL ) {
				// @phpstan-ignore function.deprecated
				Utils\wp_clear_object_cache();
			}
			$this->process_orientation_fix( $post_id, "{$number}/{$count}", $successes, $errors, $dry_run );
		}

		if ( Utils\get_flag_value( $assoc_args, 'dry-run' ) ) {
			WP_CLI::success( sprintf( '%s of %s %s will be affected.', $successes, $count, Utils\pluralize( 'image', $count ) ) );
		} else {
			Utils\report_batch_operation_results( 'image', 'fix', $count, $successes, $errors );
		}
	}

	/**
	 * Perform orientation fix on attachments.
	 *
	 * @param int    $id        Attachment Id.
	 * @param string $progress  Current progress string.
	 * @param int    $successes Count of success in current operation.
	 * @param int    $errors    Count of errors in current operation.
	 * @param bool   $dry_run   Is this a dry run?
	 * @return void
	 */
	private function process_orientation_fix( $id, $progress, &$successes, &$errors, $dry_run ) {
		$title = get_the_title( $id );
		if ( '' === $title ) {
			// If audio or video cover art then the id is the sub attachment id, which has no title.
			if ( metadata_exists( 'post', $id, '_cover_hash' ) ) {
				// Unfortunately the only way to get the attachment title would be to do a non-indexed query against the meta value of `_thumbnail_id`. So don't.
				$att_desc = sprintf( 'cover attachment (ID %d)', $id );
			} else {
				$att_desc = sprintf( '"(no title)" (ID %d)', $id );
			}
		} else {
			$att_desc = sprintf( '"%1$s" (ID %2$d)', $title, $id );
		}

		$full_size_path = $this->get_attached_file( $id );

		if ( false === $full_size_path || ! file_exists( $full_size_path ) ) {
			WP_CLI::warning( "Can't find {$att_desc}." );
			++$errors;
			return;
		}

		// Get current metadata of the attachment from the database.
		$metadata   = wp_get_attachment_metadata( $id );
		$image_meta = is_array( $metadata ) && ! empty( $metadata['image_meta'] ) ? $metadata['image_meta'] : [];

		// Determine orientation from DB metadata first.
		$orientation = isset( $image_meta['orientation'] ) ? absint( $image_meta['orientation'] ) : 0;

		if ( $orientation > 1 ) {
			// DB shows orientation > 1, but WP 5.3+ may have already auto-rotated the image
			// on import (via wp_maybe_exif_rotate()), storing the original EXIF value before
			// rotating. On WP < 5.3 this behavior does not occur, so skip the extra EXIF read.
			if ( Utils\wp_version_compare( '5.3', '>=' ) ) {
				// Verify against the file's current EXIF: if it is <= 1 the image is already
				// correctly oriented and no fix is needed.
				$file_image_meta = wp_read_image_metadata( $full_size_path );
				if ( is_array( $file_image_meta ) && isset( $file_image_meta['orientation'] ) ) {
					$raw_orientation  = $file_image_meta['orientation'];
					$file_orientation = is_scalar( $raw_orientation ) ? absint( $raw_orientation ) : 0;
					if ( $file_orientation <= 1 ) {
						$orientation = $file_orientation;
					}
				}
			}
		} elseif ( empty( $image_meta ) || ! isset( $image_meta['orientation'] ) ) {
			// DB has no orientation data at all (stale/absent metadata). Fall back to reading
			// from the file's EXIF so the command still works for such attachments.
			$file_image_meta = wp_read_image_metadata( $full_size_path );
			if ( is_array( $file_image_meta ) && isset( $file_image_meta['orientation'] ) ) {
				$raw_orientation  = $file_image_meta['orientation'];
				$file_orientation = is_scalar( $raw_orientation ) ? absint( $raw_orientation ) : 0;
				if ( $file_orientation > 1 ) {
					// Merge file-based metadata so flip_rotate_image() has the orientation.
					$image_meta  = array_merge( $image_meta, $file_image_meta );
					$orientation = $file_orientation;
				}
			}
		}

		if ( $orientation > 1 ) {
			if ( ! $dry_run ) {
				WP_CLI::log( "{$progress} Fixing orientation for {$att_desc}." );
				if ( false !== $this->flip_rotate_image( $id, $image_meta, $full_size_path ) ) {
					++$successes;
				} else {
					++$errors;
					WP_CLI::log( "Couldn't fix orientation for {$att_desc}." );
				}
			} else {
				WP_CLI::log( "{$progress} {$att_desc} will be affected." );
				++$successes;
			}
		} else {
			WP_CLI::log( "{$progress} No orientation fix required for {$att_desc}." );
		}
	}

	/**
	 * Perform image rotate operations on the image.
	 *
	 * @param int    $id             Attachment Id.
	 * @param array  $image_meta     `image_meta` information for the attachment.
	 * @param string $full_size_path Path to original image.
	 *
	 * @return bool Whether the image rotation operation succeeded.
	 */
	private function flip_rotate_image( $id, $image_meta, $full_size_path ) {
		$editor = wp_get_image_editor( $full_size_path );

		if ( ! is_wp_error( $editor ) ) {
			$operations = $this->calculate_transformation( (int) $image_meta['orientation'] );

			// Rotate image if required.
			if ( true === $operations['rotate'] ) {
				$editor->rotate( $operations['degree'] );
			}

			// Flip image if required.
			if ( false !== $operations['flip'] ) {
				$editor->flip( $operations['flip'][0], $operations['flip'][1] );
			}

			$saved = $editor->save( $full_size_path );

			if ( is_wp_error( $saved ) ) {
				return false;
			}

			// Regenerate attachment metadata after the corrected image is saved.
			$metadata = wp_generate_attachment_metadata( $id, $full_size_path );

			if ( empty( $metadata ) ) {
				return false;
			}

			// Normalize the stored orientation to prevent re-detection on subsequent runs.
			// WP_Image_Editor_Imagick::flip() does not reset the EXIF orientation tag in the
			// file, so the file may still report a non-normal orientation even though the pixels
			// have been corrected. Forcing orientation to 0 in the stored metadata ensures the
			// next run reports "No orientation fix required".
			if ( isset( $metadata['image_meta']['orientation'] ) ) {
				$metadata['image_meta']['orientation'] = 0;
			}

			wp_update_attachment_metadata( $id, $metadata );

			return true;
		}

		return false;
	}

	/**
	 * Return array of operations to be done for provided orientation value.
	 *
	 * @param int $orientation EXIF orientation value.
	 *
	 * @return array
	 */
	private function calculate_transformation( $orientation ) {
		$rotate = false;
		$flip   = false;
		$degree = 0;
		switch ( $orientation ) {
			case 2:
				$flip = [ false, true ]; // $flip image along given axis [ horizontal, vertical ]
				break;
			case 3:
				$flip = [ true, true ];
				break;
			case 4:
				$flip = [ true, false ];
				break;
			case 5:
				$degree = -90;
				$rotate = true;
				$flip   = [ false, true ];
				break;
			case 6:
				$degree = -90;
				$rotate = true;
				break;
			case 7:
				$degree = 90;
				$rotate = true;
				$flip   = [ false, true ];
				break;
			case 8:
				$degree = 90;
				$rotate = true;
				break;
			default:
				$rotate = true;
				break;
		}

		return [
			'flip'   => $flip,
			'degree' => $degree,
			'rotate' => $rotate,
		];
	}

	/**
	 * Add compatibility indirection to get_attached_file().
	 *
	 * In WordPress 5.3, behavior changed to account for automatic resizing of
	 * big image files.
	 *
	 * @see https://core.trac.wordpress.org/ticket/47873
	 *
	 * @param int $attachment_id ID of the attachment to get the filepath for.
	 * @return string|false Filepath of the attachment, or false if not found.
	 */
	private function get_attached_file( $attachment_id ) {
		// If the image has been edited by the user, use the edited file (tracked
		// via _wp_attachment_backup_sizes) rather than the original pre-scaled image.
		$backup_sizes = get_post_meta( $attachment_id, '_wp_attachment_backup_sizes', true );
		if ( empty( $backup_sizes ) && function_exists( 'wp_get_original_image_path' ) ) {
			$filepath = wp_get_original_image_path( $attachment_id );

			if ( false !== $filepath ) {
				return $filepath;
			}
		}

		return get_attached_file( $attachment_id );
	}

	/**
	 * Image-friendly alternative to wp_get_attachment_url(). Will return the full size URL of an image instead of the `-scaled` version.
	 *
	 * In WordPress 5.3, behavior changed to account for automatic resizing of
	 * big image files.
	 *
	 * @see https://core.trac.wordpress.org/ticket/47873
	 *
	 * @param int $attachment_id ID of the attachment to get the URL for.
	 * @return string|false URL of the attachment, or false if not found.
	 */
	private function get_real_attachment_url( $attachment_id ) {
		if ( function_exists( 'wp_get_original_image_url' ) ) {
			$url = wp_get_original_image_url( $attachment_id );

			if ( false !== $url ) {
				return $url;
			}
		}

		return wp_get_attachment_url( $attachment_id );
	}

	/**
	 * Makes a relative path to a local file absolute, for imports with --skip-copy.
	 *
	 * Only the directory part goes through realpath(). When it is inside the real uploads
	 * directory, the configured uploads basedir is put back in front, so a symlinked uploads
	 * directory (or a symlinked file in it) gives the same result as an absolute path.
	 *
	 * @param string $path Relative path to an existing file.
	 * @return string
	 */
	private function get_absolute_path( $path ) {
		$real_dir = realpath( dirname( $path ) );
		if ( false === $real_dir ) {
			return $path;
		}
		$real_dir = wp_normalize_path( $real_dir );
		$absolute = trailingslashit( $real_dir ) . Path::basename( $path );

		$basedir      = wp_get_upload_dir()['basedir'];
		$real_basedir = realpath( $basedir );
		if ( false !== $real_basedir ) {
			$real_basedir = wp_normalize_path( $real_basedir );
			if ( 0 === strpos( trailingslashit( $real_dir ), trailingslashit( $real_basedir ) ) ) {
				$absolute = $basedir . substr( $absolute, strlen( $real_basedir ) );
			}
		}

		return $absolute;
	}

	/**
	 * Create image slug based on user input slug.
	 * Add basename extension to slug.
	 *
	 * @param string $basename Default slu of image.
	 * @param string $slug User input slug.
	 *
	 * @return string Image slug with extension.
	 */
	private function get_image_name( $basename, $slug ) {

		$extension = pathinfo( $basename, PATHINFO_EXTENSION );

		if ( '' === $extension ) {
			WP_CLI::warning( "Ignoring custom file name '$slug': the source file '$basename' has no extension." );
			return $basename;
		}

		// Strip any extension from the slug to prevent double extensions, and
		// drop any dots or whitespace left at either end.
		$slug_without_ext = (string) preg_replace( '/\.[^.]+$/', '', $slug );
		$slug_without_ext = trim( $slug_without_ext, ". \t\n\r\0\x0B" );

		if ( '' === $slug_without_ext ) {
			WP_CLI::warning( "Ignoring custom file name '$slug': it has no name before the extension." );
			return $basename;
		}

		return $slug_without_ext . '.' . $extension;
	}

	/**
	 * Removes files for unknown/unregistered image sizes.
	 *
	 * Similar to {@see self::remove_old_images} but also updates metadata afterwards.
	 *
	 * @param int    $id           Attachment ID.
	 * @param string $fullsizepath Filepath of the attachment.
	 *
	 * @return void
	 */
	private function delete_unknown_image_sizes( $id, $fullsizepath ) {
		$original_meta = wp_get_attachment_metadata( $id );

		$image_sizes = wp_list_pluck( $this->get_registered_image_sizes(), 'name' );

		$dir_path = dirname( $fullsizepath ) . '/';

		$sizes_to_delete = array();

		if ( isset( $original_meta['sizes'] ) ) {
			foreach ( $original_meta['sizes'] as $size_name => $size_meta ) {
				if ( 'full' === $size_name ) {
					continue;
				}

				if ( ! in_array( $size_name, $image_sizes, true ) ) {
					$intermediate_path = $dir_path . $size_meta['file'];
					if ( $intermediate_path === $fullsizepath ) {
						continue;
					}

					if ( file_exists( $intermediate_path ) ) {
						unlink( $intermediate_path );
					}

					$sizes_to_delete[] = $size_name;
				}
			}

			foreach ( $sizes_to_delete as $size_name ) {
				unset( $original_meta['sizes'][ $size_name ] );
			}
		}

		// @phpstan-ignore argument.type
		wp_update_attachment_metadata( $id, $original_meta );
	}

	/**
	 * Updates post content replacing old attachment URLs with new ones in a single query.
	 *
	 * Applies all replacements as nested REPLACE() calls so only one table scan is needed.
	 *
	 * @param array<string, string> $url_replacements Map of old URL => new URL.
	 * @return void
	 */
	private function update_post_content_for_attachment( array $url_replacements ) {
		global $wpdb;

		if ( empty( $url_replacements ) ) {
			return;
		}

		$replace_expr  = 'post_content';
		$replace_args  = array();
		$where_clauses = array();
		$where_args    = array();

		foreach ( $url_replacements as $old_url => $new_url ) {
			$replace_expr    = "REPLACE($replace_expr, %s, %s)";
			$replace_args[]  = $old_url;
			$replace_args[]  = $new_url;
			$where_clauses[] = 'post_content LIKE %s';
			$where_args[]    = '%' . $wpdb->esc_like( $old_url ) . '%';
		}

		$where_sql = implode( ' OR ', $where_clauses );

		// First, find the IDs of posts whose content will be updated so we can clear their object cache entries.
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$post_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type <> 'revision' AND ({$where_sql})",
				...$where_args
			)
		);

		$result = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->posts} SET post_content = {$replace_expr} WHERE post_type <> 'revision' AND ({$where_sql})",
				...array_merge( $replace_args, $where_args )
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		if ( false === $result ) {
			WP_CLI::warning( 'Failed to update post content references for attachment.' );
		} else {
			if ( ! empty( $post_ids ) ) {
				foreach ( $post_ids as $post_id ) {
					clean_post_cache( (int) $post_id );
				}
			}
			wp_cache_set( 'last_changed', microtime(), 'posts' );
		}
	}

	/**
	 * Finds orphaned media: files and records that are inconsistent between the
	 * media library, the uploads filesystem, and actual usage in content.
	 *
	 * This command is non-destructive: it never deletes, moves, or modifies any
	 * file or record. It reports *candidates*, classified by type:
	 *
	 * - `filesystem`: files present in the uploads directory but absent from the
	 *   media library.
	 * - `database`: registered attachments whose original file is missing from disk.
	 * - `thumbnails`: generated thumbnails whose parent attachment no longer exists.
	 * - `usage`: attachments that do not appear to be referenced in content
	 *   (conservative detection; see the filter below).
	 *
	 * A media file may legitimately be referenced by a theme, plugin, page builder,
	 * CSS, serialized data, or an external system. This command can never guarantee
	 * with certainty that a media file is unused; treat the output as candidates.
	 *
	 * The `usage` detector can be extended without modifying core: hook into the
	 * `wp_cli_media_find_orphans_used_ids` filter to declare additional reference
	 * sources (postmeta, ACF, page builders, serialized data).
	 *
	 *     add_filter(
	 *         'wp_cli_media_find_orphans_used_ids',
	 *         function ( $used_ids, $context ) {
	 *             // $context = array( 'post_ids' => int[], 'attachment_ids' => int[] ).
	 *             return $used_ids;
	 *         },
	 *         10,
	 *         2
	 *     );
	 *
	 * ## OPTIONS
	 *
	 * [--type=<type>]
	 * : Restrict the scan to a single orphan type. Defaults to all types.
	 * ---
	 * options:
	 *   - filesystem
	 *   - database
	 *   - thumbnails
	 *   - usage
	 * ---
	 *
	 * [--format=<format>]
	 * : Render output in a particular format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 *   - ids
	 *   - count
	 * ---
	 *
	 * [--fields=<fields>]
	 * : Limit the output to specific fields. Defaults to all fields.
	 *
	 * [--include-thumbnails]
	 * : Include generated thumbnails in the filesystem scan. By default, files
	 * matching the thumbnail pattern (-WxH.ext) are skipped so they are not
	 * reported as filesystem orphans.
	 *
	 * [--limit=<number>]
	 * : Limit the number of candidates reported, after aggregation. Use 0 for no
	 * limit.
	 * ---
	 * default: 0
	 * ---
	 *
	 * [--error-on-orphans]
	 * : Exit with a non-zero status code (1) when at least one candidate is found
	 * or the scan is incomplete due to unreadable directories.
	 *
	 * ## AVAILABLE FIELDS
	 *
	 * These fields will be displayed by default for each candidate:
	 *
	 * * type
	 * * attachment_id
	 * * file
	 * * issue
	 * * path
	 *
	 * Note: `--format=ids` only lists candidates that carry an attachment ID
	 * (`database`, `usage`). `filesystem` and `thumbnails` candidates are left
	 * out; use `--fields=path --format=csv` for those.
	 *
	 * ## EXAMPLES
	 *
	 *     # Find all orphan media candidates.
	 *     $ wp media find-orphans
	 *     +------------+---------------+---------------+--------------------------------------+-----------------------+
	 *     | type       | attachment_id | file          | issue                                | path                  |
	 *     +------------+---------------+---------------+--------------------------------------+-----------------------+
	 *     | filesystem |               | image-old.jpg | File on disk not in media library    | 2023/04/image-old.jpg |
	 *     | database   | 1542          | banner.jpg    | Attachment file missing from disk    | 2022/11/banner.jpg    |
	 *     | usage      | 2189          | photo.jpg     | Attachment appears unused in content | 2021/08/photo.jpg     |
	 *     +------------+---------------+---------------+--------------------------------------+-----------------------+
	 *
	 *     # Count attachments whose file is missing from disk.
	 *     $ wp media find-orphans --type=database --format=count
	 *     1
	 *
	 *     # Fail (exit code 1) in CI when any orphan is found.
	 *     $ wp media find-orphans --error-on-orphans
	 *
	 * @subcommand find-orphans
	 *
	 * @param string[] $args Positional arguments.
	 * @param array{type?: string, format?: string, fields?: string, 'include-thumbnails'?: bool, limit?: string, 'error-on-orphans'?: bool} $assoc_args Associative arguments.
	 * @return void
	 */
	public function find_orphans( $args, $assoc_args = array() ) {
		$allowed_types  = array( 'filesystem', 'database', 'thumbnails', 'usage' );
		$allowed_fields = array( 'type', 'attachment_id', 'file', 'issue', 'path' );

		// Valid --type values are enforced by the command synopsis (options list).
		$type = Utils\get_flag_value( $assoc_args, 'type' );

		$limit_raw = Utils\get_flag_value( $assoc_args, 'limit', 0 );
		if ( ! is_numeric( $limit_raw ) || (string) (int) $limit_raw !== (string) $limit_raw || (int) $limit_raw < 0 ) {
			WP_CLI::error( 'The --limit value must be an integer greater than or equal to 0.' );
		}
		$limit = (int) $limit_raw;

		$format             = Utils\get_flag_value( $assoc_args, 'format', 'table' );
		$include_thumbnails = (bool) Utils\get_flag_value( $assoc_args, 'include-thumbnails', false );

		$uploads = wp_get_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			WP_CLI::error( sprintf( 'Could not resolve the uploads directory: %s', $uploads['error'] ) );
		}
		$uploads_basedir = $uploads['basedir'];

		$types_to_run = null === $type ? $allowed_types : array( $type );

		// Only the filesystem and thumbnails detectors walk the uploads directory.
		$walks_uploads = array_intersect( $types_to_run, array( 'filesystem', 'thumbnails' ) );
		if ( ! empty( $walks_uploads ) && ( ! is_dir( $uploads_basedir ) || ! is_readable( $uploads_basedir ) ) ) {
			WP_CLI::error( sprintf( 'The uploads directory is not readable: %s', $uploads_basedir ) );
		}

		$candidates      = array();
		$unreadable_dirs = array();
		foreach ( $types_to_run as $type_to_run ) {
			switch ( $type_to_run ) {
				case 'filesystem':
					$candidates = array_merge(
						$candidates,
						$this->detect_filesystem_orphans( $uploads_basedir, $include_thumbnails, $unreadable_dirs )
					);
					break;
				case 'database':
					$candidates = array_merge(
						$candidates,
						$this->detect_database_orphans()
					);
					break;
				case 'thumbnails':
					$candidates = array_merge(
						$candidates,
						$this->detect_thumbnail_orphans( $uploads_basedir, $unreadable_dirs )
					);
					break;
				case 'usage':
					$candidates = array_merge(
						$candidates,
						$this->detect_usage_orphans()
					);
					break;
			}
		}

		if ( $include_thumbnails ) {
			// When both filesystem and thumbnails run, drop filesystem rows already
			// reported as parentless thumbnails while keeping distinct types (e.g.
			// database and usage) and thumbnails whose parent still exists.
			$thumbnail_paths = array();
			foreach ( $candidates as $candidate ) {
				if ( 'thumbnails' === $candidate['type'] ) {
					$thumbnail_paths[ $candidate['path'] ] = true;
				}
			}
			if ( ! empty( $thumbnail_paths ) ) {
				$candidates = array_values(
					array_filter(
						$candidates,
						static function ( $candidate ) use ( $thumbnail_paths ) {
							return 'filesystem' !== $candidate['type'] || ! isset( $thumbnail_paths[ $candidate['path'] ] );
						}
					)
				);
			}
		}

		// Record whether any candidate was found before filtering out ID-less rows for --format=ids.
		$has_orphans = ! empty( $candidates );

		if ( 'ids' === $format ) {
			// The ids format prints plain values, so filter before applying --limit.
			$candidates = array_values(
				array_filter(
					$candidates,
					static function ( $candidate ) {
						return '' !== $candidate['attachment_id'];
					}
				)
			);
		}

		if ( $limit > 0 && count( $candidates ) > $limit ) {
			$candidates = array_slice( $candidates, 0, $limit );
		}

		$scan_incomplete = ! empty( $unreadable_dirs );
		if ( $scan_incomplete ) {
			ksort( $unreadable_dirs );
			foreach ( array_keys( $unreadable_dirs ) as $unreadable_dir ) {
				WP_CLI::warning( sprintf( 'Skipping unreadable directory: %s', $unreadable_dir ) );
			}
		}

		if ( empty( $candidates ) && 'table' === $format ) {
			if ( $scan_incomplete ) {
				WP_CLI::warning( 'No orphan media found, but the scan was incomplete due to unreadable directories.' );
			} else {
				WP_CLI::success( 'No orphan media found.' );
			}
		} elseif ( 'ids' === $format ) {
			$ids = array_values( wp_list_pluck( $candidates, 'attachment_id' ) );
			Utils\format_items( $format, $ids, array( 'attachment_id' ) );
		} else {
			$fields_raw = Utils\get_flag_value( $assoc_args, 'fields' );
			$fields     = null === $fields_raw ? $allowed_fields : explode( ',', $fields_raw );

			Utils\format_items( $format, $candidates, $fields );
		}

		if ( Utils\get_flag_value( $assoc_args, 'error-on-orphans', false ) && ( $has_orphans || $scan_incomplete ) ) {
			WP_CLI::halt( 1 );
		}
	}

	/**
	 * Builds the set of upload-relative file paths known to the media library.
	 *
	 * Includes original files (`_wp_attached_file`), every declared size
	 * (`_wp_attachment_metadata['sizes'][*]['file']`), and the WP 5.3+
	 * `original_image` when present.
	 *
	 * @return array<string,bool> Map of upload-relative paths to true.
	 */
	private function get_known_library_paths() {
		$query = new WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'any',
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'update_post_term_cache' => false,
			)
		);

		$known  = array();
		$number = 0;
		/**
		 * @var int $attachment_id
		 */
		foreach ( $query->posts ?? array() as $attachment_id ) {
			++$number;
			if ( 0 === $number % self::WP_CLEAR_OBJECT_CACHE_INTERVAL ) {
				// @phpstan-ignore function.deprecated
				Utils\wp_clear_object_cache();
			}

			$attached_file = get_post_meta( $attachment_id, '_wp_attached_file', true );
			if ( ! is_string( $attached_file ) || '' === $attached_file ) {
				continue;
			}

			$known[ $this->normalize_relative_path( $attached_file ) ] = true;

			$subdir = ltrim( dirname( $attached_file ), './' );

			// Files kept by the image editor so that an edited image can be restored.
			$backup_sizes = get_post_meta( $attachment_id, '_wp_attachment_backup_sizes', true );
			if ( is_array( $backup_sizes ) ) {
				foreach ( $backup_sizes as $backup_size ) {
					if ( ! is_array( $backup_size ) || empty( $backup_size['file'] ) || ! is_string( $backup_size['file'] ) ) {
						continue;
					}
					$relative = '' === $subdir ? $backup_size['file'] : $subdir . '/' . $backup_size['file'];
					$known[ $this->normalize_relative_path( $relative ) ] = true;
				}
			}

			$metadata = wp_get_attachment_metadata( $attachment_id );
			if ( ! is_array( $metadata ) ) {
				continue;
			}

			$original_image = isset( $metadata['original_image'] ) ? (string) $metadata['original_image'] : '';
			if ( '' !== $original_image ) {
				$relative = '' === $subdir ? $original_image : $subdir . '/' . $original_image;
				$known[ $this->normalize_relative_path( $relative ) ] = true;
			}

			if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
				/**
				 * @var array<string, array<string, mixed>> $sizes
				 */
				$sizes = $metadata['sizes'];
				foreach ( $sizes as $size ) {
					if ( empty( $size['file'] ) || ! is_string( $size['file'] ) ) {
						continue;
					}
					$relative = '' === $subdir ? $size['file'] : $subdir . '/' . $size['file'];
					$known[ $this->normalize_relative_path( $relative ) ] = true;
				}
			}
		}

		return $known;
	}

	/**
	 * Detects files present on disk in the uploads directory but absent from the
	 * media library.
	 *
	 * @param string             $uploads_basedir    Absolute path to the uploads root.
	 * @param bool               $include_thumbnails Whether to include generated thumbnails.
	 * @param array<string,bool> $unreadable_dirs    Map populated with unreadable directory paths.
	 * @return array<int,array<string,string>> Candidate rows.
	 */
	private function detect_filesystem_orphans( $uploads_basedir, $include_thumbnails, array &$unreadable_dirs ) {
		$known              = $this->get_known_library_paths();
		$allowed_extensions = $this->get_allowed_media_extensions();
		$image_extensions   = $this->get_allowed_media_extensions( true );
		$ignored_prefixes   = $this->get_ignored_path_prefixes();
		$candidates         = array();

		foreach ( $this->iterate_upload_files( $uploads_basedir, $ignored_prefixes, $unreadable_dirs ) as $absolute_path ) {
			$relative = $this->absolute_to_relative_path( $absolute_path, $uploads_basedir );
			if ( null === $relative ) {
				continue;
			}

			// Skip generated/cache subdirectories (e.g. elementor/, cache/).
			if ( $this->is_ignored_path( $relative, $ignored_prefixes ) ) {
				continue;
			}

			// Restrict to known media file extensions so plugin-generated files
			// (e.g. elementor/css/*.css, *.woff2, index.html) are not reported.
			$extension = strtolower( pathinfo( $relative, PATHINFO_EXTENSION ) );
			if ( '' === $extension || ! isset( $allowed_extensions[ $extension ] ) ) {
				continue;
			}

			if ( ! $include_thumbnails && isset( $image_extensions[ $extension ] ) && $this->is_thumbnail_filename( basename( $relative ) ) ) {
				continue;
			}

			if ( isset( $known[ $relative ] ) ) {
				continue;
			}

			$candidates[] = array(
				'type'          => 'filesystem',
				'attachment_id' => '',
				'file'          => basename( $relative ),
				'issue'         => 'File on disk not in media library',
				'path'          => $relative,
			);
		}

		return $candidates;
	}

	/**
	 * Detects attachments whose original file is missing from disk.
	 *
	 * @return array<int,array<string,string>> Candidate rows.
	 */
	private function detect_database_orphans() {
		$uploads         = wp_get_upload_dir();
		$uploads_basedir = isset( $uploads['basedir'] ) && is_string( $uploads['basedir'] ) ? $uploads['basedir'] : '';

		$query = new WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'any',
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'update_post_term_cache' => false,
			)
		);

		$candidates = array();
		$number     = 0;
		/**
		 * @var int $attachment_id
		 */
		foreach ( $query->posts ?? array() as $attachment_id ) {
			++$number;
			if ( 0 === $number % self::WP_CLEAR_OBJECT_CACHE_INTERVAL ) {
				// @phpstan-ignore function.deprecated
				Utils\wp_clear_object_cache();
			}

			$file = $this->get_attached_file( $attachment_id );
			if ( false !== $file && '' !== $file && file_exists( $file ) ) {
				continue;
			}

			$attached_file = get_post_meta( $attachment_id, '_wp_attached_file', true );
			$relative      = is_string( $attached_file ) ? $this->normalize_relative_path( $attached_file ) : '';

			// On WP 5.3+, get_attached_file() may return the pre-`-scaled` original path.
			// A site can legitimately keep the served `-scaled` file while the original is
			// gone, so only report when the raw `_wp_attached_file` is also missing on disk.
			if ( '' !== $relative && '' !== $uploads_basedir && file_exists( $uploads_basedir . '/' . $relative ) ) {
				continue;
			}

			$candidates[] = array(
				'type'          => 'database',
				'attachment_id' => (string) $attachment_id,
				'file'          => '' !== $relative ? basename( $relative ) : '',
				'issue'         => 'Attachment file missing from disk',
				'path'          => $relative,
			);
		}

		return $candidates;
	}

	/**
	 * Detects thumbnail files on disk whose parent original is gone (no original
	 * file on disk and no matching size metadata entry).
	 *
	 * @param string             $uploads_basedir Absolute path to the uploads root.
	 * @param array<string,bool> $unreadable_dirs Map populated with unreadable directory paths.
	 * @return array<int,array<string,string>> Candidate rows.
	 */
	private function detect_thumbnail_orphans( $uploads_basedir, array &$unreadable_dirs ) {
		$known              = $this->get_known_library_paths();
		$allowed_extensions = $this->get_allowed_media_extensions( true );
		$ignored_prefixes   = $this->get_ignored_path_prefixes();
		$candidates         = array();

		foreach ( $this->iterate_upload_files( $uploads_basedir, $ignored_prefixes, $unreadable_dirs ) as $absolute_path ) {
			$relative = $this->absolute_to_relative_path( $absolute_path, $uploads_basedir );
			if ( null === $relative ) {
				continue;
			}

			// Skip generated/cache subdirectories (e.g. elementor/, cache/).
			if ( $this->is_ignored_path( $relative, $ignored_prefixes ) ) {
				continue;
			}

			$extension = strtolower( pathinfo( $relative, PATHINFO_EXTENSION ) );
			if ( '' === $extension || ! isset( $allowed_extensions[ $extension ] ) ) {
				continue;
			}

			$basename = basename( $relative );
			if ( ! $this->is_thumbnail_filename( $basename ) ) {
				continue;
			}

			// A thumbnail that is a known declared size is not orphaned.
			if ( isset( $known[ $relative ] ) ) {
				continue;
			}

			// Reconstruct the expected original path by stripping the -WxH suffix.
			$original_basename = preg_replace( '/-\d+x\d+(\.[a-zA-Z0-9]+)$/', '$1', $basename );
			$dir               = ltrim( dirname( $relative ), './' );
			$original_relative = '' === $dir || '.' === $dir ? $original_basename : $dir . '/' . $original_basename;

			// Parent original still present on disk or known to the library: not orphaned.
			if ( isset( $known[ $this->normalize_relative_path( (string) $original_relative ) ] ) ) {
				continue;
			}
			if ( file_exists( $uploads_basedir . '/' . $original_relative ) ) {
				continue;
			}

			$candidates[] = array(
				'type'          => 'thumbnails',
				'attachment_id' => '',
				'file'          => $basename,
				'issue'         => 'Thumbnail parent attachment missing',
				'path'          => $relative,
			);
		}

		return $candidates;
	}

	/**
	 * Detects attachments that do not appear to be referenced in content.
	 *
	 * Conservative: an attachment is considered used when referenced by ID
	 * (`_thumbnail_id`, `post_parent`, gallery/block markup) or by URL (any size)
	 * in the `post_content` of published, draft, pending, scheduled, or private
	 * posts. The set of used IDs is
	 * passed through the `wp_cli_media_find_orphans_used_ids` filter before
	 * classification, so plugins can declare additional reference sources.
	 *
	 * @return array<int,array<string,string>> Candidate rows.
	 */
	private function detect_usage_orphans() {
		global $wpdb;

		$uploads         = wp_get_upload_dir();
		$uploads_baseurl = isset( $uploads['baseurl'] ) && is_string( $uploads['baseurl'] ) ? $uploads['baseurl'] : '';

		$attachment_ids = get_posts(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'any',
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		$attachment_ids = array_map( 'intval', $attachment_ids );

		if ( empty( $attachment_ids ) ) {
			return array();
		}

		$post_ids = get_posts(
			array(
				// Scan ALL registered post types: 'any' excludes those registered with
				// exclude_from_search => true (many page builders, and attachment itself),
				// which would misclassify media referenced only inside them as unused.
				'post_type'              => array_values( get_post_types() ),
				'post_status'            => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		$post_ids = array_map( 'intval', $post_ids );

		$used_ids = array();

		// Referenced by ID: featured images (_thumbnail_id).
		$thumbnail_ids = $wpdb->get_col(
			"SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id'"
		);
		foreach ( $thumbnail_ids as $thumbnail_id ) {
			$used_ids[ (int) $thumbnail_id ] = true;
		}

		// Referenced by ID: the site icon and the theme's custom logo.
		foreach ( array( get_option( 'site_icon' ), get_theme_mod( 'custom_logo' ) ) as $site_image_id ) {
			if ( is_numeric( $site_image_id ) && (int) $site_image_id > 0 ) {
				$used_ids[ (int) $site_image_id ] = true;
			}
		}

		// Referenced by ID: attachments uploaded to a post (post_parent).
		$attached_ids = $wpdb->get_col(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_parent > 0"
		);
		foreach ( $attached_ids as $attached_id ) {
			$used_ids[ (int) $attached_id ] = true;
		}

		// Build a path -> attachment_id lookup ONCE (bulk query over _wp_attached_file),
		// so URL references in content can be resolved without per-attachment work.
		// Each attachment is indexed both by its full uploads-relative path and by the
		// same path with any "-WxH" size suffix stripped, so that thumbnail URLs found
		// in content map back to the parent attachment.
		$path_to_id = array();
		$meta_rows  = $wpdb->get_results(
			"SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file'"
		);
		$id_set     = array_fill_keys( $attachment_ids, true );
		foreach ( $meta_rows as $meta_row ) {
			$attachment_id = (int) $meta_row->post_id;
			if ( ! isset( $id_set[ $attachment_id ] ) || ! is_string( $meta_row->meta_value ) || '' === $meta_row->meta_value ) {
				continue;
			}
			$relative = $this->normalize_relative_path( $meta_row->meta_value );

			$path_to_id[ $relative ] = $attachment_id;

			$stripped = $this->strip_size_suffix( $relative );
			if ( ! isset( $path_to_id[ $stripped ] ) ) {
				$path_to_id[ $stripped ] = $attachment_id;
			}
		}

		// Also index the pre-"-scaled" original image and every declared size, which
		// are named after the original rather than after `_wp_attached_file`.
		$metadata_rows = $wpdb->get_results(
			"SELECT pm.post_id, pm.meta_value, af.meta_value AS attached_file FROM {$wpdb->postmeta} pm
			INNER JOIN {$wpdb->postmeta} af ON af.post_id = pm.post_id AND af.meta_key = '_wp_attached_file'
			WHERE pm.meta_key = '_wp_attachment_metadata'"
		);
		foreach ( $metadata_rows as $metadata_row ) {
			$attachment_id = (int) $metadata_row->post_id;
			if ( ! isset( $id_set[ $attachment_id ] ) || ! is_string( $metadata_row->attached_file ) || '' === $metadata_row->attached_file ) {
				continue;
			}
			$metadata = maybe_unserialize( $metadata_row->meta_value );
			if ( ! is_array( $metadata ) ) {
				continue;
			}

			$aliases = array();
			if ( ! empty( $metadata['original_image'] ) && is_string( $metadata['original_image'] ) ) {
				$aliases[] = $metadata['original_image'];
			}
			if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
				foreach ( $metadata['sizes'] as $size ) {
					if ( is_array( $size ) && ! empty( $size['file'] ) && is_string( $size['file'] ) ) {
						$aliases[] = $size['file'];
					}
				}
			}

			$subdir = ltrim( dirname( $metadata_row->attached_file ), './' );
			foreach ( $aliases as $alias ) {
				$relative = $this->normalize_relative_path( '' === $subdir ? $alias : $subdir . '/' . $alias );
				foreach ( array( $relative, $this->strip_size_suffix( $relative ) ) as $alias_path ) {
					if ( ! isset( $path_to_id[ $alias_path ] ) ) {
						$path_to_id[ $alias_path ] = $attachment_id;
					}
				}
			}
		}

		// Resolve the uploads base URL once and match attachment URLs in content via a
		// single scheme-independent regex per post (http://, https://, or //).
		$baseurl     = rtrim( $uploads_baseurl, '/' );
		$schemeless  = (string) preg_replace( '#^https?:#i', '', $baseurl );
		$url_pattern = '#(?:https?:)?' . preg_quote( $schemeless, '#' ) . '/([^\s"\'\\\\)<>]+)#i';

		// Referenced in content: gallery/block ID references and attachment URLs.
		$number = 0;
		foreach ( $post_ids as $post_id ) {
			++$number;
			if ( 0 === $number % self::WP_CLEAR_OBJECT_CACHE_INTERVAL ) {
				// @phpstan-ignore function.deprecated
				Utils\wp_clear_object_cache();
			}

			$content = get_post_field( 'post_content', $post_id );
			if ( ! is_string( $content ) || '' === $content ) {
				continue;
			}

			// Only mark IDs that are actual attachments; "id":N etc. also match
			// non-attachment IDs in block markup.
			if ( preg_match_all( '/wp-image-(\d+)/', $content, $matches ) ) {
				foreach ( $matches[1] as $matched_id ) {
					if ( isset( $id_set[ (int) $matched_id ] ) ) {
						$used_ids[ (int) $matched_id ] = true;
					}
				}
			}
			if ( preg_match_all( '/\bids\s*=\s*(?:(["\'])([\d,\s]+)\1|([\d,]+))/', $content, $matches ) ) {
				foreach ( array_keys( $matches[0] ) as $match_index ) {
					$id_list = '' !== $matches[2][ $match_index ] ? $matches[2][ $match_index ] : $matches[3][ $match_index ];
					$ids     = preg_split( '/[\s,]+/', $id_list, -1, PREG_SPLIT_NO_EMPTY );
					if ( ! is_array( $ids ) ) {
						continue;
					}
					foreach ( $ids as $matched_id ) {
						if ( isset( $id_set[ (int) $matched_id ] ) ) {
							$used_ids[ (int) $matched_id ] = true;
						}
					}
				}
			}
			if ( preg_match_all( '/"id":(\d+)/', $content, $matches ) ) {
				foreach ( $matches[1] as $matched_id ) {
					if ( isset( $id_set[ (int) $matched_id ] ) ) {
						$used_ids[ (int) $matched_id ] = true;
					}
				}
			}

			if ( '' !== $baseurl && preg_match_all( $url_pattern, $content, $matches ) ) {
				foreach ( $matches[1] as $captured_path ) {
					// Drop any query string or fragment, e.g. "photo.jpg?download=1", and decode percent-encoded paths.
					$captured_path  = rawurldecode( (string) preg_replace( '/[?#].*$/s', '', $captured_path ) );
					$candidate_path = $this->normalize_relative_path( $captured_path );
					if ( isset( $path_to_id[ $candidate_path ] ) ) {
						$used_ids[ $path_to_id[ $candidate_path ] ] = true;
						continue;
					}
					$stripped = $this->strip_size_suffix( $candidate_path );
					if ( isset( $path_to_id[ $stripped ] ) ) {
						$used_ids[ $path_to_id[ $stripped ] ] = true;
					}
				}
			}
		}

		$used_ids = array_keys( $used_ids );

		/**
		 * Filters the set of attachment IDs detected as referenced ("used")
		 * before orphan classification.
		 *
		 * Allows plugins/themes to declare additional reference sources
		 * (postmeta, ACF, page builders, serialized data) without modifying the
		 * core scan.
		 *
		 * @param int[] $used_ids Attachment IDs detected as referenced.
		 * @param array $context  Scan context: ['post_ids' => int[], 'attachment_ids' => int[]].
		 */
		$context = array(
			'post_ids'       => $post_ids,
			'attachment_ids' => $attachment_ids,
		);
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Documented public extension point with a stable, intentionally namespaced hook name.
		$used_ids = apply_filters( 'wp_cli_media_find_orphans_used_ids', $used_ids, $context );

		$used_lookup = array_fill_keys( array_map( 'intval', (array) $used_ids ), true );

		$candidates = array();
		foreach ( $attachment_ids as $attachment_id ) {
			if ( isset( $used_lookup[ $attachment_id ] ) ) {
				continue;
			}

			$attached_file = get_post_meta( $attachment_id, '_wp_attached_file', true );
			$relative      = is_string( $attached_file ) ? $this->normalize_relative_path( $attached_file ) : '';

			$candidates[] = array(
				'type'          => 'usage',
				'attachment_id' => (string) $attachment_id,
				'file'          => '' !== $relative ? basename( $relative ) : '',
				'issue'         => 'Attachment appears unused in content',
				'path'          => $relative,
			);
		}

		return $candidates;
	}

	/**
	 * Streams every regular file under the uploads directory.
	 *
	 * Skips hidden files and directories (e.g. `.htaccess`, `.cache/`) and
	 * ignored directory prefixes. Non-excluded subdirectories that cannot be
	 * opened are skipped and recorded in `$unreadable_dirs` so callers can
	 * surface an incomplete scan instead of aborting or silently succeeding.
	 *
	 * @param string             $uploads_basedir  Absolute path to the uploads root.
	 * @param string[]           $ignored_prefixes Normalized uploads-relative directory prefixes to skip.
	 * @param array<string,bool> $unreadable_dirs  Map populated with unreadable directory paths.
	 * @return Generator<string> Absolute file paths.
	 */
	private function iterate_upload_files( $uploads_basedir, array $ignored_prefixes, array &$unreadable_dirs ) {
		// Resolve the uploads root once so symlinked entries that escape it (or loop)
		// can be skipped. Keeps the "uploads is itself a symlink" case working.
		$real_basedir = realpath( $uploads_basedir );
		$is_windows   = Utils\is_windows();
		$stack        = array( $uploads_basedir );

		while ( ! empty( $stack ) ) {
			$dir = array_pop( $stack );

			// On POSIX, opendir() succeeds without the execute bit, but stat()
			// fails on entries inside the directory and files would be missed.
			if ( ! $is_windows && ! is_executable( $dir ) ) {
				$unreadable_dirs[ $dir ] = true;
				continue;
			}

			try {
				$entries = new FilesystemIterator(
					$dir,
					FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_FILEINFO
				);
			} catch ( UnexpectedValueException $e ) {
				$unreadable_dirs[ $dir ] = true;
				continue;
			}

			/**
			 * @var SplFileInfo $file_info
			 */
			foreach ( $entries as $file_info ) {
				$filename = $file_info->getFilename();
				if ( '' === $filename || '.' === $filename[0] ) {
					continue;
				}

				$pathname = $file_info->getPathname();
				if ( $file_info->isDir() ) {
					if ( ! $file_info->isLink() ) {
						$relative = $this->absolute_to_relative_path( $pathname, $uploads_basedir );
						if ( null !== $relative && ! $this->is_ignored_path( $relative, $ignored_prefixes ) ) {
							$stack[] = $pathname;
						}
					}
					continue;
				}

				if ( ! $file_info->isFile() ) {
					continue;
				}

				if ( false !== $real_basedir ) {
					$real_pathname = realpath( $pathname );
					if ( false === $real_pathname || 0 !== strpos( $real_pathname, $real_basedir . DIRECTORY_SEPARATOR ) ) {
						continue;
					}
				}

				yield $pathname;
			}
		}
	}

	/**
	 * Determines whether a filename matches the generated thumbnail pattern
	 * (`-WxH.ext`).
	 *
	 * @param string $filename Filename basename to test.
	 * @return bool True when the filename matches the thumbnail pattern.
	 */
	private function is_thumbnail_filename( $filename ) {
		return 1 === preg_match( '/-\d+x\d+\.[a-zA-Z0-9]+$/', $filename );
	}

	/**
	 * Builds the set of file extensions allowed by WordPress for uploads.
	 *
	 * Derived from the allowed mime types, whose keys group extensions like
	 * `jpg|jpeg|jpe`. Returns a flat lookup keyed by lowercased extension.
	 *
	 * @param bool $images_only Whether to restrict the lookup to `image/*` MIME types.
	 * @return array<string,bool> Map of allowed extensions to true.
	 */
	private function get_allowed_media_extensions( $images_only = false ) {
		$mime_types = function_exists( 'get_allowed_mime_types' ) ? get_allowed_mime_types() : wp_get_mime_types();

		$extensions = array();
		foreach ( $mime_types as $pattern => $mime_type ) {
			if ( $images_only && ( ! is_string( $mime_type ) || 0 !== strpos( $mime_type, 'image/' ) ) ) {
				continue;
			}
			foreach ( explode( '|', (string) $pattern ) as $extension ) {
				$extension = strtolower( trim( $extension ) );
				if ( '' !== $extension ) {
					$extensions[ $extension ] = true;
				}
			}
		}

		return $extensions;
	}

	/**
	 * Returns the uploads-relative directory prefixes to skip during the
	 * filesystem and thumbnail scans.
	 *
	 * These cover generated/cache subdirectories created by page builders and
	 * plugins (e.g. Elementor, Gravity Forms) that would otherwise produce
	 * false-positive orphan candidates. The list is filterable so sites can
	 * adjust it without modifying core.
	 *
	 * @return string[] Normalized directory prefixes (no surrounding slashes).
	 */
	private function get_ignored_path_prefixes() {
		$prefixes = array( 'elementor', 'gravity_forms', 'cache', 'wpcf7_uploads' );

		/**
		 * Filters the uploads-relative directory prefixes ignored by the filesystem/thumbnails scans.
		 *
		 * @param string[] $prefixes Directory prefixes (relative to the uploads root) to skip.
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Documented public extension point.
		$prefixes = apply_filters( 'wp_cli_media_find_orphans_ignore_paths', $prefixes );

		$normalized = array();
		foreach ( (array) $prefixes as $prefix ) {
			$prefix = trim( str_replace( '\\', '/', (string) $prefix ), '/' );
			if ( '' !== $prefix ) {
				$normalized[] = $prefix;
			}
		}

		return $normalized;
	}

	/**
	 * Determines whether an uploads-relative path falls under any ignored prefix.
	 *
	 * Matches on whole path segments, so `elementor` matches
	 * `elementor/css/post-1.css` (and the bare `elementor` directory) but not
	 * `elementor-foo/...`.
	 *
	 * @param string   $relative Uploads-relative path.
	 * @param string[] $prefixes Normalized directory prefixes.
	 * @return bool True when the path is under an ignored prefix.
	 */
	private function is_ignored_path( $relative, $prefixes ) {
		foreach ( $prefixes as $prefix ) {
			if ( $relative === $prefix || 0 === strpos( $relative, $prefix . '/' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Strips a generated thumbnail size suffix (`-WxH`) from a path, mapping a
	 * thumbnail path back to its parent original (e.g. `2023/04/img-150x150.jpg`
	 * becomes `2023/04/img.jpg`). Returns the path unchanged when no size suffix
	 * is present.
	 *
	 * @param string $path Uploads-relative path.
	 * @return string Path with any size suffix removed.
	 */
	private function strip_size_suffix( $path ) {
		return (string) preg_replace( '/-\d+x\d+(\.[a-zA-Z0-9]+)$/', '$1', $path );
	}

	/**
	 * Normalizes a stored relative path (e.g. from `_wp_attached_file`) to a
	 * uploads-relative path using forward slashes and no leading slash.
	 *
	 * @param string $path Stored relative path.
	 * @return string Normalized uploads-relative path.
	 */
	private function normalize_relative_path( $path ) {
		$path = str_replace( '\\', '/', $path );
		return ltrim( $path, '/' );
	}

	/**
	 * Converts an absolute filesystem path to a uploads-relative path.
	 *
	 * @param string $absolute_path   Absolute path to a file under the uploads root.
	 * @param string $uploads_basedir Absolute path to the uploads root.
	 * @return string|null Uploads-relative path, or null when outside the uploads root.
	 */
	private function absolute_to_relative_path( $absolute_path, $uploads_basedir ) {
		$absolute_path   = str_replace( '\\', '/', $absolute_path );
		$uploads_basedir = rtrim( str_replace( '\\', '/', $uploads_basedir ), '/' ) . '/';

		if ( 0 !== strpos( $absolute_path, $uploads_basedir ) ) {
			return null;
		}

		return substr( $absolute_path, strlen( $uploads_basedir ) );
	}
}
