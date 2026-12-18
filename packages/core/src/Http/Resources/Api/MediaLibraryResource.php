<?php

namespace AdAstra\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/**
 * @mixin \AdAstra\Models\Media\Library
 */
#[OA\Schema(
    schema: 'MediaLibrary',
    title: 'Media Library',
    description: 'An upload container: storage disk, allowed file types, size limit, and the optional status group, field layout and category groups its media use.',
    properties: [
        new OA\Property(property: 'id', type: 'integer', format: 'int64', description: 'Primary key'),
        new OA\Property(property: 'name', type: 'string'),
        new OA\Property(property: 'handle', type: 'string', description: 'Unique identifier'),
        new OA\Property(property: 'adapter', type: 'string', description: 'Filesystem disk the library stores to'),
        new OA\Property(property: 'adapter_settings', type: 'object', nullable: true),
        new OA\Property(property: 'allowed_types', type: 'array', nullable: true, description: 'Allowed MIME types; empty means any', items: new OA\Items(type: 'string')),
        new OA\Property(property: 'max_size', type: 'integer', nullable: true, description: 'Maximum upload size in MB; 0 for no limit'),
        new OA\Property(property: 'sort_order', type: 'integer'),
        new OA\Property(property: 'status_group_id', type: 'integer', nullable: true),
        new OA\Property(property: 'field_layout_id', type: 'integer', nullable: true, description: 'Field layout for this library\'s media; fetch it from /api/v1/field-layouts/{id}'),
        new OA\Property(property: 'media_count', type: 'integer', description: 'Number of media items (when counted)'),
        new OA\Property(property: 'status_group', ref: '#/components/schemas/RelatedItem', nullable: true),
        new OA\Property(property: 'category_groups', type: 'array', items: new OA\Items(ref: '#/components/schemas/RelatedItem')),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
    ]
)]
class MediaLibraryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'handle' => $this->handle,
            'adapter' => $this->adapter,
            'adapter_settings' => $this->adapter_settings,
            'allowed_types' => $this->allowed_types,
            'max_size' => $this->max_size,
            'sort_order' => $this->sort_order,
            'status_group_id' => $this->status_group_id,
            'field_layout_id' => $this->field_layout_id,
            'media_count' => $this->whenCounted('media'),
            'status_group' => $this->whenLoaded(
                'statusGroup',
                fn () => $this->statusGroup ? ['id' => $this->statusGroup->id, 'title' => $this->statusGroup->name] : null
            ),
            'category_groups' => $this->whenLoaded(
                'categoryGroups',
                fn () => $this->categoryGroups->map(fn ($g) => ['id' => $g->id, 'title' => $g->name])->values()
            ),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
