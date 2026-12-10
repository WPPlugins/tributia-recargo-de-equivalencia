<?php
/**
 * WooCommerce → Settings → Equivalence surcharge tab.
 *
 * @package RecargoEquivalencia
 */

namespace RecargoEquivalencia\Admin;

use RecargoEquivalencia\Rate_Map;
use RecargoEquivalencia\Rate_Rows;
use RecargoEquivalencia\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Settings tab built with the WooCommerce settings API (it checks "manage_woocommerce" and the nonce).
 */
class Settings_Page extends \WC_Settings_Page {

	const TAB = Settings::TAB;

	/**
	 * Rate rows (to show the VAT rate detected for each tax class).
	 *
	 * @var Rate_Rows
	 */
	private $rows;

	/**
	 * Constructor.
	 *
	 * @param Rate_Rows $rows Rate rows.
	 */
	public function __construct( Rate_Rows $rows ) {
		$this->rows  = $rows;
		$this->id    = self::TAB;
		$this->label = 'Tributia · ' . __( 'Equivalence surcharge', 'tributia-recargo-de-equivalencia' );
		parent::__construct();
	}

	/**
	 * Settings of the only section.
	 *
	 * @return array
	 */
	protected function get_settings_for_default_section() {
		$p = Settings::PREFIX;
		$d = Settings::defaults();

		$settings = array(
			array(
				'id'    => $p . 'main',
				'type'  => 'title',
				'title' => __( 'Equivalence surcharge (recargo de equivalencia)', 'tributia-recargo-de-equivalencia' ),
				'desc'  => self::legal_notice_html() . '<p>' . esc_html__( 'Customers in the regime pay the surcharge on top of VAT, on the same base (shipping included), only for addresses in the peninsula and the Balearic Islands. A valid Spanish tax ID is required.', 'tributia-recargo-de-equivalencia' ) . '</p>',
			),
			array(
				'id'      => $p . 'method_role',
				'type'    => 'checkbox',
				'title'   => __( 'Who pays it', 'tributia-recargo-de-equivalencia' ),
				'desc'    => __( 'Customers with the role "Cliente con recargo de equivalencia"', 'tributia-recargo-de-equivalencia' ),
				'default' => $d['method_role'],
			),
			array(
				'id'      => $p . 'method_profile',
				'type'    => 'checkbox',
				'desc'    => __( 'Customers with the "equivalence surcharge" box ticked in their user profile', 'tributia-recargo-de-equivalencia' ),
				'default' => $d['method_profile'],
			),
			array(
				'id'      => $p . 'method_checkout',
				'type'    => 'checkbox',
				'desc'    => __( 'Buyers who tick "I am a retailer in the equivalence surcharge regime" at checkout (a valid NIF or NIE is required)', 'tributia-recargo-de-equivalencia' ),
				'default' => $d['method_checkout'],
			),
			array(
				'id'       => $p . 'allowed_cif_letters',
				'type'     => 'text',
				'title'    => __( 'Allowed CIF types', 'tributia-recargo-de-equivalencia' ),
				'desc'     => __( 'NIF and NIE are always accepted. Comma-separated CIF entity letters also accepted (default E, J: comunidades de bienes and sociedades civiles). Check it with your adviser.', 'tributia-recargo-de-equivalencia' ),
				'default'  => $d['allowed_cif_letters'],
				'css'      => 'width:8em;',
				'desc_tip' => false,
			),
			array(
				'id'   => $p . 'main',
				'type' => 'sectionend',
			),
			array(
				'id'    => $p . 'rates',
				'type'  => 'title',
				'title' => __( 'Default surcharge by VAT rate (%)', 'tributia-recargo-de-equivalencia' ),
				'desc'  => esc_html__( 'Values of art. 161 of the Spanish VAT law. They are editable defaults.', 'tributia-recargo-de-equivalencia' ),
			),
		);

		$rates = array(
			're_21'      => __( 'VAT 21 %', 'tributia-recargo-de-equivalencia' ),
			're_10'      => __( 'VAT 10 %', 'tributia-recargo-de-equivalencia' ),
			're_4'       => __( 'VAT 4 %', 'tributia-recargo-de-equivalencia' ),
			're_0'       => __( 'VAT 0 %', 'tributia-recargo-de-equivalencia' ),
			're_tobacco' => __( 'Tobacco (tax classes named "tabaco" or "tobacco")', 'tributia-recargo-de-equivalencia' ),
		);
		foreach ( $rates as $key => $title ) {
			$settings[] = array(
				'id'      => $p . $key,
				'type'    => 'text',
				'title'   => $title,
				'default' => $d[ $key ],
				'css'     => 'width:6em;',
			);
		}
		$settings[] = array(
			'id'   => $p . 'rates',
			'type' => 'sectionend',
		);

		$settings[] = array(
			'id'    => $p . 'classes',
			'type'  => 'title',
			'title' => __( 'Surcharge by tax class (%)', 'tributia-recargo-de-equivalencia' ),
			'desc'  => esc_html__( 'Leave empty to use the default for the VAT rate of the class. Classes with another VAT rate get no surcharge unless you type one.', 'tributia-recargo-de-equivalencia' ),
		);
		$map        = new Rate_Map( Settings::options() );
		foreach ( $this->rows->class_names( __( 'Standard rate', 'tributia-recargo-de-equivalencia' ) ) as $slug => $name ) {
			$vat        = $this->rows->vat_rate_for_class( $slug );
			$auto       = $map->surcharge_for( $slug, $vat );
			$key        = '' === $slug ? Rate_Map::STANDARD_KEY : $slug;
			$settings[] = array(
				'id'          => $p . 'class_overrides[' . $key . ']',
				'type'        => 'text',
				'title'       => $name,
				'desc'        => null === $vat
					? __( 'No Spanish VAT rate found for this class.', 'tributia-recargo-de-equivalencia' )
					/* translators: %s: VAT percent. */
					: sprintf( __( 'VAT %s %%', 'tributia-recargo-de-equivalencia' ), Rate_Rows::format_percent( $vat ) ),
				'placeholder' => null === $auto ? __( 'none', 'tributia-recargo-de-equivalencia' ) : Rate_Rows::format_percent( $auto ),
				'default'     => '',
				'css'         => 'width:6em;',
			);
		}
		$settings[] = array(
			'id'   => $p . 'classes',
			'type' => 'sectionend',
		);

		$settings[] = array(
			'id'    => $p . 'advanced',
			'type'  => 'title',
			'title' => __( 'Advanced', 'tributia-recargo-de-equivalencia' ),
			'desc'  => esc_html__( 'The plugin manages its own tax rates with the country code "ZZ" (they never apply on their own). Do not edit them in the tax tables.', 'tributia-recargo-de-equivalencia' ),
		);
		$settings[] = array(
			'id'          => $p . 'rate_label',
			'type'        => 'text',
			'title'       => __( 'Tax label', 'tributia-recargo-de-equivalencia' ),
			'placeholder' => 'Recargo de equivalencia',
			'desc_tip'    => __( 'Shown in cart, orders and invoices, followed by the percent.', 'tributia-recargo-de-equivalencia' ),
			'default'     => $d['rate_label'],
		);
		$settings[] = array(
			'id'       => $p . 'rate_priority',
			'type'     => 'number',
			'title'    => __( 'Tax rate priority', 'tributia-recargo-de-equivalencia' ),
			'desc_tip' => __( 'Must be different from the priority of your VAT rates (usually 1).', 'tributia-recargo-de-equivalencia' ),
			'default'  => $d['rate_priority'],
			'css'      => 'width:6em;',
		);
		$settings[] = array(
			'id'   => $p . 'advanced',
			'type' => 'sectionend',
		);

		$settings[] = array(
			'id'    => $p . 'more',
			'type'  => 'title',
			'title' => __( 'More free tools for Spanish stores', 'tributia-recargo-de-equivalencia' ),
			'desc'  => self::related_plugins_html(),
		);
		$settings[] = array(
			'id'   => $p . 'more',
			'type' => 'sectionend',
		);

		return $settings;
	}


	/**
	 * Legal notice.
	 *
	 * @return string
	 */
	public static function legal_notice_html() {
		return '<p><strong>' . esc_html__( 'This tool helps you apply taxes in WooCommerce, but it does not replace the advice of a tax adviser. Review the settings with your adviser.', 'tributia-recargo-de-equivalencia' ) . '</strong></p>';
	}

	/**
	 * Discreet links to the other plugins of the pack.
	 *
	 * @return string
	 */
	public static function related_plugins_html() {
		$plugins = array(
			'datos-fiscales-nif-cif-nie'      => __( 'Tributia Datos fiscales: NIF, CIF y NIE for WooCommerce', 'tributia-recargo-de-equivalencia' ),
			'tributia-canarias-ceuta-melilla' => __( 'Tributia Canarias, Ceuta y Melilla (IGIC and IPSI) for WooCommerce', 'tributia-recargo-de-equivalencia' ),
			'tributia-exportacion-gestoria'   => __( 'Tributia Exportación para la gestoría for WooCommerce (sales invoice book and tax summary)', 'tributia-recargo-de-equivalencia' ),
		);
		$items   = '';
		foreach ( $plugins as $slug => $name ) {
			$items .= '<li><a href="' . esc_url( 'https://wordpress.org/plugins/' . $slug . '/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $name ) . '</a></li>';
		}
		$support = '<a href="' . esc_url( 'mailto:soporte.plugins.online@gmail.com' ) . '">soporte.plugins.online@gmail.com</a>';
		return '<ul style="list-style:disc;margin-left:2em;">' . $items . '</ul><p>'
			/* translators: %s: support e-mail address (link). */
			. sprintf( esc_html__( 'Questions or problems? Write to %s.', 'tributia-recargo-de-equivalencia' ), $support ) . '</p>';
	}
}
