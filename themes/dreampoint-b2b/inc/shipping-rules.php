<?php
/**
 * GLS shipping rules by destination country and net merchandise value (shipping task, 2026-12).
 *
 * The WooCommerce zone methods named "GLS" (flat rate, one per zone: Croatia, Slovenia) keep their configured cost as the
 * LOWEST tier (HR 6, SI 8). This filter only adjusts that rate by the net goods value of the package:
 *   - Value = package contents_cost: line totals AFTER discounts/coupons, EXCLUDING VAT and shipping. It follows the
 *     customer's effective (APROS) prices because those are the cart line prices; nothing is recalculated here.
 *   - Country = the ACTUAL shipping destination of the package, never the customer's APROS pricing country.
 *   - Croatia: below 200 => base rate; 200 and above => free.
 *   - Slovenia: up to and including 300 => base rate (8); above 300 and below 800 => 10; 800 and above => free.
 * Other countries and every other method (own delivery, pickup, free shipping) are untouched. Taxes of an adjusted rate
 * are recalculated with the instance's existing tax status. Amounts are net (the existing shipping VAT treatment is kept).
 *
 * @package dreampoint-b2b
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cost of the GLS rate for a destination and net value, or null when no rule applies to the country.
 *
 * @param string $country Destination country code.
 * @param float  $net     Net merchandise value (after discounts, excl. VAT and shipping).
 * @param float  $base    Configured instance cost (lowest tier).
 */
function dreampoint_b2b_gls_cost( string $country, float $net, float $base ): ?float {
	$net = round( $net, wc_get_price_decimals() );

	return match ( $country ) {
		'HR'    => $net >= 200 ? 0.0 : $base,
		'SI'    => $net >= 800 ? 0.0 : ( $net > 300 ? 10.0 : $base ),
		default => null,
	};
}

/**
 * Adjust the GLS flat-rate instance of the package.
 *
 * @param WC_Shipping_Rate[] $rates   Calculated rates.
 * @param array              $package Shipping package.
 * @return WC_Shipping_Rate[]
 */
function dreampoint_b2b_shipping_package_rates( $rates, $package ) {
	if ( ! is_array( $rates ) || ! is_array( $package ) ) {
		return $rates;
	}

	$country = (string) ( $package['destination']['country'] ?? '' );
	$net     = (float) ( $package['contents_cost'] ?? 0 );

	foreach ( $rates as $rate_id => $rate ) {
		if ( ! $rate instanceof WC_Shipping_Rate || 'flat_rate' !== $rate->get_method_id() || 'GLS' !== trim( $rate->get_label() ) ) {
			continue;
		}

		$cost = dreampoint_b2b_gls_cost( $country, $net, (float) $rate->get_cost() );
		if ( null === $cost || abs( $cost - (float) $rate->get_cost() ) < 0.00001 ) {
			continue;
		}

		$rate->set_cost( $cost );
		$taxes = [];
		if ( $cost > 0 && wc_tax_enabled() ) {
			$method = WC_Shipping_Zones::get_shipping_method( (int) $rate->get_instance_id() );
			if ( $method && 'taxable' === $method->tax_status ) {
				$taxes = WC_Tax::calc_shipping_tax( $cost, WC_Tax::get_shipping_tax_rates() );
			}
		}
		$rate->set_taxes( $taxes );
	}

	return $rates;
}
add_filter( 'woocommerce_package_rates', 'dreampoint_b2b_shipping_package_rates', 20, 2 );
