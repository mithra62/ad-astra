<?php

namespace AdAstra\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/**
 * @mixin \AdAstra\Models\FieldLayout\TabElement
 */
#[OA\Schema(
    schema: 'FieldLayoutTabElement',
    title: 'Field Layout Tab Element',
    description: 'A field placed on a tab, with the per-placement overrides (required, label, instructions, ...).',
    properties: [
        new OA\Property(property: 'id', type: 'integer', format: 'int64', description: 'Primary key'),
        new OA\Property(property: 'field_layout_tab_id', type: 'integer'),
        new OA\Property(property: 'field_id', type: 'integer'),
        new OA\Property(property: 'required', type: 'boolean'),
        new OA\Property(property: 'hidden', type: 'boolean'),
        new OA\Property(property: 'readonly', type: 'boolean'),
        new OA\Property(property: 'disabled', type: 'boolean'),
        new OA\Property(property: 'label', type: 'string', nullable: true, description: 'Overrides the field\'s label on this layout'),
        new OA\Property(property: 'instructions', type: 'string', nullable: true, description: 'Overrides the field\'s instructions on this layout'),
        new OA\Property(property: 'schema_property', type: 'string', nullable: true, description: 'schema.org property this element maps to'),
        new OA\Property(property: 'sort_order', type: 'integer'),
        new OA\Property(property: 'field', ref: '#/components/schemas/Field'),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
    ]
)]
class FieldLayoutTabElementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'field_layout_tab_id' => $this->field_layout_tab_id,
            'field_id' => $this->field_id,
            'required' => (bool)$this->required,
            'hidden' => (bool)$this->hidden,
            'readonly' => (bool)$this->readonly,
            'disabled' => (bool)$this->disabled,
            'label' => $this->label,
            'instructions' => $this->instructions,
            'schema_property' => $this->schema_property,
            'sort_order' => $this->sort_order,
            'field' => $this->whenLoaded('field', fn () => $this->field ? new FieldResource($this->field) : null),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
