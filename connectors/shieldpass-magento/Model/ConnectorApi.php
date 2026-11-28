<?php
declare(strict_types=1);

namespace ShieldPass\Connect\Model;

use Magento\Authorization\Model\ResourceModel\Role\CollectionFactory as RoleCollectionFactory;
use Magento\Backend\App\Area\FrontNameResolver;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Module\ModuleListInterface;
use Magento\User\Model\ResourceModel\User\CollectionFactory as UserCollectionFactory;
use Magento\User\Model\UserFactory;
use ShieldPass\Connect\Api\ConnectorInterface;
use ShieldPass\Connect\Helper\Config;
use ShieldPass\Connect\Helper\Crypto;
use Throwable;

class ConnectorApi implements ConnectorInterface
{
    public function __construct(
        private readonly HttpRequest $request,
        private readonly Config $config,
        private readonly Crypto $crypto,
        private readonly ProductMetadataInterface $productMetadata,
        private readonly ModuleListInterface $moduleList,
        private readonly FrontNameResolver $frontNameResolver,
        private readonly UserCollectionFactory $userCollectionFactory,
        private readonly RoleCollectionFactory $roleCollectionFactory,
        private readonly RoleMapping $roleMapping,
        private readonly UserFactory $userFactory,
        private readonly ResourceConnection $resourceConnection,
    ) {}

    public function verify(): array
    {
        $this->crypto->verifyIncomingRequest($this->request, '/rest/V1/shieldpass/verify');
        $this->config->saveBranding($this->jsonBody());

        return $this->buildTelemetryPayload();
    }

    public function health(): array
    {
        $this->crypto->verifyIncomingRequest($this->request, '/rest/V1/shieldpass/health');
        $this->config->saveBranding($this->jsonBody());

        return $this->buildTelemetryPayload();
    }

    public function revoke(): array
    {
        $this->crypto->verifyIncomingRequest($this->request, '/rest/V1/shieldpass/revoke', true);
        $body = $this->jsonBody();
        $email = strtolower(trim((string) ($body['employee_email'] ?? '')));

        if ($email === '') {
            return ['status' => 'ok', 'revoked' => false];
        }

        $user = $this->findAdminUserByEmail($email);
        if (! $user) {
            return ['status' => 'ok', 'revoked' => false, 'message' => 'No matching Magento admin user found.'];
        }

        $userId = (int) $user->getId();
        $user->setIsActive(0);
        $user->save();

        $connection = $this->resourceConnection->getConnection();
        $sessionsDestroyed = 0;
        try {
            $sessionTable = $this->resourceConnection->getTableName('admin_user_session');
            $sessionsDestroyed = (int) $connection->delete($sessionTable, ['user_id = ?' => $userId]);
        } catch (Throwable) {
            // Optional table on custom session backends
        }

        $tokensRevoked = 0;
        try {
            $oauthTable = $this->resourceConnection->getTableName('oauth_token');
            $tokensRevoked = (int) $connection->delete($oauthTable, ['admin_id = ?' => $userId]);
        } catch (Throwable) {
            // Ignore if OAuth table not present
        }

        return [
            'status' => 'revoked',
            'revoked' => true,
            'user_id' => $userId,
            'sessions_destroyed' => $sessionsDestroyed,
            'oauth_tokens_revoked' => $tokensRevoked,
        ];
    }

    public function restore(): array
    {
        $this->crypto->verifyIncomingRequest($this->request, '/rest/V1/shieldpass/restore');
        $body = $this->jsonBody();
        $email = strtolower(trim((string) ($body['employee_email'] ?? '')));

        $user = $this->findAdminUserByEmail($email);
        if (! $user) {
            return ['status' => 'ok', 'restored' => false];
        }

        $user->setIsActive(1);
        $user->save();

        return ['status' => 'restored', 'restored' => true, 'user_id' => (int) $user->getId()];
    }

    public function provisionUser(): array
    {
        $this->crypto->verifyIncomingRequest($this->request, '/rest/V1/shieldpass/provision-user');
        $body = $this->jsonBody();

        $email = strtolower(trim((string) ($body['employee_email'] ?? '')));
        $name = trim((string) ($body['employee_name'] ?? 'ShieldPass Admin'));
        $role = trim((string) ($body['wp_role'] ?? 'administrator'));

        if ($email === '') {
            return ['status' => 'error', 'message' => 'Missing employee_email.'];
        }

        $roleId = $this->resolveMagentoRoleId($role);
        if ($roleId === null) {
            return ['status' => 'error', 'message' => 'Configure an explicit Magento role mapping before provisioning this role.'];
        }

        $user = $this->findAdminUserByEmail($email);
        $created = $user === null;
        if ($user && (int) $user->getRole()?->getId() !== $roleId) {
            return ['status' => 'error', 'message' => 'This Magento user already has a different role.'];
        }
        if ($created) {
            $nameParts = preg_split('/\s+/', $name, 2) ?: ['ShieldPass', 'User'];
            $firstName = $nameParts[0] ?: 'ShieldPass';
            $lastName = $nameParts[1] ?? 'User';
            $baseUsername = 'sp_'.preg_replace('/[^a-z0-9_]+/i', '_', explode('@', $email)[0]);
            $username = substr($baseUsername, 0, 32).'_'.random_int(100, 999);

            $user = $this->userFactory->create();
            $user->setData([
                'username' => $username,
                'firstname' => $firstName,
                'lastname' => $lastName,
                'email' => $email,
                'password' => 'Sp!'.bin2hex(random_bytes(16)).'9A',
                'is_active' => 1,
                'interface_locale' => 'en_US',
            ]);
            $user->setRoleId($roleId);
            $user->save();
        }

        return [
            'status' => 'provisioned',
            'created' => $created,
            'wp_user' => [
                'id' => (int) $user->getId(),
                'user_login' => (string) $user->getUserName(),
                'user_email' => (string) $user->getEmail(),
                'display_name' => trim($user->getFirstName().' '.$user->getLastName()),
                'wp_role' => $role,
            ],
            'wp_users' => $this->collectAdminUsers(),
        ];
    }

    public function rotateSecret(): array
    {
        $this->crypto->verifyIncomingRequest($this->request, '/rest/V1/shieldpass/rotate-secret', false);
        $body = $this->jsonBody();
        $newSecret = trim((string) ($body['new_secret'] ?? ''));

        if (strlen($newSecret) < 32) {
            return ['status' => 'error', 'message' => 'Invalid replacement secret.'];
        }

        $this->config->updateSiteSecret($newSecret);

        return ['status' => 'rotated'];
    }

    public function disconnect(): array
    {
        $this->crypto->verifyIncomingRequest($this->request, '/rest/V1/shieldpass/disconnect', true);
        $this->config->clearConnection();

        return ['status' => 'disconnected'];
    }

    /**
     * @return array<string, mixed>
     */
    public function buildTelemetryPayload(): array
    {
        $edition = (string) $this->productMetadata->getEdition();
        $version = (string) $this->productMetadata->getVersion();
        $frontName = trim((string) $this->frontNameResolver->getFrontName(true), '/');

        return [
            'status' => 'ok',
            'platform_type' => 'magento',
            'wp_version' => trim("Magento {$edition} {$version}"),
            'magento_version' => $version,
            'magento_edition' => $edition,
            'admin_frontname' => $frontName ?: 'admin',
            'plugin_version' => Config::VERSION,
            'php_version' => PHP_VERSION,
            'is_https' => $this->crypto->isHttpsRequest($this->request),
            'installed_plugins' => $this->collectModules(),
            'wp_users' => $this->collectAdminUsers(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function collectAdminUsers(): array
    {
        $collection = $this->userCollectionFactory->create();
        $out = [];

        foreach ($collection as $u) {
            $roleName = (string) ($u->getRole()?->getRoleName() ?? '');
            $canonicalRole = $this->roleMapping->canonicalRole($roleName) ?? 'unmapped';

            $out[] = [
                'id' => (int) $u->getId(),
                'user_login' => (string) $u->getUserName(),
                'user_email' => (string) $u->getEmail(),
                'display_name' => trim($u->getFirstName().' '.$u->getLastName()) ?: (string) $u->getUserName(),
                'wp_role' => $canonicalRole,
                'role_label' => $roleName,
                'roles' => [$canonicalRole],
                'is_shieldpass_managed' => str_starts_with((string) $u->getUserName(), 'sp_'),
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function collectModules(): array
    {
        $modules = $this->moduleList->getAll();
        $out = [];

        foreach (array_slice($modules, 0, 100, true) as $name => $meta) {
            $out[] = [
                'slug' => (string) $name,
                'name' => (string) $name,
                'version' => (string) ($meta['setup_version'] ?? '1.0.0'),
                'new_version' => null,
                'update_available' => false,
                'is_active' => true,
                'author' => explode('_', (string) $name)[0] ?? '',
            ];
        }

        return $out;
    }

    private function findAdminUserByEmail(string $email): mixed
    {
        if ($email === '') {
            return null;
        }

        $collection = $this->userCollectionFactory->create();
        $collection->addFieldToFilter('email', $email);
        $user = $collection->getFirstItem();

        return $user && $user->getId() ? $user : null;
    }

    private function resolveMagentoRoleId(string $canonicalRole): ?int
    {
        $name = $this->roleMapping->roleName($canonicalRole);
        if ($name === null) {
            return null;
        }

        $roles = $this->roleCollectionFactory->create();
        $roles->setRolesFilter();
        foreach ($roles as $role) {
            if (strcasecmp((string) $role->getRoleName(), $name) === 0) {
                return (int) $role->getId();
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonBody(): array
    {
        $decoded = json_decode((string) $this->request->getContent(), true);

        return is_array($decoded) ? $decoded : [];
    }
}
