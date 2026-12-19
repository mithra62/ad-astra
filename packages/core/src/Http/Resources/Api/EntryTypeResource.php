<?php

namespace AdAstra\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/**
 * @mixin \AdAstra\Models\EntryType
 */
#[OA\Schema(
    schema: 'EntryType',
    title: 'Entry Type',
    description: 'A typed entry schema. Belongs to at most one entry group and binds a field layout and an optional behavior.',
    properties: [
        new OA\Property(property: 'id', type: 'integer', format: 'int64', description: 'Primary key'),
        new OA\Property(property: 'entry_group_id', type: 'integer', nullable: true, description: 'Owning entry group; null while unassigned'),
        new OA\Property(property: 'entry_behavior_id', type: 'integer', nullable: true, description: 'Bound entry behavior'),
        new OA\Property(property: 'field_layout_id', type: 'integer', nullable: true, description: 'Field layout applied to entries of this type'),
        new OA\Property(property: 'name', type: 'string', description: 'Human-readable name'),
        new OA\Property(property: 'handle', type: 'string', description: 'Identifier, unique within the entry group'),
        new OA\Property(property: 'default_template', type: 'string', nullable: true, description: 'Template used when a tree node sets none'),
        new OA\Property(property: 'has_entry_tree', type: 'boolean', description: 'Whether entries of this type get an Entry Tree node'),
        new OA\Property(property: 'max_depth', type: 'integer', nullable: true, description: 'Deepest tree level allowed; 0 for no limit'),
        new OA\Property(property: 'allowed_parent_types', type: 'array', items: new OA\Items(type: 'string'), description: 'Entry type handles allowed as tree parents'),
        new OA\Property(property: 'sort_order', type: 'integer', description: 'Display sort position'),
        new OA\Property(property: 'entries_count', type: 'integer', description: 'Number of entries of this type (when counted)'),
        new OA\Property(property: 'entry_behavior', ref: '#/components/schemas/EntryBehavior', nullable: true),
        new OA\Property(property: 'entry_group', ref: '#/components/schemas/RelatedItem', nullable: true),
        new OA\Property(property: 'field_layout', ref: '#/components/schemas/RelatedItem', nullable: true),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
    ]
)]
class EntryTypeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'entry_group_id' => $this->entry_group_id,
            'entry_behavior_id' => $this->entry_behavior_id,
            'field_layout_id' => $this->field_layout_id,
            'name' => $this->name,
            'handle' => $this->handle,
            'default_template' => $this->default_template,
            'has_entry_tree' => (bool)$this->has_entry_tree,
            'max_depth' => $this->max_depth,
            'allowed_parent_types' => $this->allowed_parent_types ?? [],
            'sort_order' => $this->sort_order,
            'entries_count' => $this->whenCounted('entries'),
            'entry_behavior' => $this->whenLoaded(
                'entryBehavior',
                fn () => $this->entryBehavior ? new EntryBehaviorResource($this->entryBehavior) : null
            ),
            'entry_group' => $this->whenLoaded(
                'entryGroup',
                fn () => $this->entryGroup ? ['id' => $this->entryGroup->id, 'title' => $this->entryGroup->name] : null
            ),
            'field_layout' => $this->whenLoaded(
                'fieldLayout',
                fn () => $this->fieldLayout ? ['id' => $this->fieldLayout->id, 'title' => $this->fieldLayout->name] : null
            ),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
