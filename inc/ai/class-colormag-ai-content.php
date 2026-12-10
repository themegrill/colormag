<?php
/**
 * AI Assistant: pages and posts abilities.
 *
 * @package ColorMag
 * @since   4.3.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lets AI apps read pages and posts and write drafts. Nothing is published or deleted.
 *
 * @since 4.3.0
 */
class ColorMag_AI_Content {

	/**
	 * Post types the AI may work with.
	 *
	 * @var string[]
	 */
	const POST_TYPES = array( 'post', 'page' );

	/**
	 * Statuses the AI may still edit.
	 *
	 * @var string[]
	 */
	const EDITABLE_STATUSES = array( 'draft', 'pending', 'auto-draft' );

	/**
	 * Register the pages and posts abilities.
	 *
	 * @since 4.3.0
	 *
	 * @param bool $can_change Whether the draft abilities are allowed too.
	 */
	public static function register( $can_change ) {
		$type = array(
			'type'        => 'string',
			'enum'        => self::POST_TYPES,
			'default'     => 'post',
			'description' => __( 'post or page.', 'colormag' ),
		);
		$id   = array(
			'type'    => 'integer',
			'minimum' => 1,
		);

		wp_register_ability(
			'colormag/list-content',
			array(
				'label'               => __( 'List pages or posts', 'colormag' ),
				'description'         => __( 'Lists posts or pages with their ID, title, status, dates and links. Can search by words and filter by status.', 'colormag' ),
				'category'            => ColorMag_AI_Assistant::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'default'              => array(),
					'additionalProperties' => false,
					'properties'           => array(
						'post_type' => $type,
						'search'    => array( 'type' => 'string' ),
						'status'    => array(
							'type'    => 'string',
							'enum'    => array( 'any', 'publish', 'draft', 'pending', 'future' ),
							'default' => 'any',
						),
						'page'      => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'list_content' ),
				'permission_callback' => array( __CLASS__, 'can_read' ),
				'meta'                => ColorMag_AI_Assistant::ability_meta( true ),
			)
		);

		wp_register_ability(
			'colormag/get-content',
			array(
				'label'               => __( 'Get a page or post', 'colormag' ),
				'description'         => __( 'Returns one post or page with its title, status, excerpt and full content (block markup).', 'colormag' ),
				'category'            => ColorMag_AI_Assistant::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'id' ),
					'additionalProperties' => false,
					'properties'           => array( 'id' => $id ),
				),
				'execute_callback'    => array( __CLASS__, 'get_content' ),
				'permission_callback' => array( __CLASS__, 'can_read_item' ),
				'meta'                => ColorMag_AI_Assistant::ability_meta( true ),
			)
		);

		if ( ! $can_change ) {
			return;
		}

		$fields = array(
			'title'   => array( 'type' => 'string' ),
			'content' => array(
				'type'        => 'string',
				'description' => __( 'Block markup or HTML.', 'colormag' ),
			),
			'excerpt' => array( 'type' => 'string' ),
		);

		wp_register_ability(
			'colormag/create-draft',
			array(
				'label'               => __( 'Create a draft page or post', 'colormag' ),
				'description'         => __( 'Creates a new post or page. It is always saved as a draft for the site owner to review and publish.', 'colormag' ),
				'category'            => ColorMag_AI_Assistant::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'title' ),
					'additionalProperties' => false,
					'properties'           => array_merge( array( 'post_type' => $type ), $fields ),
				),
				'execute_callback'    => array( __CLASS__, 'create_draft' ),
				'permission_callback' => array( __CLASS__, 'can_create' ),
				'meta'                => ColorMag_AI_Assistant::ability_meta( false ),
			)
		);

		wp_register_ability(
			'colormag/update-draft',
			array(
				'label'               => __( 'Update a draft page or post', 'colormag' ),
				'description'         => __( 'Changes the title, content or excerpt of a post or page that is not published yet. Published items cannot be changed: create a new draft instead. Earlier versions stay in the revisions.', 'colormag' ),
				'category'            => ColorMag_AI_Assistant::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'required'             => array( 'id' ),
					'additionalProperties' => false,
					'properties'           => array_merge( array( 'id' => $id ), $fields ),
				),
				'execute_callback'    => array( __CLASS__, 'update_draft' ),
				'permission_callback' => array( __CLASS__, 'can_edit_item' ),
				'meta'                => ColorMag_AI_Assistant::ability_meta( false ),
			)
		);
	}

	/**
	 * Whether the current user may list content through AI.
	 *
	 * @since 4.3.0
	 *
	 * @return bool
	 */
	public static function can_read() {
		return ( current_user_can( 'edit_posts' ) || ColorMag_AI_Connect::is_ai_user( get_current_user_id() ) ) && 'off' !== ColorMag_AI_Assistant::access( 'content' );
	}

	/**
	 * Whether the current user may read one item through AI.
	 *
	 * @since 4.3.0
	 *
	 * @return bool
	 */
	public static function can_read_item() {
		return self::can_read();
	}

	/**
	 * Whether the current user may create a draft through AI.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Ability input.
	 * @return bool
	 */
	public static function can_create( $input = array() ) {
		$object = get_post_type_object( self::post_type( $input ) );

		return $object && current_user_can( $object->cap->edit_posts ) && 'change' === ColorMag_AI_Assistant::access( 'content' );
	}

	/**
	 * Whether the current user may edit one item through AI.
	 *
	 * @since 4.3.0
	 *
	 * @return bool
	 */
	public static function can_edit_item() {
		return current_user_can( 'edit_posts' ) && 'change' === ColorMag_AI_Assistant::access( 'content' );
	}

	/**
	 * List posts or pages.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Ability input.
	 * @return array
	 */
	public static function list_content( $input = array() ) {
		$status = isset( $input['status'] ) ? sanitize_key( $input['status'] ) : 'any';
		$query  = new WP_Query(
			array(
				'post_type'      => self::post_type( $input ),
				'post_status'    => 'any' === $status ? array( 'publish', 'draft', 'pending', 'future' ) : $status,
				's'              => isset( $input['search'] ) ? sanitize_text_field( $input['search'] ) : '',
				'posts_per_page' => 20,
				'paged'          => isset( $input['page'] ) ? max( 1, absint( $input['page'] ) ) : 1,
				'perm'           => current_user_can( 'edit_posts' ) ? 'editable' : 'readable',
			)
		);

		return array(
			'items' => array_map( array( __CLASS__, 'summary' ), $query->posts ),
			'total' => (int) $query->found_posts,
			'pages' => (int) $query->max_num_pages,
		);
	}

	/**
	 * Get one post or page.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function get_content( $input = array() ) {
		$post = self::find( $input );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		$allowed = self::allowed( $post, true );

		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		return array_merge(
			self::summary( $post ),
			array(
				'excerpt' => $post->post_excerpt,
				'content' => $post->post_content,
			)
		);
	}

	/**
	 * Create a draft.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function create_draft( $input = array() ) {
		$post_id = wp_insert_post(
			wp_slash(
				array_merge(
					self::fields( $input ),
					array(
						'post_type'   => self::post_type( $input ),
						'post_status' => 'draft',
						'post_author' => get_current_user_id(),
					)
				)
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		return self::summary( get_post( $post_id ) );
	}

	/**
	 * Update a draft. Revisions keep the earlier text.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public static function update_draft( $input = array() ) {
		$post = self::find( $input );

		if ( is_wp_error( $post ) ) {
			return $post;
		}

		if ( 'publish' === $post->post_status ) {
			return new WP_Error( 'colormag_ai_not_draft', __( 'This item is already published, so it cannot be changed. Create a new draft instead.', 'colormag' ) );
		}

		if ( 'future' === $post->post_status ) {
			return new WP_Error( 'colormag_ai_not_draft', __( 'This item is scheduled, so it cannot be changed. Create a new draft instead.', 'colormag' ) );
		}

		$allowed = self::allowed( $post, false );

		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		if ( ! in_array( $post->post_status, self::EDITABLE_STATUSES, true ) ) {
			return new WP_Error( 'colormag_ai_not_draft', __( 'This item is already published, so it cannot be changed. Create a new draft instead.', 'colormag' ) );
		}

		$fields = self::fields( $input );

		if ( empty( $fields ) ) {
			return new WP_Error( 'colormag_ai_nothing_to_change', __( 'Give a new title, content or excerpt.', 'colormag' ) );
		}

		$result = wp_update_post( wp_slash( array_merge( $fields, array( 'ID' => $post->ID ) ) ), true );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return self::summary( get_post( $post->ID ) );
	}

	/**
	 * Requested post type, limited to posts and pages.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Ability input.
	 * @return string
	 */
	private static function post_type( $input ) {
		$type = isset( $input['post_type'] ) ? sanitize_key( $input['post_type'] ) : 'post';

		return in_array( $type, self::POST_TYPES, true ) ? $type : 'post';
	}

	/**
	 * Title, content and excerpt from the input, mapped to post fields.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Ability input.
	 * @return array
	 */
	private static function fields( $input ) {
		$map    = array(
			'title'   => 'post_title',
			'content' => 'post_content',
			'excerpt' => 'post_excerpt',
		);
		$fields = array();

		foreach ( $map as $key => $field ) {
			if ( isset( $input[ $key ] ) && is_string( $input[ $key ] ) ) {
				$fields[ $field ] = 'post_title' === $field ? sanitize_text_field( $input[ $key ] ) : $input[ $key ];
			}
		}

		return $fields;
	}

	/**
	 * Whether the AI user may read or edit one item, with a reason it can act on when not.
	 *
	 * @since 4.3.0
	 *
	 * @param WP_Post $post Post object.
	 * @param bool    $read Whether the item is only being read.
	 * @return true|WP_Error
	 */
	private static function allowed( $post, $read ) {
		if ( '' !== $post->post_password && ! current_user_can( 'edit_post', $post->ID ) ) {
			return new WP_Error( 'colormag_ai_forbidden', __( 'This post is password protected, so it cannot be opened here.', 'colormag' ) );
		}

		if ( $read && 'private' !== $post->post_status && ColorMag_AI_Connect::is_ai_user( get_current_user_id() ) ) {
			return true;
		}

		$cap = $read && 'publish' === $post->post_status ? 'read_post' : 'edit_post';

		if ( current_user_can( $cap, $post->ID ) ) {
			return true;
		}

		if ( 'future' === $post->post_status ) {
			return new WP_Error( 'colormag_ai_forbidden', __( 'This item is scheduled, so it cannot be opened here until it is published.', 'colormag' ) );
		}

		return new WP_Error( 'colormag_ai_forbidden', __( 'You are not allowed to use this item. Private posts and posts you cannot edit are off limits.', 'colormag' ) );
	}

	/**
	 * Post or page from the input ID.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Ability input.
	 * @return WP_Post|WP_Error
	 */
	private static function find( $input ) {
		$post = get_post( isset( $input['id'] ) ? absint( $input['id'] ) : 0 );

		if ( ! $post || ! in_array( $post->post_type, self::POST_TYPES, true ) || 'trash' === $post->post_status ) {
			return new WP_Error( 'colormag_ai_not_found', __( 'No post or page with that ID.', 'colormag' ) );
		}

		return $post;
	}

	/**
	 * Short description of a post or page.
	 *
	 * @since 4.3.0
	 *
	 * @param WP_Post $post Post object.
	 * @return array
	 */
	private static function summary( $post ) {
		return array(
			'id'        => $post->ID,
			'type'      => $post->post_type,
			'title'     => get_the_title( $post ),
			'status'    => $post->post_status,
			'date'      => $post->post_date,
			'modified'  => $post->post_modified,
			'link'      => get_permalink( $post ),
			'edit_link' => get_edit_post_link( $post->ID, 'raw' ),
		);
	}
}
