<?php

use AdAstra\Http\Controllers\Api\v1\Account;
use AdAstra\Http\Controllers\Api\v1\Categories;
use AdAstra\Http\Controllers\Api\v1\CategoryGroups;
use AdAstra\Http\Controllers\Api\v1\Entries;
use AdAstra\Http\Controllers\Api\v1\EntryBehaviors;
use AdAstra\Http\Controllers\Api\v1\EntryGroups;
use AdAstra\Http\Controllers\Api\v1\EntryTypes;
use AdAstra\Http\Controllers\Api\v1\FieldGroups;
use AdAstra\Http\Controllers\Api\v1\FieldLayouts;
use AdAstra\Http\Controllers\Api\v1\FieldLayoutTabElements;
use AdAstra\Http\Controllers\Api\v1\FieldLayoutTabs;
use AdAstra\Http\Controllers\Api\v1\Fields;
use AdAstra\Http\Controllers\Api\v1\FieldTypes;
use AdAstra\Http\Controllers\Api\v1\Media;
use AdAstra\Http\Controllers\Api\v1\MediaLibraries;
use AdAstra\Http\Controllers\Api\v1\Statuses;
use AdAstra\Http\Controllers\Api\v1\StatusGroups;
use AdAstra\Http\Controllers\Api\v1\User;
use AdAstra\Http\Middleware\LogRequestResponse;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->prefix('v1')->group(function () {

    Route::apiResource('users', User::class, ['names' => 'api.v1.users'])
        ->middleware(LogRequestResponse::class);

    // Entry Groups + nested Entries
    // Parameter names aligned with existing admin FormRequests:
    //   {group}    -> matches EditEntryGroupRequest::route()->parameter('group')
    //   {group_id} -> matches StoreEntryRequest::route()->parameter('group_id')
    //   {entry}    -> matches EditEntryRequest::route()->parameter('entry')
    // Registered before the entry-groups resource only for readability; the
    // extra segment means it cannot collide with entry-groups/{group}.
    Route::get('entry-groups/{group}/schema', [EntryGroups::class, 'schema'])
        ->whereNumber('group')
        ->middleware(LogRequestResponse::class)
        ->name('api.v1.entry-groups.schema');

    Route::apiResource('entry-groups', EntryGroups::class, ['names' => 'api.v1.entry-groups'])
        ->parameters(['entry-groups' => 'group'])
        ->middleware(LogRequestResponse::class);

    Route::apiResource('entry-groups.entries', Entries::class, ['names' => 'api.v1.entry-groups.entries'])
        ->parameters(['entry-groups' => 'group_id', 'entries' => 'entry'])
        ->middleware(LogRequestResponse::class);

    // Entries addressed by ID alone, plus the Entry Tree parent picker.
    // The literal parent-picker segment must precede entries/{entry}.
    Route::get('entries/parent-picker', [Entries::class, 'parentPicker'])
        ->middleware(LogRequestResponse::class)
        ->name('api.v1.entries.parent-picker');

    Route::middleware(LogRequestResponse::class)->whereNumber('entry')->group(function () {
        Route::get('entries/{entry}', [Entries::class, 'showById'])->name('api.v1.entries.show');
        Route::put('entries/{entry}', [Entries::class, 'updateById'])->name('api.v1.entries.update');
        Route::delete('entries/{entry}', [Entries::class, 'destroyById'])->name('api.v1.entries.destroy');
    });

    // Entry Types + the Entry Behaviors lookup
    // Parameter name aligned with the admin FormRequest:
    //   {id} -> matches EditEntryTypeRequest::route()->parameter('id')
    Route::apiResource('entry-types', EntryTypes::class, ['names' => 'api.v1.entry-types'])
        ->parameters(['entry-types' => 'id'])
        ->middleware(LogRequestResponse::class);

    Route::get('entry-behaviors', [EntryBehaviors::class, 'index'])
        ->middleware(LogRequestResponse::class)
        ->name('api.v1.entry-behaviors.index');

    // Field Groups + nested Fields
    // Parameter names aligned with the admin FormRequests:
    //   {group} -> matches EditFieldGroupRequest::route()->parameter('group')
    //   {field} -> matches StoreFieldRequest::route()->parameter('field')
    Route::apiResource('field-groups', FieldGroups::class, ['names' => 'api.v1.field-groups'])
        ->parameters(['field-groups' => 'group'])
        ->middleware(LogRequestResponse::class);

    Route::apiResource('field-groups.fields', Fields::class, ['names' => 'api.v1.field-groups.fields'])
        ->parameters(['field-groups' => 'group_id', 'fields' => 'field'])
        ->middleware(LogRequestResponse::class);

    // Field Types (read-only) and each type's settings form
    Route::get('field-types', [FieldTypes::class, 'index'])
        ->middleware(LogRequestResponse::class)
        ->name('api.v1.field-types.index');

    Route::get('field-types/{id}/settings', [FieldTypes::class, 'settings'])
        ->whereNumber('id')
        ->middleware(LogRequestResponse::class)
        ->name('api.v1.field-types.settings');

    // Field Layouts -> Tabs -> Elements
    // Parameter names aligned with the admin FormRequests:
    //   {id}         -> matches EditFieldLayoutRequest::route()->parameter('id')
    //   {layout_id}  -> matches StoreTabRequest::route('layout_id')
    //   {tab_id}     -> matches EditTabRequest::route()->parameter('tab_id')
    Route::apiResource('field-layouts', FieldLayouts::class, ['names' => 'api.v1.field-layouts'])
        ->parameters(['field-layouts' => 'id'])
        ->middleware(LogRequestResponse::class);

    Route::prefix('field-layouts/{layout_id}/tabs')
        ->middleware(LogRequestResponse::class)
        ->whereNumber(['layout_id', 'tab_id', 'element_id'])
        ->group(function () {
            Route::get('/', [FieldLayoutTabs::class, 'index'])->name('api.v1.field-layouts.tabs.index');
            Route::post('/', [FieldLayoutTabs::class, 'store'])->name('api.v1.field-layouts.tabs.store');
            Route::get('{tab_id}', [FieldLayoutTabs::class, 'show'])->name('api.v1.field-layouts.tabs.show');
            Route::put('{tab_id}', [FieldLayoutTabs::class, 'update'])->name('api.v1.field-layouts.tabs.update');
            Route::delete('{tab_id}', [FieldLayoutTabs::class, 'destroy'])->name('api.v1.field-layouts.tabs.destroy');
            Route::get('{tab_id}/available-fields', [FieldLayoutTabs::class, 'availableFields'])
                ->name('api.v1.field-layouts.tabs.available-fields');

            // The literal bulk segment must precede {element_id}.
            Route::put('{tab_id}/elements/bulk', [FieldLayoutTabElements::class, 'bulkUpdate'])
                ->name('api.v1.field-layouts.tabs.elements.bulk-update');
            Route::post('{tab_id}/elements', [FieldLayoutTabElements::class, 'store'])
                ->name('api.v1.field-layouts.tabs.elements.store');
            Route::get('{tab_id}/elements/{element_id}', [FieldLayoutTabElements::class, 'show'])
                ->name('api.v1.field-layouts.tabs.elements.show');
            Route::put('{tab_id}/elements/{element_id}', [FieldLayoutTabElements::class, 'update'])
                ->name('api.v1.field-layouts.tabs.elements.update');
            Route::delete('{tab_id}/elements/{element_id}', [FieldLayoutTabElements::class, 'destroy'])
                ->name('api.v1.field-layouts.tabs.elements.destroy');
        });

    // Media Libraries + their Media
    // Parameter names aligned with the admin FormRequests:
    //   {library}    -> matches StoreMediaLibraryFormRequest / UploadMediaRequest route('library')
    //   {media_item} -> matches EditMediaRequest::route()->parameter('media_item')
    // The literal options segment must precede media-libraries/{library}.
    Route::get('media-libraries/options', [MediaLibraries::class, 'options'])
        ->middleware(LogRequestResponse::class)
        ->name('api.v1.media-libraries.options');

    Route::apiResource('media-libraries', MediaLibraries::class, ['names' => 'api.v1.media-libraries'])
        ->parameters(['media-libraries' => 'library'])
        ->middleware(LogRequestResponse::class);

    Route::middleware(LogRequestResponse::class)->whereNumber(['library', 'media_item'])->group(function () {
        Route::get('media-libraries/{library}/media', [Media::class, 'libraryIndex'])
            ->name('api.v1.media-libraries.media.index');
        Route::post('media-libraries/{library}/media', [Media::class, 'store'])
            ->name('api.v1.media-libraries.media.store');

        // The literal picker segment must precede media/{media_item}.
        Route::get('media/picker', [Media::class, 'picker'])->name('api.v1.media.picker');
        Route::get('media', [Media::class, 'index'])->name('api.v1.media.index');
        Route::get('media/{media_item}', [Media::class, 'show'])->name('api.v1.media.show');
        Route::put('media/{media_item}', [Media::class, 'update'])->name('api.v1.media.update');
        Route::delete('media/{media_item}', [Media::class, 'destroy'])->name('api.v1.media.destroy');
        Route::get('media/{media_item}/download', [Media::class, 'download'])->name('api.v1.media.download');
    });

    Route::get('/account', [Account::class, 'show'])
        ->middleware(LogRequestResponse::class)
        ->name('api.v1.account.show');

    Route::put('/account', [Account::class, 'update'])
        ->middleware(LogRequestResponse::class)
        ->name('api.v1.account.update');

    Route::put('/account/password', [Account::class, 'updatePassword'])
        ->middleware(LogRequestResponse::class)
        ->name('api.v1.account.password');

    Route::put('/account/email', [Account::class, 'updateEmail'])
        ->middleware(LogRequestResponse::class)
        ->name('api.v1.account.email');

    // Category Groups + nested Categories
    // Parameter names are intentionally aligned with the existing admin FormRequests:
    //   {group}    -> matches EditCategoryGroupRequest::route()->parameter('group')
    //   {group_id} -> matches StoreCategoryRequest::route()->parameter('group_id')
    //   {category} -> matches EditCategoryRequest::route()->parameter('category')
    Route::apiResource('category-groups', CategoryGroups::class, ['names' => 'api.v1.category-groups'])
        ->parameters(['category-groups' => 'group'])
        ->middleware(LogRequestResponse::class);

    Route::apiResource('category-groups.categories', Categories::class, ['names' => 'api.v1.category-groups.categories'])
        ->parameters(['category-groups' => 'group_id', 'categories' => 'category'])
        ->middleware(LogRequestResponse::class);

    // Status Groups + flat Statuses
    // Parameter names aligned with existing admin FormRequests:
    //   {group}  -> matches EditStatusGroupRequest::route('group')
    //   {status} -> matches EditStatusRequest::route('status')
    Route::apiResource('status-groups', StatusGroups::class, ['names' => 'api.v1.status-groups'])
        ->parameters(['status-groups' => 'group'])
        ->middleware(LogRequestResponse::class);

    Route::apiResource('statuses', Statuses::class, ['names' => 'api.v1.statuses'])
        ->middleware(LogRequestResponse::class);
});
