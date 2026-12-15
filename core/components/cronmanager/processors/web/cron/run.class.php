<?php
/**
 * Run the cronjobs
 *
 * @package cronmanager
 * @subpackage processors
 */

use TreehillStudio\CronManager\Processors\Processor;

class CronMananagerCronRunProcessor extends Processor
{
    /** @var array $cliParams Parameters passed as key=value (or --key=value) on the command line */
    private $cliParams = [];

    /**
     * @return string|void
     */
    public function process()
    {
        $isCli = php_sapi_name() == 'cli';

        if ($isCli) {
            // Remove the time limit of the cli call (it is ignored if the hosting disabled set_time_limit)
            if (function_exists('set_time_limit')) {
                @set_time_limit(0);
            }
            $argv = isset($_SERVER['argv']) && is_array($_SERVER['argv']) ? array_slice($_SERVER['argv'], 1) : [];
            foreach ($argv as $arg) {
                if (strpos($arg, '=') !== false) {
                    list($key, $value) = explode('=', ltrim($arg, '-'), 2);
                    $this->cliParams[$key] = $value;
                }
            }
        } else {
            // Check cronjob_id in no cli mode. An empty cronjob_id setting disables the web access.
            $expected = $this->cronmanager->getOption('cronjob_id');
            $given = isset($_REQUEST['cronjob_id']) ? $_REQUEST['cronjob_id'] : null;
            if (!is_string($expected) || $expected === '' || !is_string($given) || !hash_equals($expected, $given)) {
                $this->modx->log(xPDO::LOG_LEVEL_ERROR, 'The request parameter for cron.php is not set or not equal to the (non-empty) system setting cronmanager.cronjob_id.', '', 'CronManager');
                return '';
            }
        }

        $success = true;

        $success = $this->purgeRunning($success);
        $success = $this->runCronjobs($success);
        $this->purgeLogs();

        if (!$isCli) {
            @session_write_close();
            if ($this->getForce()) {
                // The manager expects success = true as soon as the run was executed
                exit(json_encode([
                    'success' => true
                ]));
            } else {
                exit(date('Y-m-d H:i:s'));
            }
        } else {
            exit($success ? 0 : 1);
        }
    }

    /**
     * Get a request parameter (or a cli parameter in cli mode).
     *
     * @param string $key
     * @return mixed
     */
    private function getParam($key)
    {
        // Array parameters (i.e. &job[]=1) are not valid
        if (isset($_REQUEST[$key])) {
            return is_scalar($_REQUEST[$key]) ? $_REQUEST[$key] : null;
        }
        return isset($this->cliParams[$key]) ? $this->cliParams[$key] : null;
    }

    /**
     * Get the force parameter as boolean ("false", "0" and "" are false).
     *
     * @return bool
     */
    private function getForce()
    {
        return filter_var($this->getParam('force'), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Parse the properties of a cronjob.
     *
     * @param string $properties
     * @return array
     */
    private function parseProperties($properties)
    {
        if (empty($properties)) {
            return [];
        }
        /** @var modPropertySet $propset */
        $propset = $this->modx->getObject('modPropertySet', ['name' => $properties]);
        if (!empty($propset) && $propset instanceof modPropertySet) {
            return $propset->getProperties();
        }
        $tempProps = json_decode($properties, true);
        if (!empty($tempProps) && is_array($tempProps)) {
            return $tempProps;
        }
        // An empty JSON array or object means no properties (and isn't parsed as lines)
        if (is_array(json_decode($properties, true))) {
            return [];
        }
        $result = [];
        foreach (explode("\n", $properties) as $line) {
            if (strpos($line, ':') === false) {
                continue;
            }
            list($key, $value) = explode(':', $line, 2);
            $key = trim($key);
            if ($key !== '') {
                $result[$key] = trim($value);
            }
        }
        return $result;
    }

    /**
     * Normalize the snippet output to an array with the keys error and message.
     *
     * @param mixed $output
     * @return array
     */
    private function parseResponse($output)
    {
        $decoded = is_string($output) ? json_decode($output, true) : null;
        if (is_array($decoded) && (array_key_exists('error', $decoded) || array_key_exists('message', $decoded))) {
            $message = isset($decoded['message']) ? $decoded['message'] : '';
            if (!is_scalar($message)) {
                $message = json_encode($message);
            }
            return [
                'error' => !empty($decoded['error']),
                'message' => ((string)$message !== '') ? (string)$message : 'No snippet output!',
            ];
        }
        return [
            'error' => false,
            'message' => (is_scalar($output) && (string)$output !== '') ? (string)$output : 'No snippet output!',
        ];
    }

    /**
     * Try to mark a cronjob as running. Only one concurrent process can succeed.
     *
     * @param modCronjob $cronjob
     * @return bool
     */
    private function claim($cronjob)
    {
        $stmt = $this->modx->prepare('UPDATE ' . $this->modx->getTableName('modCronjob') .
            ' SET `running` = 1, `lastrun` = :lastrun WHERE `id` = :id AND `running` = 0');
        if (!$stmt || !$stmt->execute([':lastrun' => date('Y-m-d H:i:s'), ':id' => $cronjob->get('id')])) {
            return false;
        }
        return $stmt->rowCount() > 0;
    }

    /**
     * @param bool $success
     * @return bool
     */
    private function runCronjobs($success)
    {
        $force = $this->getForce();
        $job = $this->getParam('job');

        // Determine all cronjobs that need to be executed
        $c = $this->modx->newQuery('modCronjob');
        $c->where([
            'active' => true,
            'running' => false,
        ]);
        if (!$force) {
            $c->where([
                [
                    'nextrun' => null,
                    'OR:nextrun:<=' => date('Y-m-d H:i:s'),
                ],
            ]);
        }
        if ($job) {
            $c->where([
                'id' => intval($job)
            ]);
        }
        $c->sortby('nextrun');

        /** @var modCronjob $cronjob */
        $cronjobs = $this->modx->getCollection('modCronjob', $c);
        foreach ($cronjobs as $cronjob) {
            // Another process may have started this job in the meantime
            if (!$this->claim($cronjob)) {
                continue;
            }
            $cronjob->set('running', true);

            // A forced run is an extra run: it must not move the schedule
            $scheduled = $cronjob->get('nextrun');
            $extraRun = $force;
            $rundatetime = ($scheduled && !$extraRun) ? $scheduled : date('Y-m-d H:i:s');
            $properties = $this->parseProperties($cronjob->get('properties'));
            $properties['CronManager'] = '1';
            if ($this->cronmanager->getOption('pass_modcronjob')) {
                $properties['CronManagerJob'] = $cronjob;
            }

            if ($this->cronmanager->getOption('debug')) {
                $debugSnippet = $cronjob->getOne('Snippet');
                $snippetName = $debugSnippet ? $debugSnippet->get('name') : '';
                $this->modx->log(xPDO::LOG_LEVEL_ERROR, 'CronManager Job: ' . ($snippetName ?: 'unknown snippet') . ' (' . $cronjob->get('id') . ') properties: ' . print_r($properties, true), '', 'CronManager');
            }
            $this->modx->resource = $this->modx->getObject('modResource', $this->modx->getOption('site_start'));

            /**
             * The snippet should output a json array: array('error' => boolean,
             * 'message' => string). If this is not the case, the snippet output is set
             * as message. This makes it possible to indicate in the snippet output
             * whether an error has occurred. This makes it easier to filter logs.
             */
            $exception = null;
            try {
                /** @var modSnippet $snippet */
                $snippet = $cronjob->getOne('Snippet');
                if (!$snippet) {
                    throw new Exception('The snippet of this cronjob does not exist.');
                }
                $response = $this->parseResponse($snippet->process($properties));
            } catch (Exception $e) {
                $exception = $e;
            } catch (Throwable $e) {
                $exception = $e;
            }
            if ($exception) {
                $response = [
                    'error' => true,
                    'message' => 'Error: ' . $exception->getMessage(),
                ];
            }
            if ($response['error']) {
                $success = false;
            }

            // Add result to log
            /** @var modCronjobLog $log */
            $log = $this->modx->newObject('modCronjobLog');
            $log->fromArray($response);
            $log->set('logdate', $rundatetime);
            $logs = [$log];

            // Make sure the interval is at least one minute, otherwise the loops below never end
            $minutes = max(1, intval($cronjob->get('minutes')));

            $cronjob->set('lastrun', $rundatetime);
            if ($extraRun) {
                // Keep the scheduled nextrun
                $rundatetime = $scheduled;
            } elseif ($this->cronmanager->getOption('daylight_saving') && $minutes > 60) {
                // Skip most of the missed runs with one relative step, but stop at least two intervals
                // before now. A daylight saving shift is at most one hour (less than the interval), so the
                // remaining steps are done one by one as before.
                $base = strtotime($rundatetime);
                $skip = (int)floor((time() - $base) / ($minutes * 60)) - 2;
                if ($skip > 0) {
                    $rundatetime = date('Y-m-d H:i:s', strtotime(($skip * $minutes) . ' minutes', $base));
                }
                do {
                    $rundatetime = date('Y-m-d H:i:s', strtotime($minutes . ' minutes', (strtotime($rundatetime))));
                } while (strtotime($rundatetime) < time());
            } else {
                // Skip all missed runs at once: the first run time in the future on the raster of the interval
                $interval = $minutes * 60;
                $next = strtotime($rundatetime) + $interval;
                $now = time();
                if ($next < $now) {
                    $next += (int)ceil(($now - $next) / $interval) * $interval;
                }
                $rundatetime = date('Y-m-d H:i:s', $next);
            }
            $cronjob->set('nextrun', $rundatetime);
            $cronjob->set('running', false);
            $cronjob->addMany($logs);
            if (!$cronjob->save()) {
                $success = false;
                $this->modx->log(xPDO::LOG_LEVEL_ERROR, 'The cronjob ' . $cronjob->get('id') . ' and its log could not be saved.', '', 'CronManager');
                // Don't leave the cronjob blocked until the running cronjobs are purged
                $stmt = $this->modx->prepare('UPDATE ' . $this->modx->getTableName('modCronjob') .
                    ' SET `running` = 0 WHERE `id` = :id');
                if ($stmt) {
                    $stmt->execute([':id' => $cronjob->get('id')]);
                }
            }
        }
        return $success;
    }

    /**
     * Delete the old cronjob logs (system settings cronmanager.log_retention_days and
     * cronmanager.log_keep_errors). The cleanup runs at most once an hour.
     */
    private function purgeLogs()
    {
        $days = $this->cronmanager->getOption('log_retention_days');
        if ($days < 1) {
            return;
        }
        $cacheOptions = [xPDO::OPT_CACHE_KEY => 'cronmanager'];
        $cacheManager = $this->modx->getCacheManager();
        if ($cacheManager) {
            if ($cacheManager->get('logpurge', $cacheOptions)) {
                return;
            }
            $now = time();
            $cacheManager->set('logpurge', $now, 3600, $cacheOptions);
        }

        $c = [
            'logdate:<' => date('Y-m-d H:i:s', strtotime('-' . $days . ' days')),
        ];
        if ($this->cronmanager->getOption('log_keep_errors')) {
            $c['error'] = 0;
        }
        $total = $this->modx->removeCollection('modCronjobLog', $c);
        if ($total === false) {
            $this->modx->log(xPDO::LOG_LEVEL_ERROR, 'The automatic cleanup of the cronjob logs failed.', '', 'CronManager');
        } elseif ($total > 0 && $this->cronmanager->getOption('debug')) {
            $this->modx->log(xPDO::LOG_LEVEL_ERROR, $total . ' cronjob log(s) older than ' . $days . ' days deleted.', '', 'CronManager');
        }
    }

    /**
     * Reset jobs that are flagged as running for too long (lastrun is set when a job is started).
     *
     * @param bool $success
     * @return bool
     */
    private function purgeRunning($success)
    {
        $minutes = max(1, intval($this->cronmanager->getOption('purge_running')));
        $c = $this->modx->newQuery('modCronjob');
        $c->where([
            'active' => true,
            'running' => true,
            [
                'lastrun' => null,
                'OR:lastrun:<=' => date('Y-m-d H:i:s', strtotime('-' . $minutes . ' minutes')),
            ],
        ]);
        $cronjobs = $this->modx->getCollection('modCronjob', $c);
        foreach ($cronjobs as $cronjob) {
            $cronjob->set('running', false);
            $cronjob->save();
        }

        return $success;
    }
}

return 'CronMananagerCronRunProcessor';
