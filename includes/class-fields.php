<?php
/**
 * Reading, describing and writing ACF fields on behalf of Taika.
 *
 * @package Jcore\TaikaAcf
 */

namespace Jcore\TaikaAcf;

use Jcore\Taika\Abilities\Posts;
use Jcore\Taika\Write_Guard;
use WP_Error;
use WP_Post;
use WP_Post_Type;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Execute and permission callbacks for the field abilities, and the field
 * details added to describe-site.
 *
 * Only field types with a plain value are writable: text, choices, numbers,
 * dates, booleans, links and IDs of attachments or posts. Repeaters, groups,
 * flexible content and the like are listed as read-only, so the assistant
 * knows they exist but cannot break their structure.
 */
final class Fields {

	/**
	 * Writable field types and the value each takes, as told to the assistant.
	 */
	private const WRITABLE = array(
		'text'             => 'string',
		'textarea'         => 'string',
		'wysiwyg'          => 'HTML string',
		'email'            => 'email address',
		'url'              => 'URL',
		'number'           => 'number',
		'range'            => 'number',
		'select'           => 'one of choices',
		'radio'            => 'one of choices',
		'button_group'     => 'one of choices',
		'checkbox'         => 'array of choices',
		'true_false'       => 'boolean',
		'date_picker'      => 'date as YYYYMMDD',
		'date_time_picker' => 'date and time as YYYY-MM-DD HH:MM:SS',
		'time_picker'      => 'time as HH:MM:SS',
		'color_picker'     => 'colour as #rrggbb',
		'image'            => 'attachment ID from upload-media, 0 for none',
		'file'             => 'attachment ID from upload-media, 0 for none',
		'gallery'          => 'array of attachment IDs',
		'post_object'      => 'post ID',
		'relationship'     => 'array of post IDs',
		'link'             => 'object with url, and optional title and target',
	);

	/**
	 * Statuses whose content visitors can already see, or will at a set time.
	 */
	private const LIVE_STATUSES = array( 'publish', 'future', 'private' );

	/**
	 * Whether ACF (free or Pro) is active.
	 *
	 * @return bool
	 */
	public static function acf_active(): bool {
		return function_exists( 'acf_get_field_groups' ) && function_exists( 'acf_get_fields' );
	}

	/**
	 * Adds a post type's ACF fields to its describe-site entry.
	 *
	 * @param mixed        $description Post type description.
	 * @param WP_Post_Type $type        Post type.
	 *
	 * @return mixed
	 */
	public static function describe_type( mixed $description, WP_Post_Type $type ): mixed {
		if ( ! is_array( $description ) || ! self::acf_active() ) {
			return $description;
		}

		$description['fields'] = array_map(
			array( self::class, 'describe_field' ),
			self::fields_for( array( 'post_type' => $type->name ) )
		);

		return $description;
	}

	/**
	 * Permission for get-fields and update-fields: may the user edit the post?
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return bool
	 */
	public static function can_edit( mixed $input = null ): bool {
		$post = self::find( $input );

		return null !== $post && current_user_can( 'edit_post', $post->ID );
	}

	/**
	 * Permission for publish-fields: may the user edit and publish the post?
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return bool
	 */
	public static function can_publish( mixed $input = null ): bool {
		$post = self::find( $input );
		if ( null === $post || ! current_user_can( 'edit_post', $post->ID ) ) {
			return false;
		}

		$type = get_post_type_object( $post->post_type );

		return null !== $type && current_user_can( $type->cap->publish_posts );
	}

	/**
	 * Returns the post's fields, their values and a version token.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public static function get_fields( mixed $input = null ): array|WP_Error {
		$post = self::find( $input );

		return null === $post ? self::not_found() : self::read( $post );
	}

	/**
	 * Changes fields on a post that is not live yet.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public static function update_fields( mixed $input = null ): array|WP_Error {
		$post = self::find( $input );
		if ( null === $post ) {
			return self::not_found();
		}

		if ( in_array( $post->post_status, self::LIVE_STATUSES, true ) ) {
			return new WP_Error(
				'jcore_taika_post_is_live',
				__( 'This post is live. Use publish-fields to change its fields, after confirming with the user.', 'jcore-taika-acf' ),
				array( 'status' => 409 )
			);
		}

		return self::write( $post, (array) $input );
	}

	/**
	 * Changes fields on a post that is already live.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public static function publish_fields( mixed $input = null ): array|WP_Error {
		$post = self::find( $input );
		if ( null === $post ) {
			return self::not_found();
		}

		if ( ! in_array( $post->post_status, self::LIVE_STATUSES, true ) ) {
			return new WP_Error(
				'jcore_taika_post_not_live',
				__( 'This post is not live yet. Use update-fields to change its fields.', 'jcore-taika-acf' ),
				array( 'status' => 409 )
			);
		}

		return self::write( $post, (array) $input );
	}

	/**
	 * Validates and saves the given fields, then returns the post's fields.
	 *
	 * @param WP_Post              $post  Post.
	 * @param array<string, mixed> $input Ability input.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	private static function write( WP_Post $post, array $input ): array|WP_Error {
		$lock = Write_Guard::check_lock( $post );
		if ( null !== $lock ) {
			return $lock;
		}

		$current = self::read( $post );
		if ( ! isset( $input['expected_version'] ) || ! is_string( $input['expected_version'] ) || ! hash_equals( $current['version'], $input['expected_version'] ) ) {
			return new WP_Error(
				'jcore_taika_post_changed',
				__( 'The post or its fields changed after they were read. Fetch them again with get-fields, reapply the changes and retry.', 'jcore-taika-acf' ),
				array( 'status' => 409 )
			);
		}

		$changes = isset( $input['fields'] ) && is_array( $input['fields'] ) ? $input['fields'] : array();
		if ( array() === $changes ) {
			return new WP_Error(
				'jcore_taika_no_fields',
				__( 'Give at least one field to change.', 'jcore-taika-acf' ),
				array( 'status' => 400 )
			);
		}

		$fields = array();
		foreach ( self::fields_for( array( 'post_id' => $post->ID ) ) as $field ) {
			$fields[ $field['name'] ] = $field;
		}

		$values = array();
		foreach ( $changes as $name => $value ) {
			$field = $fields[ $name ] ?? null;
			if ( null === $field ) {
				return new WP_Error(
					'jcore_taika_unknown_field',
					/* translators: %s: field name. */
					sprintf( __( 'This post has no field named %s. get-fields lists the fields it has.', 'jcore-taika-acf' ), $name ),
					array( 'status' => 400 )
				);
			}

			$normalized = self::normalize( $field, $value );
			if ( is_wp_error( $normalized ) ) {
				return $normalized;
			}
			$values[ $field['key'] ] = $normalized;
		}

		foreach ( $values as $key => $value ) {
			update_field( $key, $value, $post->ID );
		}

		// Bumps the modified time, so the post's own version changes too and a
		// stale update-post from someone else is refused.
		wp_update_post( array( 'ID' => $post->ID ) );
		Write_Guard::mark( $post->ID );

		clean_post_cache( $post->ID );
		$updated = get_post( $post->ID );

		return $updated instanceof WP_Post ? self::read( $updated ) : self::not_found();
	}

	/**
	 * The post's fields with their values, and a token covering both the post
	 * and its field values.
	 *
	 * @param WP_Post $post Post.
	 *
	 * @return array<string, mixed>
	 */
	private static function read( WP_Post $post ): array {
		$fields = array();
		$values = array();

		foreach ( self::fields_for( array( 'post_id' => $post->ID ) ) as $field ) {
			$description = self::describe_field( $field );
			if ( $description['writable'] ) {
				$description['value']     = self::value( $field, $post->ID );
				$values[ $field['name'] ] = $description['value'];
			}
			$fields[] = $description;
		}

		return array(
			'id'      => $post->ID,
			'type'    => $post->post_type,
			'status'  => $post->post_status,
			'version' => substr( hash( 'sha256', Write_Guard::version( $post ) . (string) wp_json_encode( $values ) ), 0, 16 ),
			'fields'  => $fields,
		);
	}

	/**
	 * What the assistant needs to know to fill in a field.
	 *
	 * @param array<string, mixed> $field ACF field.
	 *
	 * @return array<string, mixed>
	 */
	private static function describe_field( array $field ): array {
		$type        = (string) $field['type'];
		$description = array(
			'name'     => (string) $field['name'],
			'label'    => (string) ( $field['label'] ?? '' ),
			'type'     => $type,
			'required' => ! empty( $field['required'] ),
			'writable' => isset( self::WRITABLE[ $type ] ),
		);

		if ( isset( self::WRITABLE[ $type ] ) ) {
			$description['value_format'] = self::format( $field );
		}
		if ( ! empty( $field['instructions'] ) ) {
			$description['instructions'] = wp_strip_all_tags( (string) $field['instructions'] );
		}
		if ( ! empty( $field['choices'] ) && is_array( $field['choices'] ) ) {
			$description['choices'] = array_map( 'strval', $field['choices'] );
		}
		if ( in_array( $type, array( 'select', 'post_object' ), true ) ) {
			$description['multiple'] = ! empty( $field['multiple'] );
		}

		return $description;
	}

	/**
	 * The value a writable field takes, as told to the assistant.
	 *
	 * @param array<string, mixed> $field ACF field.
	 *
	 * @return string
	 */
	private static function format( array $field ): string {
		return match ( true ) {
			'select' === $field['type'] && ! empty( $field['multiple'] )      => 'array of choices',
			'post_object' === $field['type'] && ! empty( $field['multiple'] ) => 'array of post IDs',
			default                                                           => self::WRITABLE[ $field['type'] ] ?? '',
		};
	}

	/**
	 * A field's stored value, in the shape `normalize()` accepts back.
	 *
	 * @param array<string, mixed> $field   ACF field.
	 * @param int                  $post_id Post ID.
	 *
	 * @return mixed
	 */
	private static function value( array $field, int $post_id ): mixed {
		$value = get_field( $field['key'], $post_id, false );

		return match ( $field['type'] ) {
			'true_false'                            => (bool) $value,
			'image', 'file'                         => (int) $value,
			'gallery', 'relationship', 'checkbox'   => is_array( $value ) ? array_values( $value ) : array(),
			'number', 'range'                       => is_numeric( $value ) ? $value + 0 : null,
			'post_object'                           => ! empty( $field['multiple'] )
				? array_map( 'intval', is_array( $value ) ? $value : array() )
				: (int) $value,
			default                                 => $value,
		};
	}

	/**
	 * Checks a value for a field and puts it in the form ACF stores.
	 *
	 * @param array<string, mixed> $field ACF field.
	 * @param mixed                $value Value from the assistant.
	 *
	 * @return mixed|WP_Error
	 */
	private static function normalize( array $field, mixed $value ): mixed {
		$name = (string) $field['name'];
		$type = (string) $field['type'];

		if ( ! isset( self::WRITABLE[ $type ] ) ) {
			/* translators: 1: field name, 2: field type. */
			return self::invalid( sprintf( __( '%1$s is a %2$s field, which Taika cannot change.', 'jcore-taika-acf' ), $name, $type ) );
		}

		$wrong = self::invalid(
			/* translators: 1: field name, 2: the value format the field takes. */
			sprintf( __( '%1$s takes %2$s.', 'jcore-taika-acf' ), $name, self::format( $field ) )
		);

		switch ( $type ) {
			case 'text':
			case 'textarea':
				return is_string( $value ) ? sanitize_textarea_field( $value ) : $wrong;

			case 'wysiwyg':
				if ( ! is_string( $value ) ) {
					return $wrong;
				}
				return current_user_can( 'unfiltered_html' ) ? $value : wp_kses_post( $value );

			case 'email':
				return is_string( $value ) && ( '' === $value || is_email( $value ) ) ? sanitize_email( $value ) : $wrong;

			case 'url':
				return is_string( $value ) && ( '' === $value || wp_http_validate_url( $value ) ) ? esc_url_raw( $value ) : $wrong;

			case 'number':
			case 'range':
				if ( ! is_numeric( $value ) ) {
					return $wrong;
				}
				$number = $value + 0;
				if ( ( isset( $field['min'] ) && '' !== $field['min'] && $number < $field['min'] ) || ( isset( $field['max'] ) && '' !== $field['max'] && $number > $field['max'] ) ) {
					return $wrong;
				}
				return $number;

			case 'true_false':
				return is_bool( $value ) ? (int) $value : $wrong;

			case 'select':
				if ( ! empty( $field['multiple'] ) ) {
					return self::choices( $field, $value ) ?? $wrong;
				}
				return self::choice( $field, $value ) ?? $wrong;

			case 'radio':
			case 'button_group':
				return self::choice( $field, $value ) ?? $wrong;

			case 'checkbox':
				return self::choices( $field, $value ) ?? $wrong;

			case 'date_picker':
				return is_string( $value ) && self::is_date( $value, 'Ymd' ) ? $value : $wrong;

			case 'date_time_picker':
				return is_string( $value ) && self::is_date( $value, 'Y-m-d H:i:s' ) ? $value : $wrong;

			case 'time_picker':
				return is_string( $value ) && self::is_date( $value, 'H:i:s' ) ? $value : $wrong;

			case 'color_picker':
				return is_string( $value ) && ( '' === $value || null !== sanitize_hex_color( $value ) ) ? $value : $wrong;

			case 'image':
			case 'file':
				$id = self::integer( $value );
				return null !== $id && ( 0 === $id || self::is_attachment( $id ) ) ? $id : $wrong;

			case 'gallery':
				$ids = self::integers( $value );
				return null !== $ids && array() === array_filter( $ids, static fn( int $id ): bool => ! self::is_attachment( $id ) ) ? $ids : $wrong;

			case 'post_object':
				if ( ! empty( $field['multiple'] ) ) {
					$ids = self::integers( $value );
					return null !== $ids && self::are_readable_posts( $ids ) ? $ids : $wrong;
				}
				$id = self::integer( $value );
				return null !== $id && ( 0 === $id || self::are_readable_posts( array( $id ) ) ) ? $id : $wrong;

			case 'relationship':
				$ids = self::integers( $value );
				return null !== $ids && self::are_readable_posts( $ids ) ? $ids : $wrong;

			case 'link':
				if ( ! is_array( $value ) || ! isset( $value['url'] ) || ! is_string( $value['url'] ) || false === wp_http_validate_url( $value['url'] ) ) {
					return $wrong;
				}
				return array(
					'url'    => esc_url_raw( $value['url'] ),
					'title'  => isset( $value['title'] ) && is_string( $value['title'] ) ? sanitize_text_field( $value['title'] ) : '',
					'target' => isset( $value['target'] ) && '_blank' === $value['target'] ? '_blank' : '',
				);
		}

		return $wrong;
	}

	/**
	 * The value if it is one of the field's choices.
	 *
	 * @param array<string, mixed> $field ACF field.
	 * @param mixed                $value Value.
	 *
	 * @return string|null
	 */
	private static function choice( array $field, mixed $value ): ?string {
		if ( ! is_string( $value ) && ! is_int( $value ) ) {
			return null;
		}
		$choices = is_array( $field['choices'] ?? null ) ? array_map( 'strval', array_keys( $field['choices'] ) ) : array();

		return in_array( (string) $value, $choices, true ) ? (string) $value : null;
	}

	/**
	 * The values if every one is one of the field's choices.
	 *
	 * @param array<string, mixed> $field ACF field.
	 * @param mixed                $value Value.
	 *
	 * @return string[]|null
	 */
	private static function choices( array $field, mixed $value ): ?array {
		if ( ! is_array( $value ) ) {
			return null;
		}
		$picked = array();
		foreach ( $value as $item ) {
			$choice = self::choice( $field, $item );
			if ( null === $choice ) {
				return null;
			}
			$picked[] = $choice;
		}

		return array_values( array_unique( $picked ) );
	}

	/**
	 * A non-negative whole number, also from its digits as a string.
	 *
	 * @param mixed $value Value.
	 *
	 * @return int|null
	 */
	private static function integer( mixed $value ): ?int {
		$id = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );

		return false === $id ? null : $id;
	}

	/**
	 * A list of positive whole numbers.
	 *
	 * @param mixed $value Value.
	 *
	 * @return int[]|null
	 */
	private static function integers( mixed $value ): ?array {
		if ( ! is_array( $value ) ) {
			return null;
		}
		$ids = array();
		foreach ( $value as $item ) {
			$id = self::integer( $item );
			if ( null === $id || 0 === $id ) {
				return null;
			}
			$ids[] = $id;
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Whether the ID is an attachment the user may see.
	 *
	 * @param int $id Attachment ID.
	 *
	 * @return bool
	 */
	private static function is_attachment( int $id ): bool {
		return 'attachment' === get_post_type( $id ) && current_user_can( 'read_post', $id );
	}

	/**
	 * Whether every ID is a post the user may see.
	 *
	 * @param int[] $ids Post IDs.
	 *
	 * @return bool
	 */
	private static function are_readable_posts( array $ids ): bool {
		foreach ( $ids as $id ) {
			if ( ! get_post( $id ) instanceof WP_Post || ! current_user_can( 'read_post', $id ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether the string is a date or time in exactly this format.
	 *
	 * @param string $value  Value.
	 * @param string $format PHP date format.
	 *
	 * @return bool
	 */
	private static function is_date( string $value, string $format ): bool {
		$date = \DateTimeImmutable::createFromFormat( '!' . $format, $value );

		return false !== $date && $date->format( $format ) === $value;
	}

	/**
	 * ACF fields of the groups matching the given location.
	 *
	 * @param array<string, mixed> $location `acf_get_field_groups()` filter, e.g. post_id or post_type.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function fields_for( array $location ): array {
		if ( ! self::acf_active() ) {
			return array();
		}

		$fields = array();
		foreach ( acf_get_field_groups( $location ) as $group ) {
			$group_fields = acf_get_fields( $group );
			foreach ( is_array( $group_fields ) ? $group_fields : array() as $field ) {
				if ( isset( $field['name'], $field['key'], $field['type'] ) && '' !== $field['name'] ) {
					$fields[] = $field;
				}
			}
		}

		return $fields;
	}

	/**
	 * Finds the post named by `id`, limited to the post types Taika works on.
	 *
	 * @param mixed $input Ability input.
	 *
	 * @return WP_Post|null
	 */
	private static function find( mixed $input ): ?WP_Post {
		if ( ! is_array( $input ) || ! isset( $input['id'] ) ) {
			return null;
		}

		// Read abilities are called with GET, so the ID can arrive as "42".
		$id = filter_var( $input['id'], FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		if ( false === $id ) {
			return null;
		}

		$post = get_post( $id );

		return $post instanceof WP_Post && in_array( $post->post_type, Posts::post_types(), true ) ? $post : null;
	}

	/**
	 * The error for a post that doesn't exist or isn't one Taika works on.
	 *
	 * @return WP_Error
	 */
	private static function not_found(): WP_Error {
		return new WP_Error(
			'jcore_taika_post_not_found',
			__( 'No post with that ID that you can edit here.', 'jcore-taika-acf' ),
			array( 'status' => 404 )
		);
	}

	/**
	 * A 400 error for a value the field doesn't take.
	 *
	 * @param string $message Translated message.
	 *
	 * @return WP_Error
	 */
	private static function invalid( string $message ): WP_Error {
		return new WP_Error( 'jcore_taika_invalid_field', $message, array( 'status' => 400 ) );
	}
}
