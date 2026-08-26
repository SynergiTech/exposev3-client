<?php

namespace Expose\Client\Commands;

use Expose\Client\Commands\Concerns\DetectsLocalDevelopmentSites;
use Expose\Client\Factory;
use Illuminate\Support\Arr;
use React\EventLoop\LoopInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Yaml\Yaml;
use Expose\Client\Commands\Concerns\SharesViteServer;

use function Expose\Common\info;
use function React\Async\await;

class ShareCurrentWorkingDirectoryCommand extends ShareCommand
{
    use SharesViteServer;
    use DetectsLocalDevelopmentSites;

    protected $signature = 'share-cwd {host?} {--subdomain=} {--auth=} {--basicAuth=} {--magic-auth=} {--dns=} {--domain=} {--prevent-cors} {--no-vite-detection} {--qr} {--qr-code}';

    public function handle()
    {
        $this->loadConfigurationFiles();

        $yaml = $this->loadExposeYaml();

        $folderName = $this->detectSharedSiteNameFromCwd();

        $host = Arr::get($yaml, 'local-url', 'localhost');

        $this->input->setArgument('host', $host);

        $subdomain = Arr::get($yaml, 'subdomain', $this->option('subdomain'));

        if (!$subdomain) {
            $this->input->setOption('subdomain', strtolower(str_replace(['.', ' '], '-', $folderName)));
        } else {
            $this->input->setOption('subdomain', $subdomain);
        }

        $this->input->setOption('domain', Arr::get($yaml, 'custom-domain', $this->option('domain')));
        $this->input->setOption('server', Arr::get($yaml, 'expose-server', $this->option('server')));

        $authString = "";
        $username = Arr::get($yaml, "auth.username");
        $password = Arr::get($yaml, "auth.password");

        if ($username && $password) {
            $authString = $username . ":" . $password;
        }

        $authString = empty($authString) ? $this->option('basicAuth') : $authString;

        $this->input->setOption('basicAuth', $authString);

        if (!$this->option('no-vite-detection')) {
            $this->checkForVite(getcwd());
        }

        parent::handle();
    }

    protected function loadExposeYaml(): array
    {
        try {
            return Yaml::parseFile(getcwd() . DIRECTORY_SEPARATOR . 'expose.yml');
        } catch (\Exception $e) {
            return [];
        }
    }

    protected function detectSharedSiteNameFromCwd(): string
    {
        $auth = $this->option('auth') ?? config('expose.auth_token', '');

        (new Factory())
            ->setLoop(app(LoopInterface::class))
            ->setHost($this->getServerHost())
            ->setPort($this->getServerPort())
            ->setAuth($auth)
            ->createClient();

        $username = null;

        try {
            $username = await(app('expose.client')->getUsernameForAuthToken($this->getServerPort(), $auth));
        } catch (\Throwable $e) {
            if ($e->getMessage() !== 'Closed') {
                throw $e;
            }
        }

        return ($username ?: get_current_user()) . '-' . basename(getcwd());
    }
}
