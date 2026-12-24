Feature: Find orphan WordPress media

  Background:
    Given a WP install
    And I run `wp option update uploads_use_yearmonth_folders 0`

  Scenario: Report no orphans when the library is consistent
    Given download:
      | path                   | url                                           |
      | {CACHE_DIR}/canola.jpg | http://wp-cli.github.io/behat-data/canola.jpg |

    When I run `wp media import {CACHE_DIR}/canola.jpg --title="A clean attachment" --porcelain`
    Then save STDOUT as {ATTACHMENT_ID}
    And the wp-content/uploads/canola.jpg file should exist

    When I run `wp media find-orphans --type=database`
    Then STDOUT should contain:
      """
      Success: No orphan media found.
      """
    And the return code should be 0

  Scenario: Detect a file on disk that is not in the media library
    Given download:
      | path                   | url                                           |
      | {CACHE_DIR}/canola.jpg | http://wp-cli.github.io/behat-data/canola.jpg |
    And a wp-content/uploads/stray-image.jpg file:
      """
      not a real image, just a stray file on disk
      """

    When I run `wp media find-orphans --type=filesystem`
    Then STDOUT should contain:
      """
      filesystem
      """
    And STDOUT should contain:
      """
      stray-image.jpg
      """
    And STDOUT should contain:
      """
      File on disk not in media library
      """
    And the return code should be 0

  @require-wp-5.3
  Scenario: Detect an attachment whose file is missing from disk
    Given download:
      | path                   | url                                           |
      | {CACHE_DIR}/canola.jpg | http://wp-cli.github.io/behat-data/canola.jpg |

    When I run `wp media import {CACHE_DIR}/canola.jpg --title="My medium attachment" --porcelain`
    Then save STDOUT as {ATTACHMENT_ID}
    And the wp-content/uploads/canola.jpg file should exist

    # Remove the original file on disk while keeping the database record.
    When I run `rm wp-content/uploads/canola.jpg`
    Then the wp-content/uploads/canola.jpg file should not exist

    When I run `wp media find-orphans --type=database`
    Then STDOUT should contain:
      """
      database
      """
    And STDOUT should contain:
      """
      {ATTACHMENT_ID}
      """
    And STDOUT should contain:
      """
      canola.jpg
      """
    And STDOUT should contain:
      """
      Attachment file missing from disk
      """
    And the return code should be 0

  Scenario: Detect a thumbnail whose parent attachment is gone
    # A thumbnail-named file on disk whose parent original/attachment does not
    # exist. (Note: `wp post delete --force` also removes the thumbnail files,
    # so we stage the orphan thumbnail directly.)
    Given a wp-content/uploads/orphan-image-150x150.jpg file:
      """
      not a real image, just a stray thumbnail on disk
      """
    And a wp-content/uploads/notes-2024x1.txt file:
      """
      not a thumbnail
      """
    And a wp-content/uploads/debug-100x200.log file:
      """
      not an allowed upload type
      """

    When I run `wp media find-orphans --type=thumbnails`
    Then STDOUT should contain:
      """
      thumbnails
      """
    And STDOUT should contain:
      """
      orphan-image-150x150.jpg
      """
    And STDOUT should contain:
      """
      Thumbnail parent attachment missing
      """
    And STDOUT should not contain:
      """
      notes-2024x1.txt
      """
    And STDOUT should not contain:
      """
      debug-100x200.log
      """
    And the return code should be 0

    # Non-image allowed files matching -WxH are still reported by the filesystem scan.
    When I run `wp media find-orphans --type=filesystem`
    Then STDOUT should contain:
      """
      notes-2024x1.txt
      """
    And STDOUT should not contain:
      """
      debug-100x200.log
      """

  Scenario: Detect an unreferenced attachment but not a featured image
    Given download:
      | path                        | url                                                |
      | {CACHE_DIR}/canola.jpg      | http://wp-cli.github.io/behat-data/canola.jpg      |
      | {CACHE_DIR}/large-image.jpg | http://wp-cli.github.io/behat-data/large-image.jpg |

    When I run `wp post create --post_type=post --post_title="A post" --post_status=publish --porcelain`
    Then save STDOUT as {POST_ID}

    When I run `wp media import {CACHE_DIR}/canola.jpg --title="Unused attachment" --porcelain`
    Then save STDOUT as {UNUSED_ATTACHMENT_ID}

    When I run `wp media import {CACHE_DIR}/large-image.jpg --post_id={POST_ID} --featured_image --title="Featured attachment" --porcelain`
    Then save STDOUT as {FEATURED_ATTACHMENT_ID}

    # Attached to the post via post_parent only: no featured image, no content
    # reference. Must still count as used.
    When I run `wp media import {CACHE_DIR}/canola.jpg --post_id={POST_ID} --title="Attached attachment" --porcelain`
    Then save STDOUT as {ATTACHED_ATTACHMENT_ID}

    When I run `wp media find-orphans --type=usage`
    Then STDOUT should contain:
      """
      usage
      """
    And STDOUT should contain:
      """
      {UNUSED_ATTACHMENT_ID}
      """
    And STDOUT should contain:
      """
      Attachment appears unused in content
      """
    And STDOUT should not contain:
      """
      {FEATURED_ATTACHMENT_ID}
      """
    And STDOUT should not contain:
      """
      {ATTACHED_ATTACHMENT_ID}
      """
    And the return code should be 0

  Scenario: Do not report the site icon or custom logo as unused
    Given download:
      | path                   | url                                           |
      | {CACHE_DIR}/canola.jpg | http://wp-cli.github.io/behat-data/canola.jpg |

    When I run `wp media import {CACHE_DIR}/canola.jpg --title="Site icon" --porcelain`
    Then save STDOUT as {ICON_ID}

    When I run `wp media import {CACHE_DIR}/canola.jpg --title="Custom logo" --porcelain`
    Then save STDOUT as {LOGO_ID}

    When I run `wp media import {CACHE_DIR}/canola.jpg --title="Unused attachment" --porcelain`
    Then save STDOUT as {UNUSED_ID}

    When I run `wp option update site_icon {ICON_ID}`
    And I run `wp eval 'set_theme_mod( "custom_logo", {LOGO_ID} );'`
    And I run `wp media find-orphans --type=usage --format=ids`
    Then STDOUT should be:
      """
      {UNUSED_ID}
      """

  Scenario: List only attachment IDs with --format=ids
    Given download:
      | path                   | url                                           |
      | {CACHE_DIR}/canola.jpg | http://wp-cli.github.io/behat-data/canola.jpg |
    And a wp-content/uploads/stray-image.jpg file:
      """
      not a real image, just a stray file on disk
      """

    When I run `wp media import {CACHE_DIR}/canola.jpg --porcelain`
    Then save STDOUT as {ATTACHMENT_ID}

    When I run `rm wp-content/uploads/canola.jpg`
    And I run `wp media find-orphans --type=database --format=ids`
    Then STDOUT should be:
      """
      {ATTACHMENT_ID}
      """
    And STDERR should be empty

    When I run `wp media find-orphans --type=filesystem --format=ids`
    Then STDOUT should be empty
    And STDERR should be empty

    # --limit applies after filtering out ID-less filesystem rows.
    When I run `wp media find-orphans --format=ids --limit=1`
    Then STDOUT should be:
      """
      {ATTACHMENT_ID}
      """

    # --error-on-orphans still exits 1 when only ID-less orphans are found.
    When I try `wp media find-orphans --type=filesystem --format=ids --error-on-orphans`
    Then STDOUT should be empty
    And the return code should be 1

  Scenario: Detect attachments with missing files when the uploads directory is gone
    Given download:
      | path                   | url                                           |
      | {CACHE_DIR}/canola.jpg | http://wp-cli.github.io/behat-data/canola.jpg |

    When I run `wp media import {CACHE_DIR}/canola.jpg --porcelain`
    Then save STDOUT as {ATTACHMENT_ID}

    When I run `rm -rf wp-content/uploads`
    And I run `wp media find-orphans --type=database --format=ids`
    Then STDOUT should be:
      """
      {ATTACHMENT_ID}
      """
    And the wp-content/uploads directory should not exist

    When I try `wp media find-orphans --type=filesystem`
    Then STDERR should contain:
      """
      Error: The uploads directory is not readable
      """
    And the return code should be 1

  Scenario: Do not report files kept by the image editor for restoring an image
    Given download:
      | path                   | url                                           |
      | {CACHE_DIR}/canola.jpg | http://wp-cli.github.io/behat-data/canola.jpg |
    And a wp-content/uploads/canola-original.jpg file:
      """
      kept by the image editor
      """

    When I run `wp media import {CACHE_DIR}/canola.jpg --porcelain`
    Then save STDOUT as {ATTACHMENT_ID}

    When I run `wp eval 'update_post_meta( {ATTACHMENT_ID}, "_wp_attachment_backup_sizes", array( "full-orig" => array( "width" => 640, "height" => 480, "file" => "canola-original.jpg" ) ) );'`
    And I run `wp media find-orphans --type=filesystem`
    Then STDOUT should contain:
      """
      Success: No orphan media found.
      """

  @require-wp-5.3
  Scenario: Resolve content links to the original image and links with a query string
    Given download:
      | path                        | url                                                |
      | {CACHE_DIR}/large-image.jpg | http://wp-cli.github.io/behat-data/large-image.jpg |
      | {CACHE_DIR}/canola.jpg      | http://wp-cli.github.io/behat-data/canola.jpg      |

    When I run `wp media import {CACHE_DIR}/large-image.jpg --porcelain`
    Then save STDOUT as {SCALED_ID}

    When I run `wp post meta get {SCALED_ID} _wp_attached_file`
    Then STDOUT should be:
      """
      large-image-scaled.jpg
      """

    When I run `wp media import {CACHE_DIR}/canola.jpg --porcelain`
    Then save STDOUT as {QUERY_ID}

    When I run `wp media import {CACHE_DIR}/canola.jpg --title="Unused attachment" --porcelain`
    Then save STDOUT as {UNUSED_ID}

    When I run `wp eval 'echo wp_get_upload_dir()["baseurl"];'`
    Then save STDOUT as {BASEURL}

    When I run `wp post create --post_title="Links" --post_status=publish --post_content='<a href="{BASEURL}/large-image.jpg">original</a> <a href="{BASEURL}/canola.jpg?download=1#top">download</a>'`
    And I run `wp media find-orphans --type=usage --format=ids`
    Then STDOUT should be:
      """
      {UNUSED_ID}
      """

  Scenario: Detect usage in private, scheduled, and pending posts, gallery whitespace, and alternate URL schemes
    Given download:
      | path                   | url                                           |
      | {CACHE_DIR}/canola.jpg | http://wp-cli.github.io/behat-data/canola.jpg |

    When I run `wp media import {CACHE_DIR}/canola.jpg --title="Private" --porcelain`
    Then save STDOUT as {PRIVATE_ID}

    When I run `wp media import {CACHE_DIR}/canola.jpg --title="Future" --porcelain`
    Then save STDOUT as {FUTURE_ID}

    When I run `wp media import {CACHE_DIR}/canola.jpg --title="Pending" --porcelain`
    Then save STDOUT as {PENDING_ID}

    When I run `wp media import {CACHE_DIR}/canola.jpg --title="Gallery second" --porcelain`
    Then save STDOUT as {GALLERY_ID}

    When I run `wp media import {CACHE_DIR}/canola.jpg --title="HTTPS URL" --porcelain`
    Then save STDOUT as {HTTPS_ID}

    When I run `wp post meta get {HTTPS_ID} _wp_attached_file`
    Then save STDOUT as {HTTPS_FILE}

    When I run `wp media import {CACHE_DIR}/canola.jpg --title="Protocol-relative URL" --porcelain`
    Then save STDOUT as {PROTO_ID}

    When I run `wp post meta get {PROTO_ID} _wp_attached_file`
    Then save STDOUT as {PROTO_FILE}

    When I run `wp media import {CACHE_DIR}/canola.jpg --title="Unused" --porcelain`
    Then save STDOUT as {UNUSED_ID}

    When I run `wp eval 'echo preg_replace( "#^https?:#i", "", rtrim( wp_get_upload_dir()["baseurl"], "/" ) );'`
    Then save STDOUT as {SCHEMELESS_BASEURL}

    When I run `wp post create --post_title="Private post" --post_status=private --post_content='<img class="wp-image-{PRIVATE_ID}" />'`
    And I run `wp post create --post_title="Future post" --post_status=future --post_date="2099-01-01 00:00:00" --post_content='<img class="wp-image-{FUTURE_ID}" />'`
    And I run `wp post create --post_title="Pending post" --post_status=pending --post_content='[gallery ids = "{PENDING_ID}, {GALLERY_ID}"]'`
    And I run `wp post create --post_title="Scheme post" --post_status=publish --post_content='<p>https:{SCHEMELESS_BASEURL}/{HTTPS_FILE}</p><img src="{SCHEMELESS_BASEURL}/{PROTO_FILE}" />'`
    And I run `wp media find-orphans --type=usage --format=ids`
    Then STDOUT should be:
      """
      {UNUSED_ID}
      """

  Scenario: Output orphans as valid JSON
    Given download:
      | path                   | url                                           |
      | {CACHE_DIR}/canola.jpg | http://wp-cli.github.io/behat-data/canola.jpg |

    When I run `wp media import {CACHE_DIR}/canola.jpg --title="My medium attachment" --porcelain`
    Then save STDOUT as {ATTACHMENT_ID}
    And the wp-content/uploads/canola.jpg file should exist

    # Remove the original file on disk to create a deterministic database orphan.
    When I run `rm wp-content/uploads/canola.jpg`
    Then the wp-content/uploads/canola.jpg file should not exist

    When I run `wp media find-orphans --type=database --format=json`
    Then STDOUT should be JSON containing:
      """
      [
        {
          "type": "database",
          "attachment_id": "{ATTACHMENT_ID}",
          "file": "canola.jpg",
          "issue": "Attachment file missing from disk",
          "path": "canola.jpg"
        }
      ]
      """
    And the return code should be 0

  Scenario: Return a non-zero exit code with --error-on-orphans
    Given a wp-content/uploads/stray-image.jpg file:
      """
      not a real image, just a stray file on disk
      """

    When I try `wp media find-orphans --type=filesystem --error-on-orphans`
    Then STDOUT should contain:
      """
      stray-image.jpg
      """
    And the return code should be 1

  Scenario: Run every detector when no type is given
    Given download:
      | path                   | url                                           |
      | {CACHE_DIR}/canola.jpg | http://wp-cli.github.io/behat-data/canola.jpg |

    When I run `wp media import {CACHE_DIR}/canola.jpg --title="A clean attachment" --porcelain`
    Then save STDOUT as {ATTACHMENT_ID}

    Given a wp-content/uploads/stray-image.jpg file:
      """
      not a real image, just a stray file on disk
      """

    # No --type runs filesystem + database + thumbnails + usage together.
    When I run `wp media find-orphans`
    Then STDOUT should contain:
      """
      filesystem
      """
    And STDOUT should contain:
      """
      stray-image.jpg
      """
    And STDOUT should contain:
      """
      usage
      """
    And the return code should be 0

  Scenario: Reject an invalid --type value
    When I try `wp media find-orphans --type=bogus`
    Then STDERR should contain:
      """
      Invalid value specified for 'type'
      """
    And the return code should be 1

  Scenario: Reject an invalid --limit value
    When I try `wp media find-orphans --limit=-5`
    Then STDERR should contain:
      """
      The --limit value must be an integer
      """
    And the return code should be 1

  Scenario: Cap the number of results with --limit
    Given a wp-content/uploads/stray-one.jpg file:
      """
      stray file one
      """
    And a wp-content/uploads/stray-two.jpg file:
      """
      stray file two
      """

    When I run `wp media find-orphans --type=filesystem --format=count`
    Then STDOUT should be:
      """
      2
      """

    When I run `wp media find-orphans --type=filesystem --limit=1 --format=count`
    Then STDOUT should be:
      """
      1
      """
    And the return code should be 0

  Scenario: Restrict output columns with --fields
    Given a wp-content/uploads/stray-image.jpg file:
      """
      not a real image, just a stray file on disk
      """

    When I run `wp media find-orphans --type=filesystem --fields=type,file --format=csv`
    Then STDOUT should contain:
      """
      type,file
      """
    And STDOUT should contain:
      """
      filesystem,stray-image.jpg
      """
    And the return code should be 0

  Scenario: Include orphan thumbnails in the filesystem scan with --include-thumbnails
    Given a wp-content/uploads/lonely-image-400x300.jpg file:
      """
      not a real image, just a stray thumbnail-named file
      """

    # Thumbnail-named files are skipped by the filesystem scan by default.
    When I run `wp media find-orphans --type=filesystem`
    Then STDOUT should not contain:
      """
      lonely-image-400x300.jpg
      """

    # With the flag, the same file is reported as a filesystem orphan.
    When I run `wp media find-orphans --type=filesystem --include-thumbnails`
    Then STDOUT should contain:
      """
      lonely-image-400x300.jpg
      """
    And STDOUT should contain:
      """
      File on disk not in media library
      """
    And the return code should be 0

    # Without --type, a parentless thumbnail is reported once (as thumbnails), not duplicated as filesystem.
    When I run `wp media find-orphans --include-thumbnails --fields=type,file --format=csv`
    Then STDOUT should contain:
      """
      thumbnails,lonely-image-400x300.jpg
      """
    And STDOUT should not contain:
      """
      filesystem,lonely-image-400x300.jpg
      """

    When I run `wp media find-orphans --include-thumbnails --format=count`
    Then STDOUT should be:
      """
      1
      """

  Scenario: Skip generated subdirectories during the filesystem scan
    Given a wp-content/uploads/cache/generated-image.jpg file:
      """
      a plugin-generated cache file that must be ignored
      """
    And a wp-content/uploads/.cache/hidden-image.jpg file:
      """
      a hidden-directory file that must be ignored
      """
    And a wp-content/uploads/.cache/hidden-150x150.jpg file:
      """
      a hidden-directory thumbnail that must be ignored
      """

    When I run `wp media find-orphans --type=filesystem`
    Then STDOUT should contain:
      """
      Success: No orphan media found.
      """
    And STDOUT should not contain:
      """
      generated-image.jpg
      """
    And the return code should be 0

    When I run `wp media find-orphans --type=thumbnails`
    Then STDOUT should contain:
      """
      Success: No orphan media found.
      """

  Scenario: Resolve percent-encoded attachment URLs in content
    Given download:
      | path                   | url                                           |
      | {CACHE_DIR}/canola.jpg | http://wp-cli.github.io/behat-data/canola.jpg |

    When I run `wp media import {CACHE_DIR}/canola.jpg --title="Encoded UTF-8" --porcelain`
    Then save STDOUT as {ENCODED_ID}

    When I run `wp media import {CACHE_DIR}/canola.jpg --title="Encoded thumbnail" --porcelain`
    Then save STDOUT as {ENCODED_THUMB_ID}

    When I run `wp media import {CACHE_DIR}/canola.jpg --title="Unused" --porcelain`
    Then save STDOUT as {UNUSED_ID}

    When I run `wp eval 'update_post_meta( {ENCODED_ID}, "_wp_attached_file", "\xE7\x85\xA7\xE7\x89\x87.jpg" ); update_post_meta( {ENCODED_THUMB_ID}, "_wp_attached_file", "my photo.jpg" );'`
    And I run `wp eval 'echo wp_get_upload_dir()["baseurl"];'`
    Then save STDOUT as {BASEURL}

    When I run `wp post create --post_title="Encoded links" --post_status=publish --post_content='<a href="{BASEURL}/%E7%85%A7%E7%89%87.jpg?download=1">photo</a> <img src="{BASEURL}/my%20photo-150x150.jpg" />'`
    And I run `wp media find-orphans --type=usage --format=ids`
    Then STDOUT should be:
      """
      {UNUSED_ID}
      """

  Scenario: Run without a supported image editor
    Given a wp-content/mu-plugins/disable-image-editors.php file:
      """
      <?php
      add_filter( 'wp_image_editors', '__return_empty_array' );
      """
    And a wp-content/uploads/stray-image.jpg file:
      """
      not a real image, just a stray file on disk
      """

    When I run `wp media find-orphans --type=database`
    Then STDOUT should contain:
      """
      Success: No orphan media found.
      """

    When I run `wp media find-orphans --type=usage`
    Then STDOUT should contain:
      """
      Success: No orphan media found.
      """

    When I run `wp media find-orphans`
    Then STDOUT should contain:
      """
      stray-image.jpg
      """

    When I try `wp media regenerate --yes`
    Then STDERR should contain:
      """
      Error: No support for generating images found. Please install the Imagick or GD PHP extensions.
      """
    And the return code should be 1

  @skip-windows
  Scenario: Report an incomplete scan when a subdirectory is unreadable
    Given a wp-content/uploads/locked/stray-image.jpg file:
      """
      not a real image, inside an unreadable directory
      """
    And a wp-content/uploads/cache/ignored-image.jpg file:
      """
      inside an ignored directory
      """

    When I run `wp eval 'echo wp_get_upload_dir()["basedir"];'`
    Then save STDOUT as {BASEDIR}

    When I run `chmod 000 wp-content/uploads/locked wp-content/uploads/cache`
    And I try `wp media find-orphans`
    Then STDERR should be:
      """
      Warning: Skipping unreadable directory: {BASEDIR}/locked
      Warning: No orphan media found, but the scan was incomplete due to unreadable directories.
      """
    And STDOUT should not contain:
      """
      Success: No orphan media found.
      """
    And the return code should be 0

    When I try `wp media find-orphans --type=filesystem --error-on-orphans`
    Then STDERR should contain:
      """
      Warning: Skipping unreadable directory: {BASEDIR}/locked
      """
    And the return code should be 1

    # Execute-only (non-readable) directories are also skipped and reported.
    When I run `chmod 111 wp-content/uploads/locked`
    And I try `wp media find-orphans --type=thumbnails --format=json --error-on-orphans`
    Then STDOUT should be:
      """
      []
      """
    And STDERR should be:
      """
      Warning: Skipping unreadable directory: {BASEDIR}/locked
      """
    And the return code should be 1

    # Once readable again, the nested orphan is detected.
    When I run `chmod 755 wp-content/uploads/locked`
    And I run `wp media find-orphans --type=filesystem`
    Then STDOUT should contain:
      """
      locked/stray-image.jpg
      """

    # Unreadable ignored directories alone do not mark the scan incomplete.
    When I run `rm -rf wp-content/uploads/locked`
    And I run `wp media find-orphans --type=filesystem --error-on-orphans`
    Then STDOUT should contain:
      """
      Success: No orphan media found.
      """
    And STDERR should be empty
    And the return code should be 0

    When I run `chmod 755 wp-content/uploads/cache`
    Then the return code should be 0
