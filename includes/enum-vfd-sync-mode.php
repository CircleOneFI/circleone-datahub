<?php

/**
 * How a sync run selects products: täysi synkronointi fetches everything and
 * finds poistuneet kohteet, muutossynkronointi only what changed since the
 * last successful run.
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

enum Vfd_Sync_Mode: string {

	case Full        = 'full';
	case Incremental = 'incremental';

	public function label(): string {
		return match ( $this ) {
			self::Full        => __( 'Täysi synkronointi', 'circleone-datahub' ),
			self::Incremental => __( 'Muutossynkronointi', 'circleone-datahub' ),
		};
	}
}
