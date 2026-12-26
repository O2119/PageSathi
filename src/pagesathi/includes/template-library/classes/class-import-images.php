<?php
namespace PageSathi\TemplateLibrary\Classes;

use PageSathi\Core\Common\Modules\Ajax\Module as Ajax;
use PageSathi\Core\Files\Uploads_Manager;
use PageSathi\Plugin;
use PageSathi\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * PageSathi template library import images.
 *
 * PageSathi template library import images handler class is responsible for
 * importing remote images used by the template library.
 *
 * @since 1.0.0
 */
class Import_Images {

	private const SOURCE_IMAGE_HASH = '_pagesathi_source_image_hash';

	/**
	 * Replaced images IDs.
	 *
	 * The IDs of all the new imported images. An array containing the old
	 * attachment ID and the new attachment ID generated after the import.
	 *
	 * @since 1.0.0
	 * @access private
	 *
	 * @var array
	 */
	private $_replace_image_ids = [];

	/**
	 * Get image hash.
	 *
	 * Retrieve the sha1 hash of the image URL.
	 *
	 * @since 2.0.0
	 * @access private
	 *
	 * @param string $attachment_url The attachment URL.
	 *
	 * @return string Image hash.
	 */
	private function get_hash_image( $attachment_url ) {
		return sha1( $attachment_url );
	}

	/**
	 * Get saved image.
	 *
	 * Retrieve new image ID, if the image has a new ID after the import.
	 *
	 * @since 2.0.0
	 * @access private
	 *
	 * @param array $attachment The attachment.
	 *
	 * @return false|array New image ID  or false.
	 */
	private function get_saved_image( $attachment ) {

		if ( isset( $this->_replace_image_ids[ $attachment['id'] ] ) ) {
			return $this->_replace_image_ids[ $attachment['id'] ];
		}

		// Prefer local metadata, then legacy imports. An unrelated post or
		// trashed attachment with the same URL hash cannot satisfy an import.
		$post_id = 0;
		$hash = $this->get_hash_image( $attachment['url'] );
		foreach ( [ self::SOURCE_IMAGE_HASH, '_elementor_source_image_hash' ] as $key ) {
			$matches = get_posts( [
				'post_type' => 'attachment',
				'post_status' => [ 'inherit', 'publish', 'private' ],
				'fields' => 'ids',
				'numberposts' => 1,
				'orderby' => 'ID',
				'order' => 'ASC',
				'meta_query' => [ [ 'key' => $key, 'value' => $hash ] ],
			] );
			if ( $matches && wp_get_attachment_url( $matches[0] ) ) {
				$post_id = (int) $matches[0];
				break;
			}
		}

		if ( $post_id ) {
			$new_attachment = [
				'id' => $post_id,
				'url' => wp_get_attachment_url( $post_id ),
			];
			$this->_replace_image_ids[ $attachment['id'] ] = $new_attachment;

			return $new_attachment;
		}

		return false;
	}

	/**
	 * Import image.
	 *
	 * Import a single image from a remote server, upload the image WordPress
	 * uploads folder, create a new attachment in the database and updates the
	 * attachment metadata.
	 *
	 * @since 1.0.0
	 * @since 3.2.0 New `$parent_post_id` option added
	 * @access public
	 *
	 * @param array $attachment The attachment.
	 * @param int   $parent_post_id Optional.
	 *
	 * @return false|array Imported image data, or false.
	 */
	public function import( $attachment, $parent_post_id = null ) {
		if ( isset( $attachment['tmp_name'] ) ) {
			// Used when called to import a directly-uploaded file.
			$filename = $attachment['name'];
			$file_content = false;

			// security validation in case the tmp_name has been tampered with
			if ( is_uploaded_file( $attachment['tmp_name'] ) ) {
				$file_content = Utils::file_get_contents( $attachment['tmp_name'] );
			}
		} else {
			// Used when attachment information is passed to this method.
			if ( ! empty( $attachment['id'] ) ) {
				$saved_image = $this->get_saved_image( $attachment );

				if ( $saved_image ) {
					return $saved_image;
				}
			}

			// Extract the file name and extension from the url.
			$filename = basename( $attachment['url'] );

			$request = wp_safe_remote_get( $attachment['url'] );

			// Make sure the request returns a valid result.
			if ( is_wp_error( $request ) || ( ! empty( $request['response']['code'] ) && 200 !== (int) $request['response']['code'] ) ) {
				return false;
			}

			$file_content = wp_remote_retrieve_body( $request );
		}

		if ( empty( $file_content ) ) {
			return false;
		}

		$filetype = wp_check_filetype( $filename );

		// If the file type is not recognized by WordPress, exit here to avoid creation of an empty attachment document.
		if ( ! $filetype['ext'] ) {
			return false;
		}

		if ( 'svg' === $filetype['ext'] ) {
			// In case that unfiltered-files upload is not enabled, SVG images should not be imported.
			if ( ! Uploads_Manager::are_unfiltered_uploads_enabled() ) {
				return false;
			}

			$svg_handler = Plugin::$instance->uploads_manager->get_file_type_handlers( 'svg' );

			$file_content = $svg_handler->sanitizer( $file_content );
		}

		if ( ! is_string( $file_content ) || '' === trim( $file_content ) ) {
			return false;
		}

		$upload = wp_upload_bits(
			$filename,
			null,
			$file_content
		);

		if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) || empty( $upload['url'] ) ) {
			return false;
		}

		$post = [
			'post_title' => $filename,
			'guid' => $upload['url'],
		];

		$info = wp_check_filetype( $upload['file'] );

		if ( $info ) {
			$post['post_mime_type'] = $info['type'];
		} else {
			// For now just return the origin attachment
			return $attachment;
		}

		$post_id = wp_insert_attachment( $post, $upload['file'], $parent_post_id, true );
		if ( ! $post_id || is_wp_error( $post_id ) ) {
			return false;
		}

		apply_filters( 'pagesathi/template_library/import_images/new_attachment', $post_id );

		// On REST requests.
		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . '/wp-admin/includes/image.php';
		}

		if ( ! function_exists( 'wp_read_video_metadata' ) ) {
			require_once ABSPATH . '/wp-admin/includes/media.php';
		}

		wp_update_attachment_metadata(
			$post_id,
			wp_generate_attachment_metadata( $post_id, $upload['file'] )
		);
		// Local uploads have no remote URL and must not share a cache key.
		if ( ! empty( $attachment['url'] ) && is_string( $attachment['url'] ) ) {
			update_post_meta( $post_id, self::SOURCE_IMAGE_HASH, $this->get_hash_image( $attachment['url'] ) );
		}

		$new_attachment = [
			'id' => $post_id,
			'url' => $upload['url'],
		];

		if ( ! empty( $attachment['id'] ) ) {
			$this->_replace_image_ids[ $attachment['id'] ] = $new_attachment;
		}

		return $new_attachment;
	}

	/**
	 * Import local file.
	 *
	 * Import a local file directly to WordPress media library.
	 * Used for importing files that are already downloaded locally (e.g., from extracted ZIP).
	 *
	 * @since 3.33.0
	 * @access public
	 *
	 * @param string $local_file_path The local file path.
	 * @param int    $parent_post_id  Optional. Parent post ID.
	 *
	 * @return false|array Imported image data, or false on failure.
	 */
	public function import_local_file( $local_file_path, $parent_post_id = null ) {
		global $wp_filesystem;

		if ( ! $wp_filesystem->exists( $local_file_path ) ) {
			return false;
		}

		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}

		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$file_array = [
			'name' => basename( $local_file_path ),
			'tmp_name' => $local_file_path,
		];

		$attachment_id = media_handle_sideload( $file_array, $parent_post_id );

		if ( is_wp_error( $attachment_id ) ) {
			return false;
		}

		apply_filters( 'pagesathi/template_library/import_images/new_attachment', $attachment_id );

		return [
			'id' => $attachment_id,
			'url' => wp_get_attachment_url( $attachment_id ),
		];
	}

	/**
	 * Template library import images constructor.
	 *
	 * Initializing the images import class used by the template library through
	 * the WordPress Filesystem API.
	 *
	 * @since 1.0.0
	 * @access public
	 */
	public function __construct() {
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		WP_Filesystem();
	}
}
