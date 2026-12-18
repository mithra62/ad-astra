<?php

namespace AdAstra\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/**
 * @mixin \AdAstra\Models\Field
 */
#[OA\Schema(
    schema: 'Field',
    title: 'Field',
    description: 'A configured field: a field type plus its settings. Placed on entries, categories and media through field layouts.',
    properties: [
        new OA\Property(property: 'id', type: 'integer', format: 'int64', description: 'Primary key'),
        new OA\Property(property: 'field_type_id', type: 'integer', description: 'Field type'),
        new OA\Property(property: 'name', type: 'string', description: 'Human-readable name'),
        new OA\Property(property: 'handle', type: 'string', description: 'Unique identifier; the key used in an entry\'s fields object'),
        new OA\Property(property: 'label', type: 'string', nullable: true, description: 'Form label override'),
        new OA\Property(property: 'instructions', type: 'string', nullable: true, description: 'Help text shown with the input'),
        new OA\Property(property: 'hidden', type: 'boolean'),
        new OA\Property(property: 'settings', type: 'object', description: 'Type-specific settings, keyed by setting handle'),
        new OA\Property(property: 'type', ref: '#/components/schemas/FieldType', nullable: true),
        new OA\Property(property: 'groups', type: 'array', items: new OA\Items(ref: '#/components/schemas/RelatedItem')),
        new OA\Property(property: 'layouts', type: 'array', description: 'Field layouts that place this field (single-field responses only)', items: new OA\Items(ref: '#/components/schemas/RelatedItem')),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
    ]
)]
class FieldResource extends JsonResource
{
    /**
     * Field layouts that place this field. Set by the controller on
     * single-field responses; omitted from listings.
     *
     * @var array<int, array{id: int, title: string}>|null
     */
    public ?array $layouts = null;

    public function withLayouts(array $layouts): static
    {
        $this->layouts = $layouts;

        return $this;
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'field_type_id' => $this->field_type_id,
            'name' => $this->name,
            'handle' => $this->handle,
            'label' => $this->label,
            'instructions' => $this->instructions,
            'hidden' => (bool)$this->hidden,
            'settings' => (object)($this->settings ?? []),
            'type' => $this->fieldType ? new FieldTypeResource($this->fieldType) : null,
            'groups' => $this->whenLoaded(
                'groups',
                fn () => $this->groups->map(fn ($g) => ['id' => $g->id, 'title' => $g->name])
            ),
            'layouts' => $this->when($this->layouts !== null, fn () => $this->layouts),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
