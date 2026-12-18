<?php

namespace AdAstra\Support;

/**
 * Canonical definition of the roles and permissions an AdAstra installation
 * requires. RolesPermissionsSeeder seeds from this list and the doctor
 * permission checks verify against it — one source of truth, no drift.
 */
final class AccessSchema
{
    /**
     * Permission definitions grouped by domain.
     *
     * @return array<string, array<string, string>> domain => [name => description]
     */
    public static function permissions(): array
    {
        return [
            'users' => [
                'read user' => 'Allows for listing and reading users',
                'create user' => 'Allows for creating users',
                'edit user' => 'Allows for editing users',
                'delete user' => 'Allows for deleting users',
                'manage user status' => 'Allows for changing user account status (active, inactive, pending, suspended, banned) and managing locks',

                'view user token' => 'Allow users to view tokens for users',
                'create user token' => 'Allow users to create tokens for users',
                'edit user token' => 'Allow users to edit tokens for users',
                'delete user token' => 'Allow users to delete tokens for users',

                'create role' => 'Allow users to create roles',
                'edit role' => 'Allow users to edit roles',
                'delete role' => 'Allow users to delete roles',
            ],
            'system' => [
                'access admin' => 'Determines if given user can access the administration panel',
                'api' => 'Allows for accessing the REST API',
                'edit setting' => 'Allow users to edit system settings',
            ],
            'entries' => [
                'read entry groups' => 'Allow users to list and read entry groups via the API',
                'create entry group' => 'Allow users to create entry groups',
                'edit entry group' => 'Allow users to edit entry groups',
                'delete entry group' => 'Allow users to delete entry groups',

                'read entry types' => 'Allow users to list and read entry types via the API',
                'create entry type' => 'Allow users to create entry types',
                'edit entry type' => 'Allow users to edit entry types',
                'delete entry type' => 'Allow users to delete entry types',

                'read entries' => 'Allow users to list and read entries via the API',
                'create entry' => 'Allow users to create entries',
                'edit entry' => 'Allow users to edit entries',
                'delete entry' => 'Allow users to delete entries',

                'read status groups' => 'Allow users to list and read status groups via the API',
                'read statuses' => 'Allow users to list and read statuses via the API',
                'create status' => 'Allow users to create statuses',
                'edit status' => 'Allow users to edit statuses',
                'delete status' => 'Allow users to delete statuses',
            ],
            'categories' => [
                'read category groups' => 'Allow users to list and read category groups via the API',
                'create category group' => 'Allow users to create category groups',
                'edit category group' => 'Allow users to edit category groups',
                'delete category group' => 'Allow users to delete category groups',
                'reorder category group' => 'Allow users to reorder category groups',

                'read categories' => 'Allow users to list and read categories via the API',
                'create category' => 'Allow users to create categories',
                'edit category' => 'Allow users to edit categories',
                'delete category' => 'Allow users to delete categories',
                'reorder category' => 'Allow users to reorder categories',
            ],
            'fields' => [
                'read field groups' => 'Allow users to list and read field groups via the API',
                'create field group' => 'Allow users to create field groups',
                'edit field group' => 'Allow users to edit field groups',
                'delete field group' => 'Allow users to delete field groups',

                'read fields' => 'Allow users to list and read fields and field types via the API',
                'create field' => 'Allow users to create fields',
                'edit field' => 'Allow users to edit fields',
                'delete field' => 'Allow users to delete fields',
            ],
            'layouts' => [
                'read field layouts' => 'Allow users to list and read field layouts via the API',
                'create field layout' => 'Allow users to create field layouts',
                'edit field layout' => 'Allow users to edit field layouts',
                'delete field layout' => 'Allow users to delete field layouts',
            ],
            'media' => [
                'create media library' => 'Allow users to create media libraries',
                'edit media library' => 'Allow users to edit media libraries',
                'delete media library' => 'Allow users to delete media libraries',
                'reorder media library' => 'Allow users to reorder media libraries',
                'upload media' => 'Allow users to upload media files',
                'read media libraries' => 'Allow users to list and read media libraries via the API',
                'read media' => 'Allow users to list, read and download media via the API',
                'edit media' => 'Allow users to edit media via the API',
                'delete media' => 'Allow users to delete media via the API',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function requiredRoles(): array
    {
        return ['super admin', 'user', 'admin'];
    }

    /**
     * Flat list of every permission name across all domains.
     *
     * @return list<string>
     */
    public static function requiredPermissions(): array
    {
        $names = [];
        foreach (self::permissions() as $perms) {
            foreach ($perms as $name => $description) {
                $names[] = $name;
            }
        }

        return $names;
    }
}
