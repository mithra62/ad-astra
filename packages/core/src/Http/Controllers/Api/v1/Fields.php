<?php

namespace AdAstra\Http\Controllers\Api\v1;

use AdAstra\Actions\Field\CreateNewField;
use AdAstra\Actions\Field\EditField;
use AdAstra\Http\Controllers\Api\Controller;
use AdAstra\Http\Requests\Field\EditFieldRequest;
use AdAstra\Http\Requests\Field\StoreFieldRequest;
use AdAstra\Http\Resources\Api\FieldCollection;
use AdAstra\Http\Resources\Api\FieldResource;
use AdAstra\Models\Field;
use AdAstra\Models\Field\Group as FieldGroup;
use AdAstra\Models\FieldLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use OpenApi\Attributes as OA;
use RuntimeException;

#[OA\Tag(
    name: 'Fields',
    description: 'Manage the fields inside a field group. A field pairs a field type with its settings.'
)]
class Fields extends Controller
{
    // -------------------------------------------------------------------------
    // index
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/v1/field-groups/{group_id}/fields',
        operationId: 'getFields',
        summary: 'List fields in a group',
        security: [['sanctum' => []]],
        tags: ['Fields'],
        parameters: [
            new OA\Parameter(name: 'group_id', in: 'path', required: true, description: 'ID of the field group', schema: new OA\Schema(type: 'integer')),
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
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Field')),
                        new OA\Property(property: 'meta', ref: '#/components/schemas/Meta'),
                        new OA\Property(property: 'links', ref: '#/components/schemas/Links'),
                        new OA\Property(property: 'pagination_info', ref: '#/components/schemas/PaginationInfo'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Field group not found'),
        ]
    )]
    public function index(Request $request, int $group_id): FieldCollection
    {
        if (!$this->can('read fields')) {
            abort(404);
        }

        $group = $this->group($group_id);

        $sort = $this->sort($request, ['id', 'name', 'handle', 'created_at', 'updated_at']);

        $fields = $group->fields()
            ->orderBy("fields.{$sort}", $this->sortDir($request))
            ->paginate($this->limit($request));

        return new FieldCollection($fields);
    }

    // -------------------------------------------------------------------------
    // store — StoreFieldRequest merges the chosen field type's settings rules
    // -------------------------------------------------------------------------

    #[OA\Post(
        path: '/api/v1/field-groups/{group_id}/fields',
        operationId: 'createField',
        summary: 'Create a field in a group',
        description: 'Validation of the settings object depends on field_type_id; fetch the type\'s settings form from /api/v1/field-types/{id}/settings.',
        security: [['sanctum' => []]],
        tags: ['Fields'],
        parameters: [
            new OA\Parameter(name: 'group_id', in: 'path', required: true, description: 'ID of the field group', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['field_type_id', 'name', 'handle'],
                properties: [
                    new OA\Property(property: 'field_type_id', type: 'integer'),
                    new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'Summary'),
                    new OA\Property(property: 'handle', type: 'string', maxLength: 255, example: 'summary'),
                    new OA\Property(property: 'label', type: 'string', nullable: true, maxLength: 255),
                    new OA\Property(property: 'instructions', type: 'string', nullable: true, maxLength: 255),
                    new OA\Property(property: 'hidden', type: 'boolean', nullable: true),
                    new OA\Property(property: 'settings', type: 'object', nullable: true, description: 'Type-specific settings keyed by setting handle'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Field created',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Field')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Field group not found'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function store(StoreFieldRequest $request, int $group_id): JsonResponse
    {
        $group = $this->group($group_id);

        $data = $request->validated();
        $data['group_id'] = $group->id;

        $field = app(CreateNewField::class)->createByGroup($data);

        return $this->resource($field->refresh())
            ->response()
            ->setStatusCode(201);
    }

    // -------------------------------------------------------------------------
    // show
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/v1/field-groups/{group_id}/fields/{field}',
        operationId: 'getField',
        summary: 'Get a single field',
        description: 'Includes the field layouts that place this field.',
        security: [['sanctum' => []]],
        tags: ['Fields'],
        parameters: [
            new OA\Parameter(name: 'group_id', in: 'path', required: true, description: 'ID of the field group', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'field', in: 'path', required: true, description: 'ID of the field', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful operation',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Field')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function show(int $group_id, int $field): FieldResource
    {
        if (!$this->can('read fields')) {
            abort(404);
        }

        return $this->resource($this->field($group_id, $field));
    }

    // -------------------------------------------------------------------------
    // update — EditFieldRequest reads route('field') for the unique ignore
    // -------------------------------------------------------------------------

    #[OA\Put(
        path: '/api/v1/field-groups/{group_id}/fields/{field}',
        operationId: 'updateField',
        summary: 'Update a field',
        description: 'A field\'s type cannot be changed once it has stored values; that returns 422. The warning property is set when the saved settings may invalidate existing values.',
        security: [['sanctum' => []]],
        tags: ['Fields'],
        parameters: [
            new OA\Parameter(name: 'group_id', in: 'path', required: true, description: 'ID of the field group', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'field', in: 'path', required: true, description: 'ID of the field', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['field_type_id', 'name', 'handle'],
                properties: [
                    new OA\Property(property: 'field_type_id', type: 'integer'),
                    new OA\Property(property: 'name', type: 'string', maxLength: 255),
                    new OA\Property(property: 'handle', type: 'string', maxLength: 255),
                    new OA\Property(property: 'label', type: 'string', nullable: true, maxLength: 255),
                    new OA\Property(property: 'instructions', type: 'string', nullable: true, maxLength: 255),
                    new OA\Property(property: 'hidden', type: 'boolean', nullable: true),
                    new OA\Property(property: 'settings', type: 'object', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Field updated',
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: 'data', ref: '#/components/schemas/Field'),
                    new OA\Property(property: 'warning', type: 'string', nullable: true),
                ])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function update(EditFieldRequest $request, int $group_id, int $field): FieldResource
    {
        $model = $this->field($group_id, $field);

        $editor = app(EditField::class);

        try {
            $editor->edit($model, $request->validated());
        } catch (RuntimeException $e) {
            // EditField refuses a type change on a field that already has values.
            throw ValidationException::withMessages(['field_type_id' => $e->getMessage()]);
        }

        return $this->resource($model->refresh())
            ->additional(['warning' => $editor->warning]);
    }

    // -------------------------------------------------------------------------
    // destroy — DeleteFieldRequest requires confirm_removal (UI gate only)
    //   so authorization is handled inline here
    // -------------------------------------------------------------------------

    #[OA\Delete(
        path: '/api/v1/field-groups/{group_id}/fields/{field}',
        operationId: 'deleteField',
        summary: 'Delete a field',
        security: [['sanctum' => []]],
        tags: ['Fields'],
        parameters: [
            new OA\Parameter(name: 'group_id', in: 'path', required: true, description: 'ID of the field group', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'field', in: 'path', required: true, description: 'ID of the field', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 204, description: 'Field deleted'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function destroy(int $group_id, int $field): JsonResponse
    {
        if (!$this->can('delete field')) {
            abort(403);
        }

        $this->field($group_id, $field)->delete();

        return response()->json(null, 204);
    }

    private function group(int $groupId): FieldGroup
    {
        $group = FieldGroup::find($groupId);

        if (!$group instanceof FieldGroup) {
            abort(404);
        }

        return $group;
    }

    /**
     * Resolve a field, scoped to the group in the URL: a field that is not in
     * that group is a 404.
     */
    private function field(int $groupId, int $fieldId): Field
    {
        $field = $this->group($groupId)->fields()->whereKey($fieldId)->first();

        if (!$field instanceof Field) {
            abort(404);
        }

        return $field;
    }

    private function resource(Field $field): FieldResource
    {
        $field->load('groups');

        $layouts = FieldLayout::query()
            ->whereHas('tabs.elements', fn ($q) => $q->where('field_id', $field->id))
            ->orderBy('name')
            ->get()
            ->map(fn (FieldLayout $layout) => ['id' => $layout->id, 'title' => $layout->name])
            ->all();

        return (new FieldResource($field))->withLayouts($layouts);
    }
}
