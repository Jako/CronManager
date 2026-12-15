<?php
/**
 * Update cronjob
 *
 * @package cronmanager
 * @subpackage processors
 */

use TreehillStudio\CronManager\Processors\ObjectUpdateProcessor;

class CronManagerCronjobUpdateProcessor extends ObjectUpdateProcessor
{
    public $classKey = 'modCronjob';
    public $objectType = 'cronmanager.cronjob';

    /**
     * @return bool
     */
    public function beforeSave()
    {
        $this->object->set('minutes', max(1, intval($this->getProperty('minutes', 1))));
        // Only reset the nextrun if the field was sent (the inline grid edit doesn't send it)
        if (array_key_exists('nextrun', $this->getProperties()) && !$this->getProperty('nextrun')) {
            $this->object->set('nextrun');
        }

        return parent::beforeSave();
    }
}

return 'CronManagerCronjobUpdateProcessor';
