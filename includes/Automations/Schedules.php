<?php
/**
 * SearchJet Automations - Schedules
 *
 * @deprecated Use Runner instead. Kept for backward compatibility.
 */

namespace SearchJet\Automations;

if (!defined('ABSPATH')) {
    exit;
}

class Schedules
{
    /**
     * Delegate to Runner to avoid duplicate cron registration.
     */
    public static function init()
    {
        // Runner handles all cron scheduling.
    }

    /**
     * @deprecated Use Runner::ensureScheduled() instead.
     */
    public static function ensure_schedules()
    {
        // Runner handles this.
    }
}
