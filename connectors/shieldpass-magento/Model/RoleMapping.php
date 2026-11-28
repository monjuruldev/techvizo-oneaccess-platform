<?php
declare(strict_types=1);

namespace ShieldPass\Connect\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

class RoleMapping
{
    private const ROLES = ['administrator', 'shop_manager', 'editor', 'author', 'contributor', 'subscriber'];

    public function __construct(private readonly ScopeConfigInterface $config) {}

    public function roleName(string $canonicalRole): ?string
    {
        if (!in_array($canonicalRole, self::ROLES, true)) {
            return null;
        }

        $name = trim((string) $this->config->getValue('shieldpass_connect/roles/'.$canonicalRole));
        if ($name === '') {
            return $canonicalRole === 'administrator' ? 'Administrators' : null;
        }

        return $name;
    }

    public function canonicalRole(string $roleName): ?string
    {
        foreach (self::ROLES as $canonicalRole) {
            $mapped = $this->roleName($canonicalRole);
            if ($mapped !== null && strcasecmp($mapped, $roleName) === 0) {
                return $canonicalRole;
            }
        }

        return null;
    }
}
