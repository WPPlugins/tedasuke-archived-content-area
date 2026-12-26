<?php
/**
 * Archiving: the archived mark, the fingerprint and the edit lock.
 *
 * @package Tedasuke_Archived_Content_Area
 */

defined( 'ABSPATH' ) || exit;

/**
 * Marks content as archived and keeps it unchanged while it is archived.
 */
final class TDKACA_Archive {

	const META_AT   = '_tdkaca_archived_at';
	const META_BY   = '_tdkaca_archived_by';
	const META_HASH = '_tdkaca_hash';

	/**
	 * ID of the archived post whose edit lock is ignored while its normal edit capability is checked, or 0.
	 *
	 * @var int
	 */
	private static $unlocked = 0;

	/**
	 * Hooks.
	 */
	public static function register() {
		add_filter( 'map_meta_cap', array( __CLASS__, 'lock_caps' ), 10, 4 );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'keep_archived_fields' ), 99, 4 );
	}

	/**
	 * Whether the current user may archive or unarchive this item: they need the content type's
	 * "edit others'" capability, and they must be able to edit the item itself (for an archived item:
	 * be able to edit it if it were not archived).
	 *
	 * @param int|WP_Post $post Post.
	 * @return bool
	 */
	public static function current_user_can_manage( $post ) {
		$post = get_post( $post );
		$type = $post ? get_post_type_object( $post->post_type ) : null;
		if ( ! $type || ! current_user_can( $type->cap->edit_others_posts ) ) {
			return false;
		}
		self::$unlocked = $post->ID;
		$can            = current_user_can( 'edit_post', $post->ID );
		self::$unlocked = 0;
		return $can;
	}

	/**
	 * Whether a post is archived.
	 *
	 * @param int|WP_Post $post Post.
	 * @return bool
	 */
	public static function is_archived( $post ) {
		$post = get_post( $post );
		return $post && self::archived_at( $post->ID ) > 0;
	}

	/**
	 * When the post was archived (Unix time), or 0.
	 *
	 * @param int $post_id Post ID.
	 * @return int
	 */
	public static function archived_at( $post_id ) {
		return (int) get_post_meta( (int) $post_id, self::META_AT, true );
	}

	/**
	 * Fingerprint of what a visitor reads: the title, the content and the excerpt.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function fingerprint( $post ) {
		return hash( 'sha256', $post->post_title . "\n" . $post->post_content . "\n" . $post->post_excerpt );
	}

	/**
	 * Whether an archived post still has the fingerprint it had when it was archived.
	 *
	 * @param int|WP_Post $post Post.
	 * @return bool
	 */
	public static function is_unchanged( $post ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return false;
		}
		$saved = (string) get_post_meta( $post->ID, self::META_HASH, true );
		return '' !== $saved && hash_equals( $saved, self::fingerprint( $post ) );
	}

	/**
	 * Whether a post can be archived. Returns true or the reason it cannot.
	 *
	 * @param int|WP_Post $post Post.
	 * @return true|WP_Error
	 */
	public static function can_archive( $post ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return self::error( 'missing' );
		}
		if ( self::is_archived( $post ) ) {
			return self::error( 'already' );
		}
		if ( ! in_array( $post->post_type, TDKACA_Settings::post_types(), true ) ) {
			return self::error( 'type' );
		}
		if ( ! in_array( $post->post_status, array( 'publish', 'private' ), true ) ) {
			return self::error( 'status' );
		}
		$special = array(
			(int) get_option( 'page_on_front' ),
			(int) get_option( 'page_for_posts' ),
			(int) TDKACA_Settings::value( 'archive_page' ),
		);
		if ( 'page' === $post->post_type && in_array( (int) $post->ID, $special, true ) ) {
			return self::error( 'special' );
		}
		$before = (string) TDKACA_Settings::value( 'before_date' );
		if ( '' !== $before && substr( $post->post_date, 0, 10 ) >= $before ) {
			return self::error( 'date' );
		}
		return true;
	}

	/**
	 * Why an item could not be archived or unarchived, by code.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function message( $code ) {
		$messages = array(
			'missing'      => __( 'The item does not exist.', 'tedasuke-archived-content-area' ),
			'already'      => __( 'The item is already archived.', 'tedasuke-archived-content-area' ),
			'type'         => __( 'This content type is not turned on in the settings.', 'tedasuke-archived-content-area' ),
			'status'       => __( 'Only published or private items can be archived.', 'tedasuke-archived-content-area' ),
			'special'      => __( 'The front page, the posts page and the archive page cannot be archived.', 'tedasuke-archived-content-area' ),
			'date'         => __( 'The item was published on or after the date set in "Archive only content published before".', 'tedasuke-archived-content-area' ),
			'not_archived' => __( 'The item is not archived.', 'tedasuke-archived-content-area' ),
			'cap'          => __( 'You are not allowed to archive or unarchive this item.', 'tedasuke-archived-content-area' ),
		);
		return isset( $messages[ $code ] ) ? $messages[ $code ] : '';
	}

	/**
	 * An error with its message.
	 *
	 * @param string $code Code.
	 * @return WP_Error
	 */
	private static function error( $code ) {
		return new WP_Error( $code, self::message( $code ) );
	}

	/**
	 * Archives a post.
	 *
	 * @param int $post_id Post ID.
	 * @param int $user_id Who archived it.
	 * @return true|WP_Error
	 */
	public static function archive( $post_id, $user_id ) {
		$ok = self::can_archive( $post_id );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		$post = get_post( $post_id );
		update_post_meta( $post->ID, self::META_HASH, self::fingerprint( $post ) );
		update_post_meta( $post->ID, self::META_BY, (int) $user_id );
		update_post_meta( $post->ID, self::META_AT, time() );
		clean_post_cache( $post->ID );
		do_action( 'tdkaca_archived', $post->ID );
		return true;
	}

	/**
	 * Takes a post out of the archive. It can be edited again, and it goes back to its own URL.
	 *
	 * @param int $post_id Post ID.
	 * @return true|WP_Error
	 */
	public static function unarchive( $post_id ) {
		if ( ! self::is_archived( $post_id ) ) {
			return self::error( 'not_archived' );
		}
		delete_post_meta( (int) $post_id, self::META_AT );
		delete_post_meta( (int) $post_id, self::META_BY );
		delete_post_meta( (int) $post_id, self::META_HASH );
		clean_post_cache( (int) $post_id );
		do_action( 'tdkaca_unarchived', (int) $post_id );
		return true;
	}

	/**
	 * Nobody can edit archived content. Unarchive it first.
	 *
	 * @param string[] $caps    Primitive capabilities.
	 * @param string   $cap     Capability being checked.
	 * @param int      $user_id User ID.
	 * @param array    $args    Arguments; the first is the post ID.
	 * @return string[]
	 */
	public static function lock_caps( $caps, $cap, $user_id, $args ) {
		if ( ! in_array( $cap, array( 'edit_post', 'edit_page' ), true ) || empty( $args[0] ) ) {
			return $caps;
		}
		if ( (int) $args[0] !== self::$unlocked && self::is_archived( (int) $args[0] ) ) {
			$caps[] = 'do_not_allow';
		}
		return $caps;
	}

	/**
	 * Keeps the title, content, excerpt and slug of an archived post when something saves it
	 * without going through the capability check (for example code or WP-CLI).
	 *
	 * @param array $data                Slashed post data about to be saved.
	 * @param array $postarr             Raw post data.
	 * @param array $unsanitized_postarr Unsanitized post data.
	 * @param bool  $update              Whether this is an update.
	 * @return array
	 */
	public static function keep_archived_fields( $data, $postarr, $unsanitized_postarr, $update ) {
		if ( ! $update || empty( $postarr['ID'] ) ) {
			return $data;
		}
		$old = get_post( (int) $postarr['ID'] );
		if ( ! $old || 'revision' === $old->post_type || ! self::is_archived( $old ) || 'trash' === $old->post_status || ( isset( $data['post_status'] ) && 'trash' === $data['post_status'] ) ) {
			return $data;
		}
		$data['post_title']   = wp_slash( $old->post_title );
		$data['post_content'] = wp_slash( $old->post_content );
		$data['post_excerpt'] = wp_slash( $old->post_excerpt );
		$data['post_name']    = wp_slash( $old->post_name );
		return $data;
	}
}
