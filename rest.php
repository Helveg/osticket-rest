<?php
/**
 * Registers the read-only REST routes.
 *
 * `api/http.php` builds its dispatcher, then emits `Signal::send('api', $dispatcher)`
 * specifically so backends can add endpoints; osTicket's own core uses it for
 * `/auth/ext`. Appending here therefore needs no change to any core file, and
 * survives upgrades of the osTicket tree around it.
 *
 * The controller is named by ABSOLUTE path. The dispatcher resolves a
 * `'file.php:Class'` pair with a bare `include_once`, which PHP resolves relative to
 * the entry script — `api/` — so a relative name would silently fail to load from a
 * plugin directory.
 */

require_once INCLUDE_DIR . 'class.plugin.php';
require_once INCLUDE_DIR . 'class.signal.php';
require_once INCLUDE_DIR . 'class.dispatcher.php';

class RestApiPlugin extends Plugin {
    /** No configuration: what the endpoints expose is fixed, and auth is osTicket's own API key. */
    var $config_class = null;

    /** This plugin has no per-instance config, so keep the admin UI single-instance. */
    function isMultiInstance() {
        return false;
    }

    /**
     * Register the routes.
     *
     * Deliberately init(), not bootstrap(). PluginManager::bootstrap() calls init()
     * on every installed plugin unconditionally, whereas it only calls a plugin's
     * bootstrap() once per *active instance* — and a fresh enable has no instance, so
     * a bootstrap()-based plugin silently registers nothing until the admin adds one.
     * This plugin needs no instance, so init() (gated on the plugin's own isActive
     * flag) makes it work the moment it is enabled, and stop when it is disabled.
     */
    function init() {
        if (!$this->isActive())
            return;

        $controller = dirname(__file__) . '/tickets.php:RestTicketsApiController';

        Signal::connect('api', function ($dispatcher) use ($controller) {
            // Ticket numbers are user-facing and not necessarily digits (osTicket
            // supports alphanumeric sequences), hence [\w-]+ rather than \d+.
            $dispatcher->append(
                url_get('^/v1/tickets\.(?P<format>json)$', array($controller, 'index'))
            );
            $dispatcher->append(
                url_get('^/v1/tickets/(?P<number>[\w-]+)\.(?P<format>json)$', array($controller, 'get'))
            );
        });
    }
}
