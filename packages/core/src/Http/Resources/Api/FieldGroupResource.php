<?php

namespace AdAstra\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/**
 * @mixin \AdAstra\Models\Field\Group
 */
#[OA\Schema(
    schema: 'FieldGroup',
    title: 'Field Group',
    description: 'A named bucket of fields. Field layouts draw their available fields from the groups attached to them.',
    properties: [
        new OA\Property(property: 'id', type: 'integer', format: 'int64', description: 'Primary key'),
        new OA\Property(property: 'name', type: 'string', description: 'Human-readable name'),
        new OA\Property(property: 'handle', type: 'string', description: 'Unique identifier'),
        new OA\Property(property: 'description', type: 'string', nullable: true),
        new OA\Property(property: 'fields_count', type: 'integer', description: 'Number of fields in the group (when counted)'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
    ]
)]
class FieldGroupResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'handle' => $this->handle,
            'description' => $this->description,
            'fields_count' => $this->whenCounted('fields'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
