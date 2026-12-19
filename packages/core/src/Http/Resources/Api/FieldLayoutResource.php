<?php

namespace AdAstra\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/**
 * @mixin \AdAstra\Models\FieldLayout
 */
#[OA\Schema(
    schema: 'FieldLayout',
    title: 'Field Layout',
    description: 'Arranges fields into ordered tabs. Single-layout responses carry the whole tree: tabs, their elements, and each element\'s field.',
    properties: [
        new OA\Property(property: 'id', type: 'integer', format: 'int64', description: 'Primary key'),
        new OA\Property(property: 'name', type: 'string', description: 'Human-readable name'),
        new OA\Property(property: 'handle', type: 'string', description: 'Unique identifier'),
        new OA\Property(property: 'tabs_count', type: 'integer', description: 'Number of tabs (when counted)'),
        new OA\Property(property: 'field_groups', type: 'array', description: 'Field groups this layout draws its available fields from; empty means every field is available', items: new OA\Items(ref: '#/components/schemas/RelatedItem')),
        new OA\Property(property: 'entry_groups', type: 'array', description: 'Entry groups using this layout', items: new OA\Items(ref: '#/components/schemas/RelatedItem')),
        new OA\Property(property: 'entry_types', type: 'array', description: 'Entry types using this layout', items: new OA\Items(ref: '#/components/schemas/RelatedItem')),
        new OA\Property(property: 'tabs', type: 'array', items: new OA\Items(ref: '#/components/schemas/FieldLayoutTab')),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
    ]
)]
class FieldLayoutResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $related = fn ($items) => $items->map(fn ($item) => ['id' => $item->id, 'title' => $item->name])->values();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'handle' => $this->handle,
            'tabs_count' => $this->whenCounted('tabs'),
            'field_groups' => $this->whenLoaded('fieldGroups', fn () => $related($this->fieldGroups)),
            'entry_groups' => $this->whenLoaded('entryGroups', fn () => $related($this->entryGroups)),
            'entry_types' => $this->whenLoaded('entryTypes', fn () => $related($this->entryTypes)),
            'tabs' => FieldLayoutTabResource::collection($this->whenLoaded('tabs')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
