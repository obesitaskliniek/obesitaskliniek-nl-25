<?php
/**
 * Content template for Vestiging posts
 * Included by content-placeholder-nok-template block
 */

use NOK2025\V1\Assets;
use NOK2025\V1\Helpers;

$post_meta      = get_post_meta( get_the_ID() );
$street         = $post_meta['_street'][0] ?? '';
$housenumber    = $post_meta['_housenumber'][0] ?? '';
$postal_code    = $post_meta['_postal_code'][0] ?? '';
$city           = $post_meta['_city'][0] ?? '';
$phone          = $post_meta['_phone'][0] ?? '';
$email          = $post_meta['_email'][0] ?? '';
$opening_hours  = $post_meta['_opening_hours'][0] ?? '';

?>
    <nok-hero class="nok-section">
        <div class="nok-section__inner
        nok-layout-grid nok-layout-grid__4-column fill-fill
        nok-hero__inner nok-mt-0 nok-px-0 nok-border-radius-to-sm-0
    nok-bg-white nok-dark-bg-darkestblue nok-text-darkerblue nok-dark-text-white nok-bg-alpha-6 nok-dark-bg-alpha-10 nok-faded-background">

            <?= Helpers::get_featured_image( 'nok-faded-background__image', '(max-width: 992px) 100vw, 50vw' ) ?>

            <header class="nok-section__inner nok-section-narrow nok-my-0">

                <?php Helpers::render_breadcrumbs(); ?>

                <?php the_title( '<h1 class="nok-fs-giant">', '</h1>' ); ?>

                <?php Helpers::the_content_first_paragraph(); ?>
            </header>
        </div>
    </nok-hero>

    <nok-section class="no-aos z-ascend">
        <div class="nok-section__inner
            nok-layout-grid nok-layout-grid nok-columns-6
            nok-grid-gap-section-padding nok-mt-0">
            <article class="nok-order-1 nok-order-xl-1
            nok-column-first-6 nok-column-first-xl-3 nok-column-first-xxl-4
            nok-layout-flex-column
            nok-align-items-start text-start">
                <?php Helpers::the_content_rest(); ?>
            </article>
            <aside class="nok-order-0 nok-order-xl-2
            nok-span-all-columns nok-column-last-xl-3 nok-column-last-xxl-2
            nok-grid-gap-1 nok-pull-up-xl-3
            nok-align-self-start
            nok-layout-grid nok-columns-1 nok-columns-lg-2 nok-columns-xl-1">
                <nok-square-block class="nok-bg-darkerblue nok-text-contrast nok-alpha-10"
                                  data-shadow="true">
                    <div class="nok-square-block__heading">
                        <?php printf( '<h2>Adresgegevens %s</h2>', esc_html( get_the_title() )); ?>
                    </div>
                    <div class="nok-square-block__text nok-fs-1" style="--flex-gap: 0.5rem;">
                        <address>
                            <span class="nok-layout-flex-row street" id="street"><?= esc_html( $street ) ?> <?= esc_html( $housenumber ) ?></span>
                            <span class="nok-layout-flex-row postal-code" id="zipcode"><?= esc_html( $postal_code ) ?> <?= esc_html( $city ) ?></span>
                            <?php if ( $phone ) : ?>
                            <span class="nok-layout-flex-row phone" id="phone"><?= Assets::getIcon('ui_telefoon') ;?> <a href="tel:<?= esc_attr( $phone ) ?>" class="nok-hyperlink"><?= esc_html( $phone ); ?></a></span>
                            <?php endif; ?>
                            <?php if ( $email ) : ?>
                            <span class="nok-layout-flex-row email" id="email"><?= Assets::getIcon('ui_email') ;?> <a href="mailto:<?= esc_attr( $email ); ?>" class="nok-hyperlink"><?= esc_html( $email ); ?></a></span>
                            <?php endif; ?>
                        </address>
                    </div>
                    <a href="#nok-contactformulier" role="button" class="nok-button nok-justify-self-stretch nok-bg-darkblue nok-text-contrast" tabindex="0">
                        Neem contact met ons op <?= Assets::getIcon('ui_email', 'nok-text-yellow') ?>
                    </a>
                </nok-square-block>

                <?php if ( $opening_hours ) : ?>
                <nok-square-block class="nok-bg-body nok-text-contrast nok-alpha-10"
                                  data-shadow="true">
                    <div class="nok-square-block__heading">
                        <?php printf( '<h2>Openingstijden</h2>', get_the_title()); ?>
                    </div>
                    <div class="nok-square-block__text nok-fs-1">
                        <?= Helpers::format_opening_hours( $opening_hours ); ?>
                    </div>
                </nok-square-block>
                <?php endif; ?>
            </aside>
        </div>
    </nok-section>

<?php
// Voorlichtingen carousel — now handled by nok2025/nok-vestiging-voorlichtingen block
// in the vestiging template_layout. Old post-part kept for reference.
// get_template_part( 'template-parts/post-parts/nok-vestiging-voorlichtingen' );
?>
