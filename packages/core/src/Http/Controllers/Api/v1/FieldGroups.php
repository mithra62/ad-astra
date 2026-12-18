<?php

namespace AdAstra\Http\Controllers\Api\v1;

use AdAstra\Actions\Field\Group\CreateNewFieldGroup;
use AdAstra\Actions\Field\Group\EditFieldGroup;
use AdAstra\Http\Controllers\Api\Controller;
use AdAstra\Http\Requests\Field\Group\EditFieldGroupRequest;
use AdAstra\Http\Requests\Field\Group\StoreFieldGroupRequest;
use AdAstra\Http\Resources\Api\FieldGroupCollection;
use AdAstra\Http\Resources\Api\FieldGroupResource;
use AdAstra\Models\Field\Group as FieldGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'Field Groups',
    description: 'Manage field groups: the buckets fields are created in and field layouts draw from.'
)]
class FieldGroups extends Controller
{
    // -------------------------------------------------------------------------
    // index
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/v1/field-groups',
        operationId: 'getFieldGroups',
        summary: 'List field groups',
        security: [['sanctum' => []]],
        tags: ['Field Groups'],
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
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/FieldGroup')),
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
    public function index(Request $request): FieldGroupCollection
    {
        if (!$this->can('read field groups')) {
            abort(404);
        }

        $query = FieldGroup::withCount('fields');

        $query->orderBy(
            $this->sort($request, ['id', 'name', 'handle', 'created_at', 'updated_at']),
            $this->sortDir($request),
        );

        return new FieldGroupCollection($query->paginate($this->limit($request)));
    }

    // -------------------------------------------------------------------------
    // store — reuses AdAstra\Http\Requests\Field\Group\StoreFieldGroupRequest
    // -------------------------------------------------------------------------

    #[OA\Post(
        path: '/api/v1/field-groups',
        operationId: 'createFieldGroup',
        summary: 'Create a field group',
        security: [['sanctum' => []]],
        tags: ['Field Groups'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'handle'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'SEO'),
                    new OA\Property(property: 'handle', type: 'string', maxLength: 255, example: 'seo'),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Field group created',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/FieldGroup')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function store(StoreFieldGroupRequest $request): JsonResponse
    {
        $group = app(CreateNewFieldGroup::class)->create($request->validated());

        return (new FieldGroupResource($group->loadCount('fields')))
            ->response()
            ->setStatusCode(201);
    }

    // -------------------------------------------------------------------------
    // show
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/v1/field-groups/{group}',
        operationId: 'getFieldGroup',
        summary: 'Get a single field group',
        description: 'The group\'s fields are listed at /api/v1/field-groups/{group}/fields.',
        security: [['sanctum' => []]],
        tags: ['Field Groups'],
        parameters: [
            new OA\Parameter(name: 'group', in: 'path', required: true, description: 'ID of the field group', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful operation',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/FieldGroup')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function show(int $group): FieldGroupResource
    {
        if (!$this->can('read field groups')) {
            abort(404);
        }

        $fieldGroup = FieldGroup::withCount('fields')->find($group);

        if (!$fieldGroup instanceof FieldGroup) {
            abort(404);
        }

        return new FieldGroupResource($fieldGroup);
    }

    // -------------------------------------------------------------------------
    // update — EditFieldGroupRequest reads route('group') for the unique ignore
    // -------------------------------------------------------------------------

    #[OA\Put(
        path: '/api/v1/field-groups/{group}',
        operationId: 'updateFieldGroup',
        summary: 'Update a field group',
        security: [['sanctum' => []]],
        tags: ['Field Groups'],
        parameters: [
            new OA\Parameter(name: 'group', in: 'path', required: true, description: 'ID of the field group', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'handle'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255),
                    new OA\Property(property: 'handle', type: 'string', maxLength: 255),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Field group updated',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/FieldGroup')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function update(EditFieldGroupRequest $request, int $group): FieldGroupResource
    {
        $fieldGroup = FieldGroup::find($group);

        if (!$fieldGroup instanceof FieldGroup) {
            abort(404);
        }

        app(EditFieldGroup::class)->edit($fieldGroup, $request->validated());

        return new FieldGroupResource($fieldGroup->refresh()->loadCount('fields'));
    }

    // -------------------------------------------------------------------------
    // destroy — DeleteFieldGroupRequest requires confirm_removal (UI gate only)
    //   so authorization is handled inline here
    // -------------------------------------------------------------------------

    #[OA\Delete(
        path: '/api/v1/field-groups/{group}',
        operationId: 'deleteFieldGroup',
        summary: 'Delete a field group',
        security: [['sanctum' => []]],
        tags: ['Field Groups'],
        parameters: [
            new OA\Parameter(name: 'group', in: 'path', required: true, description: 'ID of the field group', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 204, description: 'Field group deleted'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function destroy(int $group): JsonResponse
    {
        if (!$this->can('delete field group')) {
            abort(403);
        }

        $fieldGroup = FieldGroup::find($group);

        if (!$fieldGroup instanceof FieldGroup) {
            abort(404);
        }

        $fieldGroup->delete();

        return response()->json(null, 204);
    }
}
