<?php
declare(strict_types=1);

namespace ShieldPass\Connect\Controller\Sso;

use Magento\Backend\Model\Auth\Session as AdminSession;
use Magento\Backend\Model\UrlInterface as BackendUrlInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\HTTP\Client\Curl;
use Magento\User\Model\ResourceModel\User\CollectionFactory as UserCollectionFactory;
use Magento\User\Model\UserFactory;
use ShieldPass\Connect\Helper\Config;
use ShieldPass\Connect\Helper\Crypto;
use Throwable;

class Callback implements HttpPostActionInterface, CsrfAwareActionInterface
{
    public function __construct(
        private readonly HttpRequest $request,
        private readonly Config $config,
        private readonly Crypto $crypto,
        private readonly AdminSession $adminSession,
        private readonly BackendUrlInterface $backendUrl,
        private readonly UserFactory $userFactory,
        private readonly UserCollectionFactory $userCollectionFactory,
        private readonly RedirectFactory $redirectFactory,
        private readonly RawFactory $rawFactory,
        private readonly Curl $curl,
    ) {}

    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    public function validateForCsrf(RequestInterface $request): ?bool
    {
        // Protected strictly by single-use HMAC-SHA256 signed token & atomic JTI replay table.
        return true;
    }

    public function execute(): ResultInterface
    {
        $siteKey = $this->config->getSiteKey();
        $secret = $this->config->getSiteSecret();

        $brandName = $this->config->getPlatformName();

        if ($siteKey === '' || $secret === '') {
            return $this->errorResponse(503, "{$brandName} Connect is not configured on this Magento store.");
        }

        if ($this->config->requireHttps() && ! $this->crypto->isHttpsRequest($this->request)) {
            return $this->errorResponse(403, "HTTPS is required for {$brandName} one-click SSO.");
        }

        $token = trim((string) $this->request->getParam('shieldpass_token', ''));
        $incomingKey = trim((string) $this->request->getParam('shieldpass_site_key', ''));

        if ($token === '' || ! hash_equals($siteKey, $incomingKey)) {
            return $this->errorResponse(403, "Invalid or missing {$brandName} SSO token.");
        }

        try {
            $payload = $this->crypto->verifySsoToken($token, $siteKey, $secret);
        } catch (Throwable $e) {
            return $this->errorResponse(403, $e->getMessage());
        }

        $jti = (string) $payload['jti'];
        if (! $this->crypto->consumeJti('sso_'.$jti, (int) $payload['exp'])) {
            return $this->errorResponse(403, 'This one-click login link has already been used.');
        }

        $adminUser = $this->resolveAdminUser($payload);
        if (! $adminUser || ! $adminUser->getId() || ! (int) $adminUser->getIsActive()) {
            return $this->errorResponse(403, 'No active Magento Admin user could be resolved for this login.');
        }

        $this->adminSession->setUser($adminUser);
        $this->adminSession->processLogin();
        $this->adminSession->regenerateId();

        $this->confirmLoginToPlatform($jti, (int) $adminUser->getId(), (string) $adminUser->getUserName());

        $redirect = $this->redirectFactory->create();
        $redirect->setUrl($this->backendUrl->getUrl($this->backendUrl->getStartupPageUrl()));

        return $redirect;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveAdminUser(array $payload): mixed
    {
        $targetId = isset($payload['wp_user_id']) ? (int) $payload['wp_user_id'] : 0;
        if ($targetId > 0) {
            $user = $this->userFactory->create()->load($targetId);
            if ($user->getId()) {
                return $user;
            }
        }

        $email = strtolower(trim((string) ($payload['employee_email'] ?? '')));
        if ($email !== '') {
            $col = $this->userCollectionFactory->create();
            $col->addFieldToFilter('email', $email);
            $byEmail = $col->getFirstItem();
            if ($byEmail && $byEmail->getId()) {
                return $byEmail;
            }
        }

        $login = trim((string) ($payload['wp_user_login'] ?? ''));
        if ($login !== '') {
            $user = $this->userFactory->create()->loadByUsername($login);
            if ($user->getId()) {
                return $user;
            }
        }

        return null;
    }

    private function confirmLoginToPlatform(string $jti, int $adminUserId, string $username): void
    {
        $platformUrl = $this->config->getPlatformUrl();
        $siteKey = $this->config->getSiteKey();
        $secret = $this->config->getSiteSecret();

        if ($platformUrl === '' || $siteKey === '' || $secret === '') {
            return;
        }

        $path = '/api/v1/plugin/confirm-login';
        $rawBody = json_encode([
            'jti' => $jti,
            'outcome' => 'consumed',
            'wp_user_id' => $adminUserId,
            'wp_user_login' => $username,
            'client_ip' => (string) $this->request->getClientIp(),
            'user_agent' => substr((string) $this->request->getHeader('User-Agent'), 0, 255),
        ], JSON_UNESCAPED_SLASHES);

        if (! is_string($rawBody)) {
            return;
        }

        try {
            $this->curl->setTimeout(8);
            $this->curl->setHeaders($this->crypto->buildRequestHeaders($siteKey, $secret, 'POST', $path, $rawBody));
            $this->curl->post($platformUrl.$path, $rawBody);
        } catch (Throwable) {
            // Non-blocking audit callback
        }
    }

    private function errorResponse(int $code, string $message): ResultInterface
    {
        $raw = $this->rawFactory->create();
        $raw->setHttpResponseCode($code);
        $raw->setHeader('Content-Type', 'text/plain; charset=UTF-8', true);
        $raw->setContents($message);

        return $raw;
    }
}
