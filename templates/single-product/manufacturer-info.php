<?php
/**
 * GPSR Manufacturer information display template.
 *
 * Displays manufacturer details, responsible person, product identifiers,
 * and safety document links as required by the EU General Product Safety
 * Regulation (GPSR).
 *
 * This template can be overridden by copying it to:
 *   yourtheme/german-localizations/single-product/manufacturer-info.php
 *
 * @package GermanLocalizations\Templates
 * @var array $manufacturer       Manufacturer data: 'name', 'address', 'email', 'country', 'url'.
 * @var array $responsible_person Responsible person data (if different): 'name', 'address', 'email'.
 * @var array $identifiers        Product identifiers: 'gtin', 'mpn'.
 * @var array $safety_documents   Safety document links: array of ['title' => '...', 'url' => '...'].
 */

defined( 'ABSPATH' ) || exit;

if ( empty( $manufacturer ) || empty( $manufacturer['name'] ) ) {
	return;
}
?>

<div class="grloc-manufacturer-info">

	<h4 class="grloc-manufacturer-info-heading"><?php echo esc_html( 'Manufacturer Information' ); ?></h4>

	<div class="grloc-manufacturer-details">
		<dl>
			<dt><?php echo esc_html( 'Manufacturer' ); ?></dt>
			<dd>
				<span class="grloc-manufacturer-name"><?php echo esc_html( $manufacturer['name'] ); ?></span>
				<?php if ( ! empty( $manufacturer['address'] ) ) : ?>
					<br /><span class="grloc-manufacturer-address"><?php echo esc_html( $manufacturer['address'] ); ?></span>
				<?php endif; ?>
				<?php if ( ! empty( $manufacturer['country'] ) ) : ?>
					<br /><span class="grloc-manufacturer-country"><?php echo esc_html( $manufacturer['country'] ); ?></span>
				<?php endif; ?>
				<?php if ( ! empty( $manufacturer['email'] ) ) : ?>
					<br />
					<a href="<?php echo esc_url( 'mailto:' . $manufacturer['email'] ); ?>" class="grloc-manufacturer-email">
						<?php echo esc_html( $manufacturer['email'] ); ?>
					</a>
				<?php endif; ?>
				<?php if ( ! empty( $manufacturer['url'] ) ) : ?>
					<br />
					<a href="<?php echo esc_url( $manufacturer['url'] ); ?>" target="_blank" rel="noopener noreferrer" class="grloc-manufacturer-url">
						<?php echo esc_html( $manufacturer['url'] ); ?>
					</a>
				<?php endif; ?>
			</dd>
		</dl>
	</div>

	<?php if ( ! empty( $responsible_person ) && ! empty( $responsible_person['name'] ) ) : ?>
		<div class="grloc-responsible-person">
			<dl>
				<dt><?php echo esc_html( 'EU Responsible Person' ); ?></dt>
				<dd>
					<span class="grloc-responsible-name"><?php echo esc_html( $responsible_person['name'] ); ?></span>
					<?php if ( ! empty( $responsible_person['address'] ) ) : ?>
						<br /><span class="grloc-responsible-address"><?php echo esc_html( $responsible_person['address'] ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $responsible_person['email'] ) ) : ?>
						<br />
						<a href="<?php echo esc_url( 'mailto:' . $responsible_person['email'] ); ?>" class="grloc-responsible-email">
							<?php echo esc_html( $responsible_person['email'] ); ?>
						</a>
					<?php endif; ?>
				</dd>
			</dl>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $identifiers ) && ( ! empty( $identifiers['gtin'] ) || ! empty( $identifiers['mpn'] ) ) ) : ?>
		<div class="grloc-product-identifiers">
			<dl>
				<?php if ( ! empty( $identifiers['gtin'] ) ) : ?>
					<dt><?php echo esc_html( 'GTIN' ); ?></dt>
					<dd><?php echo esc_html( $identifiers['gtin'] ); ?></dd>
				<?php endif; ?>

				<?php if ( ! empty( $identifiers['mpn'] ) ) : ?>
					<dt><?php echo esc_html( 'MPN' ); ?></dt>
					<dd><?php echo esc_html( $identifiers['mpn'] ); ?></dd>
				<?php endif; ?>
			</dl>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $safety_documents ) && is_array( $safety_documents ) ) : ?>
		<div class="grloc-safety-documents">
			<h5 class="grloc-safety-documents-heading"><?php echo esc_html( 'Safety Information' ); ?></h5>
			<ul class="grloc-safety-documents-list">
				<?php foreach ( $safety_documents as $document ) : ?>
					<?php if ( empty( $document['url'] ) || empty( $document['title'] ) ) continue; ?>
					<li>
						<a href="<?php echo esc_url( $document['url'] ); ?>"
						   target="_blank"
						   rel="noopener noreferrer"
						   class="grloc-safety-document-link">
							<?php echo esc_html( $document['title'] ); ?>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>

</div>
