<?php

/**
 * Steps of a sync run, in order. The state option keeps the step as its
 * string value so a run survives between cron ticks.
 *
 *   products  fetch pages of selected products and upsert them
 *   images    download new images of the products this run wrote
 *   translate konekäännös of missing language versions
 *   cleanup   täysi synkronointi only: mark poistuneet kohteet
 *
 * @package CircleOneDatahub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

enum Vfd_Sync_Step: string {

	case Products  = 'products';
	case Images    = 'images';
	case Translate = 'translate';
	case Cleanup   = 'cleanup';
	case Done      = 'done';

	/** Muutossynkronointi never marks kohteet as poistunut. */
	public function next( Vfd_Sync_Mode $mode ): self {
		return match ( $this ) {
			self::Products  => self::Images,
			self::Images    => self::Translate,
			self::Translate => $mode === Vfd_Sync_Mode::Full ? self::Cleanup : self::Done,
			self::Cleanup, self::Done => self::Done,
		};
	}

	public function label(): string {
		return match ( $this ) {
			self::Products  => __( 'Kohteet', 'circleone-datahub' ),
			self::Images    => __( 'Kuvat', 'circleone-datahub' ),
			self::Translate => __( 'Konekäännös', 'circleone-datahub' ),
			self::Cleanup   => __( 'Poistuneet kohteet', 'circleone-datahub' ),
			self::Done      => __( 'Valmis', 'circleone-datahub' ),
		};
	}
}
