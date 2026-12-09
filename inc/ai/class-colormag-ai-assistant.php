<?php
/**
 * AI Assistant: settings and ability registration.
 *
 * @package ColorMag
 * @since   4.3.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the AI Assistant setting and the theme's abilities.
 *
 * @since 4.3.0
 */
class ColorMag_AI_Assistant {

	/**
	 * Option name.
	 *
	 * @var string
	 */
	const OPTION = 'colormag_ai_assistant';

	/**
	 * Ability category slug.
	 *
	 * @var string
	 */
	const CATEGORY = 'colormag';

	/**
	 * Hook everything up.
	 *
	 * @since 4.3.0
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_setting' ) );
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
		add_action( 'customize_controls_enqueue_scripts', array( 'ColorMag_AI_Theme_Settings', 'preselect_publish' ) );
		add_filter( 'customize_changeset_save_data', array( 'ColorMag_AI_Theme_Settings', 'owner_publishes_site_settings' ), 10, 2 );
		add_filter( 'debug_information', array( __CLASS__, 'debug_information' ) );
	}

	/**
	 * Default settings. Off until the site owner turns it on.
	 *
	 * @since 4.3.0
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'         => false,
			'theme_settings'  => 'change',
			'content'         => 'change',
			'ask_before_live' => true,
		);
	}

	/**
	 * Current settings merged over the defaults.
	 *
	 * @since 4.3.0
	 *
	 * @return array
	 */
	public static function get_settings() {
		return self::sanitize( get_option( self::OPTION, array() ) );
	}

	/**
	 * Access level for one area: off, read or change.
	 *
	 * @since 4.3.0
	 *
	 * @param string $area Either theme_settings or content.
	 * @return string
	 */
	public static function access( $area ) {
		$settings = self::get_settings();

		if ( ! $settings['enabled'] ) {
			return 'off';
		}

		return isset( $settings[ $area ] ) ? $settings[ $area ] : 'off';
	}

	/**
	 * Sanitize the stored settings.
	 *
	 * @since 4.3.0
	 *
	 * @param mixed $value Raw value.
	 * @return array
	 */
	public static function sanitize( $value ) {
		$value    = is_array( $value ) ? $value : array();
		$defaults = self::defaults();
		$levels   = array( 'off', 'read', 'change' );
		$clean    = array(
			'enabled'         => isset( $value['enabled'] ) ? (bool) $value['enabled'] : $defaults['enabled'],
			'ask_before_live' => isset( $value['ask_before_live'] ) ? (bool) $value['ask_before_live'] : $defaults['ask_before_live'],
		);

		foreach ( array( 'theme_settings', 'content' ) as $area ) {
			$clean[ $area ] = isset( $value[ $area ] ) && in_array( $value[ $area ], $levels, true ) ? $value[ $area ] : $defaults[ $area ];
		}

		return $clean;
	}

	/**
	 * Register the option so the dashboard can save it through the REST settings route.
	 *
	 * @since 4.3.0
	 */
	public static function register_setting() {
		$level = array(
			'type' => 'string',
			'enum' => array( 'off', 'read', 'change' ),
		);

		register_setting(
			'colormag',
			self::OPTION,
			array(
				'type'              => 'object',
				'default'           => self::defaults(),
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'show_in_rest'      => array(
					'schema' => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'enabled'         => array( 'type' => 'boolean' ),
							'theme_settings'  => $level,
							'content'         => $level,
							'ask_before_live' => array( 'type' => 'boolean' ),
						),
					),
				),
			)
		);
	}

	/**
	 * Register the ColorMag ability category.
	 *
	 * @since 4.3.0
	 */
	public static function register_category() {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'ColorMag theme', 'colormag' ),
				'description' => __( 'Read and change ColorMag theme settings, menus, widgets, pages and posts.', 'colormag' ),
			)
		);
	}

	/**
	 * Register the abilities each switch allows.
	 *
	 * @since 4.3.0
	 */
	public static function register_abilities() {
		$theme   = self::access( 'theme_settings' );
		$content = self::access( 'content' );

		if ( 'off' !== $theme ) {
			ColorMag_AI_Theme_Settings::register( 'change' === $theme );
			ColorMag_AI_Menus_Widgets::register( 'change' === $theme );
		}

		if ( 'off' !== $content ) {
			ColorMag_AI_Content::register( 'change' === $content );
		}
	}

	/**
	 * Shared ability arguments.
	 *
	 * @since 4.3.0
	 *
	 * @param bool $read_only Whether the ability only reads.
	 * @return array
	 */
	public static function ability_meta( $read_only ) {
		return array(
			'annotations'  => array(
				'readonly'    => $read_only,
				'destructive' => false,
				'idempotent'  => $read_only,
			),
			'public'       => true,
			'show_in_rest' => true,
			'mcp'          => array(
				'public' => true,
				'type'   => 'tool',
			),
		);
	}

	/**
	 * Show the AI Assistant, its user and its connections under Tools → Site Health → Info.
	 *
	 * @since 4.3.0
	 *
	 * @param array $info Site Health debug data.
	 * @return array
	 */
	public static function debug_information( $info ) {
		$settings = self::get_settings();
		$labels   = array(
			'off'    => __( 'Off', 'colormag' ),
			'read'   => __( 'Read', 'colormag' ),
			'change' => __( 'Read & write', 'colormag' ),
		);
		$user     = ColorMag_AI_Connect::ai_user();
		$apps     = array();

		foreach ( ColorMag_AI_Connect::connections() as $connection ) {
			$apps[] = $connection['name'];
		}

		$info['colormag-ai-assistant'] = array(
			'label'  => __( 'ColorMag AI Assistant', 'colormag' ),
			'fields' => array(
				'enabled'     => array(
					'label' => __( 'AI Assistant', 'colormag' ),
					'value' => $settings['enabled'] ? __( 'On', 'colormag' ) : __( 'Off', 'colormag' ),
				),
				'theme'       => array(
					'label' => __( 'Theme settings', 'colormag' ),
					'value' => $labels[ $settings['theme_settings'] ],
				),
				'content'     => array(
					'label' => __( 'Pages and posts', 'colormag' ),
					'value' => $labels[ $settings['content'] ],
				),
				'adapter'     => array(
					'label' => __( 'MCP Adapter plugin', 'colormag' ),
					'value' => function_exists( 'is_plugin_active' ) && is_plugin_active( 'mcp-adapter/mcp-adapter.php' ) ? __( 'Active', 'colormag' ) : __( 'Not active', 'colormag' ),
				),
				'user'        => array(
					'label' => __( 'AI user', 'colormag' ),
					'value' => $user ? $user->user_login : __( 'Not created yet', 'colormag' ),
				),
				'connections' => array(
					'label' => __( 'Connected apps', 'colormag' ),
					'value' => $apps ? implode( ', ', $apps ) : __( 'None', 'colormag' ),
				),
			),
		);

		return $info;
	}

	/**
	 * Data the dashboard needs for the AI Assistant screen and its site checks.
	 *
	 * @since 4.3.0
	 *
	 * @return array
	 */
	public static function dashboard_data() {
		return array(
			'settings'      => self::get_settings(),
			'abilitiesApi'  => function_exists( 'wp_register_ability' ),
			'wpVersion'     => get_bloginfo( 'version' ),
			'appPasswords'  => function_exists( 'wp_is_application_passwords_available' ) && wp_is_application_passwords_available(),
			'permalinks'    => '' !== (string) get_option( 'permalink_structure' ),
			'serverEnabled' => (bool) apply_filters( 'mcp_adapter_create_default_server', true ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Filter from the MCP Adapter plugin.
			'pendingChange' => ColorMag_AI_Theme_Settings::pending_customize_url(),
			'siteName'      => get_bloginfo( 'name' ),
			'serverName'    => sanitize_title( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ),
			'connections'   => ColorMag_AI_Connect::connections(),
			'urls'          => array(
				'adapterServer' => rest_url( 'mcp/mcp-adapter-default-server' ),
				'permalinks'    => admin_url( 'options-permalink.php' ),
			),
		);
	}
}

ColorMag_AI_Assistant::init();
