<?php

namespace AdAstra\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;
use Throwable;

/**
 * @mixin \AdAstra\Models\Media
 */
#[OA\Schema(
    schema: 'Media',
    title: 'Media',
    description: 'A stored file in a media library, with its metadata, status, custom field values and categories.',
    properties: [
        new OA\Property(property: 'id', type: 'integer', format: 'int64', description: 'Primary key'),
        new OA\Property(property: 'library_id', type: 'integer'),
        new OA\Property(property: 'name', type: 'string', description: 'Display name'),
        new OA\Property(property: 'file_name', type: 'string', description: 'Stored file name'),
        new OA\Property(property: 'original_name', type: 'string', description: 'File name as uploaded'),
        new OA\Property(property: 'mime_type', type: 'string'),
        new OA\Property(property: 'size', type: 'integer', description: 'Size in bytes'),
        new OA\Property(property: 'disk', type: 'string'),
        new OA\Property(property: 'path', type: 'string'),
        new OA\Property(property: 'sort_order', type: 'integer'),
        new OA\Property(property: 'status_handle', type: 'string', nullable: true),
        new OA\Property(property: 'status_is_public', type: 'boolean'),
        new OA\Property(property: 'is_image', type: 'boolean'),
        new OA\Property(property: 'url', type: 'string', nullable: true, description: 'URL of the file; null when the disk cannot produce one'),
        new OA\Property(property: 'fields', type: 'object', description: 'Custom field values keyed by field handle'),
        new OA\Property(property: 'library', ref: '#/components/schemas/RelatedItem'),
        new OA\Property(property: 'categories', type: 'array', items: new OA\Items(ref: '#/components/schemas/RelatedItem')),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time'),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time'),
    ]
)]
class MediaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'library_id' => $this->library_id,
            'name' => $this->name,
            'file_name' => $this->file_name,
            'original_name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'size' => $this->size,
            'disk' => $this->disk,
            'path' => $this->path,
            'sort_order' => $this->sort_order,
            'status_handle' => $this->status_handle,
            'status_is_public' => (bool)$this->status_is_public,
            'is_image' => $this->isImage(),
            'url' => $this->safeUrl(),
            'fields' => $this->whenLoaded('fieldValues', fn () => (object)$this->fieldArray()),
            'library' => $this->whenLoaded(
                'library',
                fn () => $this->library ? ['id' => $this->library->id, 'title' => $this->library->name] : null
            ),
            'categories' => $this->whenLoaded(
                'categories',
                fn () => $this->categories->map(fn ($c) => ['id' => $c->id, 'title' => $c->name])->values()
            ),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * Some disks cannot build a URL (no url configured, missing credentials);
     * that must not fail a whole listing.
     */
    private function safeUrl(): ?string
    {
        try {
            return $this->url();
        } catch (Throwable) {
            return null;
        }
    }
}
