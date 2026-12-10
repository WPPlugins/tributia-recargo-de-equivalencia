<?php
/**
 * "Equivalence surcharge" section in the admin user profile.
 *
 * @package RecargoEquivalencia
 */

namespace RecargoEquivalencia;

use RecargoEquivalencia\Core\Permissions;
use RecargoEquivalencia\Core\Tax_Id_Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Lets shop managers mark a customer as being in the regime and type their tax ID
 * (only needed when the "Datos fiscales" plugin is not used). Shows whether the surcharge applies.
 */
class User_Profile {

	const NONCE_FIELD = 'receq_profile_nonce';

	/**
	 * Eligibility.
	 *
	 * @var Eligibility
	 */
	private $eligibility;

	/**
	 * Constructor.
	 *
	 * @param Eligibility $eligibility Eligibility.
	 */
	public function __construct( Eligibility $eligibility ) {
		$this->eligibility = $eligibility;
	}

	/**
	 * Registers hooks.
	 */
	public function register() {
		add_action( 'show_user_profile', array( $this, 'render' ) );
		add_action( 'edit_user_profile', array( $this, 'render' ) );
		add_action( 'personal_options_update', array( $this, 'save' ) );
		add_action( 'edit_user_profile_update', array( $this, 'save' ) );
	}

	/**
	 * Nonce action for a user.
	 *
	 * @param int $user_id User id.
	 * @return string
	 */
	private static function nonce_action( $user_id ) {
		return 'receq_profile_' . (int) $user_id;
	}

	/**
	 * Prints the section.
	 *
	 * @param \WP_User $user User being edited.
	 */
	public function render( $user ) {
		if ( ! is_object( $user ) || ! Permissions::can_manage() ) {
			return;
		}
		$enabled = 'yes' === get_user_meta( $user->ID, Settings::USER_META_ENABLED, true );
		$tax_id  = (string) get_user_meta( $user->ID, Settings::USER_META_TAX_ID, true );
		$status  = $this->eligibility->customer_status( $user->ID );
		?>
		<h2><?php esc_html_e( 'Equivalence surcharge (recargo de equivalencia)', 'tributia-recargo-de-equivalencia' ); ?></h2>
		<?php wp_nonce_field( self::nonce_action( $user->ID ), self::NONCE_FIELD ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Regime', 'tributia-recargo-de-equivalencia' ); ?></th>
				<td>
					<label for="receq_enabled">
						<input type="checkbox" name="receq_enabled" id="receq_enabled" value="yes" <?php checked( $enabled ); ?> />
						<?php esc_html_e( 'This customer is a retailer in the equivalence surcharge regime', 'tributia-recargo-de-equivalencia' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="receq_tax_id"><?php esc_html_e( 'NIF/NIE/CIF', 'tributia-recargo-de-equivalencia' ); ?></label></th>
				<td>
					<input type="text" class="regular-text" name="receq_tax_id" id="receq_tax_id" value="<?php echo esc_attr( $tax_id ); ?>" />
					<p class="description"><?php esc_html_e( 'Only needed if the tax ID is not already saved by the "Datos fiscales" plugin.', 'tributia-recargo-de-equivalencia' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Surcharge applies', 'tributia-recargo-de-equivalencia' ); ?></th>
				<td><strong><?php echo esc_html( self::status_text( $status['reason'] ) ); ?></strong></td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Saves the section. Needs manage_woocommerce, permission to edit this user and a valid nonce.
	 *
	 * @param int $user_id User id.
	 */
	public function save( $user_id ) {
		$user_id = (int) $user_id;
		if ( ! Permissions::can_manage() || ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		if ( ! Permissions::verify_nonce( self::nonce_action( $user_id ), self::NONCE_FIELD ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified above.
		$enabled = isset( $_POST['receq_enabled'] ) && 'yes' === sanitize_text_field( wp_unslash( $_POST['receq_enabled'] ) );
		$tax_id  = isset( $_POST['receq_tax_id'] ) ? Tax_Id_Validator::normalize( sanitize_text_field( wp_unslash( $_POST['receq_tax_id'] ) ) ) : '';
		// phpcs:enable

		update_user_meta( $user_id, Settings::USER_META_ENABLED, $enabled ? 'yes' : 'no' );
		if ( '' === $tax_id ) {
			delete_user_meta( $user_id, Settings::USER_META_TAX_ID );
		} else {
			update_user_meta( $user_id, Settings::USER_META_TAX_ID, $tax_id );
		}
	}

	/**
	 * Human text for an eligibility reason.
	 *
	 * @param string $reason Reason code.
	 * @return string
	 */
	public static function status_text( $reason ) {
		switch ( $reason ) {
			case 'ok':
				return __( 'Yes (peninsula and Balearic Islands addresses only).', 'tributia-recargo-de-equivalencia' );
			case 'not_marked':
				return __( 'No: the customer is not marked as being in the regime (role or checkbox).', 'tributia-recargo-de-equivalencia' );
			case 'no_tax_id':
				return __( 'No: the customer has no tax ID.', 'tributia-recargo-de-equivalencia' );
			case 'invalid_tax_id':
				return __( 'No: the tax ID is not a valid Spanish NIF, NIE or CIF.', 'tributia-recargo-de-equivalencia' );
			case 'cif_type_not_allowed':
				return __( 'No: companies cannot be in this regime (CIF type not allowed in the settings).', 'tributia-recargo-de-equivalencia' );
			default:
				return __( 'No.', 'tributia-recargo-de-equivalencia' );
		}
	}
}
