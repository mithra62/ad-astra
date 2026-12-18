<?php

namespace AdAstra\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;
use Throwable;

/**
 * @mixin \AdAstra\Models\Field\Type
 */
#[OA\Schema(
    schema: 'FieldType',
    title: 'Field Type',
    description: 'An installed field type (text, select, relationship, ...).',
    properties: [
        new OA\Property(property: 'id', type: 'integer', format: 'int64', description: 'Primary key'),
        new OA\Property(property: 'name', type: 'string', description: 'Human-readable name'),
        new OA\Property(property: 'handle', type: 'string', nullable: true, description: 'Type handle; null when the type class cannot be loaded'),
        new OA\Property(property: 'storage_column', type: 'string', nullable: true, description: 'field_values column the type stores into'),
        new OA\Property(property: 'is_relational', type: 'boolean', description: 'True when values live in entry_relationships instead of field_values'),
    ]
)]
class FieldTypeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // A type row whose class has been removed must not take the whole
        // listing down; report it with null details instead.
        try {
            $instance = $this->instance();
        } catch (Throwable) {
            $instance = null;
        }

        return [
            'id' => $this->id,
            'name' => $this->name,
            'handle' => $instance?->handle(),
            'storage_column' => $instance?->storageColumn(),
            'is_relational' => (bool)$instance?->isRelational(),
        ];
    }
}
