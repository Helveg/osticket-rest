<?php
/**
 * osTicket REST — read-only REST endpoints for tickets.
 *
 * osTicket's stock API creates tickets and nothing else, so anything that wants to
 * *read* them over HTTP has to add its own routes. This plugin does that through the
 * `api` signal that `api/http.php` emits, which is the same hook osTicket's own core
 * uses to add `/auth/ext` (see include/class.auth.php).
 */

return array(
    'id' =>          'helveg:rest', # notrans
    'version' =>     '0.1',
    'name' =>        /* trans */ 'REST read API',
    'author' =>      'Robin De Schepper',
    'description' => /* trans */ 'Read-only REST endpoints for listing and reading tickets, including their full thread.',
    'url' =>         'https://github.com/Helveg/osticket-rest',
    'plugin' =>      'rest.php:RestApiPlugin',
);
