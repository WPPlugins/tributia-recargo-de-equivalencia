<?php
/**
 * WooCommerce → Equivalence surcharge report page.
 *
 * @package RecargoEquivalencia
 */

namespace RecargoEquivalencia\Admin;

use RecargoEquivalencia\Core\Period;
use RecargoEquivalencia\Core\Permissions;
use RecargoEquivalencia\Rate_Rows;
use RecargoEquivalencia\Report;

defined( 'ABSPATH' ) || exit;

/**
 * Simple report: surcharge collected by period and rate. Read only.
 */
class Report_Page {

	const SLUG       = 'receq-report';
	const CAPABILITY = 'view_woocommerce_reports';
	const NONCE      = 'receq_report';

	/**
	 * Registers hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 60 );
	}

	/**
	 * Adds the submenu under WooCommerce.
	 */
	public function add_menu() {
		add_submenu_page(
			'woocommerce',
			'Tributia · ' . __( 'Equivalence surcharge report', 'tributia-recargo-de-equivalencia' ),
			'Tributia · ' . __( 'Equivalence surcharge', 'tributia-recargo-de-equivalencia' ),
			self::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Reads and validates the requested period. Defaults to the current quarter.
	 *
	 * @return array{period:Period|null,type:string,value:string,from:string,to:string,submitted:bool}
	 */
	private function request() {
		$submitted = isset( $_GET['receq_type'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce checked below.
		$valid     = $submitted && Permissions::verify_nonce( self::NONCE );
		$field     = static function ( $name ) use ( $valid ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only read when the nonce is valid.
			return ( $valid && isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : '';
		};
		$type      = $field( 'receq_type' );
		$value     = $field( 'receq_value_' . $type );
		$from      = $field( 'receq_from' );
		$to        = $field( 'receq_to' );
		$period    = $valid ? Period::from_input( $type, $value, $from, $to ) : null;

		if ( ! $submitted ) {
			$type   = 'quarter';
			$period = Period::current_quarter( current_time( 'Y-m-d' ) );
			$value  = substr( $period->start(), 0, 4 ) . '-' . (int) ceil( (int) substr( $period->start(), 5, 2 ) / 3 );
		}
		return compact( 'period', 'type', 'value', 'from', 'to', 'submitted' );
	}

	/**
	 * Prints the page.
	 */
	public function render() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to see this report.', 'tributia-recargo-de-equivalencia' ) );
		}
		$req      = $this->request();
		$statuses = (array) apply_filters( 'receq_report_statuses', array( 'completed', 'processing' ) );
		$year     = (int) current_time( 'Y' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Equivalence surcharge report', 'tributia-recargo-de-equivalencia' ); ?></h1>
			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
				<?php wp_nonce_field( self::NONCE, '_wpnonce', false ); ?>
				<select name="receq_type">
					<?php
					foreach ( array(
						'month'   => __( 'Month', 'tributia-recargo-de-equivalencia' ),
						'quarter' => __( 'Quarter', 'tributia-recargo-de-equivalencia' ),
						'year'    => __( 'Year', 'tributia-recargo-de-equivalencia' ),
						'range'   => __( 'Date range', 'tributia-recargo-de-equivalencia' ),
					) as $key => $label ) {
						printf( '<option value="%s"%s>%s</option>', esc_attr( $key ), selected( $req['type'], $key, false ), esc_html( $label ) );
					}
					?>
				</select>
				<input type="month" name="receq_value_month" value="<?php echo esc_attr( 'month' === $req['type'] ? $req['value'] : '' ); ?>" />
				<select name="receq_value_quarter">
					<?php
					for ( $y = $year; $y >= $year - 4; $y-- ) {
						for ( $q = 4; $q >= 1; $q-- ) {
							$key = $y . '-' . $q;
							/* translators: 1: quarter number, 2: year. */
							printf( '<option value="%s"%s>%s</option>', esc_attr( $key ), selected( $req['value'], $key, false ), esc_html( sprintf( __( 'Q%1$d %2$d', 'tributia-recargo-de-equivalencia' ), $q, $y ) ) );
						}
					}
					?>
				</select>
				<input type="number" name="receq_value_year" min="2000" max="2100" value="<?php echo esc_attr( 'year' === $req['type'] ? $req['value'] : (string) $year ); ?>" style="width:6em" />
				<input type="date" name="receq_from" value="<?php echo esc_attr( $req['from'] ); ?>" />
				<input type="date" name="receq_to" value="<?php echo esc_attr( $req['to'] ); ?>" />
				<?php submit_button( __( 'Show', 'tributia-recargo-de-equivalencia' ), 'secondary', '', false ); ?>
			</form>
			<p class="description">
				<?php
				printf(
					/* translators: %s: comma-separated order statuses. */
					esc_html__( 'Orders by creation date with status: %s. Refunds are subtracted on their own date.', 'tributia-recargo-de-equivalencia' ),
					esc_html( implode( ', ', array_map( 'wc_get_order_status_name', $statuses ) ) )
				);
				?>
			</p>
			<?php
			if ( null === $req['period'] ) {
				echo '<div class="notice notice-error inline"><p>' . esc_html__( 'The period is not valid.', 'tributia-recargo-de-equivalencia' ) . '</p></div></div>';
				return;
			}
			$report = Report::cached_for_period( $req['period'], $statuses );
			$this->render_table( $req['period'], $report );
			?>
		</div>
		<?php
	}

	/**
	 * Prints the result table.
	 *
	 * @param Period $period Period.
	 * @param Report $report Report.
	 */
	private function render_table( Period $period, Report $report ) {
		$totals = $report->totals();
		?>
		<h2>
			<?php
			/* translators: 1: first day, 2: last day. */
			echo esc_html( sprintf( __( 'From %1$s to %2$s', 'tributia-recargo-de-equivalencia' ), $period->start(), $period->end() ) );
			?>
		</h2>
		<table class="widefat striped" style="max-width:720px">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Surcharge rate', 'tributia-recargo-de-equivalencia' ); ?></th>
					<th style="text-align:right"><?php esc_html_e( 'Taxable base', 'tributia-recargo-de-equivalencia' ); ?></th>
					<th style="text-align:right"><?php esc_html_e( 'Surcharge', 'tributia-recargo-de-equivalencia' ); ?></th>
					<th style="text-align:right"><?php esc_html_e( 'Orders', 'tributia-recargo-de-equivalencia' ); ?></th>
					<th style="text-align:right"><?php esc_html_e( 'Refunds', 'tributia-recargo-de-equivalencia' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $report->rows() ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'No surcharge in this period.', 'tributia-recargo-de-equivalencia' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $report->rows() as $row ) : ?>
					<tr>
						<td><?php echo esc_html( Rate_Rows::format_percent( $row['rate'] ) . ' %' ); ?></td>
						<td style="text-align:right"><?php echo wp_kses_post( wc_price( $row['base'] ) ); ?></td>
						<td style="text-align:right"><?php echo wp_kses_post( wc_price( $row['re'] ) ); ?></td>
						<td style="text-align:right"><?php echo esc_html( (string) $row['orders'] ); ?></td>
						<td style="text-align:right"><?php echo esc_html( (string) $row['refunds'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
			<tfoot>
				<tr>
					<th><?php esc_html_e( 'Total', 'tributia-recargo-de-equivalencia' ); ?></th>
					<th style="text-align:right"><?php echo wp_kses_post( wc_price( $totals['base'] ) ); ?></th>
					<th style="text-align:right" class="receq-total-surcharge"><?php echo wp_kses_post( wc_price( $totals['re'] ) ); ?></th>
					<th style="text-align:right"><?php echo esc_html( (string) $totals['orders'] ); ?></th>
					<th style="text-align:right"><?php echo esc_html( (string) $totals['refunds'] ); ?></th>
				</tr>
			</tfoot>
		</table>
		<?php
	}
}
