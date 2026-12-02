<?php
/**
 * Remove selected cronjob logs
 *
 * @package cronmanager
 * @subpackage processors
 */

use TreehillStudio\CronManager\Processors\Processor;

class CronManagerCronjoblogsRemoveselectedProcessor extends Processor
{
    public function process()
    {
        $logIds = array_filter(array_map('intval', explode(',', (string)$this->getProperty('ids'))));
        if (empty($logIds)) {
            return $this->failure($this->modx->lexicon('invalid_data'));
        }
        if ($this->modx->removeCollection('modCronjobLog', ['id:IN' => array_values($logIds)]) === false) {
            return $this->failure($this->modx->lexicon('cronmanager.logs_purge_db_err'));
        }
        return $this->success();
    }
}

return 'CronManagerCronjoblogsRemoveselectedProcessor';
