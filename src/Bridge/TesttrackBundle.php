<?php

declare(strict_types=1);

namespace Testtrack\Bridge;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Testtrack\Screens\Messages;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * Shows Testtrack in the Switchyard back office, as a product of the suite. The simulated APIs stay in their own
 * process: the pages are asked to it over HTTP. For development only.
 */
final class TesttrackBundle extends AbstractBundle
{
    protected string $extensionAlias = 'testtrack';

    public function getPath(): string
    {
        return __DIR__;
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('url')->defaultValue('http://127.0.0.1:8100')->cannotBeEmpty()->info('Where the application reaches "testtrack serve"')->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->prependExtensionConfig('framework', ['translator' => ['paths' => [Messages::directory()]]]);
        $builder->prependExtensionConfig('switchyard_ui', [
            'route_prefixes' => ['testtrack_'],
            'asset_packages' => ['testtrack' => \dirname(__DIR__, 2).'/public'],
        ]);
    }

    /**
     * @param array{url: string} $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if ('prod' === $builder->getParameter('kernel.environment')) {
            throw new \LogicException('TesttrackBundle is a development tool and refuses the "prod" environment: enable it for dev and test only in config/bundles.php.');
        }

        $services = $container->services();
        $services->set(TesttrackProduct::class)->autoconfigure();
        $services->set(TesttrackNavigation::class)->autoconfigure()->tag('kernel.reset', ['method' => 'reset']);
        $services->set(TesttrackController::class)
            ->args([
                service('http_client'),
                service('twig'),
                service('router'),
                service(TesttrackNavigation::class),
                $config['url'],
                service('security.authorization_checker')->nullOnInvalid(),
            ])
            ->tag('controller.service_arguments');
    }
}
