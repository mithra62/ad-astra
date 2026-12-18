<?php

namespace AdAstra\Http\Controllers\Api\v1;

use AdAstra\Actions\Media\Library\CreateNewMediaLibrary;
use AdAstra\Actions\Media\Library\DeleteMediaLibrary;
use AdAstra\Actions\Media\Library\EditMediaLibrary;
use AdAstra\Facades\Files;
use AdAstra\Http\Controllers\Api\Controller;
use AdAstra\Http\Requests\Media\Library\EditMediaLibraryRequest;
use AdAstra\Http\Requests\Media\Library\StoreMediaLibraryFormRequest;
use AdAstra\Http\Resources\Api\MediaLibraryCollection;
use AdAstra\Http\Resources\Api\MediaLibraryResource;
use AdAstra\Models\Media;
use AdAstra\Models\Media\Library;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'Media Libraries',
    description: 'Manage media libraries: the upload containers media items live in.'
)]
class MediaLibraries extends Controller
{
    private const RELATIONS = ['statusGroup', 'categoryGroups'];

    // -------------------------------------------------------------------------
    // index
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/v1/media-libraries',
        operationId: 'getMediaLibraries',
        summary: 'List media libraries',
        description: 'Returns a paginated list of libraries plus overall totals (libraries, media items, bytes stored).',
        security: [['sanctum' => []]],
        tags: ['Media Libraries'],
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
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/MediaLibrary')),
                        new OA\Property(
                            property: 'totals',
                            properties: [
                                new OA\Property(property: 'libraries', type: 'integer'),
                                new OA\Property(property: 'media', type: 'integer'),
                                new OA\Property(property: 'size', type: 'integer', description: 'Bytes stored across all media'),
                            ],
                            type: 'object'
                        ),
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
    public function index(Request $request): MediaLibraryCollection
    {
        if (!$this->can('read media libraries')) {
            abort(404);
        }

        $query = Library::withCount('media')->with(self::RELATIONS);

        $query->orderBy(
            $this->sort($request, ['id', 'name', 'handle', 'sort_order', 'created_at', 'updated_at']),
            $this->sortDir($request),
        );

        return (new MediaLibraryCollection($query->paginate($this->limit($request))))
            ->additional([
                'totals' => [
                    'libraries' => Library::count(),
                    'media' => Media::count(),
                    'size' => (int)Media::sum('size'),
                ],
            ]);
    }

    // -------------------------------------------------------------------------
    // options — lookup lists for the library form
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/v1/media-libraries/options',
        operationId: 'getMediaLibraryOptions',
        summary: 'Get the choices for the media library form',
        description: 'Returns the names of the configured filesystem disks (never their credentials) and the MIME types a library may allow.',
        security: [['sanctum' => []]],
        tags: ['Media Libraries'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful operation',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'disks', type: 'array', items: new OA\Items(type: 'string')),
                                new OA\Property(property: 'allowed_types', type: 'object', description: 'The allowed-types map the admin form offers'),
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
    public function options(): JsonResponse
    {
        if (!$this->can('read media libraries')) {
            abort(404);
        }

        return response()->json([
            'data' => [
                // Names only: the disk config holds keys and secrets.
                'disks' => array_keys((array)config('filesystems.disks', [])),
                'allowed_types' => (object)Files::getAllowedMimeTypes(),
            ],
        ]);
    }

    // -------------------------------------------------------------------------
    // store — reuses StoreMediaLibraryFormRequest. The admin form has no field
    //   layout input, so field_layout_id is validated here as an API addition.
    // -------------------------------------------------------------------------

    #[OA\Post(
        path: '/api/v1/media-libraries',
        operationId: 'createMediaLibrary',
        summary: 'Create a media library',
        security: [['sanctum' => []]],
        tags: ['Media Libraries'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'handle', 'adapter'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'Images'),
                    new OA\Property(property: 'handle', type: 'string', maxLength: 255, example: 'images'),
                    new OA\Property(property: 'adapter', type: 'string', maxLength: 50, example: 'local', description: 'Filesystem disk name; see /api/v1/media-libraries/options'),
                    new OA\Property(property: 'adapter_settings', type: 'object', nullable: true),
                    new OA\Property(property: 'allowed_types', type: 'array', nullable: true, items: new OA\Items(type: 'string')),
                    new OA\Property(property: 'max_size', type: 'integer', nullable: true, minimum: 0, description: 'MB; 0 for no limit'),
                    new OA\Property(property: 'sort_order', type: 'integer', nullable: true, minimum: 0),
                    new OA\Property(property: 'status_group_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'field_layout_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'category_groups', type: 'array', nullable: true, items: new OA\Items(type: 'integer')),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Media library created',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/MediaLibrary')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function store(StoreMediaLibraryFormRequest $request): JsonResponse
    {
        $library = app(CreateNewMediaLibrary::class)->create($this->input($request));

        return (new MediaLibraryResource($library->refresh()->load(self::RELATIONS)->loadCount('media')))
            ->response()
            ->setStatusCode(201);
    }

    // -------------------------------------------------------------------------
    // show
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/v1/media-libraries/{library}',
        operationId: 'getMediaLibrary',
        summary: 'Get a single media library',
        description: 'The library\'s media are listed at /api/v1/media-libraries/{library}/media.',
        security: [['sanctum' => []]],
        tags: ['Media Libraries'],
        parameters: [
            new OA\Parameter(name: 'library', in: 'path', required: true, description: 'ID of the media library', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful operation',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/MediaLibrary')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function show(int $library): MediaLibraryResource
    {
        if (!$this->can('read media libraries')) {
            abort(404);
        }

        $model = Library::withCount('media')->with(self::RELATIONS)->find($library);

        if (!$model instanceof Library) {
            abort(404);
        }

        return new MediaLibraryResource($model);
    }

    // -------------------------------------------------------------------------
    // update — EditMediaLibraryRequest reads route('library') for the unique
    //   ignore
    // -------------------------------------------------------------------------

    #[OA\Put(
        path: '/api/v1/media-libraries/{library}',
        operationId: 'updateMediaLibrary',
        summary: 'Update a media library',
        description: 'category_groups replaces the library\'s category groups; omit it or send an empty array to detach them all.',
        security: [['sanctum' => []]],
        tags: ['Media Libraries'],
        parameters: [
            new OA\Parameter(name: 'library', in: 'path', required: true, description: 'ID of the media library', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'handle', 'adapter'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255),
                    new OA\Property(property: 'handle', type: 'string', maxLength: 255),
                    new OA\Property(property: 'adapter', type: 'string', maxLength: 50),
                    new OA\Property(property: 'adapter_settings', type: 'object', nullable: true),
                    new OA\Property(property: 'allowed_types', type: 'array', nullable: true, items: new OA\Items(type: 'string')),
                    new OA\Property(property: 'max_size', type: 'integer', nullable: true, minimum: 0),
                    new OA\Property(property: 'sort_order', type: 'integer', nullable: true, minimum: 0),
                    new OA\Property(property: 'status_group_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'field_layout_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'category_groups', type: 'array', nullable: true, items: new OA\Items(type: 'integer')),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Media library updated',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/MediaLibrary')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function update(EditMediaLibraryRequest $request, int $library): MediaLibraryResource
    {
        $model = Library::find($library);

        if (!$model instanceof Library) {
            abort(404);
        }

        app(EditMediaLibrary::class)->edit($model, $this->input($request));

        return new MediaLibraryResource($model->refresh()->load(self::RELATIONS)->loadCount('media'));
    }

    // -------------------------------------------------------------------------
    // destroy — DeleteMediaLibraryRequest requires confirm_removal (UI gate
    //   only) so authorization is handled inline here
    // -------------------------------------------------------------------------

    #[OA\Delete(
        path: '/api/v1/media-libraries/{library}',
        operationId: 'deleteMediaLibrary',
        summary: 'Delete a media library',
        description: 'Deletes the library and queues removal of its media and their files.',
        security: [['sanctum' => []]],
        tags: ['Media Libraries'],
        parameters: [
            new OA\Parameter(name: 'library', in: 'path', required: true, description: 'ID of the media library', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 204, description: 'Media library deleted'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function destroy(int $library): JsonResponse
    {
        if (!$this->can('delete media library')) {
            abort(403);
        }

        $model = Library::find($library);

        if (!$model instanceof Library) {
            abort(404);
        }

        app(DeleteMediaLibrary::class)->delete($model);

        return response()->json(null, 204);
    }

    /**
     * The request's validated data, plus field_layout_id when it was sent.
     *
     * @return array<string, mixed>
     */
    private function input(StoreMediaLibraryFormRequest $request): array
    {
        $data = $request->validated();

        if ($request->has('field_layout_id')) {
            $data += $request->validate([
                'field_layout_id' => ['nullable', 'integer', 'exists:field_layouts,id'],
            ]);
        }

        return $data;
    }
}
