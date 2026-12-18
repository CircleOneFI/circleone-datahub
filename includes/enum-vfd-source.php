<?php

/**
 * Where a kohde comes from. Stored as the string value in the `vfd_source`
 * field so it can be queried (meta_query, Query Loop, REST).
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

enum Vfd_Source: string {

	case Datahub = 'datahub';
	case Manual  = 'manual';

	public function label(): string {
		return match ( $this ) {
			self::Datahub => __( 'DataHub', 'circleone-datahub' ),
			self::Manual  => __( 'Käsin lisätty', 'circleone-datahub' ),
		};
	}

	/** Source of a post; a post without a value is a käsin lisätty kohde. */
	public static function of_post( int $post_id ): self {
		return self::tryFrom( (string) get_post_meta( $post_id, Vfd_Fields::SOURCE, true ) ) ?? self::Manual;
	}
}
