Feature: Manage WordPress attachments

  Background:
    Given a WP install

  Scenario: Import media from remote URL
    When I run `wp media import 'http://wp-cli.github.io/behat-data/codeispoetry.png' --post_id=1`
    Then STDOUT should contain:
      """
      Imported file 'http://wp-cli.github.io/behat-data/codeispoetry.png'
      """
    And STDOUT should contain:
      """
      Success: Imported 1 of 1 items.
      """

  Scenario: Import media with an invalid post ID
    When I try `wp media import 'http://wp-cli.github.io/behat-data/codeispoetry.png' --post_id=99999`
    Then STDERR should contain:
      """
      Warning: Invalid --post_id
      """
    And STDOUT should contain:
      """
      Success: Imported 1 of 1 items.
      """
    And STDOUT should not contain:
      """
      attached to post
      """
    And the return code should be 0

    When I try `wp media import 'http://wp-cli.github.io/behat-data/codeispoetry.png' --post_id=abc`
    Then STDERR should contain:
      """
      Warning: Invalid --post_id
      """
    And STDOUT should not contain:
      """
      attached to post
      """
    And the return code should be 0

  Scenario: Import media from remote URL with query string
    When I run `wp media import 'https://dummyimage.com/350x150.jpg?text=Foo'`
    Then STDOUT should contain:
      """
      Imported file 'https://dummyimage.com/350x150.jpg?text=Foo' as attachment ID
      """
    And STDOUT should contain:
      """
      Success: Imported 1 of 1 items.
      """

  Scenario: Import media from remote URL and use input file as attachment name
    When I run `wp media import 'http://wp-cli.github.io/behat-data/codeispoetry.png' --file_name=abc`
    Then STDOUT should contain:
      """
      file name abc.png
      """
    And STDOUT should contain:
      """
      Success: Imported 1 of 1 items.
      """

  Scenario: Import media from remote URL with a custom file name attached to a post
    When I run `wp media import 'http://wp-cli.github.io/behat-data/codeispoetry.png' --file_name=abc --post_id=1`
    Then STDOUT should contain:
      """
      file name abc.png and attached to post 1.
      """
    And STDOUT should contain:
      """
      Success: Imported 1 of 1 items.
      """

  Scenario: Import media from remote URL with a custom file name that has no name before the extension
    When I try `wp media import 'http://wp-cli.github.io/behat-data/codeispoetry.png' --file_name=.hidden`
    Then STDERR should contain:
      """
      Warning: Ignoring custom file name '.hidden': it has no name before the extension.
      """
    And STDOUT should contain:
      """
      with file name codeispoetry.png
      """
    And STDOUT should contain:
      """
      Success: Imported 1 of 1 items.
      """

  Scenario: Import media from remote URL with a custom file name that is only dots
    When I try `wp media import 'http://wp-cli.github.io/behat-data/codeispoetry.png' --file_name=.`
    Then STDERR should contain:
      """
      Warning: Ignoring custom file name '.': it has no name before the extension.
      """
    And STDOUT should contain:
      """
      with file name codeispoetry.png
      """
    And STDOUT should contain:
      """
      Success: Imported 1 of 1 items.
      """

  Scenario: Import media from remote URL with a custom file name ending in a dot and whitespace
    When I run `wp media import 'http://wp-cli.github.io/behat-data/codeispoetry.png' --file_name='foo. '`
    Then STDOUT should contain:
      """
      with file name foo.png
      """
    When I run `wp media import 'http://wp-cli.github.io/behat-data/codeispoetry.png' --file_name='foo. ' --skip-duplicates`
    Then STDOUT should contain:
      """
      Reason: already exists as attachment ID
      """

  Scenario: Import media from remote URL with a custom file name made of dots and whitespace
    When I try `wp media import 'http://wp-cli.github.io/behat-data/codeispoetry.png' --file_name='. .png'`
    Then STDERR should contain:
      """
      Warning: Ignoring custom file name '. .png': it has no name before the extension.
      """
    And STDOUT should contain:
      """
      with file name codeispoetry.png
      """

  Scenario: Fail to import a file without an extension using a custom file name
    Given a no-extension file:
      """
      This file has no extension.
      """
    When I try `wp media import no-extension --file_name=custom`
    Then STDERR should contain:
      """
      Warning: Ignoring custom file name 'custom': the source file 'no-extension' has no extension.
      """
    And STDERR should contain:
      """
      Error: No items imported.
      """

  Scenario: Fail to import missing image
    When I try `wp media import gobbledygook.png`
    Then STDERR should be:
      """
      Warning: Unable to import file 'gobbledygook.png'. Reason: File doesn't exist.
      Error: No items imported.
      """
    And the return code should be 1

  Scenario: Fail to import missing item on Windows
    When I try `wp media import c:/path/gobbledygook.png`
    Then STDERR should be:
      """
      Warning: Unable to import file 'c:/path/gobbledygook.png'. Reason: File doesn't exist.
      Error: No items imported.
      """
    And the return code should be 1

  Scenario: Import a file as attachment from a local image
    Given download:
      | path                        | url                                              |
      | {CACHE_DIR}/large-image.jpg | http://wp-cli.github.io/behat-data/large-image.jpg     |

    When I run `wp media import {CACHE_DIR}/large-image.jpg --post_id=1 --featured_image`
    Then STDOUT should contain:
      """
      Imported file
      """
    And STDOUT should contain:
      """
      and attached to post 1 as featured image
      """
    And the {CACHE_DIR}/large-image.jpg file should exist
    And the return code should be 0

  Scenario: Import a file as attachment from a local image and preserve the file modified time.
    Given download:
      | path                        | url                                              |
      | {CACHE_DIR}/large-image.jpg | http://wp-cli.github.io/behat-data/large-image.jpg     |
    And I run `TZ=UTC touch -t 8001031305 {CACHE_DIR}/large-image.jpg`
    And I run `wp option update gmt_offset -5`

    When I run `wp media import {CACHE_DIR}/large-image.jpg --post_id=1 --preserve-filetime --porcelain`
    Then save STDOUT as {ATTACH_ID}

    When I run `wp post get {ATTACH_ID} --field=post_date`
    Then STDOUT should be:
      """
      1980-01-03 08:05:00
      """

    When I run `wp post get {ATTACH_ID} --field=post_date_gmt`
    Then STDOUT should be:
      """
      1980-01-03 13:05:00
      """

  Scenario: Import a file as an attachment but porcelain style
    Given download:
      | path                        | url                                              |
      | {CACHE_DIR}/large-image.jpg | http://wp-cli.github.io/behat-data/large-image.jpg     |

    When I run `wp media import {CACHE_DIR}/large-image.jpg --title="My imported attachment" --caption="My fabulous caption" --post_name="My post name" --porcelain`
    Then save STDOUT as {ATTACHMENT_ID}

    When I run `wp post get {ATTACHMENT_ID} --field=title`
    Then STDOUT should be:
      """
      My imported attachment
      """

    When I run `wp post get {ATTACHMENT_ID} --field=excerpt`
    Then STDOUT should be:
      """
      My fabulous caption
      """

    When I run `wp post get {ATTACHMENT_ID} --field=post_name`
    Then STDOUT should be:
      """
      my-post-name
      """

  Scenario: Import a file as attachment from a local image and leave it in it's current location
    Given download:
      | path                        | url                                              |
      | {CACHE_DIR}/large-image.jpg | http://wp-cli.github.io/behat-data/large-image.jpg     |
    And I run `wp option update uploads_use_yearmonth_folders 0`

    When I run `wp media import {CACHE_DIR}/large-image.jpg --skip-copy`
    Then STDOUT should contain:
      """
      Imported file
      """
    And STDOUT should contain:
      """
      Success: Imported 1 of 1 items.
      """
    And the {CACHE_DIR}/large-image.jpg file should exist
    And the wp-content/uploads/large-image.jpg file should not exist
    And the return code should be 0

  Scenario: Import a file with --skip-copy using a path relative to the current directory
    Given download:
      | path                          | url                                                  |
      | {CACHE_DIR}/codeispoetry.png  | http://wp-cli.github.io/behat-data/codeispoetry.png  |
    And I run `wp option update uploads_use_yearmonth_folders 0`
    And I run `wp media import {CACHE_DIR}/codeispoetry.png`

    When I run `wp media import wp-content/uploads/codeispoetry.png --skip-copy --porcelain`
    Then save STDOUT as {ATTACHMENT_ID}

    When I run `wp post meta get {ATTACHMENT_ID} _wp_attached_file`
    Then STDOUT should be:
      """
      codeispoetry.png
      """

    When I run `wp eval 'echo wp_get_attachment_url( {ATTACHMENT_ID} );'`
    Then STDOUT should match #/wp-content/uploads/codeispoetry\.png$#

    When I run `wp eval 'var_export( file_exists( get_attached_file( {ATTACHMENT_ID} ) ) );'`
    Then STDOUT should be:
      """
      true
      """

  Scenario: Import a file with --skip-copy using a relative path through a symlinked uploads directory
    Given download:
      | path                          | url                                                  |
      | {CACHE_DIR}/codeispoetry.png  | http://wp-cli.github.io/behat-data/codeispoetry.png  |
    And I run `wp option update uploads_use_yearmonth_folders 0`
    And I run `mkdir shared-uploads`
    And I run `cp {CACHE_DIR}/codeispoetry.png shared-uploads/codeispoetry.png`
    And I run `rm -rf wp-content/uploads`
    And I run `ln -s ../shared-uploads wp-content/uploads`

    When I run `wp media import wp-content/uploads/codeispoetry.png --skip-copy --porcelain`
    Then save STDOUT as {ATTACHMENT_ID}

    When I run `wp post meta get {ATTACHMENT_ID} _wp_attached_file`
    Then STDOUT should be:
      """
      codeispoetry.png
      """

    When I run `wp eval 'echo wp_get_attachment_url( {ATTACHMENT_ID} );'`
    Then STDOUT should match #/wp-content/uploads/codeispoetry\.png$#

  Scenario: Import a file and use its filename as the title
    Given download:
      | path                        | url                                              |
      | {CACHE_DIR}/large-image.jpg | http://wp-cli.github.io/behat-data/large-image.jpg     |

    When I run `wp media import {CACHE_DIR}/large-image.jpg --porcelain`
    Then save STDOUT as {ATTACHMENT_ID}

    When I run `wp post get {ATTACHMENT_ID} --field=title`
    Then STDOUT should be:
      """
      large-image
      """

  Scenario: Import a file and persist its original metadata
    Given download:
      | path                         | url                                              |
      | {CACHE_DIR}/canola.jpg       | http://wp-cli.github.io/behat-data/canola.jpg          |

    When I run `wp media import {CACHE_DIR}/canola.jpg --porcelain`
    Then save STDOUT as {ATTACHMENT_ID}

    When I run `wp post get {ATTACHMENT_ID} --field=title`
    Then STDOUT should be:
      """
      A field of amazing canola
      """

    When I run `wp post get {ATTACHMENT_ID} --field=excerpt`
    Then STDOUT should be:
      """
      The description for the image
      """

  Scenario: Make sure WordPress receives the slashed data it expects
    When I run `wp media import 'http://wp-cli.github.io/behat-data/codeispoetry.png' --post_id=1 --title='My\Title' --caption='Caption\Here' --alt='Alt\Here' --desc='Desc\Here' --porcelain`
    Then save STDOUT as {ATTACHMENT_ID}

    When I run `wp post get {ATTACHMENT_ID} --format=csv --fields=post_title,post_excerpt,post_content`
    Then STDOUT should contain:
      """
      post_title,"My\Title"
      """
    And STDOUT should contain:
      """
      post_excerpt,"Caption\Here"
      """
    And STDOUT should contain:
      """
      post_content,"Desc\Here"
      """

    When I run `wp post meta get {ATTACHMENT_ID} _wp_attachment_image_alt`
    Then STDOUT should be:
      """
      Alt\Here
      """

  Scenario: Import multiple images
    Given download:
      | path                        | url                                              |
      | {CACHE_DIR}/large-image.jpg | http://wp-cli.github.io/behat-data/large-image.jpg     |

    When I run `wp media import 'http://wp-cli.github.io/behat-data/codeispoetry.png' {CACHE_DIR}/large-image.jpg`
    Then STDOUT should contain:
      """
      Success: Imported 2 of 2 items.
      """

  Scenario: Fail to import one image but continue trying the next
    When I try `wp media import gobbledygook.png 'http://wp-cli.github.io/behat-data/codeispoetry.png'`
    Then STDERR should contain:
      """
      Error: Only imported 1 of 2 items.
      """
    And the return code should be 1

  Scenario: Fail when download_url() fails
    When I try `wp media import 'http://example.com/404'`
    Then STDERR should be:
      """
      Warning: Unable to import file 'http://example.com/404'. Reason: Not Found
      Error: No items imported.
      """
    And the return code should be 1

  Scenario: Return a non-zero exit code when encountering an error in --porcelain mode
    When I try `wp media import gobbledygook.png --porcelain`
    Then STDERR should contain:
      """
      Warning: Unable to import file 'gobbledygook.png'. Reason: File doesn't exist.
      """
    And the return code should be 1

  Scenario: Return upload URL after importing a single valid file
    Given download:
      | path                        | url                                              |
      | {CACHE_DIR}/large-image.jpg | http://wp-cli.github.io/behat-data/large-image.jpg     |

    When I run `wp media import {CACHE_DIR}/large-image.jpg --porcelain=url`
    Then STDOUT should contain:
      """
      https://example.com/wp-content/uploads/
      """

    And STDOUT should contain:
      """
      /large-image.jpg
      """

  Scenario: Return upload URL after importing a multiple valid files
    Given download:
      | path                                | url                                                  |
      | {CACHE_DIR}/large-image.jpg         | http://wp-cli.github.io/behat-data/large-image.jpg         |
      | {CACHE_DIR}/audio-with-no-cover.mp3 | http://wp-cli.github.io/behat-data/audio-with-no-cover.mp3 |

    When I run `wp media import 'http://wp-cli.github.io/behat-data/codeispoetry.png' {CACHE_DIR}/large-image.jpg {CACHE_DIR}/audio-with-no-cover.mp3 --porcelain=url`
    Then STDOUT should contain:
      """
      https://example.com/wp-content/uploads/
      """

    And STDOUT should contain:
      """
      /large-image.jpg
      """

    And STDOUT should contain:
      """
      /codeispoetry.png
      """

    And STDOUT should contain:
      """
      /audio-with-no-cover.mp3
      """

    And STDOUT should not contain:
      """
      Success:
      """

  Scenario: Errors when invalid --porcelain flag is applied.
    When I try `wp media import 'http://wp-cli.github.io/behat-data/codeispoetry.png' --porcelain=invalid`
    Then STDERR should be:
      """
      Error: Parameter errors:
       Invalid value specified for 'porcelain' (Output a single field for each imported image. Defaults to attachment ID when used as flag.)
      """

  Scenario: Import media from STDIN
    Given download:
      | path                        | url                                              |
      | {CACHE_DIR}/codeispoetry.png | http://wp-cli.github.io/behat-data/codeispoetry.png     |

    When I run `cat {CACHE_DIR}/codeispoetry.png | wp media import - --title="From STDIN" --porcelain`
    Then save STDOUT as {ATTACHMENT_ID}

    When I run `wp post get {ATTACHMENT_ID} --field=title`
    Then STDOUT should be:
      """
      From STDIN
      """

  Scenario: Import media from STDIN with file_name
    Given download:
      | path                        | url                                              |
      | {CACHE_DIR}/codeispoetry.png | http://wp-cli.github.io/behat-data/codeispoetry.png     |

    When I run `cat {CACHE_DIR}/codeispoetry.png | wp media import - --file_name=my-image.png --porcelain`
    Then save STDOUT as {ATTACHMENT_ID}

    When I run `wp post get {ATTACHMENT_ID} --field=post_name`
    Then STDOUT should be:
      """
      my-image
      """

    When I run `wp post meta get {ATTACHMENT_ID} _wp_attached_file`
    Then STDOUT should contain:
      """
      my-image.png
      """
    And STDOUT should not contain:
      """
      my-image.png.png
      """
  Scenario: Fail to import from STDIN when no input provided
    When I run `php -r "file_put_contents('empty.txt', '');"`
    And I try `wp media import - < empty.txt`
    Then STDERR should contain:
      """
      Warning: Unable to import file from STDIN. Reason: No input provided.
      """
    And the return code should be 1

  Scenario: Upload files into a custom directory, relative to ABSPATH, when --destination-dir flag is applied.
    Given download:
      | path                        | url                                              |
      | {CACHE_DIR}/large-image.jpg | http://wp-cli.github.io/behat-data/large-image.jpg     |
    When I run `wp media import --destination-dir="foo" {CACHE_DIR}/large-image.jpg --porcelain=url`

    Then STDOUT should not contain:
      """
      https://example.com/wp-content/uploads/
      """

    And STDOUT should contain:
      """
      https://example.com/foo/large-image.jpg
      """

  Scenario: Upload files into a custom directory, relative to ABSPATH, when run from a subdirectory.
    Given download:
      | path                        | url                                                |
      | {CACHE_DIR}/large-image.jpg | http://wp-cli.github.io/behat-data/large-image.jpg |

    When I run `wp --path="{RUN_DIR}" media import --destination-dir="foo" {CACHE_DIR}/large-image.jpg --porcelain=url` from 'wp-content'
    Then STDOUT should contain:
      """
      https://example.com/foo/large-image.jpg
      """
    And the foo/large-image.jpg file should exist
    And the wp-content/foo directory should not exist

  Scenario: Upload files into a custom directory, not relative to ABSPATH, when --destination-dir flag is applied.
    Given download:
      | path                        | url                                              |
      | {CACHE_DIR}/large-image.jpg | http://wp-cli.github.io/behat-data/large-image.jpg     |
    When I run `wp media import --destination-dir="{RUN_DIR}/foo" {CACHE_DIR}/large-image.jpg --porcelain=url`

    Then STDOUT should not contain:
      """
      https://example.com/wp-content/uploads/
      """

    And STDOUT should contain:
      """
      /foo/large-image.jpg
      """

  Scenario: Upload files into a nonexistent stream directory when --destination-dir flag is applied.
    Given a sample.txt file:
      """
      hello world
      """

    When I run `wp media import --destination-dir="file://{RUN_DIR}/stream-dest" sample.txt --porcelain`
    Then STDOUT should not be empty
    And the stream-dest/sample.txt file should exist
    And the file: directory should not exist

  Scenario: Skip importing a local file that was already imported
    Given download:
      | path                        | url                                                    |
      | {CACHE_DIR}/large-image.jpg | http://wp-cli.github.io/behat-data/large-image.jpg     |

    When I run `wp media import {CACHE_DIR}/large-image.jpg --porcelain`
    Then save STDOUT as {ATTACHMENT_ID}
    And STDOUT should not be empty

    When I run `wp media import {CACHE_DIR}/large-image.jpg --skip-duplicates`
    Then STDOUT should contain:
      """
      Skipped importing file
      """
    And STDOUT should contain:
      """
      already exists as attachment ID {ATTACHMENT_ID}
      """
    And STDOUT should contain:
      """
      Success: Imported 0 of 1 items (1 skipped).
      """
    And the return code should be 0

  Scenario: Skip importing a remote file that was already imported
    When I run `wp media import 'http://wp-cli.github.io/behat-data/codeispoetry.png' --porcelain`
    Then save STDOUT as {ATTACHMENT_ID}
    And STDOUT should not be empty

    When I run `wp media import 'http://wp-cli.github.io/behat-data/codeispoetry.png' --skip-duplicates`
    Then STDOUT should contain:
      """
      Skipped importing file
      """
    And STDOUT should contain:
      """
      already exists as attachment ID {ATTACHMENT_ID}
      """
    And STDOUT should contain:
      """
      Success: Imported 0 of 1 items (1 skipped).
      """
    And the return code should be 0

  Scenario: Import new file while skipping duplicates from a batch
    Given download:
      | path                        | url                                                    |
      | {CACHE_DIR}/large-image.jpg | http://wp-cli.github.io/behat-data/large-image.jpg     |

    When I run `wp media import {CACHE_DIR}/large-image.jpg`
    Then STDOUT should contain:
      """
      Success: Imported 1 of 1 items.
      """

    When I run `wp media import {CACHE_DIR}/large-image.jpg 'http://wp-cli.github.io/behat-data/codeispoetry.png' --skip-duplicates`
    Then STDOUT should contain:
      """
      Skipped importing file
      """
    And STDOUT should contain:
      """
      Success: Imported 1 of 2 items (1 skipped).
      """
    And the return code should be 0

  @require-wp-5.3
  Scenario: Skip importing a file that was stored with a scaled suffix by WP 5.3+
    Given download:
      | path                        | url                                                    |
      | {CACHE_DIR}/large-image.jpg | http://wp-cli.github.io/behat-data/large-image.jpg     |
    And I run `wp option update uploads_use_yearmonth_folders 0`

    When I run `wp media import {CACHE_DIR}/large-image.jpg --porcelain`
    Then save STDOUT as {ATTACHMENT_ID}
    And STDOUT should not be empty
    And the wp-content/uploads/large-image-scaled.jpg file should exist

    When I run `wp media import {CACHE_DIR}/large-image.jpg --skip-duplicates`
    Then STDOUT should contain:
      """
      Skipped importing file
      """
    And STDOUT should contain:
      """
      already exists as attachment ID {ATTACHMENT_ID}
      """
    And STDOUT should contain:
      """
      Success: Imported 0 of 1 items (1 skipped).
      """
    And the return code should be 0

  Scenario: Skip importing a file when a custom --file_name was used in the original import
    Given download:
      | path                        | url                                                    |
      | {CACHE_DIR}/large-image.jpg | http://wp-cli.github.io/behat-data/large-image.jpg     |

    When I run `wp media import {CACHE_DIR}/large-image.jpg --file_name=custom --porcelain`
    Then save STDOUT as {ATTACHMENT_ID}
    And STDOUT should not be empty

    When I run `wp media import {CACHE_DIR}/large-image.jpg --file_name=custom --skip-duplicates`
    Then STDOUT should contain:
      """
      Skipped importing file
      """
    And STDOUT should contain:
      """
      already exists as attachment ID {ATTACHMENT_ID}
      """
    And STDOUT should contain:
      """
      Success: Imported 0 of 1 items (1 skipped).
      """
    And the return code should be 0
