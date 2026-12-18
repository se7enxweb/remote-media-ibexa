<?php

declare(strict_types=1);

namespace Netgen\Bundle\RemoteMediaIbexaBundle\DependencyInjection;

use Ibexa\Bundle\Core\DependencyInjection\Configuration\SiteAccessAware\ConfigurationProcessor;
use Ibexa\Bundle\Core\DependencyInjection\Configuration\SiteAccessAware\ContextualizerInterface;
use Netgen\RemoteMediaIbexa\IbexaVersion;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Loader\DelegatingLoader;
use Symfony\Component\Config\Loader\LoaderResolver;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\GlobFileLoader;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\HttpKernel\DependencyInjection\Extension;
use Symfony\Component\Yaml\Yaml;

use function file_get_contents;

class NetgenRemoteMediaIbexaExtension extends Extension implements PrependExtensionInterface
{
    /**
     * @param mixed[] $configs
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $locator = new FileLocator(__DIR__ . '/../Resources/config');

        $loader = new DelegatingLoader(
            new LoaderResolver(
                [
                    new GlobFileLoader($container, $locator),
                    new YamlFileLoader($container, $locator),
                ],
            ),
        );

        $loader->load('services/**/*.yaml', 'glob');
        $loader->load('default_settings.yaml');

        $config = $this->processConfiguration(new Configuration(), $configs);

        $processor = new ConfigurationProcessor($container, $this->getAlias());
        $processor->mapConfig(
            $config,
            static function (array $scopeSettings, string $currentScope, ContextualizerInterface $contextualizer): void {
                foreach ($scopeSettings['richtext'] ?? [] as $key => $value) {
                    $contextualizer->setContextualParameter('richtext.' . $key, $currentScope, $value);
                }
            },
        );
    }

    public function prepend(ContainerBuilder $container): void
    {
        $container->prependExtensionConfig('ibexa', $this->loadConfig($container, 'ibexa.yaml'));
        $container->prependExtensionConfig('netgen_remote_media', $this->loadConfig($container, 'remote_media.yaml'));
        $container->prependExtensionConfig('doctrine', $this->loadConfig($container, 'doctrine.yaml'));

        // RichText configuration is only valid when IbexaFieldTypeRichTextBundle is enabled
        if ($container->hasExtension('ibexa_fieldtype_richtext')) {
            $container->prependExtensionConfig(
                'ibexa',
                [
                    'system' => [
                        'admin_group' => [
                            'fieldtypes' => [
                                IbexaVersion::getRichTextFieldTypeIdentifier() => $this->loadConfig($container, 'ibexa_richtext.yaml'),
                            ],
                        ],
                    ],
                ],
            );

            $container->prependExtensionConfig('ibexa_fieldtype_richtext', $this->loadConfig($container, 'ibexa_fieldtype_richtext.yaml'));
        }
    }

    /**
     * @return mixed[]
     */
    private function loadConfig(ContainerBuilder $container, string $configFile): array
    {
        $configFile = __DIR__ . '/../Resources/config/' . $configFile;
        $container->addResource(new FileResource($configFile));

        return (array) Yaml::parse((string) file_get_contents($configFile));
    }
}
