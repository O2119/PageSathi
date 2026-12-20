<?php
use PageSathi\Core\Utils\Version;
use PageSathi\Core\Utils\Collection;
use PageSathi\Modules\CompatibilityTag\Base_Module;
use PageSathi\Modules\CompatibilityTag\Compatibility_Tag;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Those variables were declared in 'in_plugin_update_message' method that included the current view file.
 *
 * @var Base_Module $this
 * @var Version $new_version
 * @var Collection $plugins
 * @var array $plugins_compatibility
 */
?>
<hr class="e-major-update-warning__separator" />
<div class="e-major-update-warning">
	<div class="e-major-update-warning__icon">
		<i class="eicon-info-circle"></i>
	</div>
	<div>
		<div class="e-major-update-warning__message">
			<strong>
				<?php echo esc_html__( 'Compatibility Alert', 'pagesathi' ); ?>
			</strong> -
			<?php
			printf(
				/* translators: 1: Plugin name, 2: Plugin version. */
				esc_html__( 'Some of the plugins you’re using have not been tested with the latest version of %1$s (%2$s). To avoid issues, make sure they are all up to date and compatible before updating %1$s.', 'pagesathi' ),
				esc_html( $this->get_plugin_label() ),
				$new_version->__toString() // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			);
			?>
		</div>
		<br />
		<table class="e-compatibility-update-table">
			<tr>
				<th><?php echo esc_html__( 'Plugin', 'pagesathi' ); ?></th>
				<th><?php
					/* translators: %s: PageSathi plugin name. */
					printf( esc_html__( 'Tested up to %s version', 'pagesathi' ), esc_html( $this->get_plugin_label() ) );
				?></th>
			</tr>
			<?php foreach ( $plugins as $pagesathi_plugin_name => $pagesathi_plugin_data ) : ?>
				<?php
				if (
				in_array( $plugins_compatibility[ $pagesathi_plugin_name ], [
					Compatibility_Tag::PLUGIN_NOT_EXISTS,
					Compatibility_Tag::HEADER_NOT_EXISTS,
					Compatibility_Tag::INVALID_VERSION,
				], true )
				) {
					$pagesathi_plugin_data[ $this->get_plugin_header() ] = esc_html__( 'Unknown', 'pagesathi' );
				}
				?>

				<tr>
					<td><?php echo esc_html( $pagesathi_plugin_data['Name'] ); ?></td>
					<td><?php echo esc_html( $pagesathi_plugin_data[ $this->get_plugin_header() ] ); ?></td>
				</tr>
			<?php endforeach ?>
		</table>
	</div>
</div>
