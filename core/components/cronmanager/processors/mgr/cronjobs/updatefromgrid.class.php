<?php
/**
 * UpdateFromGrid cronjob
 *
 * @package cronmanager
 * @subpackage processors
 */

require_once(dirname(__FILE__) . '/update.class.php');

class CronManagerCronjobUpdateFromGridProcessor extends CronManagerCronjobUpdateProcessor
{
    /**
     * {@inheritDoc}
     * @return bool|string
     */
    public function initialize()
    {
        $data = $this->getProperty('data');
        if (empty($data)) {
            return $this->modx->lexicon('invalid_data');
        }
        $data = json_decode($data, true);
        if (empty($data)) {
            return $this->modx->lexicon('invalid_data');
        }
        // The grid sends the whole (possibly stale) row, but only these fields are editable in the grid. Don't
        // overwrite nextrun, lastrun and running, which may have been changed by a cron run in the meantime.
        $this->setProperties(array_intersect_key($data, array_flip(['id', 'minutes', 'active'])));
        $this->unsetProperty('data');

        return parent::initialize();
    }
}

return 'CronManagerCronjobUpdateFromGridProcessor';
