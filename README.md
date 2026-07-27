# osticket-rest

Read-only REST endpoints for osTicket tickets, as a proper plugin.

osTicket's stock API creates tickets and nothing else — there is no supported way to
*read* one over HTTP. This adds that, without patching any core file: `api/http.php`
emits `Signal::send('api', $dispatcher)` precisely so backends can register endpoints,
and osTicket's own core uses the same hook for `/auth/ext`.

Built for feeding ticket data to automation (an LLM agent, a dashboard, a sync job)
that needs to look at tickets rather than raise them.

## Endpoints

Both require `X-API-Key`, the same header and key mechanism as the stock API.

### `GET /api/v1/tickets.json`

| Param | Meaning |
|---|---|
| `q` | free text over ticket number, subject, requester name and email |
| `status` | status name, e.g. `Open`, `Closed` |
| `dept` | department name |
| `topic` | help topic |
| `email` | requester email (exact) |
| `number` | ticket number (exact) |
| `page` | 1-based, default 1 |
| `per_page` | default 25, max 100 |

Filters combine with AND. Newest first.

```json
{
  "count": 412,
  "page": 1,
  "per_page": 25,
  "pages": 17,
  "tickets": [
    { "id": 1042, "number": "912371", "subject": "Kan niet inloggen",
      "status": "Open", "department": "Support", "topic": "Account",
      "priority": "Normal", "source": "Web", "assigned_to": "Jan Peeters",
      "user": { "name": "Els Janssens", "email": "els@example.be" },
      "created": "2026-07-27 09:12:03", "updated": "2026-07-27 11:40:55",
      "closed": null, "due_date": null,
      "is_overdue": false, "is_answered": true }
  ]
}
```

### `GET /api/v1/tickets/{number}.json`

The same object plus `thread` — **every** entry, including internal staff notes:

```json
{ "number": "912371", "…": "…",
  "thread": [
    { "id": 8801, "type": "M", "type_name": "Message",
      "title": "Kan niet inloggen", "poster": "Els Janssens",
      "created": "2026-07-27 09:12:03", "body": "…" },
    { "id": 8802, "type": "N", "type_name": "Note",
      "title": "", "poster": "Jan Peeters",
      "created": "2026-07-27 09:40:11", "body": "Bekend probleem, zie #911022" }
  ] }
```

`type` is `M` message (from the requester), `R` response (to the requester), `N`
internal note.

## Two things to know before you deploy this

**Internal notes are returned.** `N` entries are staff-only commentary that the
requester never sees. That is intentional here, but it means whatever consumes this
API sees them too — do not hand the key to anything you would not show them to.

**osTicket API keys are not read-scoped.** The flags are `canCreateTickets` and
`canExecuteCron`; there is no "read" permission to require. A key that reaches these
endpoints can also create tickets through the stock API. These routes only ever read,
but the credential is broader than they are.

## Install

Drop it into `include/plugins/` — osTicket accepts a plain directory containing
`plugin.php`, not just a signed `.phar` (see `Plugin::allInfos()`):

```bash
git submodule add https://github.com/Helveg/osticket-rest include/plugins/osticket-rest
```

Then Admin Panel → Manage → Plugins → install and enable **REST read API**, and
generate a key under Manage → API Keys.

If you deploy by copying the tree, make sure your process checks out submodules
(`actions/checkout` with `submodules: true`).

## Compatibility

Written against osTicket 1.18. It relies on `Signal::send('api', …)`, `ApiController`,
and ORM paths (`status__name`, `dept__name`, `cdata__subject`, `user__emails__address`)
that osTicket's own code uses, so it should hold across 1.18.x.

## Licence

MIT — see [LICENSE](LICENSE).
