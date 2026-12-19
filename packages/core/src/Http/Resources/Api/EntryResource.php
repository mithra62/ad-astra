<?php

namespace AdAstra\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/**
 * @mixin \AdAstra\Models\Entry
 */
#[OA\Schema(
    schema: 'Entry',
    title: 'Entry',
    description: 'A content entry belonging to an entry group.',
    properties: [
        new OA\Property(property: 'id', type: 'integer', format: 'int64', description: 'Primary key'),
        new OA\Property(property: 'entry_group_id', type: 'integer', format: 'int64', description: 'ID of the entry group this entry belongs to'),
        new OA\Property(property: 'entry_type_id', type: 'integer', format: 'int64', description: 'ID of the entry type for this entry'),
        new OA\Property(property: 'title', type: 'string', description: 'Human-readable title'),
        new OA\Property(property: 'handle', type: 'string', description: 'URL-safe identifier within the group'),
        new OA\Property(property: 'status_handle', type: 'string', nullable: true, description: 'Handle of the current status'),
        new OA\Property(property: 'status_is_public', type: 'boolean', description: 'Whether the current status is publicly visible'),
        new OA\Property(property: 'published_at', type: 'string', format: 'date-time', nullable: true, description: 'Date/time the entry was published'),
        new OA\Property(
            property: 'entry_type',
            type: 'object',
            nullable: true,
            description: 'The entry type (when loaded)',
            properties: [
                new OA\Property(property: 'id', type: 'integer'),
                new OA\Property(property: 'handle', type: 'string'),
                new OA\Property(property: 'title', type: 'string'),
            ]
        ),
        new OA\Property(
            property: 'tree',
            type: 'object',
            nullable: true,
            description: 'The Entry Tree node; null when the entry has none. parent_entry_id and parent are present on single-entry responses.',
            properties: [
                new OA\Property(property: 'uri', type: 'string'),
                new OA\Property(property: 'handle', type: 'string'),
                new OA\Property(property: 'depth', type: 'integer'),
                new OA\Property(property: 'sort_order', type: 'integer'),
                new OA\Property(property: 'template', type: 'string', nullable: true),
                new OA\Property(property: 'is_home', type: 'boolean'),
                new OA\Property(property: 'redirect_url', type: 'string', nullable: true),
                new OA\Property(property: 'redirect_status', type: 'integer'),
                new OA\Property(property: 'parent_entry_id', type: 'integer', nullable: true),
                new OA\Property(
                    property: 'parent',
                    type: 'object',
                    nullable: true,
                    properties: [
                        new OA\Property(property: 'id', type: 'integer'),
                        new OA\Property(property: 'title', type: 'string', nullable: true),
                        new OA\Property(property: 'uri', type: 'string'),
                    ]
                ),
            ]
        ),
        new OA\Property(
            property: 'fields',
            type: 'object',
            nullable: true,
            description: 'Dynamic custom field values keyed by field handle',
            additionalProperties: new OA\AdditionalProperties(type: 'string')
        ),
        new OA\Property(
            property: 'authors',
            type: 'array',
            nullable: true,
            items: new OA\Items(
                properties: [
                    new OA\Property(property: 'id', type: 'integer', description: 'The user ID of the author'),
                    new OA\Property(property: 'display_name', type: 'string', description: 'The author display name (falls back to username)'),
                ]
            ),
            description: 'Eligible authors assigned to this entry (included when eager-loaded)'
        ),
        new OA\Property(
            property: 'categories',
            type: 'array',
            nullable: true,
            items: new OA\Items(ref: '#/components/schemas/RelatedItem'),
            description: 'Categories assigned to this entry (included when eager-loaded)'
        ),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
    ]
)]
class EntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'entry_group_id' => $this->entry_group_id,
            'entry_type_id' => $this->entry_type_id,
            'title' => $this->title,
            'handle' => $this->handle,
            'status_handle' => $this->status_handle,
            'status_is_public' => $this->status_is_public,
            'published_at' => $this->published_at,
            'fields' => $this->fieldArray(),
            'authors' => $this->whenLoaded(
                'authors',
                fn () => $this->authors->map(fn ($a) => [
                    'id' => $a->user_id,
                    'display_name' => $a->display_name,
                ])
            ),
            'categories' => $this->whenLoaded(
                'categories',
                fn () => $this->categories->map(fn ($c) => ['id' => $c->id, 'title' => $c->name])
            ),
            'entry_type' => $this->whenLoaded(
                'entryType',
                fn () => $this->entryType ? [
                    'id' => $this->entryType->id,
                    'handle' => $this->entryType->handle,
                    'title' => $this->entryType->name,
                ] : null
            ),
            'tree' => $this->whenLoaded('entryTree', fn () => $this->treeArray()),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * The entry's Entry Tree node, or null when it has none. The parent is
     * included only when the controller loaded it (single-entry responses).
     *
     * @return array<string, mixed>|null
     */
    private function treeArray(): ?array
    {
        $node = $this->entryTree;

        if (!$node) {
            return null;
        }

        $tree = [
            'uri' => $node->uri,
            'handle' => $node->handle,
            'depth' => $node->depth,
            'sort_order' => $node->sort_order,
            'template' => $node->template,
            'is_home' => (bool)$node->is_home,
            'redirect_url' => $node->redirect_url,
            'redirect_status' => $node->redirect_status,
        ];

        if ($node->relationLoaded('parent')) {
            $parent = $node->parent;
            $tree['parent_entry_id'] = $parent?->entry_id;
            $tree['parent'] = $parent ? [
                'id' => $parent->entry_id,
                'title' => $parent->relationLoaded('entry') ? $parent->entry?->title : null,
                'uri' => $parent->uri,
            ] : null;
        }

        return $tree;
    }
}
