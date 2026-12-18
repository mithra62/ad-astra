<?php

namespace AdAstra\Http\Controllers\Api\v1;

use AdAstra\Http\Controllers\Api\Controller;
use AdAstra\Http\Resources\Api\FieldTypeResource;
use AdAstra\Models\Field;
use AdAstra\Models\Field\Type as FieldType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use OpenApi\Attributes as OA;
use Throwable;

#[OA\Tag(
    name: 'Field Types',
    description: 'The installed field types and the settings form each one exposes.'
)]
class FieldTypes extends Controller
{
    #[OA\Get(
        path: '/api/v1/field-types',
        operationId: 'getFieldTypes',
        summary: 'List field types',
        description: 'Returns every installed field type, ordered by name. This is the lookup list for the field form.',
        security: [['sanctum' => []]],
        tags: ['Field Types'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful operation',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/FieldType')),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function index(): AnonymousResourceCollection
    {
        if (!$this->can('read fields')) {
            abort(404);
        }

        return FieldTypeResource::collection(FieldType::orderBy('name')->get());
    }

    /**
     * The settings form for a field type, as data. This is the JSON
     * counterpart of the admin's fields/type-settings HTML fragment: the
     * type's Blueprint, with dynamic option lists filled in.
     */
    #[OA\Get(
        path: '/api/v1/field-types/{id}/settings',
        operationId: 'getFieldTypeSettings',
        summary: 'Get a field type\'s settings form',
        description: 'Returns the type\'s settings blueprint (handle => definition, with widget type, rules, default and options), the defaults, and the current values. Pass field_id to get the saved settings of an existing field.',
        security: [['sanctum' => []]],
        tags: ['Field Types'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'ID of the field type', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'field_id', in: 'query', required: false, description: 'Existing field whose saved settings should be returned as values', schema: new OA\Schema(type: 'integer')),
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
                                new OA\Property(property: 'type', ref: '#/components/schemas/FieldType'),
                                new OA\Property(property: 'form', type: 'object', description: 'Setting handle => definition, in display order'),
                                new OA\Property(property: 'defaults', type: 'object', description: 'Setting handle => default value'),
                                new OA\Property(property: 'values', type: 'object', description: 'Setting handle => current value (defaults when no field_id is given)'),
                            ],
                            type: 'object'
                        ),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Field type or field not found'),
            new OA\Response(response: 422, description: 'The field type\'s class cannot be loaded'),
        ]
    )]
    public function settings(Request $request, int $id): JsonResponse
    {
        if (!$this->can('read fields')) {
            abort(404);
        }

        $request->validate(['field_id' => ['nullable', 'integer']]);

        $type = FieldType::find($id);

        if (!$type instanceof FieldType) {
            abort(404);
        }

        $field = null;
        if ($request->filled('field_id')) {
            $field = Field::find($request->integer('field_id'));

            if (!$field instanceof Field) {
                abort(404);
            }
        }

        try {
            $instance = $type->instance([], $field);
        } catch (Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $defaults = $instance->settingsDefaults();

        // Saved settings only apply when the field is of this type; a field
        // being switched to another type starts from that type's defaults.
        $saved = $field && (int)$field->field_type_id === (int)$type->id
            ? ($field->settings ?? [])
            : [];

        return response()->json([
            'data' => [
                'type' => new FieldTypeResource($type),
                'form' => (object)$instance->blueprint()
                    ->withOptions($instance->settingsFormOptions())
                    ->form(),
                'defaults' => (object)$defaults,
                'values' => (object)array_merge($defaults, $saved),
            ],
        ]);
    }
}
