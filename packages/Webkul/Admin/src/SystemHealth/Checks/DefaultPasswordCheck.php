<?php

namespace Webkul\Admin\SystemHealth\Checks;

use Illuminate\Support\Facades\Hash;
use Webkul\Installer\Helpers\DatabaseManager;
use Webkul\User\Repositories\AdminRepository;

class DefaultPasswordCheck extends AbstractCheck
{
    /**
     * Create a new instance.
     */
    public function __construct(protected AdminRepository $adminRepository) {}

    /**
     * The translation key segment naming what this check looks after.
     */
    public function name(): string
    {
        return 'default-password';
    }

    /**
     * Whether anyone can sign in to a production store with the credentials the installer documents.
     */
    public function failing(): bool
    {
        if (! app()->isProduction()) {
            return false;
        }

        $admin = $this->adminRepository->findOneWhere([
            'email' => DatabaseManager::DEFAULT_ADMIN_EMAIL,
            'status' => 1,
        ]);

        return $admin
            && Hash::check(DatabaseManager::DEFAULT_ADMIN_PASSWORD, $admin->password);
    }
}
