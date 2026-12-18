<?php

namespace AdAstra\Http\Controllers\Api\v1;

use AdAstra\Actions\FieldLayout\CreateNewFieldLayout;
use AdAstra\Actions\FieldLayout\DeleteFieldLayout;
use AdAstra\Actions\FieldLayout\EditFieldLayout;
use AdAstra\Http\Controllers\Api\Controller;
use AdAstra\Http\Requests\FieldLayout\EditFieldLayoutRequest;
use AdAstra\Http\Requests\FieldLayout\StoreFieldLayoutRequest;
use AdAstra\Http\Resources\Api\FieldLayoutCollection;
use AdAstra\Http\Resources\Api\FieldLayoutResource;
use AdAstra\Models\FieldLayout;
use AdAstra\Support\UserFieldLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'Field Layouts',
    description: 'Manage field layouts, their tabs, and the fields placed on each tab.'
)]
class FieldLayouts extends Controller
{
    /**
     * The whole layout tree plus where the layout is used — what the layout
     * edit screen, and any form rendered from a layout, needs in one call.
     */
    public const TREE = [
        'tabs.elements.field.fieldType',
        'fieldGroups',
        'entryGroups',
        'entryTypes',
    ];

    // -------------------------------------------------------------------------
    // index
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/v1/field-layouts',
        operationId: 'getFieldLayouts',
        summary: 'List field layouts',
        security: [['sanctum' => []]],
        tags: ['Field Layouts'],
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
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/FieldLayout')),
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
    public function index(Request $request): FieldLayoutCollection
    {
        if (!$this->can('read field layouts')) {
            abort(404);
        }

        $query = FieldLayout::withCount('tabs')->with('fieldGroups');

        $query->orderBy(
            $this->sort($request, ['id', 'name', 'handle', 'created_at', 'updated_at']),
            $this->sortDir($request),
        );

        return new FieldLayoutCollection($query->paginate($this->limit($request)));
    }

    // -------------------------------------------------------------------------
    // store — reuses AdAstra\Http\Requests\FieldLayout\StoreFieldLayoutRequest
    // -------------------------------------------------------------------------

    #[OA\Post(
        path: '/api/v1/field-layouts',
        operationId: 'createFieldLayout',
        summary: 'Create a field layout',
        security: [['sanctum' => []]],
        tags: ['Field Layouts'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'handle'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'Article Layout'),
                    new OA\Property(property: 'handle', type: 'string', maxLength: 255, example: 'article_layout'),
                    new OA\Property(property: 'field_groups', type: 'array', nullable: true, items: new OA\Items(type: 'integer'), description: 'Field group IDs the layout may draw fields from'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Field layout created',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/FieldLayout')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function store(StoreFieldLayoutRequest $request): JsonResponse
    {
        $layout = app(CreateNewFieldLayout::class)->create($request->validated());

        return (new FieldLayoutResource($layout->load(self::TREE)))
            ->response()
            ->setStatusCode(201);
    }

    // -------------------------------------------------------------------------
    // show
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/v1/field-layouts/{id}',
        operationId: 'getFieldLayout',
        summary: 'Get a single field layout',
        description: 'Returns the full layout tree: tabs in order, each tab\'s elements in order, and each element\'s field with its type and settings.',
        security: [['sanctum' => []]],
        tags: ['Field Layouts'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'ID of the field layout', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful operation',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/FieldLayout')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function show(int $id): FieldLayoutResource
    {
        if (!$this->can('read field layouts')) {
            abort(404);
        }

        $layout = FieldLayout::with(self::TREE)->find($id);

        if (!$layout instanceof FieldLayout) {
            abort(404);
        }

        return new FieldLayoutResource($layout);
    }

    // -------------------------------------------------------------------------
    // update — EditFieldLayoutRequest reads route('id') for the unique ignore
    // -------------------------------------------------------------------------

    #[OA\Put(
        path: '/api/v1/field-layouts/{id}',
        operationId: 'updateFieldLayout',
        summary: 'Update a field layout',
        description: 'field_groups replaces the layout\'s field groups; omit it or send an empty array to detach them all.',
        security: [['sanctum' => []]],
        tags: ['Field Layouts'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'ID of the field layout', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'handle'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255),
                    new OA\Property(property: 'handle', type: 'string', maxLength: 255),
                    new OA\Property(property: 'field_groups', type: 'array', nullable: true, items: new OA\Items(type: 'integer')),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Field layout updated',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/FieldLayout')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function update(EditFieldLayoutRequest $request, int $id): FieldLayoutResource
    {
        $layout = FieldLayout::find($id);

        if (!$layout instanceof FieldLayout) {
            abort(404);
        }

        $layout = app(EditFieldLayout::class)->edit($layout, $request->validated());

        return new FieldLayoutResource($layout->load(self::TREE));
    }

    // -------------------------------------------------------------------------
    // destroy — DeleteFieldLayoutRequest requires confirm_removal (UI gate
    //   only) so authorization is handled inline here. That request also
    //   refuses to delete the User Schema layout; the same rule is applied.
    // -------------------------------------------------------------------------

    #[OA\Delete(
        path: '/api/v1/field-layouts/{id}',
        operationId: 'deleteFieldLayout',
        summary: 'Delete a field layout',
        description: 'The layout assigned to the User Schema cannot be deleted; that returns 422.',
        security: [['sanctum' => []]],
        tags: ['Field Layouts'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'ID of the field layout', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 204, description: 'Field layout deleted'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found'),
            new OA\Response(response: 422, description: 'The layout is assigned to the User Schema'),
        ]
    )]
    public function destroy(int $id): JsonResponse
    {
        if (!$this->can('delete field layout')) {
            abort(403);
        }

        $layout = FieldLayout::find($id);

        if (!$layout instanceof FieldLayout) {
            abort(404);
        }

        if (UserFieldLayout::resolvedId() === $layout->id) {
            throw ValidationException::withMessages([
                'id' => 'This field layout is assigned to the User Schema and cannot be deleted.',
            ]);
        }

        app(DeleteFieldLayout::class)->delete($layout);

        return response()->json(null, 204);
    }
}
