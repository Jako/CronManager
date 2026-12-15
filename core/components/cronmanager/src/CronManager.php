<?php
/**
 * CronManager
 *
 * Copyright 2011-2019 by Bert Oost <bert@oostdesign.com>
 * Copyright 2019-2026 by Thomas Jakobi <office@treehillstudio.com>
 *
 * @package cronmanager
 * @subpackage classfile
 */

namespace TreehillStudio\CronManager;

use modX;

/**
 * class CronManager
 */
class CronManager
{
    /**
     * A reference to the modX instance
     * @var modX $modx
     */
    public $modx;

    /**
     * The namespace
     * @var string $namespace
     */
    public $namespace = 'cronmanager';

    /**
     * The package name
     * @var string $packageName
     */
    public $packageName = 'CronManager';

    /**
     * The version
     * @var string $version
     */
    public $version = '1.5.2';

    /**
     * The class options
     * @var array $options
     */
    public $options = [];

    /**
     * CronManager constructor
     *
     * @param modX $modx A reference to the modX instance.
     * @param array $options An array of options. Optional.
     */
    public function __construct(modX &$modx, $options = [])
    {
        $this->modx =& $modx;

        $corePath = $this->getOption('core_path', $options, $this->modx->getOption('core_path', null, MODX_CORE_PATH) . 'components/' . $this->namespace . '/');
        $assetsPath = $this->getOption('assets_path', $options, $this->modx->getOption('assets_path', null, MODX_ASSETS_PATH) . 'components/' . $this->namespace . '/');
        $assetsUrl = $this->getOption('assets_url', $options, $this->modx->getOption('assets_url', null, MODX_ASSETS_URL) . 'components/' . $this->namespace . '/');
        $modxversion = $this->modx->getVersionData();

        // Load some default paths for easier management
        $this->options = array_merge([
            'namespace' => $this->namespace,
            'version' => $this->version,
            'corePath' => $corePath,
            'modelPath' => $corePath . 'model/',
            'vendorPath' => $corePath . 'vendor/',
            'chunksPath' => $corePath . 'elements/chunks/',
            'pagesPath' => $corePath . 'elements/pages/',
            'snippetsPath' => $corePath . 'elements/snippets/',
            'pluginsPath' => $corePath . 'elements/plugins/',
            'controllersPath' => $corePath . 'controllers/',
            'processorsPath' => $corePath . 'processors/',
            'templatesPath' => $corePath . 'templates/',
            'assetsPath' => $assetsPath,
            'assetsUrl' => $assetsUrl,
            'jsUrl' => $assetsUrl . 'js/',
            'cssUrl' => $assetsUrl . 'css/',
            'imagesUrl' => $assetsUrl . 'images/',
            'connectorUrl' => $assetsUrl . 'connector.php',
            'cronUrl' => $assetsUrl . 'cron.php'
        ], $options);

        $lexicon = $this->modx->getService('lexicon', 'modLexicon');
        $lexicon->load($this->namespace . ':default');

        $this->packageName = $this->modx->lexicon('cronmanager');

        $this->modx->addPackage($this->namespace, $this->getOption('modelPath'));

        // Add default options
        $this->options = array_merge($this->options, [
            'debug' => $this->getBooleanOption('debug', $options, false),
            'modxversion' => $modxversion['version'],
            'is_admin' => $this->modx->user && $this->modx->context && ($modx->hasPermission('settings') || $modx->hasPermission($this->namespace . '_settings')),
            'cronjob_id' => $this->getOption('cronjob_id', $options, false),
            'purge_running' => $this->getOption('purge_running', $options, 60),
            'daylight_saving' => $this->getBooleanOption('daylight_saving', $options, false),
            'log_retention_days' => max(0, intval($this->getOption('log_retention_days', $options, 0))),
            'log_keep_errors' => $this->getBooleanOption('log_keep_errors', $options, true),
        ]);
    }

    /**
     * Get a local configuration option or a namespaced system setting by key.
     *
     * @param string $key The option key to search for.
     * @param array $options An array of options that override local options.
     * @param mixed $default The default value returned if the option is not found locally or as a
     * namespaced system setting; by default this value is null.
     * @return mixed The option value or the default value specified.
     */
    public function getOption($key, $options = [], $default = null)
    {
        $option = $default;
        if (!empty($key) && is_string($key)) {
            if ($options != null && array_key_exists($key, $options)) {
                $option = $options[$key];
            } elseif (array_key_exists($key, $this->options)) {
                $option = $this->options[$key];
            } elseif (array_key_exists("$this->namespace.$key", $this->modx->config)) {
                $option = $this->modx->getOption("$this->namespace.$key");
            }
        }
        return $option;
    }

    /**
     * Get Boolean Option
     *
     * @param string $key
     * @param array $options
     * @param mixed $default
     * @return bool
     */
    public function getBooleanOption($key, $options = [], $default = null)
    {
        $option = $this->getOption($key, $options, $default);
        return ($option === 'true' || $option === true || $option === '1' || $option === 1);
    }

    /**
     * Get the options used by the manager scripts, so that no server paths are output in the manager
     *
     * @param array|null $options Options to filter instead of the class options
     * @return array
     */
    public function getManagerOptions($options = null)
    {
        $keys = [
            'assetsUrl',
            'connectorUrl',
            'cronUrl',
            'debug',
            'is_admin',
            'modxversion',
            'namespace',
            'version',
        ];
        $options = ($options !== null) ? $options : $this->options;
        $managerOptions = array_intersect_key($options, array_flip($keys));
        // The cronjob_id is a secret and is only needed to run the cronjobs from the manager
        if (!empty($options['is_admin']) && isset($options['cronjob_id'])) {
            $managerOptions['cronjob_id'] = $options['cronjob_id'];
        }
        return $managerOptions;
    }
}
