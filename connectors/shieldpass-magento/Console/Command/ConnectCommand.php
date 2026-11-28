<?php
declare(strict_types=1);

namespace ShieldPass\Connect\Console\Command;

use Magento\Backend\App\Area\FrontNameResolver;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Store\Model\StoreManagerInterface;
use ShieldPass\Connect\Helper\Config;
use ShieldPass\Connect\Helper\Crypto;
use ShieldPass\Connect\Model\ConnectorApi;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

class ConnectCommand extends Command
{
    public function __construct(
        private readonly Config $config,
        private readonly Crypto $crypto,
        private readonly ConnectorApi $connectorApi,
        private readonly ProductMetadataInterface $productMetadata,
        private readonly FrontNameResolver $frontNameResolver,
        private readonly StoreManagerInterface $storeManager,
        private readonly Curl $curl,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('shieldpass:connect')
            ->setDescription('Auto-connect this Magento 2 / Adobe Commerce store to ShieldPass using an sp_api_... key.')
            ->addArgument('api_key', InputArgument::REQUIRED, 'Portable sp_api_... connection key from ShieldPass')
            ->addOption('url', null, InputOption::VALUE_OPTIONAL, 'Override store base URL')
            ->addOption('name', null, InputOption::VALUE_OPTIONAL, 'Override store display name');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $apiKey = trim((string) $input->getArgument('api_key'));
        if (! str_starts_with($apiKey, 'sp_api_')) {
            $output->writeln('<error>Invalid API key format. Copy the full sp_api_... key from ShieldPass.</error>');

            return Command::FAILURE;
        }

        $decodedJson = $this->crypto->base64UrlDecode(substr($apiKey, 7));
        $decoded = is_string($decodedJson) ? json_decode($decodedJson, true) : null;
        if (! is_array($decoded) || empty($decoded['url']) || empty($decoded['key'])) {
            $output->writeln('<error>Could not decode ShieldPass API key payload.</error>');

            return Command::FAILURE;
        }

        $platformUrl = rtrim((string) $decoded['url'], '/');
        $siteUrl = rtrim((string) ($input->getOption('url') ?: $this->storeManager->getStore()->getBaseUrl()), '/');
        $siteName = trim((string) ($input->getOption('name') ?: $this->storeManager->getWebsite()->getName() ?: 'Magento Store'));
        $edition = (string) $this->productMetadata->getEdition();
        $version = (string) $this->productMetadata->getVersion();
        $frontName = trim((string) $this->frontNameResolver->getFrontName(true), '/') ?: 'admin';

        if (parse_url($platformUrl, PHP_URL_SCHEME) !== 'https' || ! parse_url($platformUrl, PHP_URL_HOST)) {
            $output->writeln('<error>ShieldPass enrollment requires an HTTPS server URL.</error>');

            return Command::FAILURE;
        }

        $connectionSecret = bin2hex(random_bytes(32));
        $payload = json_encode([
            'api_key' => $apiKey,
            'connection_secret' => $connectionSecret,
            'site_name' => $siteName,
            'site_url' => $siteUrl,
            'admin_path' => '/'.$frontName,
            'platform_type' => 'magento',
            'wp_version' => trim("Magento {$edition} {$version}"),
            'plugin_version' => Config::VERSION,
            'php_version' => PHP_VERSION,
            'is_https' => str_starts_with(strtolower($siteUrl), 'https://'),
            'installed_plugins' => $this->connectorApi->collectModules(),
            'wp_users' => $this->connectorApi->collectAdminUsers(),
            'platform_config' => [
                'connector_mode' => 'connector',
                'admin_frontname' => $frontName,
                'edition' => $edition,
            ],
        ], JSON_UNESCAPED_SLASHES);

        $output->writeln("<info>Connecting {$siteName} ({$siteUrl}) to ShieldPass at {$platformUrl}...</info>");

        try {
            $this->curl->setTimeout(20);
            $this->curl->setOptions([CURLOPT_FOLLOWLOCATION => false, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2]);
            $this->curl->setHeaders([
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ]);
            $this->curl->post($platformUrl.'/api/v1/plugin/auto-connect', (string) $payload);
            $status = $this->curl->getStatus();
            $data = json_decode($this->curl->getBody(), true);
        } catch (Throwable) {
            $output->writeln('<error>Could not reach ShieldPass over HTTPS.</error>');

            return Command::FAILURE;
        }

        if ($status < 200 || $status >= 300 || ! is_array($data) || empty($data['site_key'])) {
            $msg = is_array($data) ? (string) str_replace($connectionSecret, '[redacted]', (string) ($data['message'] ?? "HTTP {$status}")) : "HTTP {$status}";
            $output->writeln("<error>ShieldPass rejected auto-connect: {$msg}</error>");

            return Command::FAILURE;
        }

        $this->config->saveConnection($platformUrl, (string) $data['site_key'], (string) ($data['site_secret'] ?? $connectionSecret), $data);
        $brandName = trim((string) ($data['platform_name'] ?? 'ShieldPass')) ?: 'ShieldPass';
        $output->writeln("<info>Connected to {$brandName} successfully (credentials & branding saved encrypted in core_config_data)!</info>");

        return Command::SUCCESS;
    }
}
