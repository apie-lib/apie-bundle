<?php
namespace Apie\ApieBundle\DependencyInjection;

use Apie\ApieBundle\Interfaces\ApieContextService;
use Apie\ApieBundle\Security\OauthBearerAuthenticator;
use Apie\CmsApiDropdownOption\DropdownOptionProvider\DropdownOptionProviderInterface;
use Apie\Common\DependencyInjection\ApieConfigFileLocator;
use Apie\Common\Interfaces\RouteDefinitionProviderInterface;
use Apie\Common\Session\FormStateStorage;
use Apie\Core\ContextBuilders\ContextBuilderFactory;
use Apie\Core\ContextBuilders\ContextBuilderInterface;
use Apie\Core\Datalayers\ApieDatalayer;
use Apie\Core\FileStorage\InlineStorage;
use Apie\DoctrineEntityDatalayer\Commands\ApieUpdateIdfCommand;
use Apie\DoctrineEntityDatalayer\EntityReindexer;
use Apie\DoctrineEntityDatalayer\IndexStrategy\BackgroundIndexStrategy;
use Apie\DoctrineEntityDatalayer\IndexStrategy\DirectIndexStrategy;
use Apie\DoctrineEntityDatalayer\IndexStrategy\IndexAfterResponseIsSentStrategy;
use Apie\DoctrineEntityDatalayer\IndexStrategy\IndexStrategyInterface;
use Apie\DoctrineEntityDatalayer\OrmBuilder;
use Apie\Faker\Interfaces\ApieClassFaker;
use Apie\HtmlBuilders\Interfaces\FormComponentProviderInterface;
use Apie\OauthServer\Tokens\TokenService;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\PsrHttpMessage\HttpMessageFactoryInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\RequestMatcher\HeaderRequestMatcher;

/**
 * Loads all services into symfony. Which services depend on the apie configuration set up.
 */
final class ApieExtension extends Extension
{
    /**
     * @var array<string, array<int, string>>
     */
    private array $dependencies = [
        'enable_basic_auth' => [
            'add_basic_auth.yaml',
        ],
        'enable_ai_instructor' => [
            'ai_instructor.yaml'
        ],
        'enable_exchangerate' => [
            'exchangerate.yaml',
        ],
        'enable_common_plugin' => [
            'apie_common_plugin.yaml',
        ],
        'enable_cms' => [
            'common.yaml',
            'cms.yaml',
            'html_builders.yaml',
            'javascript_cdn.yaml',
            'serializer.yaml',
            'sf_cms.yaml',
        ],
        'enable_cms_dropdown' => [
             'common.yaml',
             'cms_dropdown.yaml',
        ],
        'enable_core' => [
            'core.yaml',
            'sf_core.yaml',
        ],
        'enable_doctrine_entity_converter' => [
            'core.yaml',
            'doctrine_entity_converter.yaml',
        ],
        'enable_doctrine_entity_datalayer' => [
            'core.yaml',
            'doctrine_entity_converter.yaml',
            'doctrine_entity_datalayer.yaml',
        ],
        'enable_doctrine_bundle_connection' => [
            'core.yaml',
            'doctrine_entity_converter.yaml',
            'doctrine_entity_datalayer.yaml',
            'sf_doctrine.yaml',
        ],
        'enable_export' => [
            'html_builders.yaml',
            'serializer.yaml',
            'export.yaml',
        ],
        'enable_ftp' => [
            'apie_file_system.yaml',
            'ftp.yaml',
        ],
        'enable_graphql' => [
            'common.yaml',
            'graphql.yaml',
            'serializer.yaml',
        ],
        'enable_console' => [
            'common.yaml',
            'console.yaml',
            'serializer.yaml',
        ],
        'enable_maker' => [
            'maker.yaml',
            "sf_maker.yaml",
        ],
        'enable_mcp_server' => [
            'common.yaml',
            'mcp_server.yaml',
            'schema_generator.yaml',
            'serializer.yaml',
        ],
        'enable_oauth_server' => [
            'common.yaml',
            'oauth_server.yaml',
            'serializer.yaml',
        ],
        'enable_messenger' => [
            'sf_messenger.yaml',
        ],
        'enable_profiler' => [
            'sf_profiler.yaml',
        ],
        'enable_security' => [
            'common.yaml',
            'serializer.yaml',
            'security.yaml',
        ],
        'enable_rest_api' => [
            'common.yaml',
            'rest_api.yaml',
            'schema_generator.yaml',
            'serializer.yaml',
        ],
        'enable_faker' => [
            'faker.yaml',
        ],
        'enable_twig_template_layout_renderer' => [
            'javascript_cdn.yaml',
            'twig_template_layout_renderer.yaml',
        ],
        'enable_typescript_client_builder' => [
            'typescript_client_builder.yaml',
        ],
        'enable_webdav' => [
            'apie_file_system.yaml',
            'webdav.yaml',
        ],
    ];

    /**
     * @param array<string, mixed> $configs
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $loader = new YamlFileLoader($container, new ApieConfigFileLocator(__DIR__.'/../../resources/config'));
        $loader->load('services.yaml');
        $loader->load('psr7.yaml');
        $configuration = $this->getConfiguration($configs, $container);
        $config = $this->processConfiguration($configuration, $configs);
        $container->setParameter('apie.encryption_key', $config['encryption_key'] ?? null);
        $container->setParameter('apie.enable_cms_dropdown', $config['enable_cms_dropdown']);
        $container->setParameter('apie.bounded_contexts', $config['bounded_contexts']);
        $container->setParameter('apie.scan_bounded_contexts', $config['scan_bounded_contexts'] ?? []);
        $container->setParameter('apie.storage', $config['storage'] ? : [['class' => InlineStorage::class]]);
        $container->setParameter('apie.datalayers', $config['datalayers'] ?? []);
        $container->setParameter('apie.ai.base_url', $config['ai']['base_url'] ?? 'http://ollama:11434');
        $container->setParameter('apie.ai.api_key', $config['ai']['api_key'] ?? 'No key');
        $container->setParameter('apie.cms.max_stored_form_states', $config['cms']['max_stored_form_states'] ?? FormStateStorage::DEFAULT_MAX_ENTRIES);
        $container->setParameter('apie.cms.asset_folders', $config['cms']['asset_folders'] ?? []);
        $container->setParameter('apie.cms.dashboard_template', $config['cms']['dashboard_template'] ?? '@Apie/dashboard.html.twig');
        $container->setParameter('apie.cms.error_template', $config['cms']['error_template'] ?? '@Apie/error.html.twig');
        $container->setParameter('apie.cms.base_url', rtrim($config['cms']['base_url'] ?? '/cms', '/'));
        $container->setParameter('apie.doctrine.build_once', $config['doctrine']['build_once'] ?? false);
        $container->setParameter('apie.doctrine.connection_params', $config['doctrine']['connection_params'] ?? []);
        $container->setParameter('apie.doctrine.run_migrations', $config['doctrine']['run_migrations'] ?? false);
        $container->setParameter('apie.rest_api.base_url', rtrim($config['rest_api']['base_url'] ?? '/api', '/'));
        $container->setParameter('apie.remote_mcp_path', $config['remote_mcp_path'] ?? null);
        $container->setParameter('apie.ftp_server.public_ip', $config['ftp_server']['public_ip'] ?? '127.0.0.1');
        $container->setParameter('apie.ftp_server.passive_min_port', $config['ftp_server']['passive_min_port'] ?? '127.0.0.1');
        $container->setParameter('apie.ftp_server.passive_max_port', $config['ftp_server']['passive_max_port'] ?? '127.0.0.1');
        $container->setParameter('apie.oauth_server.base_url', '/' . trim($config['oauth_server']['base_url'] ?? '/oauth', '/'));
        $container->setParameter('apie.oauth_server.access_token_lifetime', $config['oauth_server']['access_token_lifetime'] ?? 3600);
        $container->setParameter('apie.oauth_server.authorization_code_lifetime', $config['oauth_server']['authorization_code_lifetime'] ?? 60);
        $container->setParameter('apie.oauth_server.refresh_token_lifetime', $config['oauth_server']['refresh_token_lifetime'] ?? 2592000);
        $container->setParameter('apie.oauth_server.private_key', $config['oauth_server']['private_key'] ?? null);
        $container->setParameter('apie.oauth_server.add_to_openapi', $config['oauth_server']['add_to_openapi'] ?? true);
        $container->setParameter(
            'apie.oauth_server.swagger_client',
            ($config['oauth_server']['swagger_client'] ?? true)
                && ($config['oauth_server']['add_to_openapi'] ?? true)
                && ($config['enable_rest_api'] ?? false)
        );
        $container->setParameter('apie.oauth_server.clients', $config['oauth_server']['clients'] ?? []);
        $container->setParameter('apie.graphql.base_url', rtrim($config['graphql']['base_url'] ?? 'graphql', '/'));
        $container->setParameter('apie.open_api.max_enum_size', $config['open_api']['max_enum_size'] ?? 100);
        $container->setParameter('apie.language_typehint', $config['language_typehint'] ?? null);

        if (($config['enable_oauth_server'] ?? false) && ($config['enable_security'] ?? false)) {
            $definition = new Definition(OauthBearerAuthenticator::class);
            $definition->setArguments([
                new Reference(TokenService::class),
                new Reference(HttpMessageFactoryInterface::class),
                new Reference(ContextBuilderFactory::class),
                new Reference(LoggerInterface::class),
            ]);
            $container->setDefinition(OauthBearerAuthenticator::class, $definition);
            // for a stateless firewall that only handles requests with an Authorization header.
            $container->setDefinition(
                OauthBearerAuthenticator::REQUEST_MATCHER_SERVICE,
                new Definition(HeaderRequestMatcher::class, ['Authorization'])
            );
        }

        if (($config['enable_maker'] ?? false) && is_array($config['maker'] ?? null)) {
            $container->setParameter('apie.maker', $config['maker']);
        } else {
            $container->setParameter('apie.maker', null);
        }
        if ($config['enable_doctrine_entity_datalayer']) {
            $type = $config['doctrine']['indexing']['type'] ?? 'direct';
            $container->addAliases([
                IndexStrategyInterface::class => match($type) {
                    'direct' => DirectIndexStrategy::class,
                    'late' => IndexAfterResponseIsSentStrategy::class,
                    'background' => BackgroundIndexStrategy::class,
                    default => $config['doctrine']['indexing']['service'] ?? DirectIndexStrategy::class,
                },
            ]);
            if ($type === 'background') {
                $definition = new Definition(ApieUpdateIdfCommand::class);
                $definition->setArguments([
                    new Reference(EntityReindexer::class),
                    new Reference(OrmBuilder::class)
                ]);
                $definition->addTag('console.command');
                $container->addDefinitions([ApieUpdateIdfCommand::class => $definition]);
            }
        }
        $loaded = [];
        foreach ($this->dependencies as $configName => $dependencyList) {
            if ($config[$configName]) {
                foreach ($dependencyList as $dependency) {
                    if (!isset($loaded[$dependency])) {
                        $loaded[$dependency] = true;
                        $loader->load($dependency);
                    }
                }
            }
        }

        $container->registerForAutoconfiguration(ContextBuilderInterface::class)
            ->addTag('apie.core.context_builder');
        $container->registerForAutoconfiguration(ApieContextService::class)
            ->addTag('apie.context');
        $container->registerForAutoconfiguration(RouteDefinitionProviderInterface::class)
            ->addTag('apie.common.route_definition');
        $container->registerForAutoconfiguration(ApieDatalayer::class)
            ->addTag('apie.datalayer');
        $container->registerForAutoconfiguration(ApieClassFaker::class)
            ->addTag('apie.faker');
        if ($config['enable_cms']) {
            $container->registerForAutoconfiguration(FormComponentProviderInterface::class)
                ->addTag(FormComponentProviderInterface::class);
        }
        if ($config['enable_cms_dropdown']) {
            $container->registerForAutoconfiguration(DropdownOptionProviderInterface::class)
                ->addTag(DropdownOptionProviderInterface::class);
        }
    }
}
