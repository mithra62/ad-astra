<?php

namespace AdAstra\Http\Controllers\Api\v1;

use AdAstra\Facades\EntryTypes as EntryTypeService;
use AdAstra\Http\Controllers\Api\Controller;
use AdAstra\Http\Requests\Entry\Type\EditEntryTypeRequest;
use AdAstra\Http\Requests\Entry\Type\StoreEntryTypeRequest;
use AdAstra\Http\Resources\Api\EntryTypeCollection;
use AdAstra\Http\Resources\Api\EntryTypeResource;
use AdAstra\Models\EntryType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'Entry Types',
    description: 'Manage entry types: the typed schemas (field layout, behavior, Entry Tree rules) an entry group offers.'
)]
class EntryTypes extends Controller
{
    private const RELATIONS = ['entryBehavior', 'entryGroup', 'fieldLayout'];

    // -------------------------------------------------------------------------
    // index
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/v1/entry-types',
        operationId: 'getEntryTypes',
        summary: 'List entry types',
        description: 'Returns a paginated list of entry types. Use assignable_to to get the types an entry group form may offer: unassigned types plus those the group already owns.',
        security: [['sanctum' => []]],
        tags: ['Entry Types'],
        parameters: [
            new OA\Parameter(name: 'limit', in: 'query', required: false, description: 'Results per page (max 100)', schema: new OA\Schema(type: 'integer', default: 10)),
            new OA\Parameter(name: 'page', in: 'query', required: false, description: 'Page number', schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'sort', in: 'query', required: false, description: 'Column to sort by', schema: new OA\Schema(type: 'string', default: 'id')),
            new OA\Parameter(name: 'direction', in: 'query', required: false, description: 'Sort direction', schema: new OA\Schema(type: 'string', enum: ['asc', 'desc'], default: 'asc')),
            new OA\Parameter(name: 'entry_group_id', in: 'query', required: false, description: 'Only types owned by this entry group', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'unassigned', in: 'query', required: false, description: 'When true, only types not attached to any entry group', schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(name: 'assignable_to', in: 'query', required: false, description: 'Entry group ID: unassigned types plus the types this group owns', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful operation',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/EntryType')),
                        new OA\Property(property: 'meta', ref: '#/components/schemas/Meta'),
                        new OA\Property(property: 'links', ref: '#/components/schemas/Links'),
                        new OA\Property(property: 'pagination_info', ref: '#/components/schemas/PaginationInfo'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function index(Request $request): EntryTypeCollection
    {
        if (!$this->can('read entry types')) {
            abort(404);
        }

        $query = EntryType::with(self::RELATIONS)->withCount('entries');

        if ($request->filled('entry_group_id')) {
            $query->where('entry_group_id', $request->integer('entry_group_id'));
        }

        if ($request->boolean('unassigned')) {
            $query->whereNull('entry_group_id');
        }

        if ($request->filled('assignable_to')) {
            $groupId = $request->integer('assignable_to');
            $query->where(function ($q) use ($groupId) {
                $q->whereNull('entry_group_id')->orWhere('entry_group_id', $groupId);
            });
        }

        $query->orderBy(
            $this->sort($request, ['id', 'name', 'handle', 'sort_order', 'created_at', 'updated_at']),
            $this->sortDir($request),
        );

        return new EntryTypeCollection($query->paginate($this->limit($request)));
    }

    // -------------------------------------------------------------------------
    // store — reuses AdAstra\Http\Requests\Entry\Type\StoreEntryTypeRequest
    // -------------------------------------------------------------------------

    #[OA\Post(
        path: '/api/v1/entry-types',
        operationId: 'createEntryType',
        summary: 'Create an entry type',
        description: 'Creates an unassigned entry type. Attach it to an entry group through the entry group endpoints (entry_type_ids).',
        security: [['sanctum' => []]],
        tags: ['Entry Types'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'handle', 'field_layout_id'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'Article'),
                    new OA\Property(property: 'handle', type: 'string', maxLength: 255, example: 'article'),
                    new OA\Property(property: 'field_layout_id', type: 'integer', description: 'Field layout for entries of this type'),
                    new OA\Property(property: 'entry_behavior_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'sort_order', type: 'integer', nullable: true, minimum: 0),
                    new OA\Property(property: 'has_entry_tree', type: 'boolean', nullable: true),
                    new OA\Property(property: 'max_depth', type: 'integer', nullable: true, minimum: 0, maximum: 10),
                    new OA\Property(property: 'allowed_parent_types', type: 'array', nullable: true, items: new OA\Items(type: 'string')),
                    new OA\Property(property: 'default_template', type: 'string', nullable: true, maxLength: 255),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Entry type created',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/EntryType')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function store(StoreEntryTypeRequest $request): JsonResponse
    {
        $type = EntryTypeService::create($request->validated());

        return (new EntryTypeResource($type->load(self::RELATIONS)->loadCount('entries')))
            ->response()
            ->setStatusCode(201);
    }

    // -------------------------------------------------------------------------
    // show
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/v1/entry-types/{id}',
        operationId: 'getEntryType',
        summary: 'Get a single entry type',
        security: [['sanctum' => []]],
        tags: ['Entry Types'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'ID of the entry type', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful operation',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/EntryType')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function show(int $id): EntryTypeResource
    {
        if (!$this->can('read entry types')) {
            abort(404);
        }

        $type = EntryType::with(self::RELATIONS)->withCount('entries')->find($id);

        if (!$type instanceof EntryType) {
            abort(404);
        }

        return new EntryTypeResource($type);
    }

    // -------------------------------------------------------------------------
    // update — EditEntryTypeRequest reads route('id') for the unique ignore,
    //   which is why this resource's route parameter is {id}
    // -------------------------------------------------------------------------

    #[OA\Put(
        path: '/api/v1/entry-types/{id}',
        operationId: 'updateEntryType',
        summary: 'Update an entry type',
        security: [['sanctum' => []]],
        tags: ['Entry Types'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'ID of the entry type', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'handle'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255),
                    new OA\Property(property: 'handle', type: 'string', maxLength: 255),
                    new OA\Property(property: 'field_layout_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'entry_behavior_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'sort_order', type: 'integer', nullable: true, minimum: 0),
                    new OA\Property(property: 'has_entry_tree', type: 'boolean', nullable: true),
                    new OA\Property(property: 'max_depth', type: 'integer', nullable: true, minimum: 0, maximum: 10),
                    new OA\Property(property: 'allowed_parent_types', type: 'array', nullable: true, items: new OA\Items(type: 'string')),
                    new OA\Property(property: 'default_template', type: 'string', nullable: true, maxLength: 255),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Entry type updated',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/EntryType')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function update(EditEntryTypeRequest $request, int $id): EntryTypeResource
    {
        $type = EntryTypeService::find($id);

        if (!$type instanceof EntryType) {
            abort(404);
        }

        $type = EntryTypeService::update($type, $request->validated());

        return new EntryTypeResource($type->load(self::RELATIONS)->loadCount('entries'));
    }

    // -------------------------------------------------------------------------
    // destroy — DeleteEntryTypeRequest requires confirm_removal (UI gate only)
    //   so authorization is handled inline here
    // -------------------------------------------------------------------------

    #[OA\Delete(
        path: '/api/v1/entry-types/{id}',
        operationId: 'deleteEntryType',
        summary: 'Delete an entry type',
        description: 'Deletes the entry type. Entries of this type are removed by the database cascade.',
        security: [['sanctum' => []]],
        tags: ['Entry Types'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'ID of the entry type', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 204, description: 'Entry type deleted'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function destroy(int $id): JsonResponse
    {
        if (!$this->can('delete entry type')) {
            abort(403);
        }

        $type = EntryTypeService::find($id);

        if (!$type instanceof EntryType) {
            abort(404);
        }

        EntryTypeService::delete($type);

        return response()->json(null, 204);
    }
}
