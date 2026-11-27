<?php
declare(strict_types=1);

namespace ShieldPass\Connect\Helper;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Encryption\EncryptorInterface;

class Config
{
    public const VERSION = '1.0.0';

    public const XML_PLATFORM_URL = 'shieldpass_connect/general/platform_url';
    public const XML_SITE_KEY = 'shieldpass_connect/general/site_key';
    public const XML_SITE_SECRET = 'shieldpass_connect/general/site_secret';
    public const XML_REQUIRE_HTTPS = 'shieldpass_connect/general/require_https';
    public const XML_CLOCK_SKEW = 'shieldpass_connect/general/clock_skew';
    public const XML_AUTO_PROVISION = 'shieldpass_connect/general/auto_provision';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly WriterInterface $configWriter,
        private readonly EncryptorInterface $encryptor,
        private readonly TypeListInterface $cacheTypeList,
    ) {}

    public function getPlatformUrl(): string
    {
        return rtrim(trim((string) $this->scopeConfig->getValue(self::XML_PLATFORM_URL)), '/');
    }

    public function getSiteKey(): string
    {
        return trim((string) $this->scopeConfig->getValue(self::XML_SITE_KEY));
    }

    public function getSiteSecret(): string
    {
        $raw = (string) $this->scopeConfig->getValue(self::XML_SITE_SECRET);
        if ($raw === '') {
            return '';
        }

        return trim((string) $this->encryptor->decrypt($raw));
    }

    public function requireHttps(): bool
    {
        $val = $this->scopeConfig->getValue(self::XML_REQUIRE_HTTPS);

        return $val === null ? true : (bool) $val;
    }

    public function getClockSkew(): int
    {
        $val = (int) $this->scopeConfig->getValue(self::XML_CLOCK_SKEW);

        return max(10, $val > 0 ? $val : 30);
    }

    public function autoProvision(): bool
    {
        $val = $this->scopeConfig->getValue(self::XML_AUTO_PROVISION);

        return $val === null ? true : (bool) $val;
    }

    public function saveConnection(string $platformUrl, string $siteKey, string $siteSecret): void
    {
        $this->configWriter->save(self::XML_PLATFORM_URL, rtrim($platformUrl, '/'));
        $this->configWriter->save(self::XML_SITE_KEY, $siteKey);
        $this->configWriter->save(self::XML_SITE_SECRET, $this->encryptor->encrypt($siteSecret));
        $this->cacheTypeList->cleanType('config');
    }

    public function updateSiteSecret(string $newSecret): void
    {
        $this->configWriter->save(self::XML_SITE_SECRET, $this->encryptor->encrypt($newSecret));
        $this->cacheTypeList->cleanType('config');
    }

    public function clearConnection(): void
    {
        $this->configWriter->delete(self::XML_SITE_KEY);
        $this->configWriter->delete(self::XML_SITE_SECRET);
        $this->cacheTypeList->cleanType('config');
    }
}
