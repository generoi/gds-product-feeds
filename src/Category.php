<?php

namespace GeneroWP\ProductFeeds;

use WP_Term;

/**
 * The Google product category of a product category: term meta with a field on
 * the product category screens. The mapper reads it, inheriting from the
 * nearest ancestor that has one.
 */
final class Category
{
    public const META = 'gds_google_product_category';

    private const ACTION = 'gds_product_feeds_category';

    private const NONCE = 'gds_product_feeds_category_nonce';

    private const TAXONOMY_URL = 'https://www.google.com/basepages/producttype/taxonomy-with-ids.en-US.txt';

    private const DATALIST = 'gds-product-feeds-google-categories';

    public function __construct(private readonly GoogleTaxonomy $taxonomy) {}

    public function register(): void
    {
        add_action('init', [$this, 'registerMeta']);
        add_action('product_cat_add_form_fields', [$this, 'addField']);
        add_action('product_cat_edit_form_fields', [$this, 'editField']);
        add_action('created_product_cat', [$this, 'save']);
        add_action('edited_product_cat', [$this, 'save']);
    }

    /** @return list<int> */
    public static function placeholders(): array
    {
        /**
         * Filters the placeholder categories, which say nothing about a product.
         *
         * @param  list<int>  $termIds  Woo's "Uncategorized".
         */
        return apply_filters('gds/product-feeds/default_categories', [(int) get_option('default_product_cat')]);
    }

    public function registerMeta(): void
    {
        register_term_meta('product_cat', self::META, [
            'type' => 'integer',
            'description' => __('Google product category ID', 'gds-product-feeds'),
            'single' => true,
            'show_in_rest' => true,
            'sanitize_callback' => 'absint',
        ]);
    }

    public function addField(): void
    {
        /**
         * Filters what the field of a new category starts with.
         *
         * @param  int  $googleId  A Google category ID, 0 for none.
         */
        $id = (int) apply_filters('gds/product-feeds/new_category_value', 0);
        ?>
        <div class="form-field">
            <label for="<?= esc_attr(self::META) ?>"><?= esc_html__('Google product category ID', 'gds-product-feeds') ?></label>
            <?php $this->input($id) ?>
            <p><?php $this->description() ?></p>
            <p><?php $this->current($id, 0) ?></p>
        </div>
        <?php
    }

    public function editField(WP_Term $term): void
    {
        ?>
        <tr class="form-field">
            <th scope="row"><label for="<?= esc_attr(self::META) ?>"><?= esc_html__('Google product category ID', 'gds-product-feeds') ?></label></th>
            <td>
                <?php $this->input($id = (int) get_term_meta($term->term_id, self::META, true)) ?>
                <p class="description"><?php $this->description() ?></p>
                <p class="description"><?php $this->current($id, $term->term_id) ?></p>
            </td>
        </tr>
        <?php
    }

    /**
     * Created and edited terms. Terms created without this form (imports, CLI)
     * have no field in the request and are left alone.
     */
    public function save(int $termId): void
    {
        if (! isset($_POST[self::META])) {
            return;
        }

        if (! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[self::NONCE] ?? '')), self::ACTION) || ! current_user_can('edit_term', $termId)) {
            wp_die(esc_html__('You are not allowed to edit this category.', 'gds-product-feeds'), 403);
        }

        $value = sanitize_text_field(wp_unslash($_POST[self::META]));
        if ($value === '') {
            delete_term_meta($termId, self::META);

            return;
        }

        // Either a bare ID or the "ID · path" text of an option: take the leading integer.
        $id = (int) $value;
        if ($this->taxonomy->label($id) === null) {
            wp_die(
                esc_html(sprintf(
                    /* translators: %s: what was typed in the field */
                    __('"%s" is not a Google product category. Pick one from the list.', 'gds-product-feeds'),
                    $value
                )),
                400
            );
        }
        update_term_meta($termId, self::META, $id);
    }

    private function input(int $id): void
    {
        wp_nonce_field(self::ACTION, self::NONCE);
        ?>
        <input type="text" list="<?= esc_attr(self::DATALIST) ?>" name="<?= esc_attr(self::META) ?>" id="<?= esc_attr(self::META) ?>" value="<?= esc_attr($id ? $this->option($id) : '') ?>" class="large-text" autocomplete="off">
        <datalist id="<?= esc_attr(self::DATALIST) ?>">
            <?php foreach ($this->taxonomy->paths() as $categoryId => $path) { ?>
                <option value="<?= esc_attr("{$categoryId} · {$path}") ?>"></option>
            <?php } ?>
        </datalist>
        <?php
    }

    /** The "ID · path" text of a category, the bare ID when it is not in the taxonomy. */
    private function option(int $id): string
    {
        $path = $this->taxonomy->label($id);

        return $path === null ? (string) $id : "{$id} · {$path}";
    }

    /** What the term's own value means, or the value it inherits. */
    private function current(int $id, int $termId): void
    {
        if ($id) {
            echo esc_html($this->taxonomy->label($id) ?? '');

            return;
        }

        foreach (get_ancestors($termId, 'product_cat', 'taxonomy') as $ancestorId) {
            if ($inherited = (int) get_term_meta($ancestorId, self::META, true)) {
                echo esc_html(sprintf(
                    /* translators: 1: parent category name, 2: Google category "ID · path" */
                    __('Inherited from %1$s: %2$s', 'gds-product-feeds'),
                    get_term($ancestorId, 'product_cat')->name,
                    $this->option($inherited)
                ));

                return;
            }
        }
    }

    private function description(): void
    {
        printf(
            /* translators: %s: link to Google's taxonomy */
            esc_html__('Search %s by name or ID, for the product feed. Subcategories without their own use the nearest parent\'s.', 'gds-product-feeds'),
            '<a href="'.esc_url(self::TAXONOMY_URL).'" target="_blank" rel="noopener">'.esc_html__('Google\'s product taxonomy', 'gds-product-feeds').'</a>'
        );
    }
}
