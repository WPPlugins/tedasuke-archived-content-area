<?php
/**
 * The plugin's settings (one option).
 *
 * @package Tedasuke_Archived_Content_Area
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads, cleans and saves the settings.
 */
final class TDKACA_Settings {

	const OPTION = 'tdkaca_settings';

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'post_types'   => array( 'post', 'page' ),
			'archive_page' => 0,
			'banner'       => 1,
			'banner_text'  => '',
			'contact'      => '',
			'before_date'  => '',
		);
	}

	/**
	 * The current settings, with defaults for anything missing.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting name.
	 * @return mixed
	 */
	public static function value( $key ) {
		$all = self::get();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Post types that can be archived. Only types that exist, are public and are not attachments.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = (array) self::value( 'post_types' );
		return array_values( array_intersect( $types, self::available_post_types() ) );
	}

	/**
	 * Post types offered on the settings screen.
	 *
	 * @return string[]
	 */
	public static function available_post_types() {
		$types = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );
		return array_values( $types );
	}

	/**
	 * Cleans the values sent from the settings screen.
	 *
	 * @param mixed $input Raw values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = self::defaults();

		$types = isset( $input['post_types'] ) ? array_map( 'sanitize_key', (array) $input['post_types'] ) : array();
		$out['post_types'] = array_values( array_intersect( $types, self::available_post_types() ) );

		$page = isset( $input['archive_page'] ) ? absint( $input['archive_page'] ) : 0;
		if ( $page && 'page' !== get_post_type( $page ) ) {
			$page = 0;
		}
		if ( $page && TDKACA_Archive::is_archived( $page ) ) {
			$page = 0;
		}
		$out['archive_page'] = $page;

		$out['banner']      = empty( $input['banner'] ) ? 0 : 1;
		$out['banner_text'] = isset( $input['banner_text'] ) ? sanitize_textarea_field( $input['banner_text'] ) : '';

		$contact = isset( $input['contact'] ) ? trim( (string) $input['contact'] ) : '';
		if ( '' !== $contact ) {
			if ( is_email( $contact ) ) {
				$contact = sanitize_email( $contact );
			} else {
				$contact = esc_url_raw( $contact, array( 'http', 'https' ) );
			}
		}
		$out['contact'] = $contact;

		$date = isset( $input['before_date'] ) ? trim( (string) $input['before_date'] ) : '';
		$out['before_date'] = self::is_date( $date ) ? $date : '';

		return $out;
	}

	/**
	 * Whether a string is a real date in the form YYYY-MM-DD.
	 *
	 * @param string $date Date.
	 * @return bool
	 */
	public static function is_date( $date ) {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $date, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}
}
