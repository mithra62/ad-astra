<?php

namespace Tests\Feature\Api\Concerns;

use AdAstra\Field\Types\Text;
use AdAstra\Models\Field;
use AdAstra\Models\Field\Type as FieldType;

/**
 * Field fixtures for API feature tests.
 *
 * field_types.object is unique, so tests share one row per type class instead
 * of letting each Field factory call insert its own Text type.
 */
trait CreatesFields
{
    protected function fieldType(string $class = Text::class): FieldType
    {
        return FieldType::firstOrCreate(
            ['object' => $class],
            ['name' => class_basename($class), 'settings' => []]
        );
    }

    protected function field(array $attributes = []): Field
    {
        return Field::factory()->create(array_merge(['field_type_id' => $this->fieldType()->id], $attributes));
    }
}
