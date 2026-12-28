# local_nit_crm: learner lifecycle in HubSpot

Keeps one deal per learner in HubSpot in the right stage, reminds learners who stay away or whose access ends soon, and accepts signed commands from outside.

| Stage | When | By |
|---|---|---|
| Lead (trial) | registered | Event Trigger |
| Customer (paid) | a completed payment in `local_payments`; the amount is all the learner paid for courses in that currency | Event Trigger |
| Active learner | completed a course; or came back, or got new access | Event Trigger; hourly task |
| At risk | no visit for `inactivity_days`, with an unfinished course | hourly task |
| Expiring | a subscription or enrolment ends within `expiry_warning_days` | hourly task |
| Churned / Renewed | access ended and nothing was kept | hourly task |

## Set up

1. HubSpot: the **first** deal pipeline must have these six stages, with these names.
2. Course leads (`local_nit_leads`): the HubSpot service key.
3. Import `pm/ih-cairo/setup/workflows/crm-*.json` into Event Trigger (`php pm/ih-cairo/setup/tool-trigger.php`).
4. This plugin's settings: "Follow learners over time" starts the hourly task.

## Outside commands

`POST /local/nit_crm/webhook.php` with a JSON body and two headers:

- `X-NIT-Timestamp`: unix time, at most 5 minutes off
- `X-NIT-Signature`: `sha256=` + hex HMAC-SHA256 of `timestamp + "." + body` with the shared secret

```bash
body='{"command":"extend_enrolment","email":"learner@example.com","courseid":5,"days":7}'
ts=$(date +%s)
sig=$(printf '%s.%s' "$ts" "$body" | openssl dgst -sha256 -hmac "$SECRET" -r | cut -d' ' -f1)
curl -X POST "$SITE/local/nit_crm/webhook.php" -H 'Content-Type: application/json' \
  -H "X-NIT-Timestamp: $ts" -H "X-NIT-Signature: sha256=$sig" -d "$body"
```

`extend_enrolment` takes `userid` or `email`, `courseid` and `days` (1 to 30). It moves the end of a limited, active enrolment, counting from today when it has passed. Unlimited enrolments are not touched.

A well-formed command always gets `202`, even when there is no such learner. What happened is in the site log ("Outside command received") and in `local_nit_crm_command`. A request works once: to repeat it, sign it again with a new time.
