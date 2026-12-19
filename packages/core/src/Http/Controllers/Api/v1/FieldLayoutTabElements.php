<?php

namespace AdAstra\Http\Controllers\Api\v1;

use AdAstra\Actions\FieldLayout\Tab\Element\BulkUpdateTabElements;
use AdAstra\Actions\FieldLayout\Tab\Element\CreateTabElement;
use AdAstra\Actions\FieldLayout\Tab\Element\DeleteTabElement;
use AdAstra\Actions\FieldLayout\Tab\Element\EditTabElement;
use AdAstra\Http\Controllers\Api\Controller;
use AdAstra\Http\Requests\FieldLayout\Tab\Element\BulkUpdateElementsRequest;
use AdAstra\Http\Requests\FieldLayout\Tab\Element\EditElementRequest;
use AdAstra\Http\Requests\FieldLayout\Tab\Element\StoreElementRequest;
use AdAstra\Http\Resources\Api\FieldLayoutTabElementResource;
use AdAstra\Http\Resources\Api\FieldLayoutTabResource;
use AdAstra\Models\FieldLayout;
use AdAstra\Models\FieldLayout\Tab;
use AdAstra\Models\FieldLayout\TabElement;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

class FieldLayoutTabElements extends Controller
{
    // -------------------------------------------------------------------------
    // store — place one field on a tab
    // -------------------------------------------------------------------------

    #[OA\Post(
        path: '/api/v1/field-layouts/{layout_id}/tabs/{tab_id}/elements',
        operationId: 'createFieldLayoutTabElement',
        summary: 'Place a field on a tab',
        description: 'The field must be available to the layout (see available-fields) and not already placed on any of its tabs.',
        security: [['sanctum' => []]],
        tags: ['Field Layouts'],
        parameters: [
            new OA\Parameter(name: 'layout_id', in: 'path', required: true, description: 'ID of the field layout', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'tab_id', in: 'path', required: true, description: 'ID of the tab', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['field_id'],
                properties: [
                    new OA\Property(property: 'field_id', type: 'integer'),
                    new OA\Property(property: 'required', type: 'boolean', nullable: true),
                    new OA\Property(property: 'hidden', type: 'boolean', nullable: true),
                    new OA\Property(property: 'readonly', type: 'boolean', nullable: true),
                    new OA\Property(property: 'disabled', type: 'boolean', nullable: true),
                    new OA\Property(property: 'label', type: 'string', nullable: true, maxLength: 255),
                    new OA\Property(property: 'instructions', type: 'string', nullable: true, maxLength: 255),
                    new OA\Property(property: 'schema_property', type: 'string', nullable: true, maxLength: 255),
                    new OA\Property(property: 'sort_order', type: 'integer', nullable: true, minimum: 0, description: 'Defaults to the end of the tab'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Element created',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/FieldLayoutTabElement')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function store(StoreElementRequest $request, int $layout_id, int $tab_id): JsonResponse
    {
        $element = app(CreateTabElement::class)->create($this->tab($layout_id, $tab_id), $request->validated());

        return (new FieldLayoutTabElementResource($element->load('field.fieldType')))
            ->response()
            ->setStatusCode(201);
    }

    // -------------------------------------------------------------------------
    // show
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/v1/field-layouts/{layout_id}/tabs/{tab_id}/elements/{element_id}',
        operationId: 'getFieldLayoutTabElement',
        summary: 'Get a single element',
        security: [['sanctum' => []]],
        tags: ['Field Layouts'],
        parameters: [
            new OA\Parameter(name: 'layout_id', in: 'path', required: true, description: 'ID of the field layout', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'tab_id', in: 'path', required: true, description: 'ID of the tab', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'element_id', in: 'path', required: true, description: 'ID of the element', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful operation',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/FieldLayoutTabElement')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function show(int $layout_id, int $tab_id, int $element_id): FieldLayoutTabElementResource
    {
        if (!$this->can('read field layouts')) {
            abort(404);
        }

        return new FieldLayoutTabElementResource(
            $this->element($layout_id, $tab_id, $element_id)->load('field.fieldType')
        );
    }

    // -------------------------------------------------------------------------
    // update
    // -------------------------------------------------------------------------

    #[OA\Put(
        path: '/api/v1/field-layouts/{layout_id}/tabs/{tab_id}/elements/{element_id}',
        operationId: 'updateFieldLayoutTabElement',
        summary: 'Update an element',
        description: 'The four flags are written on every update: an omitted flag is saved as false. label, instructions, schema_property and sort_order keep their current value when omitted.',
        security: [['sanctum' => []]],
        tags: ['Field Layouts'],
        parameters: [
            new OA\Parameter(name: 'layout_id', in: 'path', required: true, description: 'ID of the field layout', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'tab_id', in: 'path', required: true, description: 'ID of the tab', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'element_id', in: 'path', required: true, description: 'ID of the element', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'required', type: 'boolean', nullable: true),
                    new OA\Property(property: 'hidden', type: 'boolean', nullable: true),
                    new OA\Property(property: 'readonly', type: 'boolean', nullable: true),
                    new OA\Property(property: 'disabled', type: 'boolean', nullable: true),
                    new OA\Property(property: 'label', type: 'string', nullable: true, maxLength: 255),
                    new OA\Property(property: 'instructions', type: 'string', nullable: true, maxLength: 255),
                    new OA\Property(property: 'schema_property', type: 'string', nullable: true, maxLength: 255),
                    new OA\Property(property: 'sort_order', type: 'integer', nullable: true, minimum: 0),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Element updated',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/FieldLayoutTabElement')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function update(EditElementRequest $request, int $layout_id, int $tab_id, int $element_id): FieldLayoutTabElementResource
    {
        $element = app(EditTabElement::class)->edit(
            $this->element($layout_id, $tab_id, $element_id),
            $request->validated()
        );

        return new FieldLayoutTabElementResource($element->load('field.fieldType'));
    }

    // -------------------------------------------------------------------------
    // bulk update — edit, add and remove elements on a tab in one transaction
    // -------------------------------------------------------------------------

    #[OA\Put(
        path: '/api/v1/field-layouts/{layout_id}/tabs/{tab_id}/elements/bulk',
        operationId: 'bulkUpdateFieldLayoutTabElements',
        summary: 'Edit, add and remove a tab\'s elements in one call',
        description: 'Applies all three lists in a single transaction. This is how a drag-and-drop tab editor saves: reordered and edited rows in elements, newly dropped fields in new_fields, removed rows in removed_elements.',
        security: [['sanctum' => []]],
        tags: ['Field Layouts'],
        parameters: [
            new OA\Parameter(name: 'layout_id', in: 'path', required: true, description: 'ID of the field layout', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'tab_id', in: 'path', required: true, description: 'ID of the tab', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(
                        property: 'elements',
                        type: 'array',
                        nullable: true,
                        description: 'Existing elements of this tab to update',
                        items: new OA\Items(
                            required: ['element_id'],
                            properties: [
                                new OA\Property(property: 'element_id', type: 'integer'),
                                new OA\Property(property: 'sort_order', type: 'integer', nullable: true),
                                new OA\Property(property: 'required', type: 'boolean', nullable: true),
                                new OA\Property(property: 'hidden', type: 'boolean', nullable: true),
                                new OA\Property(property: 'readonly', type: 'boolean', nullable: true),
                                new OA\Property(property: 'disabled', type: 'boolean', nullable: true),
                                new OA\Property(property: 'label', type: 'string', nullable: true),
                                new OA\Property(property: 'schema_property', type: 'string', nullable: true),
                                new OA\Property(property: 'instructions', type: 'string', nullable: true),
                            ],
                            type: 'object'
                        )
                    ),
                    new OA\Property(
                        property: 'new_fields',
                        type: 'array',
                        nullable: true,
                        description: 'Fields to place on this tab',
                        items: new OA\Items(
                            required: ['field_id'],
                            properties: [
                                new OA\Property(property: 'field_id', type: 'integer'),
                                new OA\Property(property: 'sort_order', type: 'integer', nullable: true),
                            ],
                            type: 'object'
                        )
                    ),
                    new OA\Property(property: 'removed_elements', type: 'array', nullable: true, description: 'IDs of elements of this tab to remove', items: new OA\Items(type: 'integer')),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Tab saved; returns the tab with its elements',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/FieldLayoutTab')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function bulkUpdate(BulkUpdateElementsRequest $request, int $layout_id, int $tab_id): FieldLayoutTabResource
    {
        $tab = app(BulkUpdateTabElements::class)->update($this->tab($layout_id, $tab_id), $request->validated());

        return new FieldLayoutTabResource($tab);
    }

    // -------------------------------------------------------------------------
    // destroy — DeleteElementRequest requires confirm_removal (UI gate only)
    //   so authorization is handled inline here, with the permission it uses
    // -------------------------------------------------------------------------

    #[OA\Delete(
        path: '/api/v1/field-layouts/{layout_id}/tabs/{tab_id}/elements/{element_id}',
        operationId: 'deleteFieldLayoutTabElement',
        summary: 'Remove a field from a tab',
        description: 'Removes the placement only. The field and any values already stored for it are kept.',
        security: [['sanctum' => []]],
        tags: ['Field Layouts'],
        parameters: [
            new OA\Parameter(name: 'layout_id', in: 'path', required: true, description: 'ID of the field layout', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'tab_id', in: 'path', required: true, description: 'ID of the tab', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'element_id', in: 'path', required: true, description: 'ID of the element', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 204, description: 'Element removed'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function destroy(int $layout_id, int $tab_id, int $element_id): JsonResponse
    {
        if (!$this->can('edit field layout')) {
            abort(403);
        }

        app(DeleteTabElement::class)->delete($this->element($layout_id, $tab_id, $element_id));

        return response()->json(null, 204);
    }

    /**
     * Resolve a tab, scoped to the layout in the URL.
     */
    private function tab(int $layoutId, int $tabId): Tab
    {
        $layout = FieldLayout::find($layoutId);
        $tab = Tab::find($tabId);

        if (
            !$layout instanceof FieldLayout
            || !$tab instanceof Tab
            || (int)$tab->field_layout_id !== (int)$layout->id
        ) {
            abort(404);
        }

        return $tab;
    }

    /**
     * Resolve an element, scoped to the layout and tab in the URL.
     */
    private function element(int $layoutId, int $tabId, int $elementId): TabElement
    {
        $tab = $this->tab($layoutId, $tabId);
        $element = TabElement::find($elementId);

        if (!$element instanceof TabElement || (int)$element->field_layout_tab_id !== (int)$tab->id) {
            abort(404);
        }

        return $element;
    }
}
