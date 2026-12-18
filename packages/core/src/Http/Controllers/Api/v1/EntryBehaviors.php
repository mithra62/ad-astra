<?php

namespace AdAstra\Http\Controllers\Api\v1;

use AdAstra\Http\Controllers\Api\Controller;
use AdAstra\Http\Resources\Api\EntryBehaviorResource;
use AdAstra\Models\EntryBehavior;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use OpenApi\Attributes as OA;

class EntryBehaviors extends Controller
{
    #[OA\Get(
        path: '/api/v1/entry-behaviors',
        operationId: 'getEntryBehaviors',
        summary: 'List entry behaviors',
        description: 'Returns every registered entry behavior, ordered by name. This is the lookup list for the entry type form.',
        security: [['sanctum' => []]],
        tags: ['Entry Types'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful operation',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/EntryBehavior')),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function index(): AnonymousResourceCollection
    {
        if (!$this->can('read entry types')) {
            abort(404);
        }

        return EntryBehaviorResource::collection(EntryBehavior::orderBy('name')->get());
    }
}
