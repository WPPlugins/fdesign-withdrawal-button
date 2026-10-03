<?php
/**
 * Products that carry no right of withdrawal.
 *
 * A WARNING WORTH READING BEFORE CONFIGURING THIS
 * ----------------------------------------------
 * Article 16 of Directive 2011/83/EU lists goods the right does not cover.
 * Two of those exceptions are conditional, and configuring them here would be
 * legally wrong:
 *
 *   - Sealed goods unsuitable for return on health or hygiene grounds lose the
 *     right ONLY once the customer has unsealed them. A supplement or cosmetic
 *     returned still sealed is fully withdrawable. No software can know whether
 *     a parcel has been opened, so this belongs in the shop's manual check
 *     after the request arrives — never in an automatic exclusion here.
 *   - Digital content loses the right only once delivery has begun with the
 *     customer's prior express consent and acknowledgement.
 *
 * Excluding an entire catalogue of sealed products would deny a right the
 * customer still holds. The exclusions below are for goods that are excluded
 * unconditionally, from the moment of sale: made to the customer's
 * specification, perishable, and similar.
 *
 * @package FDesign_Withdrawal_Button
 */

defined( 'ABSPATH' ) || exit;

/**
 * Decides whether a product may be withdrawn.
 */
class FDWB_Exclusions {

	/**
	 * Returns the reason a product is excluded, or an empty string.
	 *
	 * @param WC_Product|null $product Product object.
	 * @return string
	 */
	public static function get_reason( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return '';
		}

		$reason = '';

		if ( 'yes' === get_option( 'fdwb_exclude_virtual', 'no' ) && $product->is_virtual() ) {
			$reason = __( 'Virtual products are excluded from withdrawal.', 'fdesign-withdrawal-button' );
		}

		if ( '' === $reason && 'yes' === get_option( 'fdwb_exclude_downloadable', 'no' ) && $product->is_downloadable() ) {
			$reason = __( 'Downloadable products are excluded from withdrawal.', 'fdesign-withdrawal-button' );
		}

		if ( '' === $reason && self::is_excluded_product( $product ) ) {
			$reason = __( 'This product is excluded from withdrawal.', 'fdesign-withdrawal-button' );
		}

		if ( '' === $reason && self::is_in_excluded_category( $product ) ) {
			$reason = __( 'Products in this category are excluded from withdrawal.', 'fdesign-withdrawal-button' );
		}

		/**
		 * Filters the exclusion reason for a product.
		 *
		 * Return a non-empty string to exclude, or an empty string to allow.
		 *
		 * @param string     $reason  Reason, empty when withdrawable.
		 * @param WC_Product $product Product being tested.
		 */
		return (string) apply_filters( 'fdwb_product_exclusion_reason', $reason, $product );
	}

	/**
	 * Whether a product is excluded.
	 *
	 * @param WC_Product|null $product Product object.
	 * @return bool
	 */
	public static function is_excluded( $product ) {
		return '' !== self::get_reason( $product );
	}

	/**
	 * Whether the product, or its parent, is on the excluded-products list.
	 *
	 * Variations inherit their parent's setting, so a shop can exclude a
	 * variable product once instead of listing every variation.
	 *
	 * @param WC_Product $product Product object.
	 * @return bool
	 */
	private static function is_excluded_product( WC_Product $product ) {
		$excluded = array_map( 'absint', (array) get_option( 'fdwb_excluded_products', array() ) );

		if ( ! $excluded ) {
			return false;
		}

		if ( in_array( $product->get_id(), $excluded, true ) ) {
			return true;
		}

		$parent_id = $product->get_parent_id();

		return $parent_id && in_array( $parent_id, $excluded, true );
	}

	/**
	 * Whether the product sits in an excluded category.
	 *
	 * @param WC_Product $product Product object.
	 * @return bool
	 */
	private static function is_in_excluded_category( WC_Product $product ) {
		$excluded = array_map( 'absint', (array) get_option( 'fdwb_excluded_categories', array() ) );

		if ( ! $excluded ) {
			return false;
		}

		// Variations carry no terms of their own; ask the parent.
		$product_id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();

		$terms = wc_get_product_term_ids( $product_id, 'product_cat' );

		return (bool) array_intersect( array_map( 'absint', (array) $terms ), $excluded );
	}

	/**
	 * Whether a line item may be withdrawn.
	 *
	 * Also skips child items of a bundle: the parent line is the one the
	 * customer chose and the one that carries the price, so offering the
	 * children separately would double-count the order.
	 *
	 * @param WC_Order_Item $item Line item.
	 * @return bool
	 */
	public static function is_item_withdrawable( $item ) {
		if ( ! $item instanceof WC_Order_Item_Product ) {
			return false;
		}

		if ( $item->get_meta( '_bundled_by', true ) ) {
			return false;
		}

		return ! self::is_excluded( $item->get_product() );
	}
}
