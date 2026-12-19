<?php

namespace AdAstra\Http\Controllers\Api\v1;

use AdAstra\Actions\Media\DeleteMedia;
use AdAstra\Actions\Media\EditMedia;
use AdAstra\Actions\Media\Library\UploadMedia;
use AdAstra\Http\Controllers\Api\Controller;
use AdAstra\Http\Requests\Media\EditMediaRequest;
use AdAstra\Http\Requests\Media\Library\UploadMediaRequest;
use AdAstra\Http\Resources\Api\MediaCollection;
use AdAstra\Http\Resources\Api\MediaResource;
use AdAstra\Models\Media as MediaModel;
use AdAstra\Models\Media\Library;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

#[OA\Tag(
    name: 'Media',
    description: 'Upload, browse, edit, download and delete the files in media libraries.'
)]
class Media extends Controller
{
    private const RELATIONS = ['library', 'categories', 'fieldValues.field.fieldType'];

    private const PICKER_DEFAULT_PER_PAGE = 24;

    private const PICKER_MAX_PER_PAGE = 100;

    private const THUMBNAIL_KEY = 'picker';

    // -------------------------------------------------------------------------
    // index — all media, optionally narrowed to libraries
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/v1/media',
        operationId: 'getMedia',
        summary: 'List media',
        security: [['sanctum' => []]],
        tags: ['Media'],
        parameters: [
            new OA\Parameter(name: 'limit', in: 'query', required: false, description: 'Results per page (max 100)', schema: new OA\Schema(type: 'integer', default: 10)),
            new OA\Parameter(name: 'page', in: 'query', required: false, description: 'Page number', schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'sort', in: 'query', required: false, description: 'Column to sort by', schema: new OA\Schema(type: 'string', default: 'id')),
            new OA\Parameter(name: 'direction', in: 'query', required: false, description: 'Sort direction', schema: new OA\Schema(type: 'string', enum: ['asc', 'desc'], default: 'asc')),
            new OA\Parameter(name: 'library_id', in: 'query', required: false, description: 'Only media in this library', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status', in: 'query', required: false, description: 'Only media with this status handle', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'q', in: 'query', required: false, description: 'Search in name and original file name', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'created_after', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'created_before', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful operation',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Media')),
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
    public function index(Request $request): MediaCollection
    {
        if (!$this->can('read media')) {
            abort(404);
        }

        $query = MediaModel::query();

        if ($request->filled('library_id')) {
            $query->where('library_id', $request->integer('library_id'));
        }

        return $this->listing($query, $request);
    }

    // -------------------------------------------------------------------------
    // library index — the media of one library
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/v1/media-libraries/{library}/media',
        operationId: 'getMediaLibraryMedia',
        summary: 'List the media in a library',
        security: [['sanctum' => []]],
        tags: ['Media'],
        parameters: [
            new OA\Parameter(name: 'library', in: 'path', required: true, description: 'ID of the media library', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'limit', in: 'query', required: false, description: 'Results per page (max 100)', schema: new OA\Schema(type: 'integer', default: 10)),
            new OA\Parameter(name: 'page', in: 'query', required: false, description: 'Page number', schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'sort', in: 'query', required: false, description: 'Column to sort by', schema: new OA\Schema(type: 'string', default: 'id')),
            new OA\Parameter(name: 'direction', in: 'query', required: false, description: 'Sort direction', schema: new OA\Schema(type: 'string', enum: ['asc', 'desc'], default: 'asc')),
            new OA\Parameter(name: 'status', in: 'query', required: false, description: 'Only media with this status handle', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'q', in: 'query', required: false, description: 'Search in name and original file name', schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful operation',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Media')),
                        new OA\Property(property: 'meta', ref: '#/components/schemas/Meta'),
                        new OA\Property(property: 'links', ref: '#/components/schemas/Links'),
                        new OA\Property(property: 'pagination_info', ref: '#/components/schemas/PaginationInfo'),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Media library not found'),
        ]
    )]
    public function libraryIndex(Request $request, int $library): MediaCollection
    {
        if (!$this->can('read media')) {
            abort(404);
        }

        $model = Library::find($library);

        if (!$model instanceof Library) {
            abort(404);
        }

        return $this->listing(MediaModel::query()->where('library_id', $model->id), $request);
    }

    // -------------------------------------------------------------------------
    // store — upload a file into a library. UploadMediaRequest resolves the
    //   library from route('library') to build the file rules.
    // -------------------------------------------------------------------------

    #[OA\Post(
        path: '/api/v1/media-libraries/{library}/media',
        operationId: 'uploadMedia',
        summary: 'Upload a file into a library',
        description: 'Send multipart/form-data. The file is checked against the library\'s allowed types and size limit.',
        security: [['sanctum' => []]],
        tags: ['Media'],
        parameters: [
            new OA\Parameter(name: 'library', in: 'path', required: true, description: 'ID of the media library', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    required: ['file'],
                    properties: [
                        new OA\Property(property: 'file', type: 'string', format: 'binary'),
                        new OA\Property(property: 'name', type: 'string', nullable: true, maxLength: 255, description: 'Display name; defaults from the file'),
                        new OA\Property(property: 'categories[]', type: 'array', nullable: true, items: new OA\Items(type: 'integer'), description: 'Category IDs from the library\'s category groups'),
                    ]
                )
            )
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Media uploaded',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Media')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Media library not found'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function store(UploadMediaRequest $request, int $library): JsonResponse
    {
        $model = Library::find($library);

        if (!$model instanceof Library) {
            abort(404);
        }

        $media = app(UploadMedia::class)->upload($request, $model);

        return (new MediaResource($media->load(self::RELATIONS)))
            ->response()
            ->setStatusCode(201);
    }

    // -------------------------------------------------------------------------
    // picker — the search behind a media picker field
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/v1/media/picker',
        operationId: 'getMediaPicker',
        summary: 'Search media for a picker',
        description: 'Newest first, limited to the given libraries, with a small thumbnail for images. A thumbnail that has not been generated yet is queued and the original URL is returned in the meantime.',
        security: [['sanctum' => []]],
        tags: ['Media'],
        parameters: [
            new OA\Parameter(name: 'library_id[]', in: 'query', required: true, description: 'Library IDs to search', schema: new OA\Schema(type: 'array', items: new OA\Items(type: 'integer'))),
            new OA\Parameter(name: 'q', in: 'query', required: false, description: 'Search in name and original file name', schema: new OA\Schema(type: 'string', maxLength: 200)),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 24, maximum: 100)),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful operation',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: 'data',
                            type: 'array',
                            items: new OA\Items(
                                properties: [
                                    new OA\Property(property: 'id', type: 'integer'),
                                    new OA\Property(property: 'name', type: 'string'),
                                    new OA\Property(property: 'original_name', type: 'string'),
                                    new OA\Property(property: 'mime_type', type: 'string'),
                                    new OA\Property(property: 'size', type: 'integer'),
                                    new OA\Property(property: 'library_id', type: 'integer'),
                                    new OA\Property(property: 'library_name', type: 'string', nullable: true),
                                    new OA\Property(property: 'url', type: 'string', nullable: true),
                                    new OA\Property(property: 'thumbnail_url', type: 'string', nullable: true),
                                    new OA\Property(property: 'is_image', type: 'boolean'),
                                ],
                                type: 'object'
                            )
                        ),
                        new OA\Property(
                            property: 'meta',
                            properties: [
                                new OA\Property(property: 'total', type: 'integer'),
                                new OA\Property(property: 'current_page', type: 'integer'),
                                new OA\Property(property: 'last_page', type: 'integer'),
                                new OA\Property(property: 'per_page', type: 'integer'),
                            ],
                            type: 'object'
                        ),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Not found'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function picker(Request $request): JsonResponse
    {
        if (!$this->can('read media')) {
            abort(404);
        }

        $request->validate([
            'library_id' => ['required', 'array', 'min:1'],
            'library_id.*' => ['integer'],
            'q' => ['nullable', 'string', 'max:200'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:' . self::PICKER_MAX_PER_PAGE],
        ]);

        $perPage = (int)$request->input('per_page', self::PICKER_DEFAULT_PER_PAGE);

        $query = MediaModel::query()
            ->with('library:id,name')
            ->whereIn('library_id', (array)$request->input('library_id'))
            ->orderByDesc('id');

        $this->search($query, (string)$request->input('q', ''));

        $paginator = $query->paginate($perPage);

        $data = $paginator->getCollection()->map(fn (MediaModel $media): array => [
            'id' => $media->id,
            'name' => $media->name,
            'original_name' => $media->original_name,
            'mime_type' => $media->mime_type,
            'size' => $media->size,
            'library_id' => $media->library_id,
            'library_name' => $media->library?->name,
            'url' => $this->safeUrl($media),
            'thumbnail_url' => $this->thumbnailUrl($media),
            'is_image' => $media->isImage(),
        ])->all();

        return response()->json([
            'data' => $data,
            'meta' => [
                'total' => $paginator->total(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
            ],
        ]);
    }

    // -------------------------------------------------------------------------
    // show
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/v1/media/{media_item}',
        operationId: 'getMediaItem',
        summary: 'Get a single media item',
        security: [['sanctum' => []]],
        tags: ['Media'],
        parameters: [
            new OA\Parameter(name: 'media_item', in: 'path', required: true, description: 'ID of the media item', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Successful operation',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Media')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function show(int $media_item): MediaResource
    {
        if (!$this->can('read media')) {
            abort(404);
        }

        return new MediaResource($this->media($media_item)->load(self::RELATIONS));
    }

    // -------------------------------------------------------------------------
    // update — EditMediaRequest resolves the library schema from
    //   route('media_item'). It has no authorize() of its own, so the
    //   permission is checked here.
    // -------------------------------------------------------------------------

    #[OA\Put(
        path: '/api/v1/media/{media_item}',
        operationId: 'updateMediaItem',
        summary: 'Update a media item',
        description: 'Updates the display name, status and custom field values. Field rules come from the library\'s field layout. The stored file is not replaced.',
        security: [['sanctum' => []]],
        tags: ['Media'],
        parameters: [
            new OA\Parameter(name: 'media_item', in: 'path', required: true, description: 'ID of the media item', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255),
                    new OA\Property(property: 'status', type: 'string', nullable: true, description: 'Status handle from the library\'s status group'),
                    new OA\Property(property: 'fields', type: 'object', nullable: true, description: 'Custom field values keyed by field handle'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Media updated',
                content: new OA\JsonContent(properties: [new OA\Property(property: 'data', ref: '#/components/schemas/Media')])
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found'),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function update(EditMediaRequest $request, int $media_item): MediaResource
    {
        if (!$this->can('edit media')) {
            abort(403);
        }

        $media = MediaModel::with([
            'library.fieldLayout.tabs.elements.field.fieldType',
            'library.statusGroup',
        ])->find($media_item);

        if (!$media instanceof MediaModel) {
            abort(404);
        }

        $media = app(EditMedia::class)->edit($media, $request->validated());

        return new MediaResource($media->load(self::RELATIONS));
    }

    // -------------------------------------------------------------------------
    // destroy
    // -------------------------------------------------------------------------

    #[OA\Delete(
        path: '/api/v1/media/{media_item}',
        operationId: 'deleteMediaItem',
        summary: 'Delete a media item',
        description: 'Soft-deletes the record. The stored file and its transformations are purged later, after the grace period.',
        security: [['sanctum' => []]],
        tags: ['Media'],
        parameters: [
            new OA\Parameter(name: 'media_item', in: 'path', required: true, description: 'ID of the media item', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 204, description: 'Media deleted'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
            new OA\Response(response: 404, description: 'Not found'),
        ]
    )]
    public function destroy(int $media_item): JsonResponse
    {
        if (!$this->can('delete media')) {
            abort(403);
        }

        app(DeleteMedia::class)->delete($this->media($media_item));

        return response()->json(null, 204);
    }

    // -------------------------------------------------------------------------
    // download
    // -------------------------------------------------------------------------

    #[OA\Get(
        path: '/api/v1/media/{media_item}/download',
        operationId: 'downloadMediaItem',
        summary: 'Download a media item\'s file',
        description: 'Streams the stored file with its original file name.',
        security: [['sanctum' => []]],
        tags: ['Media'],
        parameters: [
            new OA\Parameter(name: 'media_item', in: 'path', required: true, description: 'ID of the media item', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'The file',
                content: new OA\MediaType(mediaType: 'application/octet-stream', schema: new OA\Schema(type: 'string', format: 'binary'))
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 404, description: 'Media item or its file not found'),
        ]
    )]
    public function download(int $media_item): StreamedResponse
    {
        if (!$this->can('read media')) {
            abort(404);
        }

        $media = $this->media($media_item);

        if (!Storage::disk($media->disk)->exists($media->path)) {
            abort(404, 'File not found on disk.');
        }

        return Storage::disk($media->disk)->download($media->path, $media->original_name);
    }

    private function media(int $id): MediaModel
    {
        $media = MediaModel::find($id);

        if (!$media instanceof MediaModel) {
            abort(404);
        }

        return $media;
    }

    /**
     * Shared filters, sorting and pagination for the two list endpoints.
     *
     * @param Builder<MediaModel> $query
     */
    private function listing(Builder $query, Request $request): MediaCollection
    {
        $query->with(self::RELATIONS);

        if ($request->filled('status')) {
            $query->where('status_handle', (string)$request->input('status'));
        }

        $this->search($query, (string)$request->input('q', ''));

        foreach ($this->buildWhere([], $request) as $condition) {
            $query->where(...$condition);
        }

        $query->orderBy(
            $this->sort($request, ['id', 'name', 'original_name', 'size', 'sort_order', 'created_at', 'updated_at']),
            $this->sortDir($request),
        );

        return new MediaCollection($query->paginate($this->limit($request)));
    }

    /**
     * Match name or original file name.
     *
     * LIKE wildcards in the term are escaped with '!' rather than a backslash:
     * inside a MySQL string literal a backslash escapes the closing quote of
     * the ESCAPE clause and breaks the statement, while '!' behaves the same
     * on MySQL and SQLite.
     *
     * @param Builder<MediaModel> $query
     */
    private function search(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term) . '%';

        $query->where(function ($w) use ($like) {
            $w->whereRaw("name LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("original_name LIKE ? ESCAPE '!'", [$like]);
        });
    }

    private function safeUrl(MediaModel $media): ?string
    {
        try {
            return $media->url();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * A small thumbnail URL for images, null for anything else. Requests the
     * transformation when it does not exist yet (idempotent) and falls back
     * to the original URL until it is ready.
     */
    private function thumbnailUrl(MediaModel $media): ?string
    {
        if (!$media->isImage()) {
            return null;
        }

        try {
            $existing = $media->transformation(self::THUMBNAIL_KEY);
            if ($existing) {
                return Storage::disk($existing->disk)->url($existing->path);
            }

            $media->transform(self::THUMBNAIL_KEY, [
                'width' => 240,
                'height' => 240,
                'mode' => 'cover',
            ]);
        } catch (Throwable) {
            // Fall through to original URL.
        }

        return $this->safeUrl($media);
    }
}
