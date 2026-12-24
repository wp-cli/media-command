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
	 * By default, the replacement is written over the attachment's existing file,
	 * keeping its path and URL intact. This is a change from earlier versions,
	 * which sideloaded the replacement into the current uploads directory and
	 * therefore changed the attachment's URL. Use --new-file-name to restore that
	 * behavior.
	 *
	 * When replacing an image that is not itself a WordPress big-image "-scaled"
	 * variant with one larger than the big-image threshold, the full-resolution
	 * file is kept at the existing URL and the generated "-scaled" file is
	 * discarded, so the URL still does not change. WordPress re-applies big-image
	 * scaling whenever attachment metadata is regenerated, so a later
	 * `wp media regenerate` may point the attachment at a "-scaled" file; use
	 * --new-file-name if you want WordPress's standard big-image handling instead.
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
	 * : Skip deletion of the previous files after replacement.
	 *
	 * [--new-file-name]
	 * : Store the replacement under its own file name in the current uploads
	 * directory instead of overwriting the attachment's existing file. This
	 * changes the attachment's URL.
	 *
	 * [--porcelain]
	 * : Output just the attachment ID after replacement.
	 *
	 * ## EXAMPLES
	 *
	 *     # Replace an attachment file with a local file.
	 *     $ wp media replace 123 ~/new-image.jpg
	 *     Replaced file for attachment ID 123 with '/home/user/new-image.jpg'.
	 *     Success: Replaced 1 of 1 attachments.
	 *
	 *     # Replace an attachment file with a file from a URL.
	 *     $ wp media replace 123 'http://example.com/image.jpg'
	 *     Replaced file for attachment ID 123 with 'http://example.com/image.jpg'.
	 *     Success: Replaced 1 of 1 attachments.
	 *
	 *     # Replace a file and use the replacement's own name, changing the attachment URL.
	 *     $ wp media replace 123 ~/new-image.jpg --new-file-name
	 *     Replaced file for attachment ID 123 with '/home/user/new-image.jpg'.
	 *     Success: Replaced 1 of 1 attachments.
	 *
	 *     # Replace and output just the attachment ID.
	 *     $ wp media replace 123 ~/new-image.jpg --porcelain
	 *     123
	 *
	 * @param string[] $args Positional arguments.
	 * @param array{'skip-delete'?: bool, 'new-file-name'?: bool, 'porcelain'?: bool} $assoc_args Associative arguments.
	 * @return void
	 */
	public function replace( $args, $assoc_args = array() ) {
		$attachment_id = (int) $args[0];
		$file          = $args[1];

		// Validate attachment exists.
		$attachment = get_post( $attachment_id );
		if ( ! $attachment instanceof WP_Post || 'attachment' !== $attachment->post_type ) {
			WP_CLI::error( "Invalid attachment ID {$attachment_id}." );
		}

		// Resolve the attachment's current file before anything else so that a
		// failure here does not leave a downloaded temporary file behind.
		$preserve_path     = ! Utils\get_flag_value( $assoc_args, 'new-file-name', false );
		$skip_delete       = (bool) Utils\get_flag_value( $assoc_args, 'skip-delete', false );
		$old_attached_path = get_attached_file( $attachment_id );
		$has_old_path      = is_string( $old_attached_path ) && '' !== $old_attached_path;
		// An in-place replacement needs the current path; --new-file-name can repair an attachment without one.
		if ( ! $has_old_path && $preserve_path ) {
			WP_CLI::error( "Unable to determine the current file for attachment {$attachment_id}." );
		}
		$old_attached_path = $has_old_path ? (string) $old_attached_path : '';
		$old_original_path = $has_old_path ? $this->get_attached_file( $attachment_id ) : false;
		$old_metadata      = wp_get_attachment_metadata( $attachment_id );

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

		if ( $preserve_path ) {
			/*
			 * When the attachment is a big-image scaled variant, write the replacement
			 * to the pre-scaled original file. WordPress recreates the "-scaled" sibling
			 * when the replacement is still above the big-image threshold, keeping the
			 * same URL; when it is smaller, reconcile_attachment_path() moves the file
			 * onto the existing "-scaled" URL.
			 */
			$is_scaled  = is_string( $old_original_path ) && $old_original_path !== $old_attached_path;
			$write_path = $is_scaled ? $old_original_path : $old_attached_path;

			$new_mime_type = $this->replace_file_in_place( $tempfile, $name, $write_path, $old_attached_path, $attachment->post_mime_type, $orig_filename );
		} else {
			// Move the temp file into the current uploads directory.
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

			$write_path    = $uploaded['file'];
			$new_mime_type = $uploaded['type'];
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
		update_attached_file( $attachment_id, $write_path );

		// Generate and update new attachment metadata.
		$new_metadata = wp_generate_attachment_metadata( $attachment_id, $write_path );

		/*
		 * On a read error WordPress returns only the filesize for an image. Treat that
		 * like a failure when the previous file had full image metadata, so the old
		 * sizes are not deleted and the attachment keeps its existing path.
		 */
		$metadata_incomplete = is_array( $new_metadata )
			&& 1 === count( $new_metadata )
			&& array_key_exists( 'filesize', $new_metadata )
			&& 0 === strpos( $new_mime_type, 'image/' )
			&& is_array( $old_metadata )
			&& ! empty( $old_metadata['file'] );

		if ( is_array( $new_metadata ) && ! empty( $new_metadata ) && ! $metadata_incomplete ) {
			if ( $preserve_path ) {
				$new_metadata = $this->reconcile_attachment_path( $attachment_id, $new_metadata, $old_attached_path, $write_path, $skip_delete );
				if ( is_wp_error( $new_metadata ) ) {
					if ( file_exists( $old_attached_path ) ) {
						update_attached_file( $attachment_id, $old_attached_path );
						if ( is_array( $old_metadata ) ) {
							wp_update_attachment_metadata( $attachment_id, $old_metadata );
						}
					}
					WP_CLI::error( $new_metadata->get_error_message() );
				}
			}
			$metadata_updated = wp_update_attachment_metadata( $attachment_id, $new_metadata );

			// Clean up the previous files only now that the replacement and metadata writes succeeded.
			if ( ! $skip_delete ) {
				$stored_metadata = wp_get_attachment_metadata( $attachment_id, true );
				// wp_update_attachment_metadata() returns false both on failure and when the stored value is unchanged.
				$metadata_matches = $stored_metadata === $new_metadata
					|| wp_unslash( $new_metadata ) === $stored_metadata;
				$metadata_saved   = $metadata_matches
					|| ( false !== $metadata_updated && is_array( $stored_metadata ) && ! empty( $stored_metadata['file'] ) && is_string( $stored_metadata['file'] ) );

				$uploads           = wp_get_upload_dir();
				$expected_attached = ( ! empty( $uploads['basedir'] ) && ! empty( $new_metadata['file'] ) && is_string( $new_metadata['file'] ) )
					? wp_normalize_path( $uploads['basedir'] . '/' . $new_metadata['file'] )
					: wp_normalize_path( $write_path );
				$stored_attached   = get_attached_file( $attachment_id, true );
				$attached_saved    = is_string( $stored_attached ) && wp_normalize_path( $stored_attached ) === $expected_attached;

				if ( ! $metadata_saved || ! $attached_saved ) {
					WP_CLI::warning(
						sprintf(
							'Could not confirm updated metadata or file path for attachment ID %d; keeping previous files.',
							$attachment_id
						)
					);
				} else {
					$keep_paths = $this->get_metadata_paths( $new_metadata );
					if ( is_array( $stored_metadata ) ) {
						// Also protect any files still referenced after wp_update_attachment_metadata filters ran.
						$keep_paths = array_unique( array_merge( $keep_paths, $this->get_metadata_paths( $stored_metadata ) ) );
					}

					if ( $preserve_path ) {
						// Never delete the file behind the attachment's existing URL, even if
						// moving the replacement onto it failed.
						$keep_paths[] = wp_normalize_path( $old_attached_path );
					}

					if ( is_array( $old_metadata ) && $has_old_path ) {
						$this->remove_old_images( $old_metadata, $old_attached_path, array(), $keep_paths );
					}

					// Delete the previous full-size files to avoid leaving orphans behind.
					$old_paths = array( wp_normalize_path( (string) $old_attached_path ) );
					if ( is_string( $old_original_path ) ) {
						$old_paths[] = wp_normalize_path( $old_original_path );
					}

					$write_path_normalized = wp_normalize_path( $write_path );
					foreach ( array_unique( $old_paths ) as $old_path ) {
						if ( ! in_array( $old_path, $keep_paths, true ) && $old_path !== $write_path_normalized && file_exists( $old_path ) ) {
							@unlink( $old_path );
						}
					}
				}
			}
		} else {
			if ( $preserve_path ) {
				/*
				 * Keep the attachment at its existing path with the old metadata. WordPress
				 * may already have stored new metadata, or pointed the attachment at a
				 * generated "-scaled" file, before the incomplete result was returned.
				 */
				update_attached_file( $attachment_id, $old_attached_path );
				if ( is_array( $old_metadata ) ) {
					wp_update_attachment_metadata( $attachment_id, $old_metadata );
				}
			}

			WP_CLI::warning(
				sprintf(
					'Failed to generate new attachment metadata for attachment ID %d. The file was replaced but its image sizes may be stale; run wp media regenerate to rebuild them.',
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
	 * Writes a replacement file over an existing attachment file.
	 *
	 * The replacement is validated like a normal upload and written in place, so
	 * the attachment URL does not change. The write is atomic: the bytes are
	 * copied to a temporary file in the same directory and then renamed over the
	 * destination, so a failed copy never truncates the existing file.
	 *
	 * @param string $tempfile      Path to the replacement file.
	 * @param string $name          Original name of the replacement file.
	 * @param string $write_path    Absolute path to write the replacement to.
	 * @param string $old_path      Absolute path of the attachment's current file.
	 * @param string $old_mime_type MIME type currently recorded on the attachment.
	 * @param string $orig_filename Replacement file as provided by the user.
	 * @return string The MIME type of the replacement file.
	 */
	private function replace_file_in_place( $tempfile, $name, $write_path, $old_path, $old_mime_type, $orig_filename ) {
		/*
		 * Replicate the validation WordPress runs in wp_handle_sideload(), which is
		 * what this command used before and still uses with --new-file-name. Like
		 * WordPress, run the prefilter first and continue with the file it returns.
		 */
		$file_data = array(
			'name'     => $name,
			'type'     => (string) wp_check_filetype( $name )['type'],
			'tmp_name' => $tempfile,
			'error'    => 0,
			'size'     => (int) @filesize( $tempfile ),
		);

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Calling native WordPress hook.
		$file_array = apply_filters( 'wp_handle_sideload_prefilter', $file_data );

		if ( is_array( $file_array ) && ! empty( $file_array['error'] ) ) {
			@unlink( $tempfile );
			$error = is_string( $file_array['error'] ) ? $file_array['error'] : 'The replacement was rejected.';
			WP_CLI::error( "Failed to process file '{$orig_filename}': {$error}" );
		}

		// A filter may hand back a processed copy of the file under a new name.
		if ( is_array( $file_array ) && ! empty( $file_array['tmp_name'] ) && is_string( $file_array['tmp_name'] ) && $file_array['tmp_name'] !== $tempfile ) {
			$resolved_new = realpath( $file_array['tmp_name'] );
			$is_same_file = false !== $resolved_new && realpath( $tempfile ) === $resolved_new;
			if ( ! $is_same_file ) {
				@unlink( $tempfile );
			}
			$tempfile = $file_array['tmp_name'];
			if ( ! is_file( $tempfile ) ) {
				WP_CLI::error( "Failed to process file '{$orig_filename}': The file returned by the wp_handle_sideload_prefilter filter does not exist." );
			}
		}
		if ( is_array( $file_array ) && ! empty( $file_array['name'] ) && is_string( $file_array['name'] ) ) {
			$name = $file_array['name'];
		}

		$wp_filetype = wp_check_filetype_and_ext( $tempfile, $name );
		if ( empty( $wp_filetype['type'] ) || empty( $wp_filetype['ext'] ) ) {
			@unlink( $tempfile );
			WP_CLI::error( "Failed to process file '{$orig_filename}': Sorry, you are not allowed to upload this file type." );
		}

		$new_mime_type = (string) $wp_filetype['type'];

		/*
		 * An in-place replacement keeps the existing URL, so it must also keep the
		 * existing file type. Otherwise the web server would serve the new bytes
		 * with the Content-Type of the old extension.
		 */
		$existing_filetype = wp_check_filetype( $old_path );
		$existing_type     = $existing_filetype['type'];
		if ( empty( $existing_type ) && is_string( $old_mime_type ) ) {
			// The stored extension is not mapped; fall back to the attachment's MIME type.
			$existing_type = $old_mime_type;
		}

		if ( ! empty( $existing_type ) && $existing_type !== $new_mime_type ) {
			@unlink( $tempfile );
			WP_CLI::error(
				sprintf(
					"Failed to process file '%s': The attachment is a %s but the replacement is a %s. Use the --new-file-name flag to store the replacement under its own file name instead.",
					$orig_filename,
					$existing_type,
					$new_mime_type
				)
			);
		}

		if ( ! $this->is_within_uploads( $write_path ) ) {
			@unlink( $tempfile );
			WP_CLI::error( "Failed to process file '{$orig_filename}': The attachment path is outside the uploads directory." );
		}

		if ( is_multisite() ) {
			if ( ! function_exists( 'upload_is_user_over_quota' ) && defined( 'ABSPATH' ) ) {
				require_once ABSPATH . 'wp-admin/includes/ms.php';
			}

			if ( function_exists( 'upload_is_user_over_quota' ) && upload_is_user_over_quota( false ) ) {
				@unlink( $tempfile );
				WP_CLI::error( "Failed to process file '{$orig_filename}': Sorry, you have used your space allocation." );
			}
		}

		if ( ! wp_mkdir_p( dirname( $write_path ) ) ) {
			@unlink( $tempfile );
			WP_CLI::error( "Failed to process file '{$orig_filename}': Unable to create the upload directory." );
		}

		if ( ! $this->atomic_replace( $tempfile, $write_path ) ) {
			@unlink( $tempfile );
			WP_CLI::error( "Failed to process file '{$orig_filename}': Unable to write the file to the upload directory." );
		}

		@unlink( $tempfile );

		return $new_mime_type;
	}

	/**
	 * Copies a file over another file without truncating the destination first.
	 *
	 * @param string $source      Path to the source file.
	 * @param string $destination Path to the destination file.
	 * @return bool Whether the destination was replaced.
	 */
	private function atomic_replace( $source, $destination ) {
		$temp = tempnam( dirname( $destination ), 'wp-cli-replace-' );
		if ( false === $temp ) {
			return false;
		}

		if ( ! copy( $source, $temp ) ) {
			@unlink( $temp );
			return false;
		}

		/*
		 * tempnam() creates the file with mode 0600. Keep the mode of the file being
		 * replaced, or derive it from the directory like wp_handle_sideload() does,
		 * so the web server can still read the file.
		 */
		$perms = file_exists( $destination ) ? fileperms( $destination ) : false;
		if ( false !== $perms ) {
			$perms = $perms & 0777;
		} else {
			$stat  = stat( dirname( $destination ) );
			$perms = $stat ? $stat['mode'] & 0000666 : 0644;
		}
		// chmod() can fail on read-only or non-POSIX mounts; failure is non-fatal.
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		@chmod( $temp, $perms );

		// On most filesystems rename() replaces the destination atomically.
		if ( @rename( $temp, $destination ) ) {
			return true;
		}

		/*
		 * Some filesystems (notably Windows) do not overwrite on rename(). Move the
		 * destination aside first, and restore it if the second rename fails, so the
		 * existing file is never lost.
		 */
		$backup = $destination . '.wp-cli-backup';
		if ( ! @rename( $destination, $backup ) ) {
			@unlink( $temp );
			return false;
		}

		if ( @rename( $temp, $destination ) ) {
			@unlink( $backup );
			return true;
		}

		@unlink( $temp );

		if ( ! @rename( $backup, $destination ) ) {
			WP_CLI::warning(
				sprintf( "Unable to restore '%s'. The original file was kept at '%s'.", $destination, $backup )
			);
		}

		return false;
	}

	/**
	 * Whether a path is a safe location inside the uploads directory.
	 *
	 * @param string $path Absolute path to check.
	 * @return bool True if the path is within the uploads directory, false otherwise.
	 */
	private function is_within_uploads( $path ) {
		if ( ! is_string( $path ) || '' === $path ) {
			return false;
		}

		// Reject directory traversal segments.
		if ( 1 === preg_match( '#(^|[/\\\\])\.\.([/\\\\]|$)#', $path ) ) {
			return false;
		}

		$uploads = wp_get_upload_dir();
		if ( empty( $uploads['basedir'] ) ) {
			return false;
		}

		$normalized_path = wp_normalize_path( $path );
		$basedir         = trailingslashit( wp_normalize_path( $uploads['basedir'] ) );

		if ( 0 !== strpos( $normalized_path, $basedir ) ) {
			return false;
		}

		// When the uploads root does not exist yet (and is not a symlink), nothing
		// beneath it can be a symlink escaping it; wp_mkdir_p() will create it.
		if ( ! file_exists( $uploads['basedir'] ) && ! is_link( $uploads['basedir'] ) ) {
			return true;
		}

		$real_basedir = realpath( $uploads['basedir'] );
		if ( false === $real_basedir ) {
			return false;
		}
		$real_basedir = untrailingslashit( wp_normalize_path( $real_basedir ) );

		// Resolve the nearest existing ancestor so a symlinked subdirectory (including
		// a dangling symlink or one above not-yet-created folders) cannot escape uploads.
		$ancestor = dirname( $normalized_path );
		while ( ! file_exists( $ancestor ) && ! is_link( $ancestor ) ) {
			$parent = dirname( $ancestor );
			if ( $parent === $ancestor ) {
				return false;
			}
			$ancestor = $parent;
		}

		$real_ancestor = realpath( $ancestor );
		if ( false === $real_ancestor ) {
			return false;
		}
		$real_ancestor = untrailingslashit( wp_normalize_path( $real_ancestor ) );

		return $real_ancestor === $real_basedir
			|| 0 === strpos( $real_ancestor, $real_basedir . '/' );
	}

	/**
	 * Collects the absolute paths referenced by attachment metadata.
	 *
	 * @param array $metadata Attachment metadata.
	 * @return string[] Absolute file paths.
	 */
	private function get_metadata_paths( $metadata ) {
		$uploads = wp_get_upload_dir();
		if ( empty( $uploads['basedir'] ) || empty( $metadata['file'] ) || ! is_string( $metadata['file'] ) ) {
			return array();
		}

		$main  = wp_normalize_path( $uploads['basedir'] . '/' . $metadata['file'] );
		$dir   = dirname( $main );
		$paths = array( $main );

		if ( ! empty( $metadata['original_image'] ) && is_string( $metadata['original_image'] ) ) {
			$paths[] = $dir . '/' . $metadata['original_image'];
		}

		if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $size_info ) {
				if ( is_array( $size_info ) && ! empty( $size_info['file'] ) && is_string( $size_info['file'] ) ) {
					$paths[] = $dir . '/' . $size_info['file'];
				}
			}
		}

		return array_map( 'wp_normalize_path', $paths );
	}

	/**
	 * Keeps an attachment's file at its existing path after metadata generation.
	 *
	 * WordPress may create a "-scaled" sibling for images above the big-image
	 * threshold and point the attachment at it, which changes the attachment URL.
	 * This method restores the attachment's existing path:
	 *
	 * - If the existing path is a file WordPress derived from the original (a
	 *   "-scaled" or "-rotated" variant), the replacement was written to the
	 *   original and the generated file is moved onto the existing path so that URL
	 *   is kept.
	 * - If the existing path is the file that was written, the full-resolution file
	 *   is kept at that path and any generated "-scaled" sibling is discarded so that
	 *   URL is kept.
	 *
	 * The full-resolution file is never deleted.
	 *
	 * @param int    $attachment_id  Attachment ID.
	 * @param array  $metadata       Generated attachment metadata.
	 * @param string $canonical_path Absolute path the attachment should keep.
	 * @param string $write_path     Absolute path the replacement was written to.
	 * @param bool   $skip_delete    Whether to keep the source file after copying it onto the canonical path.
	 * @return array|WP_Error Updated attachment metadata, or WP_Error if moving onto the canonical path failed.
	 */
	private function reconcile_attachment_path( $attachment_id, $metadata, $canonical_path, $write_path, $skip_delete = false ) {
		$uploads = wp_get_upload_dir();
		if ( empty( $uploads['basedir'] ) || empty( $metadata['file'] ) || ! is_string( $metadata['file'] ) ) {
			return $metadata;
		}

		$canonical_path = wp_normalize_path( $canonical_path );

		$canonical_rel  = _wp_relative_upload_path( $canonical_path );
		$generated_path = wp_normalize_path( $uploads['basedir'] . '/' . $metadata['file'] );

		// WordPress already stored the file at the path the attachment keeps.
		if ( $canonical_rel === $metadata['file'] ) {
			update_attached_file( $attachment_id, $canonical_path );

			return $metadata;
		}

		// The generated file is gone; keep pointing at the existing file, if any.
		if ( ! file_exists( $generated_path ) ) {
			if ( file_exists( $canonical_path ) ) {
				update_attached_file( $attachment_id, $canonical_path );
				$metadata['file'] = $canonical_rel;
			}

			return $metadata;
		}

		// The existing path is a derived variant when the replacement went to the original instead.
		$canonical_is_derived = wp_normalize_path( $write_path ) !== $canonical_path;

		if ( ! $canonical_is_derived ) {
			/*
			 * WordPress created a "-scaled" sibling for a URL that is not itself a
			 * scaled variant. Keep the full-resolution file at the original URL and
			 * drop the sibling, rather than replacing the original with the scaled copy.
			 */
			@unlink( $generated_path );
			$metadata['file'] = $canonical_rel;
			unset( $metadata['original_image'] );

			if ( file_exists( $canonical_path ) ) {
				$metadata = $this->set_file_dimensions( $metadata, $canonical_path );
				update_attached_file( $attachment_id, $canonical_path );
			}

			return $metadata;
		}

		/*
		 * The URL points at a derived file, but WordPress did not recreate that exact
		 * file for the replacement (for example, it was too small to be scaled, or
		 * needed no rotation). Move the generated file onto the existing URL so links
		 * keep working.
		 */
		if ( ! $this->move_into_format( $generated_path, $canonical_path ) ) {
			return new WP_Error(
				'wp_cli_media_replace_move_failed',
				sprintf(
					"Unable to move the replacement file for attachment %d to its existing path '%s'. The replacement file was written to '%s'.",
					$attachment_id,
					$canonical_path,
					$generated_path
				)
			);
		}

		// The generated file now lives at the canonical path; remove the duplicate unless --skip-delete is set.
		if ( ! $skip_delete ) {
			@unlink( $generated_path );
		}

		$metadata['file'] = $canonical_rel;
		$metadata         = $this->set_file_dimensions( $metadata, $canonical_path );

		// Keep "original_image" only if it still names a separate full-resolution file.
		if ( ! empty( $metadata['original_image'] ) && is_string( $metadata['original_image'] )
			&& wp_normalize_path( dirname( $canonical_path ) . '/' . $metadata['original_image'] ) === $generated_path ) {
			unset( $metadata['original_image'] );
		}

		update_attached_file( $attachment_id, $canonical_path );

		return $metadata;
	}

	/**
	 * Puts a generated image file at a path, keeping the file type of that path.
	 *
	 * When an `image_editor_output_format` mapping made WordPress save the
	 * generated file in another format (for example a WebP for a JPEG), the image
	 * is converted back, because the existing URL keeps its file extension.
	 *
	 * @param string $source      Path to the generated file.
	 * @param string $destination Path the file should be stored at.
	 * @return bool Whether the destination was replaced.
	 */
	private function move_into_format( $source, $destination ) {
		$source_ext      = strtolower( pathinfo( $source, PATHINFO_EXTENSION ) );
		$destination_ext = strtolower( pathinfo( $destination, PATHINFO_EXTENSION ) );
		if ( $source_ext === $destination_ext ) {
			return $this->atomic_replace( $source, $destination );
		}

		$filetype = wp_check_filetype( $destination );
		$editor   = wp_get_image_editor( $source );
		if ( empty( $filetype['type'] ) || is_wp_error( $editor ) ) {
			return false;
		}

		$mime_type = $filetype['type'];

		// Save in the format of the destination, ignoring any output format mapping for it.
		$keep_format = static function ( $formats ) use ( $mime_type ) {
			if ( is_array( $formats ) ) {
				unset( $formats[ $mime_type ] );
			}
			return $formats;
		};
		// Before WordPress 5.8 there is no output format mapping, so the filter is never applied and nothing needs undoing.
		// @phpstan-ignore WPCompat.filterNotAvailable.imageeditoroutputformat
		add_filter( 'image_editor_output_format', $keep_format, PHP_INT_MAX );
		$temp  = dirname( $destination ) . '/' . uniqid( 'wp-cli-replace-' ) . '.' . $destination_ext;
		$saved = $editor->save( $temp, $mime_type );
		remove_filter( 'image_editor_output_format', $keep_format, PHP_INT_MAX );

		if ( is_wp_error( $saved ) || empty( $saved['path'] ) ) {
			return false;
		}

		$replaced = $this->atomic_replace( $saved['path'], $destination );
		@unlink( $saved['path'] );

		return $replaced;
	}

	/**
	 * Updates the filesize and pixel dimensions of attachment metadata from a file.
	 *
	 * @param array  $metadata Attachment metadata.
	 * @param string $path     Absolute path of the file to read.
	 * @return array Updated attachment metadata.
	 */
	private function set_file_dimensions( $metadata, $path ) {
		if ( ! file_exists( $path ) ) {
			return $metadata;
		}

		$metadata['filesize'] = (int) @filesize( $path );

		// The file was validated as an image before it was written here.
		$imagesize = getimagesize( $path );
		if ( is_array( $imagesize ) ) {
			$width  = (int) $imagesize[0];
			$height = (int) $imagesize[1];

			/*
			 * A file kept as uploaded may still carry an EXIF orientation that turns it
			 * by 90 degrees when displayed. WordPress records the displayed dimensions,
			 * so swap them to match.
			 */
			$image_meta  = wp_read_image_metadata( $path );
			$orientation = is_array( $image_meta ) && isset( $image_meta['orientation'] ) && is_numeric( $image_meta['orientation'] ) ? (int) $image_meta['orientation'] : 1;
			if ( $orientation >= 5 && $orientation <= 8 ) {
				list( $width, $height ) = array( $height, $width );
			}

			$metadata['width']  = $width;
			$metadata['height'] = $height;
		}

		return $metadata;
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
	 * @param string[] $keep_paths  Absolute paths that must not be deleted.
	 * @return void
	 */
	private function remove_old_images( $metadata, $fullsizepath, $image_sizes, $keep_paths = array() ) {

		if ( empty( $metadata['sizes'] ) ) {
			return;
		}

		if ( $image_sizes ) {
			$metadata['sizes'] = array_intersect_key( $metadata['sizes'], array_flip( $image_sizes ) );
			if ( empty( $metadata['sizes'] ) ) {
				return;
			}
		}

		$dir_path     = trailingslashit( wp_normalize_path( dirname( $fullsizepath ) ) );
		$fullsizepath = wp_normalize_path( $fullsizepath );
		$keep_paths   = is_array( $keep_paths ) ? array_map( 'wp_normalize_path', $keep_paths ) : array();

		foreach ( $metadata['sizes'] as $size_info ) {
			$intermediate_path = wp_normalize_path( $dir_path . $size_info['file'] );

			if ( $intermediate_path === $fullsizepath || in_array( $intermediate_path, $keep_paths, true ) ) {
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
}
