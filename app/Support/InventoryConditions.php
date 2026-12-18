<?php

namespace App\Support;

class InventoryConditions
{
    public function options(): array
    {
        return config('inventory_conditions');
    }

    /** Preserve the existing three-option controls; do not expand validation. */
    public function assessedOptions(): array
    {
        return array_intersect_key($this->options(), array_flip(['good', 'minor_damage', 'major_damage']));
    }

    /** Unknown values stay visible; the empty key is reserved for missing values. */
    public function columns(iterable $observed): array
    {
        $columns = $this->options();
        $unknown = [];
        foreach ($observed as $value) {
            // The query has already normalized blank/whitespace values.
            $key = (string) $value;
            if ($key !== '' && ! array_key_exists($key, $columns)) {
                $unknown[$key] = $key.' (tidak terkonfigurasi)';
            }
        }
        ksort($unknown, SORT_STRING);

        return $columns + $unknown + ['' => 'Tidak Diisi'];
    }
}
