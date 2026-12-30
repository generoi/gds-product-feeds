<?php

namespace GeneroWP\ProductFeeds\Concerns;

trait HasImages
{
    /** @var ?list<string> */
    private ?array $images = null;

    /** The variation's own image, or the product's main one. */
    public function image(): string
    {
        $own = $this->parent && $this->product->get_image_id('edit') ? wp_get_attachment_url((int) $this->product->get_image_id('edit')) : false;

        return $own ?: $this->root()->images()[0] ?? wc_placeholder_img_src('full');
    }

    /** @return list<string> */
    public function additionalImages(): array
    {
        return array_slice($this->root()->images(), 1);
    }

    /** @return list<string> The main image first. */
    private function images(): array
    {
        if ($this->images === null) {
            // Google takes ten.
            $ids = array_slice(array_filter(array_map('intval', [$this->product->get_image_id(), ...$this->product->get_gallery_image_ids()])), 0, 10);

            // The attachments and their files' meta in two queries, not two per picture.
            _prime_post_caches($ids, false, true);

            $this->images = array_values(array_filter(array_map('wp_get_attachment_url', $ids)));
        }

        return $this->images;
    }
}
