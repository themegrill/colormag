<?php
/**
 * AI Assistant: theme settings abilities.
 *
 * @package ColorMag
 * @since   4.3.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lets AI apps read ColorMag Customizer settings and change them through a Customizer changeset.
 *
 * @since 4.3.0
 */
class ColorMag_AI_Theme_Settings {

	/**
	 * Option holding the UUID of the AI's unpublished changeset.
	 *
	 * @var string
	 */
	const CHANGESET_OPTION = 'colormag_ai_changeset';

	/**
	 * Most settings a single list call returns.
	 *
	 * @var int
	 */
	const LIST_LIMIT = 60;

	/**
	 * Control types that hold free text or code, where braces and semicolons are fine.
	 *
	 * @var string[]
	 */
	const FREE_TEXT_TYPES = array( 'text', 'textarea', 'url', 'email', 'code_editor', 'customind-text', 'customind-textarea', 'customind-editor', 'customind-title' );

	/**
	 * CSS units a size or dimension may use.
	 *
	 * @var string[]
	 */
	const UNITS = array( '', '-', 'px', 'em', 'rem', '%', 'vw', 'vh', 'vmin', 'vmax', 'pt', 'ch', 'ex' );

	/**
	 * One colour: hex, rgb, rgba, hsl, hsla or a keyword.
	 *
	 * @var string
	 */
	const COLOR_ATOM = '#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})|rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(,\s*(0|1|0?\.\d+|1\.0+)\s*)?\)|hsla?\(\s*\d{1,3}(\.\d+)?\s*,\s*\d{1,3}(\.\d+)?%\s*,\s*\d{1,3}(\.\d+)?%\s*(,\s*(0|1|0?\.\d+|1\.0+)\s*)?\)|transparent|inherit|currentcolor';

	/**
	 * Colours a colour setting accepts: one colour, or a CSS variable with an optional hex fallback.
	 *
	 * @var string
	 */
	const COLOR_PATTERN = '/^(' . self::COLOR_ATOM . '|var\(--[a-z0-9_-]+(\s*,\s*#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8}))?\))$/i';

	/**
	 * An inline image, the one data URI a style setting may hold.
	 *
	 * @var string
	 */
	const DATA_URI_PATTERN = '/^data:image\/[a-z0-9.+-]+;base64,[a-z0-9+\/=]+$/i';

	/**
	 * Control types that hold true or false.
	 *
	 * @var string[]
	 */
	const TOGGLE_TYPES = array( 'checkbox', 'customind-checkbox', 'customind-toggle' );

	/**
	 * Control types that only decorate the Customizer and hold no value.
	 *
	 * @var string[]
	 */
	const DECORATIVE_TYPES = array(
		'customind-accordion',
		'customind-builder-components',
		'customind-color-group',
		'customind-divider',
		'customind-heading',
		'customind-navigation',
		'customind-tabs',
		'customind-title',
		'customind-upgrade',
		'customind-upsell',
	);

	/**
	 * Core site settings the AI may change, which core limits to manage_options.
	 *
	 * @var string[]
	 */
	const SITE_SETTINGS = array(
		'blogname',
		'blogdescription',
		'site_icon',
		'show_on_front',
		'page_on_front',
		'page_for_posts',
	);

	/**
	 * Customizer manager, built once per request because customize_register can only run once.
	 *
	 * @var WP_Customize_Manager|null
	 */
	private static $manager = null;

	/**
	 * Register the theme settings abilities.
	 *
	 * @since 4.3.0
	 *
	 * @param bool $can_change Whether the change ability is allowed too.
	 */
	public static function register( $can_change ) {
		wp_register_ability(
			'colormag/list-theme-settings',
			array(
				'label'               => __( 'List ColorMag theme settings', 'colormag' ),
				'description'         => __( 'Lists ColorMag Customizer settings, plus the site title, tagline, site icon, homepage settings and Additional CSS. With no input it returns the sections and how many settings each has. With a section ID or a search word it returns those settings with their ID, label, type, current value and default. Call it before changing a setting to get its exact ID and value format. Menus and widgets have their own abilities.', 'colormag' ),
				'category'            => ColorMag_AI_Assistant::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'default'              => array(),
					'additionalProperties' => false,
					'properties'           => array(
						'section' => array(
							'type'        => 'string',
							'description' => __( 'Customizer section ID from the section list.', 'colormag' ),
						),
						'search'  => array(
							'type'        => 'string',
							'description' => __( 'Word to look for in setting IDs and labels, such as "header" or "font".', 'colormag' ),
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'list_settings' ),
				'permission_callback' => array( __CLASS__, 'can_read' ),
				'meta'                => ColorMag_AI_Assistant::ability_meta( true ),
			)
		);

		if ( ! $can_change ) {
			return;
		}

		wp_register_ability(
			'colormag/update-theme-settings',
			array(
				'label'               => __( 'Change ColorMag theme settings', 'colormag' ),
				'description'         => __( 'Changes ColorMag Customizer settings, the site title, tagline, site icon, homepage settings and Additional CSS. Pass setting IDs and new values in the same format the list ability shows. When the site owner wants to approve changes first, they are saved as a Customizer draft and nothing goes live: give the owner the returned customize_url so they can check and publish it. The site title, tagline, site icon, homepage settings and Additional CSS always wait for the owner, and so does anything changed while a draft is waiting.', 'colormag' ),
				'category'            => ColorMag_AI_Assistant::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'settings' ),
					'additionalProperties' => false,
					'properties'           => array(
						'settings' => array(
							'type'                 => 'object',
							'description'          => __( 'Map of setting ID to new value.', 'colormag' ),
							'minProperties'        => 1,
							'additionalProperties' => true,
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'update_settings' ),
				'permission_callback' => array( __CLASS__, 'can_change' ),
				'meta'                => ColorMag_AI_Assistant::ability_meta( false ),
			)
		);
	}

	/**
	 * Whether the current user may read theme settings through AI.
	 *
	 * @since 4.3.0
	 *
	 * @return bool
	 */
	public static function can_read() {
		return ( current_user_can( 'edit_theme_options' ) || ColorMag_AI_Connect::is_ai_user( get_current_user_id() ) ) && 'off' !== ColorMag_AI_Assistant::access( 'theme_settings' );
	}

	/**
	 * Whether the current user may change theme settings through AI.
	 *
	 * @since 4.3.0
	 *
	 * @return bool
	 */
	public static function can_change() {
		return current_user_can( 'edit_theme_options' ) && 'change' === ColorMag_AI_Assistant::access( 'theme_settings' );
	}

	/**
	 * List sections, or the settings in one section or matching a search.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Ability input.
	 * @return array
	 */
	public static function list_settings( $input = array() ) {
		$section = isset( $input['section'] ) ? sanitize_text_field( $input['section'] ) : '';
		$search  = isset( $input['search'] ) ? strtolower( sanitize_text_field( $input['search'] ) ) : '';
		$rows    = self::rows();

		if ( '' === $section && '' === $search ) {
			$sections = array();

			foreach ( $rows as $row ) {
				if ( ! isset( $sections[ $row['section'] ] ) ) {
					$sections[ $row['section'] ] = array(
						'id'       => $row['section'],
						'title'    => $row['section_title'],
						'settings' => 0,
					);
				}
				++$sections[ $row['section'] ]['settings'];
			}

			return array( 'sections' => array_values( $sections ) );
		}

		$matches = array_filter(
			$rows,
			function ( $row ) use ( $section, $search ) {
				if ( '' !== $section && $row['section'] !== $section ) {
					return false;
				}

				return '' === $search || false !== strpos( strtolower( $row['id'] . ' ' . $row['label'] ), $search );
			}
		);

		return array(
			'settings' => array_slice( array_values( $matches ), 0, self::LIST_LIMIT ),
			'total'    => count( $matches ),
		);
	}

	/**
	 * Save new values into the AI changeset, as a draft or published.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function update_settings( $input = array() ) {
		$values   = isset( $input['settings'] ) && is_array( $input['settings'] ) ? $input['settings'] : array();
		$rows     = self::rows();
		$data     = array();
		$rejected = array();

		foreach ( $values as $id => $value ) {
			$id = (string) $id;

			if ( ! isset( $rows[ $id ] ) ) {
				$rejected[ $id ] = __( 'Not a ColorMag theme setting. Use the list ability to find the right ID.', 'colormag' );
				continue;
			}

			$checked = self::check_value( $rows[ $id ], $value );

			if ( is_wp_error( $checked ) ) {
				$rejected[ $id ] = $checked->get_error_message();
				continue;
			}

			if ( in_array( $rows[ $id ]['type'], self::TOGGLE_TYPES, true ) ) {
				$value = filter_var( $value, FILTER_VALIDATE_BOOLEAN );
			}

			$clean = self::clean_value( $id, $value );

			if ( is_wp_error( $clean ) ) {
				$rejected[ $id ] = $clean->get_error_message();
				continue;
			}

			if ( is_string( $clean ) && ! in_array( $rows[ $id ]['type'], array( 'url', 'email', 'code_editor' ), true ) && ! current_user_can( 'unfiltered_html' ) ) {
				$clean = wp_kses_post( $clean );
			}

			$data[ $id ] = array( 'value' => $clean );
		}

		return self::save_changeset( $data, $rejected );
	}

	/**
	 * Save values into the AI changeset, as a draft or published.
	 *
	 * @since 4.3.0
	 *
	 * @param array $data     Map of setting ID to array( 'value' => clean value ).
	 * @param array $rejected Map of setting ID to the reason it was skipped.
	 * @return array|WP_Error
	 */
	public static function save_changeset( $data, $rejected = array() ) {
		if ( empty( $data ) ) {
			$reasons = array();

			foreach ( $rejected as $id => $reason ) {
				$reasons[] = $id . ': ' . $reason;
			}

			return new WP_Error( 'colormag_ai_no_settings', trim( __( 'None of the given settings can be changed.', 'colormag' ) . ' ' . implode( ' ', $reasons ) ), array( 'rejected' => $rejected ) );
		}

		global $customind, $wp_customize;

		$settings = ColorMag_AI_Assistant::get_settings();
		$site     = array_intersect( array_keys( $data ), self::site_setting_ids() );
		$publish  = ! $settings['ask_before_live'] && ! $site && ! self::pending_uuid();
		$manager  = self::manager();
		$on_save  = array( $customind, 'on_save' );
		$priority = $publish && $customind ? has_action( 'customize_save_after', $on_save ) : false;

		// Customind's save hook only accepts Customizer AJAX requests and would end this one.
		if ( false !== $priority ) {
			remove_action( 'customize_save_after', $on_save, $priority );
		}

		// Core publishes through the global manager; without ours it builds an empty one and saves nothing.
		$previous     = $wp_customize;
		$wp_customize = $manager; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored right after the save.

		$result = $manager->save_changeset_post(
			array(
				'data'    => $data,
				'status'  => $publish ? 'publish' : 'draft',
				'user_id' => get_current_user_id(),
			)
		);

		$wp_customize = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restoring the original value.

		if ( false !== $priority ) {
			add_action( 'customize_save_after', $on_save, $priority );
			$customind->update_google_fonts_url( $manager );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$uuid = $manager->changeset_uuid();

		if ( $publish ) {
			delete_option( self::CHANGESET_OPTION );
		} else {
			update_option( self::CHANGESET_OPTION, $uuid, false );
		}

		return array(
			'status'        => $publish ? 'published' : 'draft',
			'changed'       => array_keys( $data ),
			'rejected'      => $rejected,
			'preview_url'   => $publish ? home_url( '/' ) : add_query_arg( 'customize_changeset_uuid', $uuid, home_url( '/' ) ),
			'customize_url' => $publish ? '' : self::customize_url( $uuid ),
			'message'       => $publish
				? __( 'The changes are live.', 'colormag' )
				: __( 'Saved as a preview. Nothing is live yet. The site owner can open customize_url to check it and press Publish.', 'colormag' ),
		);
	}

	/**
	 * Sanitize and validate one value with the setting's own callbacks.
	 *
	 * @since 4.3.0
	 *
	 * @param string $id    Setting ID.
	 * @param mixed  $value New value.
	 * @return mixed|WP_Error Clean value, or an error the AI can act on.
	 */
	private static function clean_value( $id, $value ) {
		$setting = self::manager()->get_setting( $id );

		if ( is_array( $setting->default ) !== is_array( $value ) ) {
			return new WP_Error(
				'colormag_ai_wrong_shape',
				is_array( $setting->default )
					? __( 'This setting needs an object in the same format as its current value.', 'colormag' )
					: __( 'This setting needs a single value, not an object.', 'colormag' )
			);
		}

		$clean = $setting->sanitize( $value );

		if ( null === $clean || is_wp_error( $clean ) ) {
			return is_wp_error( $clean ) ? $clean : new WP_Error( 'colormag_ai_invalid_value', __( 'This value is not allowed for this setting.', 'colormag' ) );
		}

		$validity = $setting->validate( $clean );

		return is_wp_error( $validity ) ? $validity : $clean;
	}

	/**
	 * Check a value against what its control allows. Many settings have no working sanitize callback, so the AI could save any text.
	 *
	 * @since 4.3.0
	 *
	 * @param array $row   Setting row from rows().
	 * @param mixed $value New value.
	 * @return true|WP_Error
	 */
	private static function check_value( $row, $value ) {
		$type = $row['type'];

		if ( ! in_array( $type, self::FREE_TEXT_TYPES, true ) && self::breaks_css( $value ) ) {
			return new WP_Error( 'colormag_ai_invalid_value', __( 'This value contains { } or ; which a style setting cannot hold.', 'colormag' ) );
		}

		if ( is_array( $value ) ) {
			return self::check_parts( $value );
		}

		if ( ! empty( $row['choices'] ) && '' !== $value && ! in_array( (string) $value, $row['choices'], true ) ) {
			return new WP_Error( 'colormag_ai_invalid_value', sprintf( /* translators: %s: list of allowed values. */ __( 'This value is not one of the allowed options: %s.', 'colormag' ), implode( ', ', $row['choices'] ) ) );
		}

		if ( in_array( $type, array( 'color', 'customind-color' ), true ) && '' !== $value && ! preg_match( self::COLOR_PATTERN, (string) $value ) ) {
			return new WP_Error( 'colormag_ai_invalid_value', __( 'This needs a colour such as #1d72b8, rgba(0, 0, 0, 0.5) or var(--cm-color-1).', 'colormag' ) );
		}

		if ( in_array( $type, self::TOGGLE_TYPES, true ) && ! in_array( $value, array( true, false, 1, 0, '1', '0', 'true', 'false', '' ), true ) ) {
			return new WP_Error( 'colormag_ai_invalid_value', __( 'This needs true or false.', 'colormag' ) );
		}

		if ( in_array( $row['id'], array( 'page_on_front', 'page_for_posts' ), true ) && absint( $value ) && 'page' !== get_post_type( absint( $value ) ) ) {
			return new WP_Error( 'colormag_ai_invalid_value', __( 'No page with that ID. Use the list pages ability.', 'colormag' ) );
		}

		if ( in_array( $row['id'], array( 'site_icon', 'custom_logo' ), true ) && absint( $value ) && ! wp_attachment_is_image( absint( $value ) ) ) {
			return new WP_Error( 'colormag_ai_invalid_value', __( 'No image with that ID in the media library.', 'colormag' ) );
		}

		return true;
	}

	/**
	 * Check every unit and size nested in an object value, such as typography.
	 *
	 * @since 4.3.0
	 *
	 * @param array $value Object value.
	 * @return true|WP_Error
	 */
	private static function check_parts( $value ) {
		foreach ( array( 'unit', 'units' ) as $key ) {
			if ( isset( $value[ $key ] ) && ( ! is_string( $value[ $key ] ) || ! in_array( $value[ $key ], self::UNITS, true ) ) ) {
				return new WP_Error( 'colormag_ai_invalid_value', sprintf( /* translators: %s: list of units. */ __( 'The unit must be one of: %s.', 'colormag' ), implode( ', ', array_filter( self::UNITS ) ) ) );
			}
		}

		foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
			if ( isset( $value[ $side ] ) && ! is_array( $value[ $side ] ) && '' !== $value[ $side ] && ! is_numeric( $value[ $side ] ) ) {
				return new WP_Error( 'colormag_ai_invalid_value', __( 'Each side must be a number.', 'colormag' ) );
			}
		}

		if ( isset( $value['size'] ) && '' !== $value['size'] && ! is_numeric( $value['size'] ) ) {
			return new WP_Error( 'colormag_ai_invalid_value', __( 'The size must be a number.', 'colormag' ) );
		}

		foreach ( $value as $item ) {
			if ( is_array( $item ) ) {
				$checked = self::check_parts( $item );

				if ( is_wp_error( $checked ) ) {
					return $checked;
				}
			}
		}

		return true;
	}

	/**
	 * Whether a value, or anything nested in it, holds characters that can end a CSS rule.
	 *
	 * @since 4.3.0
	 *
	 * @param mixed $value Value to look at.
	 * @return bool
	 */
	private static function breaks_css( $value ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $item ) {
				if ( self::breaks_css( $item ) ) {
					return true;
				}
			}

			return false;
		}

		return is_string( $value ) && ! preg_match( self::DATA_URI_PATTERN, $value ) && (bool) preg_match( '/[{};]/', $value );
	}

	/**
	 * Customizer link for the AI's unpublished changes, if there are any.
	 *
	 * @since 4.3.0
	 *
	 * @return string
	 */
	public static function pending_customize_url() {
		$uuid = self::pending_uuid();

		return $uuid ? self::customize_url( $uuid ) : '';
	}

	/**
	 * Offer Publish when the owner opens the AI's draft, which the Customizer would otherwise show as already saved.
	 *
	 * @since 4.3.0
	 */
	public static function preselect_publish() {
		global $wp_customize;

		if ( ! $wp_customize instanceof WP_Customize_Manager || $wp_customize->changeset_uuid() !== self::pending_uuid() ) {
			return;
		}

		wp_add_inline_script(
			'customize-controls',
			"wp.customize.bind( 'ready', function () { wp.customize.state( 'selectedChangesetStatus' ).set( 'publish' ); } );"
		);
	}

	/**
	 * Leave site settings in the AI changeset without an author, so they publish as the owner who presses Publish.
	 *
	 * @since 4.3.0
	 *
	 * @param array $data    Changeset data about to be stored.
	 * @param array $context Filter context, with the manager saving it.
	 * @return array
	 */
	public static function owner_publishes_site_settings( $data, $context ) {
		if ( null === self::$manager || $context['manager'] !== self::$manager ) {
			return $data;
		}

		foreach ( self::site_setting_ids() as $id ) {
			unset( $data[ get_stylesheet() . '::' . $id ]['user_id'], $data[ $id ]['user_id'] );
		}

		return $data;
	}

	/**
	 * IDs of the core site settings the AI may change, Additional CSS included.
	 *
	 * @since 4.3.0
	 *
	 * @return string[]
	 */
	private static function site_setting_ids() {
		return array_merge( self::SITE_SETTINGS, array( 'custom_css[' . get_stylesheet() . ']' ) );
	}

	/**
	 * Customizer link that opens a changeset.
	 *
	 * @since 4.3.0
	 *
	 * @param string $uuid Changeset UUID.
	 * @return string
	 */
	private static function customize_url( $uuid ) {
		return add_query_arg( 'changeset_uuid', $uuid, admin_url( 'customize.php' ) );
	}

	/**
	 * UUID of the AI changeset while it is still unpublished.
	 *
	 * @since 4.3.0
	 *
	 * @return string
	 */
	private static function pending_uuid() {
		$uuid = (string) get_option( self::CHANGESET_OPTION, '' );

		if ( ! function_exists( 'wp_is_uuid' ) || ! wp_is_uuid( $uuid ) ) {
			return '';
		}

		$posts = get_posts(
			array(
				'post_type'        => 'customize_changeset',
				'name'             => $uuid,
				'post_status'      => array( 'draft', 'auto-draft', 'pending', 'future' ),
				'numberposts'      => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => false,
			)
		);

		return empty( $posts ) ? '' : $uuid;
	}

	/**
	 * Customizer manager with every ColorMag setting registered.
	 *
	 * @since 4.3.0
	 *
	 * @return WP_Customize_Manager
	 */
	public static function manager() {
		if ( null !== self::$manager ) {
			return self::$manager;
		}

		if ( ! class_exists( 'WP_Customize_Manager' ) ) {
			require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';
		}

		$uuid = self::pending_uuid();

		// An explicit UUID keeps core from reusing the owner's own unsaved Customizer draft.
		self::$manager = new WP_Customize_Manager(
			array(
				'changeset_uuid'     => $uuid ? $uuid : wp_generate_uuid4(),
				'settings_previewed' => false,
			)
		);

		// Core controls must exist before the theme's customize_register callbacks, as in the real Customizer.
		remove_action( 'customize_register', array( self::$manager, 'register_controls' ) );
		self::$manager->register_controls();

		do_action( 'customize_register', self::$manager ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core hook; registers the theme's Customizer settings.

		// Only lets the AI save site settings into a changeset; publishing them still needs the owner.
		foreach ( self::site_setting_ids() as $id ) {
			$setting = self::$manager->get_setting( $id );

			if ( $setting ) {
				$setting->capability = 'edit_theme_options';
			}
		}

		return self::$manager;
	}

	/**
	 * Theme settings that have a Customizer control, keyed by setting ID.
	 *
	 * @since 4.3.0
	 *
	 * @return array
	 */
	private static function rows() {
		$manager = self::manager();
		$site    = self::site_setting_ids();
		$rows    = array();

		foreach ( $manager->controls() as $control ) {
			$setting = isset( $control->settings['default'] ) ? $control->settings['default'] : $control->setting;

			if (
				! $setting instanceof WP_Customize_Setting ||
				preg_match( '/api_?key|secret|token|password/i', $setting->id ) ||
				( 'theme_mod' !== $setting->type && ! in_array( $setting->id, $site, true ) ) ||
				isset( $rows[ $setting->id ] ) ||
				in_array( $control->type, self::DECORATIVE_TYPES, true )
			) {
				continue;
			}

			$section = $manager->get_section( $control->section );
			$label   = $control->label ? $control->label : ( isset( $control->title ) ? $control->title : '' );

			$rows[ $setting->id ] = array(
				'id'            => $setting->id,
				'label'         => wp_strip_all_tags( (string) $label ),
				'type'          => $control->type,
				'section'       => (string) $control->section,
				'section_title' => $section ? wp_strip_all_tags( (string) $section->title ) : '',
				'value'         => $setting->value(),
				'default'       => $setting->default,
				'choices'       => isset( $control->choices ) && is_array( $control->choices ) ? array_map( 'strval', array_keys( $control->choices ) ) : array(),
			);
		}

		return $rows;
	}
}
