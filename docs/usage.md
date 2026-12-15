## Setup the cron script

After the installation, you need to configure the cron script in your servers
crontab list. On most hostings you have a control panel like Direct Admin
available and mostly you're able to configure cronjobs via that control panel.
If you have access to there server with SSH could add the cronjob with the
"crontab -e" command. Add the following line as cronjob:

```
php /path/to/your/modx/installation/assets/components/cronmanager/cron.php
```

!!! note "Binary path of the php command"

    The php command often has to be replaced with a version specific php binary
    path like `/usr/bin/php8.2-cli`. This depends on your hosting and a hosting
    administrator can help you to get the right path.

The cron connector could also be called as an external webcronjob using the
following url:

```
https://your.domain/assets/components/cronmanager/cron.php?cronjob_id=xxx
```

The value xxx has to be filled with the random string in the MODX system setting
`cronmanager.cronjob_id`. The web access is refused, as long as that setting is
empty. A random value is set on the installation of CronManager (and on an
upgrade, if the setting is empty).

!!! warning "Upgrade from an older version"

    An upgrade keeps an existing value of `cronmanager.cronjob_id`. Versions
    before 1.5.2 created this value from the installation time, which can be
    guessed. Replace it with a long random string, if the cron script is called
    via URL.

The following optional parameters are supported by the cron script. In the URL
they are added as request parameters (`&job=3&force=1`), on the command line as
`key=value` arguments (`php cron.php job=3 force=1`):

| Parameter | Description                                                                                                          |
|-----------|----------------------------------------------------------------------------------------------------------------------|
| job       | The id of a single cronjob. Only this cronjob is executed.                                                           |
| force     | If set to `1` or `true`, the cronjobs are executed regardless of their next run (but not if they are still running). A forced run doesn't change the next run of the cronjob. |

The cron script called on the command line returns the exit code `0`, or `1` if
at least one cronjob failed (the snippet threw an error or reported
`"error": true` in its output).

We advise you to execute it on every minute, every day in every month (* to all:
m h dom mon dow). But if you're sure, that there are no needs for an every
minute cronjob, you could change the crontab interval to your own needs.

!!! note "Time limit and cronjobs that no longer respond"

    A cronjob is flagged as running while its snippet is executed. If the
    execution is terminated by the server (i.e. by the `max_execution_time` of
    PHP, which mostly applies to the webcronjob call and can't be changed on many
    shared hostings), the cronjob stays flagged as running and is not executed
    again, until the time set in the system setting `cronmanager.purge_running`
    (60 minutes by default) has passed. Lower that setting to get such a cronjob
    running again sooner, but keep it higher than the longest runtime of your
    cronjobs. Otherwise a cronjob, that is still running, is reset and started a
    second time. If `cron.php` is called with the php command of the crontab,
    CronManager removes the time limit with `set_time_limit(0)`. That doesn't
    work, if your hosting has disabled `set_time_limit`. Then the time limit of
    the php command applies (the `max_execution_time` of the CLI is `0` by
    default, but some hostings change that).

## Custom Manager Page 

To use the component, navigate to your manager and click on "Extras > CronManager".

![Cronjobs](img/cronmanager.png)

You could create a new cronjob with a click on the create new cronjob button on
the top left above the cronjob grid.

The grid could be filtered by the snippet name with a search input on the top
right above the cronjob grid.
    
Each cronjob could be edited by a click on the edit icon in the row of the
cronjob. The log of the cronjob could be seen with a click on the list icon in
the row of the cronjob. It could be deleted after a confirmation with a click on
the trash icon in the row of the cronjob.

The row of each cronjob shows the executed snippet, the minute interval, the
last and the next run and the active state of an entry. The minutes and the
active state could be edited inline with a double click. The last and the next
run column will contain a date when the cron script is executed.

### Run cronjobs from the manager

If the system setting `cronmanager.cronjob_id` is set, the manager users with
the `settings` permission (or the `cronmanager_settings` permission) can run
cronjobs from the manager. The "Run Cronjobs" button above the grid runs all
cronjobs, the rocket icon in the row of a cronjob (or "Run Cronjob" in the
context menu) runs only this cronjob. Both call the cron script with the
parameter `force`, so the cronjobs are executed regardless of their next run
(except cronjobs that are still running) and the next run of a cronjob doesn't
change.

## Create/Edit

The create/edit window for one cronjob has a lot of options, that could be set.

![Update Cronjob](img/cronmanager-edit.png)

You could set the executed snippet, the active state, the minute interval, the
next run and the snippet properties. The snippet is executed on the `site_start`
resource, and it should return a json array: `{"error": boolean, "message":
"string"}`. If not, the output will be saved in the log message and the log
entry will be set to successful. The minute interval sets the interval the
snippet is executed. Example: If you enter 15, the snippet would run every 15
minutes (when the cron.php file is called every minute). The snippet properties
could contain key-value pairs (each on a new line in the format `key: value`), a
JSON object or the name of a propertyset.

The snippet cannot be terminated with `exit()`, because the CronManager is also
terminated with this exit. So it cannot write any success or error message to
the database. Since version 1.2.2 `CronManager: 1` is added as default snippet
property to detect if the snippet is executed by CronManager. Since version
1.2.4, the current modCronjob instance can be passed as snippet property
`CronManagerJob` to the executed snippet. This has to be enabled with the
`cronmanager.pass_modcronjob` MODX system setting. This way the snippet can
determine, which job triggered it, it can change and save the modCronjob
instance to i.e. disable the cron job.

!!! warning "Check the active state"

    After adding a cronjob, it isn't active. You have to change the active state
    to yes in the `Active` column of the overview or check the checkbox in the 
    edit window.

## Logs

Each run of a cronjob adds an entry to the log with the date, the log message
and the error state. The "Logs" tab lists the log entries of all cronjobs. The
list icon in the row of a cronjob shows only the log entries of this cronjob.

![Logs](img/cronmanager-logs.png)

The log entries could be filtered by the error state (all logs, with errors,
without errors) and searched by the log message. A right click on a log entry
opens the context menu with "View Full Log Message", which shows the complete
message. The log entries could be selected with the checkboxes and deleted after
a confirmation with the "Delete Selected Log Entries" entry of the context menu
or of the "Actions" button above the grid. "Purge Logs Without Error" in the
"Actions" menu deletes all log entries without error (of the shown cronjob or,
in the "Logs" tab, of all cronjobs) after a confirmation.

!!! warning "Purging the logs"

    The error state of a log entry is only set, if the snippet returns
    `{"error": true, ...}` (or throws an error). If your snippet doesn't return
    the error state, all of its log entries are deleted by "Purge Logs Without
    Error".

The system settings `cronmanager.log_retention_days` and
`cronmanager.log_keep_errors` delete old log entries automatically (see below).

## Settings

Users with the `settings` permission (or the `cronmanager_settings` permission)
see the additional tab with the cog icon. It lists the system settings of
CronManager (see below). The value of a setting could be edited with a double
click on the value cell or with a right click on the row. Only the settings of
CronManager could be edited in this grid.

![Settings](img/cronmanager-settings.png)

## System Settings

CronManager uses the following system settings in the namespace `cronmanager`:

| Key                            | Name                     | Description                                                                                                                                                                                                                 | Default |
|--------------------------------|--------------------------|-----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|---------|
| cronmanager.cronjob_id         | Cronjob ID               | String, that has to be added to the cronjob URL as cronjob_id parameter. The web access to the cron script is refused, if the setting is empty.                                                                             | -       |
| cronmanager.daylight_saving    | Consider Daylight Saving | When calculating the next run of the cron job, take daylight saving time into account (only used if the interval between two runs is greater than 60 minutes)                                                               | No      |
| cronmanager.debug              | Debug                    | Log debug information in the MODX error log.                                                                                                                                                                                | No      |
| cronmanager.log_keep_errors    | Keep Error Logs          | Don’t delete logs of failed cronjob runs in the automatic log cleanup.                                                                                                                                                      | Yes     |
| cronmanager.log_retention_days | Log Retention Days       | Number of days after which the cronjob logs are deleted automatically. 0 disables the automatic log cleanup. The cleanup runs at most once an hour when the cron script is called.                                          | 0       |
| cronmanager.pass_modcronjob    | Pass modCronjob          | Pass the modCronjob instance to the executed snippet in the CronManagerJob snippet property. Disable the option if the cronjob snippet throws an “Object of class modCronjob_mysql could not be converted to string” error. | No      |
| cronmanager.purge_running      | Purge Running Cronjobs   | Number of minutes after which running cronjobs are cleaned up in order to reset cronjobs that are no longer responding.                                                                                                     | 60      |
