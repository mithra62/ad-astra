<?php

namespace AdAstra\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/**
 * @mixin \AdAstra\Models\FieldLayout\Tab
 */
#[OA\Schema(
    schema: 'FieldLayoutTab',
    title: 'Field Layout Tab',
    description: 'One tab of a field layout, holding an ordered list of elements.',
    properties: [
        new OA\Property(property: 'id', type: 'integer', format: 'int64', description: 'Primary key'),
        new OA\Property(property: 'field_layout_id', type: 'integer'),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'handle', type: 'string', description: 'Identifier, unique within the layout'),
        new OA\Property(property: 'sort_order', type: 'integer'),
        new OA\Property(property: 'elements_count', type: 'integer', description: 'Number of elements (when counted)'),
        new OA\Property(property: 'elements', type: 'array', items: new OA\Items(ref: '#/components/schemas/FieldLayoutTabElement')),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
    ]
)]
class FieldLayoutTabResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'field_layout_id' => $this->field_layout_id,
            'name' => $this->name,
            'handle' => $this->handle,
            'sort_order' => $this->sort_order,
            'elements_count' => $this->whenCounted('elements'),
            'elements' => FieldLayoutTabElementResource::collection($this->whenLoaded('elements')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
