<?php

namespace Drupal\navigation_extra\Plugin\Navigation\Extra;

use Drupal\Component\Utility\DeprecationHelper;
use Drupal\Component\Utility\NestedArray;
use Drupal\Component\Uuid\UuidInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\InfoParserInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Menu\MenuLinkManagerInterface;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\navigation_extra\Attribute\NavigationExtra;
use Drupal\navigation_extra\NavigationExtraPluginBase;
use Drupal\update\UpdateManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

/**
 * A NavigationExtraPlugin.
 */
#[NavigationExtra(
  id: "version",
  name: new TranslatableMarkup("Version"),
  description: new TranslatableMarkup("Displays a release version number and environment indicator."),
  weight: 0
)]
class VersionPlugin extends NavigationExtraPluginBase {

  /**
   * The cache ID for reduced Update module counts.
   */
  private const string UPDATES_CACHE_ID = 'navigation_extra:version:updates';

  /**
   * The maximum age for reduced Update module counts, in seconds.
   */
  private const int UPDATES_CACHE_MAX_AGE = 3600;

  /**
   * Constructs a \Drupal\Component\Plugin\PluginBase object.
   *
   * @param array $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin_id for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param \Drupal\Core\Language\LanguageManagerInterface $languageManager
   *   The language manager.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The current user.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager service.
   * @param \Drupal\Core\Routing\RouteProviderInterface $routeProvider
   *   The route provider.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Entity\EntityRepositoryInterface $entityRepository
   *   The entity repository.
   * @param \Drupal\Component\Uuid\UuidInterface $uuidService
   *   The UUID service.
   * @param \Drupal\Core\Extension\InfoParserInterface $infoParser
   *   The InfoParser service.
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduleExtensionList
   *   The ModuleExtensionList service.
   * @param \Drupal\Core\Menu\MenuLinkManagerInterface $menuLinkManager
   *   The menu link manager service.
   * @param \Drupal\Core\File\FileSystemInterface $fileSystem
   *   The file system service.
   * @param string $installProfile
   *   The name of the install profile.
   * @param \Symfony\Component\HttpFoundation\RequestStack $requestStack
   *   The request stack used to determine the current time.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cacheBackend
   *   The cache backend for shared update counts.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   */
  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    LanguageManagerInterface $languageManager,
    AccountProxyInterface $currentUser,
    EntityTypeManagerInterface $entityTypeManager,
    RouteProviderInterface $routeProvider,
    ModuleHandlerInterface $moduleHandler,
    ConfigFactoryInterface $configFactory,
    EntityRepositoryInterface $entityRepository,
    protected UuidInterface $uuidService,
    protected InfoParserInterface $infoParser,
    protected ModuleExtensionList $moduleExtensionList,
    protected MenuLinkManagerInterface $menuLinkManager,
    protected FileSystemInterface $fileSystem,
    protected string $installProfile,
    protected RequestStack $requestStack,
    protected CacheBackendInterface $cacheBackend,
    protected TimeInterface $time,
  ) {
    parent::__construct(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $languageManager,
      $currentUser,
      $entityTypeManager,
      $routeProvider,
      $moduleHandler,
      $configFactory,
      $entityRepository
    );
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('language_manager'),
      $container->get('current_user'),
      $container->get('entity_type.manager'),
      $container->get('router.route_provider'),
      $container->get('module_handler'),
      $container->get('config.factory'),
      $container->get('entity.repository'),
      $container->get('uuid'),
      $container->get('info_parser'),
      $container->get('extension.list.module'),
      $container->get('plugin.manager.menu.link'),
      $container->get('file_system'),
      $container->getParameter('install_profile'),
      $container->get('request_stack'),
      $container->get('cache.default'),
      $container->get('datetime.time'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function buildConfigForm(array &$form, FormStateInterface $form_state): array {
    $elements = parent::buildConfigForm($form, $form_state);

    // Weight doesn't matter for version settings.
    $elements['weight']['#type'] = 'hidden';
    $elements['weight']['#value'] = 0;

    $elements += $this->buildConfigFormSourceFields($form, $form_state);

    $elements += $this->buildConfigFormOutputFields($form, $form_state);

    $triggering_element = $form_state->getTriggeringElement();

    $elements['environments'] = [
      '#type' => 'details',
      '#open' => (bool) $triggering_element,
      '#title' => $this->t('Environments'),
      '#prefix' => '<div id="navigation-extra-version-environments-wrapper">',
      '#suffix' => '</div>',
    ];

    if ($triggering_element) {
      $parents = $form_state->getTriggeringElement()['#parents'];
      $action = array_pop($parents);
      if ($action == 'delete') {
        array_pop($parents);
      }
      $environments = $form_state->getValue($parents);
    }
    else {
      $environments = $this->config->get('plugins.version.environments');
    }

    foreach ($environments ?? [] as $id => $environment) {
      $elements['environments'][$id] = $this->buildConfigFormEnvironmentFields($form, $form_state, $environment, $id);
    }

    $elements['environments']['add'] = [
      '#type' => 'submit',
      '#value' => (string) $this->t('Add environment'),
      '#submit' => [[$this, 'submitAddEnvironment']],
      '#ajax' => [
        'callback' => [$this, 'ajaxUpdateEnvironments'],
        'wrapper' => 'navigation-extra-version-environments-wrapper',
      ],
      '#name' => 'navigation-extra-version-environments-add',
    ];

    return $elements;
  }

  /**
   * Build Config Form Source Fields function.
   */
  protected function buildConfigFormSourceFields(array &$form, FormStateInterface $form_state): array {
    $elements = [];

    $elements['source'] = [
      '#type' => 'details',
      '#title' => $this->t('Source'),
    ];

    $elements['source']['provider'] = [
      '#type' => 'select',
      '#options' => [
        '' => $this->t('None'),
        'git_tag' => $this->t('Git tag'),
        'module' => $this->t('Module info'),
        'file' => $this->t('File'),
        'env' => $this->t('Environment variable'),
      ],
      '#title' => $this->t('Provider'),
      '#description' => $this->t('The source provider to grab the version information from.'),
      '#default_value' => $this->config->get("plugins.version.source.provider") ?? '',
    ];

    /** @var \Drupal\Core\Extension\ExtensionList $list */
    $list = $this->moduleExtensionList->getList();
    $list_options = [];
    foreach ($list as $name => $item) {
      $list_options[$name] = $item->getName();
    }

    $elements['source']['module'] = [
      '#type' => 'select',
      '#options' => $list_options,
      '#title' => $this->t('Module'),
      '#description' => $this->t('Uses the module info.yml version setting.'),
      '#default_value' => $this->config->get("plugins.version.source.module") ?? $this->installProfile,
      '#states' => [
        'visible' => [
          [
            ':input[name="version[source][provider]"]' => ['value' => 'module'],
          ],
        ],
      ],
    ];

    $elements['source']['file'] = [
      '#type' => 'textfield',
      '#title' => $this->t('File'),
      '#description' => $this->t('The file to grab the version information from. Use a path relative to the webroot.'),
      '#default_value' => $this->config->get("plugins.version.source.file") ?? '',
      '#states' => [
        'visible' => [
          [
            ':input[name="version[source][provider]"]' => ['value' => 'file'],
          ],
        ],
      ],
    ];

    $elements['source']['env'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Environment variable'),
      '#description' => $this->t('The environment variable to grab the version information from.'),
      '#default_value' => $this->config->get("plugins.version.source.env") ?? '',
      '#states' => [
        'visible' => [
          [
            ':input[name="version[source][provider]"]' => ['value' => 'env'],
          ],
        ],
      ],
    ];

    $elements['source']['pattern'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Pattern'),
      '#description' => $this->t('A regex pattern to grab the version information from the source. See <a href="https://www.php.net/manual/en/function.preg-replace.php">preg_replace</a> for details.'),
      '#placeholder' => '/^(\d+\.\d+\.\d+)$/',
      '#default_value' => $this->config->get("plugins.version.source.pattern") ?? '',
      '#states' => [
        'invisible' => [
          [
            ':input[name="version[source][provider]"]' => [
              ['value' => 'module'],
              'or',
              ['value' => ''],
            ],
          ],
        ],
      ],
    ];

    $elements['source']['format'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Format'),
      '#description' => $this->t('The source format string. Use capture groups from the source pattern. See <a href="https://www.php.net/manual/en/function.preg-replace.php">preg_replace</a> for details.'),
      '#placeholder' => '$1',
      '#default_value' => $this->config->get("plugins.version.source.format") ?? $this->config->get("plugins.version.source.format"),
      '#states' => [
        'invisible' => [
          [
            ':input[name="version[source][provider]"]' => [
              ['value' => 'module'],
              'or',
              ['value' => ''],
            ],
          ],
        ],
      ],
    ];

    return $elements;
  }

  /**
   * Build config form output fields function.
   */
  protected function buildConfigFormOutputFields(array &$form, FormStateInterface $form_state): array {
    $elements['output'] = [
      '#type' => 'details',
      '#title' => $this->t('Output'),
      '#description' => $this->t('You can use %version, %drupal, %env and %site.name as available tokens.'),
    ];

    $elements['output']['placement'] = [
      '#type' => 'radios',
      '#title' => $this->t('Placement'),
      '#options' => [
        'logo' => $this->t('Site logo'),
        'block' => $this->t('Version block'),
      ],
      '#description' => $this->t('Display the version next to the Navigation site logo, or place the Version block in the Navigation layout.'),
      '#default_value' => $this->getPlacement(),
    ];

    $elements['output']['title'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Title'),
      '#description' => $this->t('The title displayed next to the site logo.'),
      '#placeholder' => '%drupal - %version',
      '#default_value' => $this->config->get("plugins.version.output.title") ?? '',
    ];

    $elements['output']['description'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Tooltip'),
      '#description' => $this->t('The tooltip for the version url link.'),
      '#placeholder' => '%drupal - %version',
      '#default_value' => $this->config->get("plugins.version.output.description") ?? '',
    ];

    $elements['output']['url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('URL'),
      '#description' => $this->t('The output format URL. You can also use a valid route name or @front (default).', ['@front' => '<front>']),
      '#default_value' => $this->config->get("plugins.version.output.url") ?? '<front>',
    ];

    $elements['output']['link_logo'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Link logo'),
      '#description' => $this->t('If enabled the logo will also link to the configured URL.'),
      '#default_value' => $this->config->get("plugins.version.output.link_logo") ?? FALSE,
    ];

    $updates_enabled = $this->moduleHandler->moduleExists('update');
    $updates_description = $updates_enabled
      ? $this->t('Show users with <a href=":update_permissions">permission to view update notifications</a> there are updates available.')
      : $this->t('Enable the updates module to make this option available.');

    $elements['output']['updates'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show updates'),
      '#access' => $updates_enabled,
      '#description' => $updates_description,
      '#default_value' => $this->config->get("plugins.version.output.updates") ?? FALSE,
    ];

    return $elements;
  }

  /**
   * Build config form environment fields function.
   */
  protected function buildConfigFormEnvironmentFields(array &$form, FormStateInterface $form_state, $environment = [], $id = 0): array {
    $default = $this->getDefaultEnvironment();

    return [
      '#type' => 'details',
      '#title' => !empty($environment['name']) ? $environment['name'] : $this->t('Environment %id', ['%id' => $id]),
      '#open' => FALSE,
      'name' => [
        '#type' => 'textfield',
        '#title' => $this->t('Name'),
        '#description' => $this->t('The name that should be displayed in the toolbar using the %env token.'),
        '#default_value' => $environment['name'] ?? $default['name'],
      ],
      'color' => [
        '#type' => 'color',
        '#title' => $this->t('Color'),
        '#description' => $this->t('Pick a text color for the toolbar logo and version item'),
        '#default_value' => $environment['color'] ?? $default['color'],
      ],
      'background' => [
        '#type' => 'color',
        '#title' => $this->t('Background'),
        '#description' => $this->t('Pick a background color for the toolbar logo and version item'),
        '#default_value' => $environment['background'] ?? $default['background'],
      ],
      'source' => [
        '#type' => 'details',
        '#open' => TRUE,
        '#title' => $this->t('Source'),
        'provider' => [
          '#type' => 'select',
          '#title' => $this->t('Provider'),
          '#options' => [
            'domain' => $this->t('Domain'),
            'env' => $this->t('Environment variable'),
            'header' => $this->t('Header'),
          ],
          '#description' => $this->t('Where to get the environment value from.'),
          '#default_value' => $environment['source']['provider'] ?? $default['source']['provider'],
        ],
        'env' => [
          '#type' => 'textfield',
          '#title' => $this->t('Environment variable'),
          '#description' => $this->t('Enter the name of the $_ENV key containing the environment value'),
          '#placeholder' => 'APPLICATION_ENV',
          '#default_value' => $environment['source']['env'] ?? '',
          '#states' => [
            'visible' => [
              [
                ':input[name="version[environments][' . $id . '][source][provider]"]' => ['value' => 'env'],
              ],
            ],
          ],
        ],
        'header' => [
          '#type' => 'textfield',
          '#title' => $this->t('Header'),
          '#description' => $this->t('Enter the name of the header containing the environment value'),
          '#placeholder' => 'APPLICATION_ENV',
          '#default_value' => $environment['source']['header'] ?? '',
          '#states' => [
            'visible' => [
              [
                ':input[name="version[environments][' . $id . '][source][provider]"]' => ['value' => 'header'],
              ],
            ],
          ],
        ],
        'pattern' => [
          '#type' => 'textfield',
          '#title' => $this->t('Pattern'),
          '#description' => $this->t('A regex pattern to match the value of the source. See <a href="https://www.php.net/manual/en/function.preg-match.php">preg_match</a> for details.'),
          '#default_value' => $environment['source']['pattern'] ?? $default['source']['pattern'],
        ],
      ],
      "delete" => [
        '#type' => 'submit',
        '#value' => (string) $this->t('Delete'),
        '#submit' => [[$this, 'submitDeleteEnvironment']],
        '#ajax' => [
          'callback' => [$this, 'ajaxUpdateEnvironments'],
          'wrapper' => 'navigation-extra-version-environments-wrapper',
        ],
        '#name' => 'navigation-extra-version-environments-delete-' . $id,
      ],
    ];
  }

  /**
   * Submit add environment function.
   */
  public static function submitAddEnvironment(array &$form, FormStateInterface $form_state): void {
    $triggering_element = $form_state->getTriggeringElement();
    $parents = $triggering_element['#parents'];
    array_pop($parents);

    $environments = $form_state->getValue($parents);
    unset($environments['add']);
    $environments[] = [];
    $form_state->setValue($parents, $environments);

    $form_state->setRebuild();
  }

  /**
   * Submit delete environment function.
   */
  public static function submitDeleteEnvironment(array &$form, FormStateInterface $form_state): void {
    $triggering_element = $form_state->getTriggeringElement();
    $parents = $triggering_element['#parents'];
    array_pop($parents);
    $id = array_pop($parents);

    $environments = $form_state->getValue($parents);
    unset($environments[$id]);
    $form_state->setValue($parents, $environments);

    $form_state->setRebuild();
  }

  /**
   * AJAX update environments function.
   */
  public static function ajaxUpdateEnvironments(array &$form, FormStateInterface $form_state) {
    $triggering_element = $form_state->getTriggeringElement();

    $array_parents = $triggering_element['#array_parents'];
    $action = array_pop($array_parents);
    if ($action === 'delete') {
      array_pop($array_parents);
    }

    return NestedArray::getValue($form, $array_parents);
  }

  /**
   * Get the version string.
   *
   * @return string
   *   Return the version.
   */
  public function getVersion(): string {
    return match ($this->config->get("plugins.version.source.provider") ?? '') {
      'git_tag' => $this->getVersionFromGitTag(),
      'module' => $this->getVersionFromModule(),
      'env' => $this->getVersionFromEnvironmentVariable(),
      'file' => $this->getVersionFromFile(),
      default => '',
    };
  }

  /**
   * Get the formatted version string.
   *
   * @return string
   *   Return the formatted version.
   */
  public function getVersionFormatted($format = 'title'): string {

    $format = !empty($this->config->get("plugins.version.output.$format"))
      ? $this->config->get("plugins.version.output.$format")
      : '%drupal - %version - %env';

    return $this->replaceTokens($format);
  }

  /**
   * Get the module version from configured module or install profile.
   *
   * @return string
   *   Return the version string from the configured source module or profile.
   */
  public function getVersionFromModule(): string {
    $module = $this->config->get("plugins.version.source.module") ?? $this->installProfile;

    $info = $this->moduleExtensionList->getExtensionInfo($module);

    return $this->getVersionFromString($info['version'] ?? '');
  }

  /**
   * Get the version from a git tag.
   *
   * @return string
   *   Return the version string from the configured git tag.
   */
  public function getVersionFromGitTag(): string {
    $files = glob($this->fileSystem->realpath(DRUPAL_ROOT . '/../.git/refs/tags/*'));

    $tag = basename(end($files));

    return $this->getVersionFromString($tag);
  }

  /**
   * Get the version from a line in a file.
   *
   * @return string
   *   Return the version string from the configured git tag.
   */
  public function getVersionFromFile(): string {
    $version = '';

    $file = $this->config->get("plugins.version.source.file") ?? '/';
    $file_path = $this->fileSystem->realpath(DRUPAL_ROOT . $file);

    if ($file_path) {
      $pattern = !empty($this->config->get("plugins.version.source.pattern"))
        ? $this->config->get("plugins.version.source.pattern")
        : '/^(\d+\.\d+\.\d+)$/';

      $fh = fopen($file_path, 'r');

      while (!feof($fh)) {
        $line = fgets($fh, 4096);

        if (preg_match($pattern, $line)) {
          $format = !empty($this->config->get("plugins.version.source.format"))
            ? $this->config->get("plugins.version.source.format")
            : '$1';

          $version = preg_replace($pattern, $format, $line) ?? '';

          break;
        }
      }

      fclose($fh);
    }

    return $version;
  }

  /**
   * Get the version from configured environment variable.
   *
   * @return string
   *   Return the version string from the configured environment variable.
   */
  public function getVersionFromEnvironmentVariable(): string {
    $variable = $this->config->get("plugins.version.source.env") ?? 'version';
    $value = getenv($variable);

    return $this->getVersionFromString($value);
  }

  /**
   * Helper to grab a version from a string value.
   *
   * @param string|null $string
   *   The source string to grab the version from.
   *
   * @return string
   *   Returns the version as found by the configured source pattern and format.
   */
  protected function getVersionFromString(?string $string): string {
    $pattern = !empty($this->config->get("plugins.version.source.pattern"))
      ? $this->config->get("plugins.version.source.pattern")
      : '/^[^0-9]*(\d+\.\d+\.\d+)[^0-9]*$/';

    $format = !empty($this->config->get("plugins.version.source.format"))
      ? $this->config->get("plugins.version.source.format")
      : '$1';

    return (string) preg_replace($pattern, $format, $string ?: '') ?? '';
  }

  /**
   * Get the environment config.
   *
   * @return array
   *   Return the environment config.
   */
  public function getEnvironment(): array {
    $match = [];

    $environments = $this->config->get("plugins.version.environments") ?? [];
    foreach ($environments as $environment) {
      $match = match ($environment['source']['provider']) {
        'header' => $this->getEnvironmentFromHeader($environment),
        'env' => $this->getEnvironmentFromEnvironmentVariable($environment),
        'domain' => $this->getEnvironmentFromDomain($environment),
        default => [],
      };

      if ($match) {
        break;
      }
    }

    if (empty($match)) {
      $match = $this->getDefaultEnvironment();
    }

    return $match;
  }

  /**
   * Get the default environment settings.
   *
   * @return array
   *   An array with default values for an environment.
   */
  protected function getDefaultEnvironment(): array {
    return [
      'background' => '#0000FF',
      'color' => '#FFFFFF',
      'name' => '',
      'source' => [
        'provider' => 'domain',
        'pattern' => '/.*/',
      ],
    ];
  }

  /**
   * Get environment from header function.
   */
  public function getEnvironmentFromHeader($environment): array {
    $header = $environment['source']['header'] ?? '';
    $value = $_SERVER[$header] ?? '';
    $pattern = !empty($environment['source']['pattern']) ? $environment['source']['pattern'] : '/no-valid-pattern/';

    return preg_match($pattern, $value) ? $environment : [];
  }

  /**
   * Get environment from environment variable function.
   */
  public function getEnvironmentFromEnvironmentVariable($environment): array {
    $variable = $environment['source']['env'] ?? '';
    $value = getenv($variable) ?? '';
    $pattern = !empty($environment['source']['pattern']) ? $environment['source']['pattern'] : '/no-valid-pattern/';

    return preg_match($pattern, $value) ? $environment : [];
  }

  /**
   * Get environment from domain function.
   */
  public function getEnvironmentFromDomain($environment): array {
    $value = $this->requestStack->getCurrentRequest()->getHost();
    $pattern = !empty($environment['source']['pattern']) ? $environment['source']['pattern'] : '/no-valid-pattern/';

    return preg_match($pattern, $value) ? $environment : [];
  }

  /**
   * Get (reduced) updates information.
   *
   * This will return an array with information about updates:
   * - security: int (the number of security updates for core and contrib).
   * - core: int (the number of core updates).
   * - contrib: int (the number of contrib updates).
   *
   * @return array
   *   An array of updates information.
   */
  public function getUpdates(): array {
    $updates = [
      'security' => 0,
      'core' => 0,
      'contrib' => 0,
    ];

    $updates_wanted = $this->config->get("plugins.version.output.updates") ?? FALSE;

    if (!$updates_wanted || !$this->moduleHandler->moduleExists('update')) {
      return $updates;
    }

    $updates = $this->getCachedUpdateCounts();

    // The destination is access-dependent and must not be cached with counts.
    $updates_url = Url::fromRoute('update.status');
    if ($updates_url->access($this->currentUser)) {
      $updates['url'] = $updates_url->toString();
    }

    return $updates;
  }

  /**
   * Gets cached reduced Update module counts.
   *
   * @return array
   *   The security, core, and contrib update counts.
   */
  protected function getCachedUpdateCounts(): array {
    if ($cache = $this->cacheBackend->get(self::UPDATES_CACHE_ID)) {
      return $cache->data;
    }

    $updates = [
      'security' => 0,
      'core' => 0,
      'contrib' => 0,
    ];

    $available = DeprecationHelper::backwardsCompatibleCall(
      currentVersion: \Drupal::VERSION,
      deprecatedVersion: '11.5.0',
      currentCallable: function () {
        // @phpstan-ignore-next-line globalDrupalDependencyInjection.useDependencyInjection.
        $updateManager = \Drupal::service('update.manager');
        return $updateManager->getAvailable();
      },
      deprecatedCallable: function () {
        if (function_exists('update_get_available')) {
          // @phpstan-ignore-next-line function.notFound.
          return update_get_available();
        }
        else {
          return [];
        }
      },
    );

    if (empty($available)) {
      $this->cacheUpdateCounts($updates);

      return $updates;
    }

    $project_data = DeprecationHelper::backwardsCompatibleCall(
      currentVersion: \Drupal::VERSION,
      deprecatedVersion: '11.5.0',
      currentCallable: function () use ($available) {
        // @phpstan-ignore-next-line globalDrupalDependencyInjection.useDependencyInjection.
        $updateManager = \Drupal::service('update.manager');
        return $updateManager->calculateProjectData($available);
      },
      deprecatedCallable: function () use ($available) {
        if (function_exists('update_calculate_project_data')) {
          // @phpstan-ignore-next-line function.notFound.
          return update_calculate_project_data($available);
        }
        else {
          return [];
        }
      },
    );

    if (empty($project_data)) {
      $this->cacheUpdateCounts($updates);

      return $updates;
    }

    $actionable_statuses = [
      UpdateManagerInterface::NOT_SECURE,
      UpdateManagerInterface::REVOKED,
      UpdateManagerInterface::NOT_SUPPORTED,
      UpdateManagerInterface::NOT_CURRENT,
    ];

    foreach ($project_data as $project_name => $project) {
      if (!in_array($project['status'] ?? NULL, $actionable_statuses, TRUE)) {
        continue;
      }

      // Check whether this is a security update.
      if (in_array($project['status'], [UpdateManagerInterface::NOT_SECURE, UpdateManagerInterface::REVOKED], TRUE) || !empty($project['security_updates'])) {
        $updates['security']++;
      }

      // Count the update as Drupal core or a contributed project update.
      if ($project_name === 'drupal') {
        $updates['core']++;
      }
      else {
        $updates['contrib']++;
      }
    }

    $this->cacheUpdateCounts($updates);

    return $updates;
  }

  /**
   * Caches reduced Update module counts for one hour.
   *
   * @param array $updates
   *   The security, core, and contrib update counts.
   */
  protected function cacheUpdateCounts(array $updates): void {
    $this->cacheBackend->set(
      self::UPDATES_CACHE_ID,
      $updates,
      $this->time->getRequestTime() + self::UPDATES_CACHE_MAX_AGE,
      [
        'config:navigation_extra.settings',
        'config:update.settings',
      ],
    );
  }

  /**
   * {@inheritdoc}
   */
  public function pageAttachments(&$page): void {
    if ($this->getPlacement() === 'logo') {
      $page = NestedArray::mergeDeep($page, $this->getVersionAttachments());
    }
  }

  /**
   * Returns the configured output placement.
   */
  public function getPlacement(): string {
    return $this->config->get('plugins.version.output.placement') === 'block' ? 'block' : 'logo';
  }

  /**
   * Returns the version library, settings, and cache metadata.
   */
  public function getVersionAttachments(): array {
    return [
      '#attached' => [
        'library' => ['navigation_extra/navigation_extra_version'],
        'drupalSettings' => [
          'navigation_extra' => [
            'environment' => $this->getEnvironment(),
            'version' => [
              'placement' => $this->getPlacement(),
              'title' => $this->getVersionFormatted(),
              'description' => $this->getVersionFormatted('description') ?: $this->getVersionFormatted(),
              'url' => $this->getVersionUrl()->toString(),
              'link_logo' => (bool) $this->config->get('plugins.version.output.link_logo'),
              'updates' => $this->getUpdates(),
            ],
          ],
        ],
      ],
      '#cache' => [
        'tags' => [
          'config:navigation_extra.settings',
          'config:system.site',
          'config:update.settings',
        ],
        'contexts' => ['user.permissions'],
      ],
    ];
  }

  /**
   * Returns the configured URL for the version menu link.
   *
   * If the current user does not have permission to access a configured
   * url route, the default will be <front>.
   *
   * @return \Drupal\Core\Url
   *   The version link URL.
   */
  public function getVersionUrl(): Url {
    $url = !empty($this->config->get("plugins.version.output.url"))
      ? $this->config->get("plugins.version.output.url")
      : '<front>';

    $url = $this->replaceTokens($url);

    if (empty($url)) {
      return Url::fromRoute('<front>');
    }

    try {
      $url = Url::fromUri($url);
    }
    catch (\Exception) {
      try {
        $this->routeProvider->getRouteByName($url);
        $url = Url::fromRoute($url);
      }
      catch (RouteNotFoundException) {
        return Url::fromRoute('<front>');
      }
    }

    if (!$url->access()) {
      return Url::fromRoute('<front>');
    }

    return $url;
  }

  /**
   * Replace some custom version tokens in a string.
   *
   * @param string $string
   *   The string to replace the tokens in.
   *
   * @return string
   *   The string with the tokens replaced.
   */
  protected function replaceTokens(string $string): string {
    $version = $this->getVersion();
    $environment = $this->getEnvironment();
    $env = $environment['name'] ?? '';
    $drupal = \Drupal::VERSION;
    $site_name = $this->configFactory->get('system.site')->get('name') ?? '';

    $string = str_replace(['%version', '%drupal', '%env', '%site.name'], [
      $version,
      $drupal,
      $env,
      $site_name,
    ], $string);

    // Clean up adjacent or empty space between - characters.
    $string = str_replace('-  -', '-', $string);

    return trim($string, " -");
  }

}
