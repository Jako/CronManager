<?php
/**
 * Get list snippets
 *
 * @package cronmanager
 * @subpackage processors
 */

use TreehillStudio\CronManager\Processors\ObjectGetListProcessor;

class CronMananagerSnippetGetListProcessor extends ObjectGetListProcessor
{
    public $classKey = 'modSnippet';
    public $defaultSortField = 'name';
    public $defaultSortDirection = 'ASC';
    public $objectType = 'cronmanager.snippet';

    public $search = ['name'];
    public $nameField = 'name';

    /**
     * {@inheritDoc}
     * @param array $list
     * @return array
     */
    public function beforeIteration(array $list)
    {
        // A cronjob needs a snippet, so don't add the empty entry of the combo
        return $list;
    }

    /**
     * @param xPDOObject $object
     * @return array
     */
    public function prepareRow(xPDOObject $object)
    {
        $ta = parent::prepareRow($object);
        if ($this->getProperty('combo', false) === 'true') {
            $ta['name'] = $ta['name'] . ' (' . $ta['id'] . ')';
        }

        return $ta;
    }
}

return 'CronMananagerSnippetGetListProcessor';
