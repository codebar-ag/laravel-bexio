<?php

namespace CodebarAg\Bexio\Dto\DefaultPositions;

use Spatie\LaravelData\Data;

class CreateEditDefaultPositionDTO extends Data
{
    public function __construct(
        public ?string $amount = null,
        public ?int $unit_id = null,
        public ?int $account_id = null,
        public ?int $tax_id = null,
        public ?string $text = null,
        public ?string $unit_price = null,
        public ?string $discount_in_percent = null,
        public ?bool $is_optional = null,
        public ?int $parent_id = null,
    ) {}
}
