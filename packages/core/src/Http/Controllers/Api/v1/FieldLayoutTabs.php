<?php

namespace AdAstra\Http\Controllers\Api\v1;

use AdAstra\Actions\FieldLayout\Tab\CreateNewTab;
use AdAstra\Actions\FieldLayout\Tab\DeleteTab;
use AdAstra\Actions\FieldLayout\Tab\EditTab;
use AdAstra\Http\Controllers\Api\Controller;
use AdAstra\Http\Requests\FieldLayout\Tab\EditTabRequest;
use AdAstra\Http\Requests\FieldLayout\Tab\StoreTabRequest;
use AdAstra\Http\Resources\Api\FieldLayoutTabResource;
use AdAstra\Http\Resources\Api\FieldResource;
use AdAstra\Models\Field;
use AdAstra\Models\FieldLayout;
use AdAstra\Models\FieldLayout\Tab;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use OpenApi\Attributes as OA;

class FieldLayoutTabs extends Controller
{
    private const ELEMENTS = ['elements.field.fieldType'];

    // -------------------------------------------------------------------------
    // index
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/v1/field-layouts/{layout_id}/tabs',
        operationId: 'getFieldLayoutTabs',
        summary: 'List a layout\'s tabs',
        description: 'Returns every tab of the layout in display order, each with its elements and their fields.',
        security: [['sanctum' => []]],
        tags: ['Field Layouts'],
        parameters: [
            new OA\Parameter(name: 'layout_id', in: 'path', required: true, description: 'ID of the field layout', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful operation',
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/FieldLayoutTab')),
                ])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Field layout not found'),
        ]
    )]
    public function index(int $layout_id): AnonymousResourceCollection
    {
        if (!$this->can('read field layouts')) {
            abort(404);
        }

        $layout = $this->layout($layout_id);

        return FieldLayoutTabResource::collection(
            $layout->tabs()->with(self::ELEMENTS)->get()
        );
    }

    // -------------------------------------------------------------------------
    // store — StoreTabRequest reads route('layout_id') for handle uniqueness
    // -------------------------------------------------------------------------

    #[OA\Post(
        path: '/api/v1/field-layouts/{layout_id}/tabs',
        operationId: 'createFieldLayoutTab',
        summary: 'Add a tab to a layout',
        security: [['sanctum' => []]],
        tags: ['Field Layouts'],
        parameters: [
            new OA\Parameter(name: 'layout_id', in: 'path', required: true, description: 'ID of the field layout', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'handle'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'Content'),
                    new OA\Property(property: 'handle', type: 'string', maxLength: 255, example: 'content', description: 'Unique within the layout'),
                    new OA\Property(property: 'sort_order', type: 'integer', nullable: true, minimum: 0),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Tab created',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/FieldLayoutTab')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Field layout not found'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function store(StoreTabRequest $request, int $layout_id): JsonResponse
    {
        $layout = $this->layout($layout_id);

        $tab = app(CreateNewTab::class)->create($layout, $request->validated());

        return (new FieldLayoutTabResource($tab->load(self::ELEMENTS)))
            ->response()
            ->setStatusCode(201);
    }

    // -------------------------------------------------------------------------
    // show
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/v1/field-layouts/{layout_id}/tabs/{tab_id}',
        operationId: 'getFieldLayoutTab',
        summary: 'Get a single tab',
        description: 'Returns the tab with its elements in order and each element\'s field.',
        security: [['sanctum' => []]],
        tags: ['Field Layouts'],
        parameters: [
            new OA\Parameter(name: 'layout_id', in: 'path', required: true, description: 'ID of the field layout', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'tab_id', in: 'path', required: true, description: 'ID of the tab', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful operation',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/FieldLayoutTab')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function show(int $layout_id, int $tab_id): FieldLayoutTabResource
    {
        if (!$this->can('read field layouts')) {
            abort(404);
        }

        return new FieldLayoutTabResource($this->tab($layout_id, $tab_id)->load(self::ELEMENTS));
    }

    // -------------------------------------------------------------------------
    // update — EditTabRequest reads route('tab_id') for handle uniqueness
    // -------------------------------------------------------------------------

    #[OA\Put(
        path: '/api/v1/field-layouts/{layout_id}/tabs/{tab_id}',
        operationId: 'updateFieldLayoutTab',
        summary: 'Update a tab',
        description: 'Updates the tab\'s name and sort order. As in the admin, a tab\'s handle is fixed once created; the submitted handle is validated but not saved.',
        security: [['sanctum' => []]],
        tags: ['Field Layouts'],
        parameters: [
            new OA\Parameter(name: 'layout_id', in: 'path', required: true, description: 'ID of the field layout', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'tab_id', in: 'path', required: true, description: 'ID of the tab', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'handle'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255),
                    new OA\Property(property: 'handle', type: 'string', maxLength: 255),
                    new OA\Property(property: 'sort_order', type: 'integer', nullable: true, minimum: 0),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Tab updated',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/FieldLayoutTab')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function update(EditTabRequest $request, int $layout_id, int $tab_id): FieldLayoutTabResource
    {
        $tab = app(EditTab::class)->edit($this->tab($layout_id, $tab_id), $request->validated());

        return new FieldLayoutTabResource($tab->load(self::ELEMENTS));
    }

    // -------------------------------------------------------------------------
    // destroy — DeleteTabRequest requires confirm_removal (UI gate only) so
    //   authorization is handled inline here, with the permission it uses
    // -------------------------------------------------------------------------

    #[OA\Delete(
        path: '/api/v1/field-layouts/{layout_id}/tabs/{tab_id}',
        operationId: 'deleteFieldLayoutTab',
        summary: 'Delete a tab',
        description: 'Removes the tab and the elements on it. The fields themselves are kept.',
        security: [['sanctum' => []]],
        tags: ['Field Layouts'],
        parameters: [
            new OA\Parameter(name: 'layout_id', in: 'path', required: true, description: 'ID of the field layout', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'tab_id', in: 'path', required: true, description: 'ID of the tab', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 204, description: 'Tab deleted'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function destroy(int $layout_id, int $tab_id): JsonResponse
    {
        if (!$this->can('edit field layout')) {
            abort(403);
        }

        app(DeleteTab::class)->delete($this->tab($layout_id, $tab_id));

        return response()->json(null, 204);
    }

    // -------------------------------------------------------------------------
    // available fields — the "add fields" palette for a tab
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/v1/field-layouts/{layout_id}/tabs/{tab_id}/available-fields',
        operationId: 'getFieldLayoutTabAvailableFields',
        summary: 'List fields that can still be added to a tab',
        description: 'Fields from the layout\'s field groups (every field when the layout has none) that are not yet placed on any tab of this layout.',
        security: [['sanctum' => []]],
        tags: ['Field Layouts'],
        parameters: [
            new OA\Parameter(name: 'layout_id', in: 'path', required: true, description: 'ID of the field layout', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'tab_id', in: 'path', required: true, description: 'ID of the tab', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful operation',
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Field')),
                ])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function availableFields(int $layout_id, int $tab_id): AnonymousResourceCollection
    {
        if (!$this->can('read field layouts')) {
            abort(404);
        }

        $tab = $this->tab($layout_id, $tab_id);
        $layout = FieldLayout::with('tabs.elements', 'fieldGroups.fields')->find($tab->field_layout_id);

        // Exclude any field already assigned to ANY tab in this layout, not just this one.
        $assignedIds = $layout->tabs->flatMap(fn ($t) => $t->elements->pluck('field_id'))->unique()->all();
        $paletteIds = $layout->availableFields()->pluck('id')->all();

        $fields = Field::query()
            ->whereIn('id', $paletteIds)
            ->whereNotIn('id', $assignedIds)
            ->orderBy('name')
            ->get();

        return FieldResource::collection($fields);
    }

    private function layout(int $layoutId): FieldLayout
    {
        $layout = FieldLayout::find($layoutId);

        if (!$layout instanceof FieldLayout) {
            abort(404);
        }

        return $layout;
    }

    /**
     * Resolve a tab, scoped to the layout in the URL: a tab from another
     * layout is a 404.
     */
    private function tab(int $layoutId, int $tabId): Tab
    {
        $layout = $this->layout($layoutId);
        $tab = Tab::find($tabId);

        if (!$tab instanceof Tab || (int)$tab->field_layout_id !== (int)$layout->id) {
            abort(404);
        }

        return $tab;
    }
}
