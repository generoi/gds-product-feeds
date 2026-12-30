<?php

namespace GeneroWP\ProductFeeds\Concerns;

use WC_Product_Attribute;
use WC_Product_Variation;

/** Product attributes as feed fields such as color, size and material. */
trait HasAttributes
{
    /**
     * Which attributes fill which fields.
     *
     * @return array<string, string> Attribute name without the pa_ prefix => field.
     */
    protected function attributeFields(): array
    {
        return ['color' => 'color', 'colour' => 'color', 'size' => 'size'];
    }

    /** @return array<string, string> Field => value. */
    public function attributes(): array
    {
        $fields = $this->attributeFields();

        $values = [];
        foreach ($this->product->get_attributes() as $name => $value) {
            $field = $fields[preg_replace('/^pa_/', '', $name)] ?? null;
            if ($field === null || isset($values[$field])) {
                continue;
            }

            $label = $this->attributeLabel($name, $value);
            if ($label !== '') {
                $values[$field] = $label;
            }
        }

        return $values;
    }

    /** A variation stores the term slug, or the value itself for a custom attribute; an empty value means "any". */
    private function attributeLabel(string $name, WC_Product_Attribute|string $value): string
    {
        if (! $this->product instanceof WC_Product_Variation || $value instanceof WC_Product_Attribute) {
            return str_replace(', ', '/', $this->product->get_attribute($name));
        }

        $term = $value !== '' && taxonomy_exists($name) ? get_term_by('slug', $value, $name) : false;

        return $term ? $term->name : rawurldecode($value);
    }
}
