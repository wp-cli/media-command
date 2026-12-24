Feature: Fix WordPress attachments orientation

  Background:
    Given a WP install

  Scenario: Try to fix orientation for all images while none exists
    When I try `wp media fix-orientation`
    Then STDERR should be:
      """
      Error: No images found.
      """

  # On WP 5.3+, images are auto-rotated by WordPress during import, so fix-orientation reports them as already fixed.
  @require-extension-exif @less-than-wp-5.3
  Scenario: Fix orientation for all images
    Given download:
      | path                             | url                                                                            |
      | {CACHE_DIR}/landscape-2.jpg      | https://raw.githubusercontent.com/thrijith/test-images/master/Landscape_2.jpg  |
      | {CACHE_DIR}/landscape-5.jpg      | https://raw.githubusercontent.com/thrijith/test-images/master/Landscape_5.jpg  |
      | {CACHE_DIR}/portrait-4.jpg       | https://raw.githubusercontent.com/thrijith/test-images/master/Portrait_4.jpg   |
      | {CACHE_DIR}/portrait-6.jpg       | https://raw.githubusercontent.com/thrijith/test-images/master/Portrait_6.jpg   |
    And I run `wp option update uploads_use_yearmonth_folders 0`

    When I run `wp media import {CACHE_DIR}/landscape-2.jpg --title="Landscape Two" --porcelain`
    Then save STDOUT as {LANDSCAPE_TWO}

    When I run `wp media import {CACHE_DIR}/landscape-5.jpg --title="Landscape Five" --porcelain`
    Then save STDOUT as {LANDSCAPE_FIVE}

    When I run `wp media import {CACHE_DIR}/portrait-4.jpg --title="Portrait Four" --porcelain`
    Then save STDOUT as {PORTRAIT_FOUR}

    When I run `wp media fix-orientation --dry-run`
    Then STDOUT should contain:
      """
      3 "Portrait Four" (ID {PORTRAIT_FOUR}) will be affected.
      """

    And STDOUT should contain:
      """
      3 "Landscape Five" (ID {LANDSCAPE_FIVE}) will be affected.
      """

    And STDOUT should contain:
      """
      3 "Landscape Two" (ID {LANDSCAPE_TWO}) will be affected.
      """

    And STDOUT should contain:
      """
      Success: 3 of 3 images will be affected.
      """

    When I run `wp media fix-orientation`
    Then STDOUT should contain:
      """
      3 Fixing orientation for "Portrait Four" (ID {PORTRAIT_FOUR}).
      """

    And STDOUT should contain:
      """
      3 Fixing orientation for "Landscape Five" (ID {LANDSCAPE_FIVE}).
      """

    And STDOUT should contain:
      """
      3 Fixing orientation for "Landscape Two" (ID {LANDSCAPE_TWO}).
      """

    And STDOUT should contain:
      """
      Success: Fixed 3 of 3 images.
      """

    # Verify orientation fix.
    When I run `wp media fix-orientation`
    Then STDOUT should contain:
      """
      3 No orientation fix required for "Portrait Four" (ID {PORTRAIT_FOUR}).
      """

    And STDOUT should contain:
      """
      3 No orientation fix required for "Landscape Five" (ID {LANDSCAPE_FIVE}).
      """

    And STDOUT should contain:
      """
      3 No orientation fix required for "Landscape Two" (ID {LANDSCAPE_TWO}).
      """

    And STDOUT should contain:
      """
      Success: Images already fixed.
      """

  # On WP 5.3+, images are auto-rotated by WordPress during import, so fix-orientation reports them as already fixed.
  @require-extension-exif @less-than-wp-5.3
  Scenario: Fix orientation for single image
    Given download:
      | path                             | url                                                                            |
      | {CACHE_DIR}/portrait-6.jpg       | https://raw.githubusercontent.com/thrijith/test-images/master/Portrait_6.jpg   |
    When I run `wp media import {CACHE_DIR}/portrait-6.jpg --title="Portrait Six" --porcelain`
    Then save STDOUT as {PORTRAIT_SIX}

    When I run `wp media fix-orientation {PORTRAIT_SIX}`
    Then STDOUT should be:
      """
      1/1 Fixing orientation for "Portrait Six" (ID {PORTRAIT_SIX}).
      Success: Fixed 1 of 1 images.
      """

    # Verify orientation fix.
    When I run `wp media fix-orientation {PORTRAIT_SIX}`
    Then STDOUT should be:
      """
      1/1 No orientation fix required for "Portrait Six" (ID {PORTRAIT_SIX}).
      Success: Image already fixed.
      """

  # This specifically tests the Imagick flip-only path (orientations 2, 4) where
  # WP_Image_Editor_Imagick::flip() does not update the EXIF orientation tag, requiring
  # explicit metadata normalization after the fix.
  @require-extension-exif @require-extension-imagick @less-than-wp-5.3
  Scenario: Fix flip-only orientation with Imagick
    Given download:
      | path                         | url                                                                            |
      | {CACHE_DIR}/landscape-2.jpg  | https://raw.githubusercontent.com/thrijith/test-images/master/Landscape_2.jpg  |
      | {CACHE_DIR}/portrait-4.jpg   | https://raw.githubusercontent.com/thrijith/test-images/master/Portrait_4.jpg   |
    And I run `wp option update uploads_use_yearmonth_folders 0`

    When I run `wp media import {CACHE_DIR}/landscape-2.jpg --title="Landscape Two" --porcelain`
    Then save STDOUT as {LANDSCAPE_TWO}

    When I run `wp media import {CACHE_DIR}/portrait-4.jpg --title="Portrait Four" --porcelain`
    Then save STDOUT as {PORTRAIT_FOUR}

    When I run `wp media fix-orientation`
    Then STDOUT should contain:
      """
      Fixing orientation for "Landscape Two" (ID {LANDSCAPE_TWO}).
      """
    And STDOUT should contain:
      """
      Fixing orientation for "Portrait Four" (ID {PORTRAIT_FOUR}).
      """
    And STDOUT should contain:
      """
      Success: Fixed 2 of 2 images.
      """

    # Verify that a second run reports no fix required (metadata normalized after save).
    When I run `wp media fix-orientation`
    Then STDOUT should contain:
      """
      No orientation fix required for "Landscape Two" (ID {LANDSCAPE_TWO}).
      """
    And STDOUT should contain:
      """
      No orientation fix required for "Portrait Four" (ID {PORTRAIT_FOUR}).
      """
    And STDOUT should contain:
      """
      Success: Images already fixed.
      """

  Scenario: Fix orientation for non existent image
    When I try `wp media fix-orientation 9999`
    Then STDERR should be:
      """
      Error: No images found.
      """

  @require-extension-exif @require-wp-5.3
  Scenario: Fix orientation for all images already auto-rotated by WordPress
    Given download:
      | path                             | url                                                                            |
      | {CACHE_DIR}/landscape-2.jpg      | https://raw.githubusercontent.com/thrijith/test-images/master/Landscape_2.jpg  |
      | {CACHE_DIR}/landscape-5.jpg      | https://raw.githubusercontent.com/thrijith/test-images/master/Landscape_5.jpg  |
      | {CACHE_DIR}/portrait-4.jpg       | https://raw.githubusercontent.com/thrijith/test-images/master/Portrait_4.jpg   |
    And I run `wp option update uploads_use_yearmonth_folders 0`

    When I run `wp media import {CACHE_DIR}/landscape-2.jpg --title="Landscape Two" --porcelain`
    Then save STDOUT as {LANDSCAPE_TWO}

    When I run `wp media import {CACHE_DIR}/landscape-5.jpg --title="Landscape Five" --porcelain`
    Then save STDOUT as {LANDSCAPE_FIVE}

    When I run `wp media import {CACHE_DIR}/portrait-4.jpg --title="Portrait Four" --porcelain`
    Then save STDOUT as {PORTRAIT_FOUR}

    When I run `wp media fix-orientation`
    Then STDOUT should contain:
      """
      No orientation fix required for "Portrait Four" (ID {PORTRAIT_FOUR}).
      """

    And STDOUT should contain:
      """
      No orientation fix required for "Landscape Five" (ID {LANDSCAPE_FIVE}).
      """

    And STDOUT should contain:
      """
      No orientation fix required for "Landscape Two" (ID {LANDSCAPE_TWO}).
      """

    And STDOUT should contain:
      """
      Success: Images already fixed.
      """

  @require-extension-exif @require-wp-5.3
  Scenario: Fix orientation for single image already auto-rotated by WordPress
    Given download:
      | path                             | url                                                                            |
      | {CACHE_DIR}/portrait-6.jpg       | https://raw.githubusercontent.com/thrijith/test-images/master/Portrait_6.jpg   |
    When I run `wp media import {CACHE_DIR}/portrait-6.jpg --title="Portrait Six" --porcelain`
    Then save STDOUT as {PORTRAIT_SIX}

    When I run `wp media fix-orientation {PORTRAIT_SIX}`
    Then STDOUT should be:
      """
      1/1 No orientation fix required for "Portrait Six" (ID {PORTRAIT_SIX}).
      Success: Image already fixed.
      """

  @require-extension-exif @require-wp-7.1
  Scenario: Fixing orientation keeps companion files from the client-side media flow
    Given download:
      | path                        | url                                                                           |
      | {CACHE_DIR}/portrait-6.jpg  | https://raw.githubusercontent.com/thrijith/test-images/master/Portrait_6.jpg  |
    And I run `wp option update uploads_use_yearmonth_folders 0`
    And a add-companions.php file:
      """
      <?php
      // WordPress rotates the file on import, so put the unrotated original back.
      $id   = (int) $args[0];
      $file = get_attached_file( $id );
      copy( $args[1], $file );

      $metadata = wp_get_attachment_metadata( $id );
      $metadata['image_meta']['orientation'] = 6;
      $metadata['source_image']              = 'portrait-source.png';
      $metadata['animated_video']            = 'portrait-animated.mp4';
      $metadata['animated_video_poster']     = 'portrait-animated-poster.jpg';
      wp_update_attachment_metadata( $id, $metadata );
      """
    And a check-companions.php file:
      """
      <?php
      $metadata = wp_get_attachment_metadata( (int) $args[0] );
      foreach ( array( 'source_image', 'animated_video', 'animated_video_poster' ) as $key ) {
          WP_CLI::log( $key . '=' . ( isset( $metadata[ $key ] ) ? $metadata[ $key ] : 'missing' ) );
      }
      """

    When I run `wp media import {CACHE_DIR}/portrait-6.jpg --title="Portrait Six" --porcelain`
    Then save STDOUT as {PORTRAIT_SIX}

    When I run `wp eval-file add-companions.php {PORTRAIT_SIX} {CACHE_DIR}/portrait-6.jpg`
    And I run `wp media fix-orientation {PORTRAIT_SIX}`
    Then STDOUT should be:
      """
      1/1 Fixing orientation for "Portrait Six" (ID {PORTRAIT_SIX}).
      Success: Fixed 1 of 1 images.
      """

    When I run `wp eval-file check-companions.php {PORTRAIT_SIX}`
    Then STDOUT should contain:
      """
      source_image=portrait-source.png
      """
    And STDOUT should contain:
      """
      animated_video=portrait-animated.mp4
      """
    And STDOUT should contain:
      """
      animated_video_poster=portrait-animated-poster.jpg
      """
