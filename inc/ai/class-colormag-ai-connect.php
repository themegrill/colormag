<?php
/**
 * AI Assistant: the AI user and its application passwords.
 *
 * @package ColorMag
 * @since   4.3.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates a limited user for AI apps and manages its connections.
 *
 * @since 4.3.0
 */
class ColorMag_AI_Connect {

	/**
	 * User meta that marks the AI user.
	 *
	 * @var string
	 */
	const USER_META = 'colormag_ai_user';

	/**
	 * Login of the AI user.
	 *
	 * @var string
	 */
	const LOGIN = 'colormag-ai';

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	const REST_NAMESPACE = 'colormag/v1';

	/**
	 * Hook everything up.
	 *
	 * @since 4.3.0
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'update_option_' . ColorMag_AI_Assistant::OPTION, array( __CLASS__, 'ensure_user' ), 20, 0 );
		add_action( 'add_option_' . ColorMag_AI_Assistant::OPTION, array( __CLASS__, 'ensure_user' ), 20, 0 );
		add_action( 'update_option_' . ColorMag_AI_Assistant::OPTION, array( __CLASS__, 'revoke_when_off' ), 10, 2 );
		add_action( 'switch_theme', array( __CLASS__, 'revoke_on_theme_switch' ), 10, 2 );
		add_filter( 'user_has_cap', array( __CLASS__, 'limit_caps' ), 10, 4 );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'limit_rest' ), 10, 3 );
		add_filter( 'wp_authenticate_application_password_errors', array( __CLASS__, 'rest_only' ), 10, 2 );
	}

	/**
	 * Rights the AI user needs for what the owner allowed. No publishing, deleting or admin rights.
	 *
	 * @since 4.3.0
	 *
	 * @return array Capability => true.
	 */
	public static function role_caps() {
		$caps = array( 'read' => true );

		if ( 'change' === ColorMag_AI_Assistant::access( 'theme_settings' ) ) {
			$caps['edit_theme_options'] = true;
		}

		if ( 'change' === ColorMag_AI_Assistant::access( 'content' ) ) {
			$caps['edit_posts']        = true;
			$caps['edit_pages']        = true;
			$caps['edit_others_posts'] = true;
			$caps['edit_others_pages'] = true;
		}

		return $caps;
	}

	/**
	 * Give the AI user only the rights the settings allow, whatever role it has.
	 *
	 * @since 4.3.0
	 *
	 * @param bool[]  $allcaps All capabilities of the user.
	 * @param array   $caps    Required primitive capabilities.
	 * @param array   $args    Requested capability and its arguments.
	 * @param WP_User $user    User being checked.
	 * @return bool[]
	 */
	public static function limit_caps( $allcaps, $caps, $args, $user ) {
		return $user instanceof WP_User && self::is_ai_user( $user->ID ) ? self::role_caps() : $allcaps;
	}

	/**
	 * Whether a user is the AI user.
	 *
	 * @since 4.3.0
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function is_ai_user( $user_id ) {
		$user = $user_id ? get_userdata( $user_id ) : false;

		return $user && (bool) get_user_meta( $user->ID, self::USER_META, true );
	}

	/**
	 * Keep the AI user to the MCP routes, so its password cannot use WordPress's own REST API.
	 *
	 * @since 4.3.0
	 *
	 * @param mixed           $result  Response so far.
	 * @param WP_REST_Server  $server  REST server.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function limit_rest( $result, $server, $request ) {
		if ( null !== $result || ! self::is_ai_user( get_current_user_id() ) || 0 === strpos( $request->get_route(), '/mcp/' ) ) {
			return $result;
		}

		return new WP_Error( 'colormag_ai_rest_limited', __( 'This login can only be used by an AI app through the MCP connection.', 'colormag' ), array( 'status' => 403 ) );
	}

	/**
	 * Refuse the AI user's password anywhere except the REST API, such as XML-RPC.
	 *
	 * @since 4.3.0
	 *
	 * @param WP_Error $error Errors so far.
	 * @param WP_User  $user  User the password belongs to.
	 * @return WP_Error
	 */
	public static function rest_only( $error, $user ) {
		if ( $user instanceof WP_User && self::is_ai_user( $user->ID ) && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			$error->add( 'colormag_ai_rest_only', __( 'This login only works for the MCP connection.', 'colormag' ) );
		}

		return $error;
	}

	/**
	 * Revoke every connection when the owner switches the AI Assistant off.
	 *
	 * @since 4.3.0
	 *
	 * @param mixed $old   Previous settings.
	 * @param mixed $value New settings.
	 */
	public static function revoke_when_off( $old, $value ) {
		if ( empty( ColorMag_AI_Assistant::sanitize( $value )['enabled'] ) ) {
			self::remove_connection();
		}
	}

	/**
	 * Revoke every connection when the site moves to a theme that does not have the AI Assistant.
	 *
	 * @since 4.3.0
	 *
	 * @param string   $new_name  New theme name.
	 * @param WP_Theme $new_theme New theme.
	 */
	public static function revoke_on_theme_switch( $new_name, $new_theme ) {
		if ( $new_theme instanceof WP_Theme && 0 !== strpos( $new_theme->get_template(), 'colormag' ) ) {
			self::remove_connection();
		}
	}

	/**
	 * Get the AI user, if one was made.
	 *
	 * @since 4.3.0
	 *
	 * @return WP_User|null
	 */
	public static function ai_user() {
		$users = get_users(
			array(
				'meta_key'   => self::USER_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'number'     => 1,
			)
		);

		return $users ? $users[0] : null;
	}

	/**
	 * Make the AI user as soon as the assistant is switched on, so it shows under Users before anything connects.
	 *
	 * @since 4.3.0
	 */
	public static function ensure_user() {
		if ( ! ColorMag_AI_Assistant::get_settings()['enabled'] || self::ai_user() ) {
			return;
		}

		self::create_user();
	}

	/**
	 * Make the AI user if needed, and a new application password for it.
	 *
	 * @since 4.3.0
	 *
	 * @param string $app_name Name of the AI app, used as the password name.
	 * @return array|WP_Error Login, password (shown once) and server address.
	 */
	public static function create_connection( $app_name ) {
		if ( ! function_exists( 'wp_is_application_passwords_available' ) || ! wp_is_application_passwords_available() ) {
			return new WP_Error( 'colormag_ai_app_passwords_off', __( 'Application passwords are turned off on this site. They need https, and a host or security plugin may also turn them off.', 'colormag' ), array( 'status' => 400 ) );
		}

		$user = self::ai_user();

		if ( ! $user ) {
			$user = self::create_user();

			if ( is_wp_error( $user ) ) {
				return $user;
			}
		}

		$app_name = substr( sanitize_text_field( $app_name ), 0, 60 );
		$created  = WP_Application_Passwords::create_new_application_password(
			$user->ID,
			array( 'name' => '' === $app_name ? __( 'AI app', 'colormag' ) : $app_name )
		);

		if ( is_wp_error( $created ) ) {
			return $created;
		}

		return array(
			'login'       => $user->user_login,
			'password'    => $created[0],
			'endpoint'    => rest_url( 'mcp/mcp-adapter-default-server' ),
			'connections' => self::connections(),
		);
	}

	/**
	 * Make the AI user. Its password is random and never shown, and its email can never receive mail.
	 *
	 * @since 4.3.0
	 *
	 * @return WP_User|WP_Error
	 */
	private static function create_user() {
		$login = self::LOGIN;
		$count = 1;

		while ( username_exists( $login ) ) {
			++$count;
			$login = self::LOGIN . '-' . $count;
		}

		$id = wp_insert_user(
			array(
				'user_login'           => $login,
				'user_pass'            => wp_generate_password( 64, true, true ),
				'user_email'           => $login . '@example.invalid',
				'display_name'         => __( 'ColorMag AI', 'colormag' ),
				'role'                 => 'subscriber',
				'show_admin_bar_front' => 'false',
			)
		);

		if ( is_wp_error( $id ) ) {
			return $id;
		}

		update_user_meta( $id, self::USER_META, '1' );

		return get_userdata( $id );
	}

	/**
	 * Application passwords of the AI user.
	 *
	 * @since 4.3.0
	 *
	 * @return array List of uuid, name, created and last_used.
	 */
	public static function connections() {
		$user = self::ai_user();

		if ( ! $user || ! class_exists( 'WP_Application_Passwords' ) ) {
			return array();
		}

		return array_values(
			array_map(
				function ( $item ) {
					return array(
						'uuid'      => $item['uuid'],
						'name'      => $item['name'],
						'created'   => (int) $item['created'],
						'last_used' => (int) $item['last_used'],
					);
				},
				WP_Application_Passwords::get_user_application_passwords( $user->ID )
			)
		);
	}

	/**
	 * Remove one application password, or all of them when no uuid is given.
	 *
	 * @since 4.3.0
	 *
	 * @param string $uuid Password uuid, or empty for all.
	 * @return array Remaining connections.
	 */
	public static function remove_connection( $uuid = '' ) {
		$user = self::ai_user();

		if ( $user && class_exists( 'WP_Application_Passwords' ) ) {
			if ( '' === $uuid ) {
				WP_Application_Passwords::delete_all_application_passwords( $user->ID );
			} else {
				WP_Application_Passwords::delete_application_password( $user->ID, $uuid );
			}
		}

		return self::connections();
	}

	/**
	 * Register the dashboard routes.
	 *
	 * @since 4.3.0
	 */
	public static function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/ai/connections',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'rest_list' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'rest_create' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
					'args'                => array(
						'app' => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'rest_delete' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
					'args'                => array(
						'uuid' => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
			)
		);
	}

	/**
	 * Only site admins may create users and passwords for AI apps.
	 *
	 * @since 4.3.0
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_options' ) && current_user_can( 'create_users' );
	}

	/**
	 * List connections.
	 *
	 * @since 4.3.0
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_list() {
		return rest_ensure_response( self::connections() );
	}

	/**
	 * Create a connection.
	 *
	 * @since 4.3.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_create( $request ) {
		return rest_ensure_response( self::create_connection( $request['app'] ) );
	}

	/**
	 * Remove one connection, or all.
	 *
	 * @since 4.3.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_delete( $request ) {
		return rest_ensure_response( self::remove_connection( $request['uuid'] ) );
	}
}

ColorMag_AI_Connect::init();
