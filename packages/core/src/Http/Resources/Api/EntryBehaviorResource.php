<?php

namespace AdAstra\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use OpenApi\Attributes as OA;

/**
 * @mixin \AdAstra\Models\EntryBehavior
 */
#[OA\Schema(
    schema: 'EntryBehavior',
    title: 'Entry Behavior',
    description: 'A registered behavior (lifecycle hooks and validation) an entry type can bind to.',
    properties: [
        new OA\Property(property: 'id', type: 'integer', format: 'int64', description: 'Primary key'),
        new OA\Property(property: 'name', type: 'string', description: 'Human-readable name'),
        new OA\Property(property: 'handle', type: 'string', description: 'Unique identifier'),
        new OA\Property(property: 'class', type: 'string', description: 'Behavior registry alias, e.g. behavior.blog-post'),
        new OA\Property(property: 'description', type: 'string', nullable: true),
    ]
)]
class EntryBehaviorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'handle' => $this->handle,
            'class' => $this->class,
            'description' => $this->description,
        ];
    }
}
