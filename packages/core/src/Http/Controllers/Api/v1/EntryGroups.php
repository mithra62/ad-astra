<?php

namespace AdAstra\Http\Controllers\Api\v1;

use AdAstra\Facades\EntryGroups as EntryGroupsFacade;
use AdAstra\Http\Controllers\Api\Controller;
use AdAstra\Http\Requests\Entry\Group\EditEntryGroupRequest;
use AdAstra\Http\Requests\Entry\Group\StoreEntryGroupRequest;
use AdAstra\Http\Resources\Api\EntryGroupCollection;
use AdAstra\Http\Resources\Api\CategoryResource;
use AdAstra\Http\Resources\Api\EntryGroupResource;
use AdAstra\Http\Resources\Api\EntryTypeResource;
use AdAstra\Http\Resources\Api\FieldLayoutResource;
use AdAstra\Http\Resources\Api\StatusResource;
use AdAstra\Models\EntryAuthor;
use AdAstra\Models\EntryGroup;
use AdAstra\Models\FieldLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'Entry Groups',
    description: 'Manage entry groups. An entry group is a named collection of entries with a shared status group, field layout, and optional category groups.'
)]
class EntryGroups extends Controller
{
    // -------------------------------------------------------------------------
    // index
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/v1/entry-groups',
        operationId: 'getEntryGroups',
        summary: 'List all entry groups',
        description: 'Returns a paginated list of entry groups including entry and entry-type counts.',
        security: [['sanctum' => []]],
        tags: ['Entry Groups'],
        parameters: [
            new OA\Parameter(name: 'limit', in: 'query', required: false, description: 'Results per page (max 100)', schema: new OA\Schema(type: 'integer', default: 10)),
            new OA\Parameter(name: 'page', in: 'query', required: false, description: 'Page number', schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'sort', in: 'query', required: false, description: 'Column to sort by', schema: new OA\Schema(type: 'string', default: 'id')),
            new OA\Parameter(name: 'direction', in: 'query', required: false, description: 'Sort direction', schema: new OA\Schema(type: 'string', enum: ['asc', 'desc'], default: 'asc')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful operation',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/EntryGroup')),
                        new OA\Property(property: 'meta', type: 'array', items: new OA\Items(ref: '#/components/schemas/Meta')),
                        new OA\Property(property: 'links', type: 'array', items: new OA\Items(ref: '#/components/schemas/Links')),
                        new OA\Property(property: 'pagination_info', type: 'array', items: new OA\Items(ref: '#/components/schemas/PaginationInfo')),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function index(Request $request): EntryGroupCollection
    {
        if (!$this->can('read entry groups')) {
            abort(404);
        }

        $query = EntryGroup::withCount(['entries', 'entryTypes']);

        $query->orderBy(
            $this->sort($request, ['id', 'name', 'handle', 'created_at', 'updated_at']),
            $this->sortDir($request),
        );

        return new EntryGroupCollection($query->paginate($this->limit($request)));
    }

    // -------------------------------------------------------------------------
    // store
    // -------------------------------------------------------------------------

    #[OA\Post(
        path: '/api/v1/entry-groups',
        operationId: 'createEntryGroup',
        summary: 'Create a new entry group',
        security: [['sanctum' => []]],
        tags: ['Entry Groups'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'handle', 'status_group_id'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255, description: 'Human-readable name', example: 'Blog Posts'),
                    new OA\Property(property: 'handle', type: 'string', maxLength: 255, description: 'URL-safe identifier (must be unique)', example: 'blog-posts'),
                    new OA\Property(property: 'description', type: 'string', nullable: true, description: 'Optional description'),
                    new OA\Property(property: 'sort_order', type: 'integer', nullable: true, description: 'Display sort position', example: 1),
                    new OA\Property(property: 'status_group_id', type: 'integer', description: 'ID of the status group to use', example: 1),
                    new OA\Property(property: 'field_layout_id', type: 'integer', nullable: true, description: 'ID of an optional field layout'),
                    new OA\Property(property: 'category_groups', type: 'array', nullable: true, items: new OA\Items(type: 'integer'), description: 'IDs of category groups to attach'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Entry group created',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/EntryGroup')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function store(StoreEntryGroupRequest $request): JsonResponse
    {
        $group = EntryGroupsFacade::create($request->validated());

        return (new EntryGroupResource($group->loadCount(['entries', 'entryTypes'])->load(['entryTypes', 'categoryGroups'])))
            ->response()
            ->setStatusCode(201);
    }

    // -------------------------------------------------------------------------
    // show
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/v1/entry-groups/{group}',
        operationId: 'getEntryGroup',
        summary: 'Get a single entry group',
        security: [['sanctum' => []]],
        tags: ['Entry Groups'],
        parameters: [
            new OA\Parameter(name: 'group', in: 'path', required: true, description: 'ID of the entry group', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful operation',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/EntryGroup')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function show(int $group): EntryGroupResource
    {
        if (!$this->can('read entry groups')) {
            abort(404);
        }

        $model = EntryGroup::withCount(['entries', 'entryTypes'])
            ->with(['entryTypes', 'categoryGroups'])
            ->find($group);

        if (!$model instanceof EntryGroup) {
            abort(404);
        }

        // One grouped query: how many of the group's entries sit in each status.
        // toBase() keeps global scopes but returns plain rows, since these
        // aggregate rows are not Entry models.
        $statusCounts = $model->entries()
            ->toBase()
            ->selectRaw('status_id, status_handle, COUNT(*) as count')
            ->groupBy('status_id', 'status_handle')
            ->get()
            ->map(fn ($row) => [
                'status_id' => $row->status_id,
                'status_handle' => $row->status_handle,
                'count' => (int)$row->count,
            ])
            ->values();

        return (new EntryGroupResource($model))->additional(['status_counts' => $statusCounts]);
    }

    // -------------------------------------------------------------------------
    // schema — everything the entry create/edit form needs, in one call
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/v1/entry-groups/{group}/schema',
        operationId: 'getEntryGroupSchema',
        summary: 'Get the entry form schema for a group',
        description: 'Returns what an entry create/edit form needs: the group, its entry types, every field layout they use (the group layout and each type layout, as full tab/element/field trees), the statuses, the category groups with their categories, and the eligible authors. An entry\'s fields are the group layout\'s fields plus its type layout\'s fields.',
        security: [['sanctum' => []]],
        tags: ['Entry Groups'],
        parameters: [
            new OA\Parameter(name: 'group', in: 'path', required: true, description: 'ID of the entry group', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful operation',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'group', ref: '#/components/schemas/EntryGroup'),
                                new OA\Property(property: 'entry_types', type: 'array', items: new OA\Items(ref: '#/components/schemas/EntryType')),
                                new OA\Property(property: 'field_layouts', type: 'array', description: 'Each distinct layout referenced by the group or its types (match on field_layout_id)', items: new OA\Items(ref: '#/components/schemas/FieldLayout')),
                                new OA\Property(property: 'statuses', type: 'array', items: new OA\Items(ref: '#/components/schemas/Status')),
                                new OA\Property(
                                    property: 'category_groups',
                                    type: 'array',
                                    items: new OA\Items(
                                        properties: [
                                            new OA\Property(property: 'id', type: 'integer'),
                                            new OA\Property(property: 'name', type: 'string'),
                                            new OA\Property(property: 'handle', type: 'string'),
                                            new OA\Property(property: 'categories', type: 'array', items: new OA\Items(ref: '#/components/schemas/Category')),
                                        ],
                                        type: 'object'
                                    )
                                ),
                                new OA\Property(
                                    property: 'authors',
                                    type: 'array',
                                    items: new OA\Items(
                                        properties: [
                                            new OA\Property(property: 'id', type: 'integer', description: 'User ID to send in an entry\'s authors array'),
                                            new OA\Property(property: 'display_name', type: 'string'),
                                        ],
                                        type: 'object'
                                    )
                                ),
                            ],
                            type: 'object'
                        ),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function schema(int $group): JsonResponse
    {
        if (!$this->can('read entries')) {
            abort(404);
        }

        $model = EntryGroup::withCount(['entries', 'entryTypes'])
            ->with([
                'entryTypes.entryBehavior',
                'statusGroup.statuses',
                'categoryGroups.categories',
            ])
            ->find($group);

        if (!$model instanceof EntryGroup) {
            abort(404);
        }

        $layoutIds = $model->entryTypes->pluck('field_layout_id')
            ->push($model->field_layout_id)
            ->filter()
            ->unique()
            ->values();

        $layouts = FieldLayout::with('tabs.elements.field.fieldType')
            ->whereIn('id', $layoutIds)
            ->orderBy('name')
            ->get();

        $statuses = $model->statusGroup
            ? $model->statusGroup->statuses->sortBy('sort_order')->values()
            : collect();

        // display_name is optional, so fall back to the user's own name:
        // a picker needs a label for every author.
        $authors = EntryAuthor::active()
            ->with('user')
            ->orderBy('display_name')
            ->get()
            ->map(fn (EntryAuthor $author) => [
                'id' => $author->user_id,
                'display_name' => $author->display_name ?: $author->user?->name,
            ]);

        return response()->json([
            'data' => [
                'group' => new EntryGroupResource($model),
                'entry_types' => EntryTypeResource::collection($model->entryTypes),
                'field_layouts' => FieldLayoutResource::collection($layouts),
                'statuses' => StatusResource::collection($statuses),
                'category_groups' => $model->categoryGroups->map(fn ($categoryGroup) => [
                    'id' => $categoryGroup->id,
                    'name' => $categoryGroup->name,
                    'handle' => $categoryGroup->handle,
                    'categories' => CategoryResource::collection(
                        $categoryGroup->categories->sortBy('sort_order')->values()
                    ),
                ])->values(),
                'authors' => $authors,
            ],
        ]);
    }

    // -------------------------------------------------------------------------
    // update
    // -------------------------------------------------------------------------

    #[OA\Put(
        path: '/api/v1/entry-groups/{group}',
        operationId: 'updateEntryGroup',
        summary: 'Update an entry group',
        security: [['sanctum' => []]],
        tags: ['Entry Groups'],
        parameters: [
            new OA\Parameter(name: 'group', in: 'path', required: true, description: 'ID of the entry group to update', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'handle', 'status_group_id'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'Blog Posts'),
                    new OA\Property(property: 'handle', type: 'string', maxLength: 255, example: 'blog-posts'),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                    new OA\Property(property: 'sort_order', type: 'integer', nullable: true),
                    new OA\Property(property: 'status_group_id', type: 'integer', example: 1),
                    new OA\Property(property: 'field_layout_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'category_groups', type: 'array', nullable: true, items: new OA\Items(type: 'integer')),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Entry group updated',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/EntryGroup')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function update(EditEntryGroupRequest $request, int $group): EntryGroupResource
    {
        $model = EntryGroup::find($group);

        if (!$model instanceof EntryGroup) {
            abort(404);
        }

        EntryGroupsFacade::update($model, $request->validated());

        return new EntryGroupResource(
            $model->refresh()->loadCount(['entries', 'entryTypes'])->load(['entryTypes', 'categoryGroups'])
        );
    }

    // -------------------------------------------------------------------------
    // destroy
    // -------------------------------------------------------------------------

    #[OA\Delete(
        path: '/api/v1/entry-groups/{group}',
        operationId: 'deleteEntryGroup',
        summary: 'Delete an entry group',
        description: 'Permanently deletes the entry group and all of its entries.',
        security: [['sanctum' => []]],
        tags: ['Entry Groups'],
        parameters: [
            new OA\Parameter(name: 'group', in: 'path', required: true, description: 'ID of the entry group to delete', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 204, description: 'Deleted successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function destroy(int $group): JsonResponse
    {
        if (!$this->can('delete entry group')) {
            abort(403);
        }

        $model = EntryGroup::find($group);

        if (!$model instanceof EntryGroup) {
            abort(404);
        }

        EntryGroupsFacade::delete($model);

        return response()->json(null, 204);
    }
}
