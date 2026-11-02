<?php
/**
 * Registers the add-on's abilities through Taika's registrar.
 *
 * @package Jcore\TaikaAcf
 */

namespace Jcore\TaikaAcf;

use Jcore\Taika\Registrar;
use Jcore\Taika\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Declares get-fields, update-fields and publish-fields.
 *
 * Ability names and schemas are a public contract with the gateway: add
 * fields and bump the schema version, never rename or remove one.
 */
final class Abilities {

	/**
	 * Module slug, and the namespace of the ability IDs.
	 */
	public const MODULE = 'jcore-taika-acf';

	/**
	 * Registers the abilities. Hooked to `jcore_taika_register`.
	 *
	 * The module is always reported, so the gateway can tell the add-on is
	 * installed; its abilities only while ACF is active.
	 *
	 * @param Registrar $registrar Taika's registrar.
	 *
	 * @return void
	 */
	public static function register( Registrar $registrar ): void {
		$module = $registrar->module( self::MODULE, JCORE_TAIKA_ACF_VERSION );

		if ( ! Fields::acf_active() ) {
			return;
		}

		$module->ability(
			'get-fields',
			array(
				'label'               => __( 'Get custom fields', 'jcore-taika-acf' ),
				'description'         => __( 'Returns the custom fields of a post or page: each field with its type, whether it can be changed, its value and the format it takes, plus a version token for update-fields and publish-fields.', 'jcore-taika-acf' ),
				'input_schema'        => Schema::object( array( 'id' => Schema::id() ), array( 'id' ) ),
				'execute_callback'    => array( Fields::class, 'get_fields' ),
				'permission_callback' => array( Fields::class, 'can_edit' ),
			),
			Registrar::READ
		);

		$module->ability(
			'update-fields',
			array(
				'label'               => __( 'Update custom fields', 'jcore-taika-acf' ),
				'description'         => __( 'Changes custom fields on a post or page that is not live yet; only the given fields change. Refuses live posts: use publish-fields for those.', 'jcore-taika-acf' ),
				'input_schema'        => self::write_schema(),
				'execute_callback'    => array( Fields::class, 'update_fields' ),
				'permission_callback' => array( Fields::class, 'can_edit' ),
			),
			Registrar::WRITE
		);

		$module->ability(
			'publish-fields',
			array(
				'label'               => __( 'Publish custom fields', 'jcore-taika-acf' ),
				'description'         => __( 'Changes custom fields on a post or page that is already live, so visitors see the change. Confirm with the user before calling.', 'jcore-taika-acf' ),
				'input_schema'        => self::write_schema(),
				'execute_callback'    => array( Fields::class, 'publish_fields' ),
				'permission_callback' => array( Fields::class, 'can_publish' ),
			),
			Registrar::DESTRUCTIVE
		);
	}

	/**
	 * Input schema shared by the two writing abilities.
	 *
	 * @return array<string, mixed>
	 */
	private static function write_schema(): array {
		return Schema::object(
			array(
				'id'               => Schema::id(),
				'expected_version' => array(
					'type'        => 'string',
					'description' => __( 'The version value from get-fields. The write is refused if the post or its fields changed since.', 'jcore-taika-acf' ),
				),
				'fields'           => array(
					'type'                 => 'object',
					'minProperties'        => 1,
					'additionalProperties' => true,
					'description'          => __( 'Field name => new value, in the value_format get-fields gives for that field.', 'jcore-taika-acf' ),
				),
			),
			array( 'id', 'expected_version', 'fields' )
		);
	}
}
