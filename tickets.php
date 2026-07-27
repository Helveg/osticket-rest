<?php
/**
 * Read-only ticket endpoints.
 *
 *   GET /api/v1/tickets.json
 *   GET /api/v1/tickets/{number}.json
 *
 * Authentication is osTicket's own API key (`X-API-Key`), enforced by
 * ApiController::requireApiKey(). NOTE that osTicket API keys are not read-scoped:
 * a key that can call these endpoints can also create tickets through the stock API.
 * These routes only ever read.
 *
 * Output is built from Ticket's accessors rather than raw columns, because several
 * user-facing values (the subject above all) are dynamic form answers rather than
 * table fields.
 */

require_once INCLUDE_DIR . 'class.api.php';
require_once INCLUDE_DIR . 'class.ticket.php';

class RestTicketsApiController extends ApiController {

    /** Largest page a caller may request, so one call cannot walk the whole table. */
    const MAX_PER_PAGE = 100;
    const DEFAULT_PER_PAGE = 25;

    /**
     * GET /api/v1/tickets.json
     *
     * Parameter names come from the URL regex, so they must keep these names.
     */
    function index($format = 'json') {
        $this->requireApiKey();

        $per_page = (int) ($_GET['per_page'] ?? self::DEFAULT_PER_PAGE);
        $per_page = max(1, min(self::MAX_PER_PAGE, $per_page));
        $page = max(1, (int) ($_GET['page'] ?? 1));

        $tickets = Ticket::objects();

        // Filters are all optional and AND-ed. Each maps to a real column or join,
        // never to a dynamic form answer.
        if ($status = $this->arg('status'))
            $tickets->filter(array('status__name' => $status));
        if ($dept = $this->arg('dept'))
            $tickets->filter(array('dept__name' => $dept));
        if ($topic = $this->arg('topic'))
            $tickets->filter(array('topic__topic' => $topic));
        if ($email = $this->arg('email'))
            $tickets->filter(array('user__emails__address' => $email));
        if ($number = $this->arg('number'))
            $tickets->filter(array('number' => $number));

        // Free-text `q` spans number, subject and requester. `cdata__subject` is the
        // denormalised subject column — osTicket's own client search and ajax handlers
        // query it the same way, so it is present on a standard install even though
        // Ticket::getSubject() reads the value as a dynamic form answer.
        if ($q = $this->arg('q')) {
            $tickets->filter(Q::any(array(
                'number__contains' => $q,
                'cdata__subject__contains' => $q,
                'user__name__contains' => $q,
                'user__emails__address__contains' => $q,
            )));
        }

        $total = $tickets->count();
        $tickets->order_by('-created')->limit($per_page)->offset(($page - 1) * $per_page);

        $items = array();
        foreach ($tickets as $ticket)
            $items[] = $this->summary($ticket);

        return $this->encoded(array(
            'count' => $total,
            'page' => $page,
            'per_page' => $per_page,
            'pages' => (int) ceil($total / $per_page),
            'tickets' => $items,
        ), $format);
    }

    /**
     * GET /api/v1/tickets/{number}.json — one ticket with its full thread.
     */
    function get($number = null, $format = 'json') {
        $this->requireApiKey();

        if (!$number || !($ticket = Ticket::lookupByNumber($number)))
            return $this->exerr(404, __('No such ticket'));

        $data = $this->summary($ticket);
        $data['thread'] = $this->thread($ticket);
        return $this->encoded($data, $format);
    }

    /** A query-string value, trimmed, or null when absent/blank. */
    private function arg($name) {
        $v = isset($_GET[$name]) ? trim($_GET[$name]) : '';
        return $v === '' ? null : $v;
    }

    /** The fields that describe a ticket without loading its thread. */
    private function summary($ticket) {
        return array(
            'id' => (int) $ticket->getId(),
            'number' => $ticket->getNumber(),
            'subject' => $ticket->getSubject(),
            'status' => $ticket->getStatus() ? (string) $ticket->getStatus()->getName() : null,
            'department' => $ticket->getDeptName(),
            'topic' => $ticket->getHelpTopic(),
            'priority' => $ticket->getPriority() ? (string) $ticket->getPriority()->getDesc() : null,
            'source' => $ticket->getSource(),
            'assigned_to' => $ticket->getStaff() ? (string) $ticket->getStaff()->getName() : null,
            'user' => array(
                'name' => (string) $ticket->getName(),
                'email' => (string) $ticket->getEmail(),
            ),
            'created' => $ticket->getCreateDate(),
            'updated' => $ticket->getUpdateDate(),
            'closed' => $ticket->getCloseDate() ?: null,
            'due_date' => $ticket->getDueDate() ?: null,
            'is_overdue' => (bool) $ticket->isOverdue(),
            'is_answered' => (bool) $ticket->isAnswered(),
        );
    }

    /**
     * Every thread entry, INCLUDING internal staff notes.
     *
     * That is deliberate — the caller is a trusted integration, not an end user — but
     * it means anything consuming this sees staff-only commentary. `type` distinguishes
     * them: 'M' message (from the user), 'R' response (to the user), 'N' internal note.
     */
    private function thread($ticket) {
        $out = array();
        if (!($thread = $ticket->getThread()))
            return $out;

        foreach ($thread->getEntries() as $entry) {
            $out[] = array(
                'id' => (int) $entry->getId(),
                'type' => $entry->getType(),
                'type_name' => (string) $entry->getTypeName(),
                'title' => (string) $entry->getTitle(),
                'poster' => (string) $entry->getPoster(),
                'created' => $entry->getCreateDate(),
                'body' => (string) $entry->getBody(),
            );
        }
        return $out;
    }

    /**
     * Send a payload as JSON.
     *
     * Controller::response() hardcodes text/html, so this calls Http::response()
     * directly to set the content type — otherwise every client has to sniff.
     */
    private function encoded($data, $format) {
        if ($format !== 'json')
            return $this->exerr(400, __('Unsupported output format'));

        Http::response(200,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'application/json');
        exit();
    }
}
