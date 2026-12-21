# Forms and Velocity's API

The plugin **Velocity Forms API** (`wp-content/plugins/velocity-forms-api/`) sends the entries of some forms to Velocity's own API. Velocity's API decides what happens next (who gets the lead, what is created in its systems). The site only delivers the entry.

| Form | Sent to the API | Notes |
|---|---|---|
| Become a Partner | Yes, by this plugin | Endpoint `BrokerPartnerRegistration` |
| Newsletter | Yes, by this plugin | Endpoint `subscribe`, on a different API. Its key goes in a header |
| Contact | Yes, by this plugin | Endpoint `ContactUsFormSubmission`. Velocity's API emails it to Velocity and creates no lead |
| Broker Toolkit unlock | Yes, but not by this plugin | It uses the Webhooks add-on of Gravity Forms. See [database-and-content.md](database-and-content.md), "Broker Toolkit" |

## How an entry travels

1. The visitor sends the form. Gravity Forms checks it and saves the entry in WordPress.
2. The plugin sends the entry to the endpoint, from the server, as JSON.
3. The visitor sees the thank-you page, whatever the API answered.
4. The result is kept with the entry: the column "Velocity API" in the list of entries says `sent`, `failed`, `retrying` or `not set`, and a note on the entry gives the answer of the API when it failed.
5. If it failed, an alert email goes out. See "When the API rejects an entry".

An entry is never lost because of the API. One that failed can be sent again from its own screen, box "Velocity API", button "Send again".

What the spam filter catches is saved as spam and not sent.

## When the API rejects an entry

The visitor is not told: the entry is saved, and there is nothing the visitor can do about it. Instead:

- The entry is marked `failed` and gets a note with the reason.
- An email goes to the addresses in Settings > Velocity Forms API, "Alert email". It has the reason and a link to the entry, and none of the visitor's data. Several addresses are separated with commas. With the box empty, no alert is sent.
- Once the cause is fixed, open the entry and press "Send again".

This covers an entry the API rejects (a 400), an API that does not answer within 10 seconds, and an endpoint that cannot be read on this site.

A registration from someone Velocity already has is not an error: Velocity's API accepts it and updates its record.

### Entries that are tried again

The newsletter API takes the same sign-up twice without harm, so a sign-up it could not take is tried again by itself:

- When: the API was busy (429), down (502, 503, 504) or did not answer.
- How often: after 1 minute, 5 minutes, 30 minutes, 2 hours and 12 hours. If the API says how long to wait, that is followed, up to an hour.
- Meanwhile the entry says `retrying`, and each try leaves a note. No alert is sent yet.
- If the five tries fail, the entry is marked `failed` and the alert goes out.

Any other answer (400, 401, 403 and the like) is not tried again: the same request would fail the same way. It is marked `failed` at once. A 403 from the newsletter API means its firewall blocked a value: send Velocity the time of the entry and what was sent.

The tries are run by WordPress's scheduler, so they need the site to have visits or a real cron. Become a Partner and Contact are not tried again by themselves, because a second request could create a second lead or a second email.

## Setting the endpoints and keys

Settings > Velocity Forms API, for administrators only. Each connected form has a row. Velocity gives what goes in it, through a secure channel.

| Form | What to paste | Who gives it |
|---|---|---|
| Become a Partner | One thing: the full URL. Its key is inside the URL, after `?code=` | Velocity's developer of that API |
| Contact | One thing: the full URL. It has its own key inside, different from the one above | The same developer |
| Newsletter | Two things: the URL in the first box, and the key in the box "API key" | Velocity's team for the newsletter API |

The three keys are different, and each environment has its own. A key of the test environment does not work in production.

Steps:

1. Open Settings > Velocity Forms API.
2. In the row of the form, paste the URL exactly as Velocity sent it, to the last character. A key often ends in `==`, and those signs are part of it.
3. For Newsletter, also paste the key in "API key". Paste both before saving: with only one of them nothing is sent.
4. Press Save. The row now says "Connected", where the endpoint points and how it ends.
5. Send a test entry from the form's page and open it in Forms > Entries. Its box "Velocity API" must say it was sent.

To change one, paste the new one over it and save. To stop sending, tick "Remove the saved endpoint" and save. A form with nothing set keeps working: its entries stay in WordPress and are marked `not set`.

What the row says:

| The row says | What it means |
|---|---|
| Connected | Entries are sent. It shows the host, the path and the last four characters of what is saved |
| Not connected | Nothing is set. Entries stay in WordPress only |
| Needs attention | Something is saved but cannot be used: the endpoint without its key, a database that came from another site, or security keys that changed. The row says which. Paste it again |

Each environment has its own endpoints and keys. Staging uses Velocity's test ones (UAT, and for Newsletter the dev one until its UAT exists) and production uses the production ones. Local has none, so it sends nothing.

### Why a saved endpoint or key is not shown again

They are secrets: whoever has one can send entries to Velocity's API as if they were the website. The box is empty after saving, and that is on purpose.

- Nobody needs to read it back. Velocity keeps the original, and the site only has to use it.
- What a screen shows can leave it: in a screenshot, in a screen share, in the browser's saved form values, or in the hands of anyone who gets into an administrator's account. What is never sent to the browser cannot leak that way.
- The row shows enough to check the work: where the endpoint points and its last four characters. That tells a test endpoint from the production one, and an old key from a new one.

So the plugin has no way to show or export what is saved. If there is a doubt about what is in a row, paste it again. If the original is lost, ask Velocity for it: it cannot be recovered from WordPress.

Because they are secrets, do not put them in the code, in a page, in a ticket, in a chat or in an email. Velocity sends them through a secure channel, and they go from there straight into this screen.

### How the endpoint is stored

Encrypted, in the option `vfa_endpoints` of the database. An API key is stored the same way, next to its endpoint. The encryption key is made from the site's WordPress salts, which are in `wp-config.php` and not in the database. So:

- A database export or backup does not show the endpoint.
- A database copied to another environment cannot be read there. The screen says "Needs attention" and nothing is sent until the endpoint is pasted again. This keeps staging from posting to production's endpoint after a database copy.
- If the salts of a site change, the same happens: paste the endpoint again.

This does not protect against someone who can already run code on the server, because the salts are on the same server.

## What is sent for Become a Partner

| Name in the API | From | Notes |
|---|---|---|
| `first_name`, `last_name`, `email`, `company` | The fields of the form | |
| `state` | State | The form shows the full name. The API gets the two-letter code ("CA") |
| `phone` | Phone | Sent as `555-555-5555` |
| `ae_name` | Your Velocity AE's Name | Left out when empty |
| `consent` | The consent checkbox | `true` or `false`. The checkbox is required, so it is `true` |
| `utm_source`, `utm_medium`, `utm_campaign`, `utm_content`, `utm_term` | The visit | Each one is left out when empty. See "Attribution" |
| `source_url` | The page the form was sent from | Left out when it is not a full address |

The API answers 200 to a good entry and 400, with a short reason, to one it rejects. Velocity's API does not check reCAPTCHA: the site's own spam filter is the gate.

## What is sent for Contact

| Name in the API | From | Notes |
|---|---|---|
| `first_name`, `last_name`, `email` | The fields of the form | Required |
| `phone` | Phone | Required. Sent as `555-555-5555` |
| `company`, `inquiry_type`, `message` | Company, Inquiry Type, Message | Each one is left out when empty. `inquiry_type` is Broker, Borrower, General, Support or Other |
| `consent` | The consent checkbox | `true` or `false`. The checkbox is required, so it is `true` |
| `utm_source`, `utm_medium`, `utm_campaign`, `utm_content`, `utm_term` | The visit | Each one is left out when empty |
| `source_url` | The page the form was sent from | |

The form is the one titled "Contact Us Page". Velocity's API sends the email to Velocity. The form's own notification has no recipients, so the site sends no email for this form.

The API rejects a message longer than 5,000 characters, so the Message field of the form has that as its maximum. Keep the two the same.

## What is sent for Newsletter

| Name in the API | From | Notes |
|---|---|---|
| `email` | The email field of the form | Required |
| `utm_source`, `utm_medium`, `utm_campaign`, `utm_content`, `utm_term` | The visit | Each one is left out when empty |
| `source_url` | The page the form was sent from | |

The form is the one titled "Newsletter Signup". The key travels in the header `X-Api-Key`. The API answers 200 to a sign-up, also when it already had the address.

**Bots.** Velocity asked that flagged sign-ups never reach its API. The form has the Gravity Forms honeypot on, which discards what a bot sends before an entry exists. An entry marked as spam is not sent either.

**Sign-ups from before the connection.** They are entries of the form with "Velocity API" empty or `not set`. After the launch Velocity loads them once from a CSV export of the form's entries (email, the five `utm_` columns and `source_url`), sent through a secure channel and not as an email attachment.

## Attribution

The UTM values usually arrive on the first page of a visit, not on the page of the form. A small script on every page keeps them for the browser session, and writes them in hidden inputs that the plugin adds to each connected form. On submission they are saved with the entry, and they can be added as columns in the list of entries.

They are read in the browser because the page cache serves the same HTML to every visitor. The forms need no extra fields for this.

## Connecting another form

In `velocity-forms-api.php`, the function `vfa_connections()` lists the connected forms. To add one, add an entry with:

- `label`: the name on the settings screen.
- `form_title`: the title of the Gravity Form. Forms are found by title, because their numbers differ between environments.
- `fields`: the name in the API and the number of the form field it comes from. A value is converted with `'as' => 'phone'`, `'as' => 'state'` or, for a checkbox, `'as' => 'bool'`.
- `optional`: the names left out when empty.
- `attribution`: `true` to send the UTM values and `source_url`.
- `api_key`: the name of the header that carries the key, when the key is not part of the URL. The settings screen then has a second box for it.
- `retry`: `true` only when the API takes the same entry twice without harm. See "Entries that are tried again".

The settings screen then shows a box for its endpoint. Nothing else changes.

The field numbers of Become a Partner are the ones `wp velocity seed-partner` creates. If a field of that form is deleted and added again it gets a new number, and the list must be updated.

## The files

| File | What it does |
|---|---|
| `velocity-forms-api.php` | The list of connections |
| `inc/vault.php` | Stores each endpoint and API key encrypted |
| `inc/settings.php` | The settings screen |
| `inc/attribution.php` | The UTM values of the visit |
| `inc/sender.php` | The request, its result, the new tries, the alert email and "Send again" |

## On a new environment

1. Activate the plugin "Velocity Forms API".
2. Paste the endpoint of each form in Settings > Velocity Forms API, the API key of Newsletter, and set the alert email.
3. Send a test entry and check that its column "Velocity API" says `sent`.

## What is still open

- **Production.** Velocity sends the production endpoints and the newsletter key through a secure channel before the launch.
- **reCAPTCHA.** The site verifies it before an entry is saved. The keys are created for the staging and production domains, with Velocity as an owner.
- **The states.** Velocity wants the same list as its current registration form. Until it is confirmed the form has the fifty states and the District of Columbia.
- **Newsletter.** Velocity's UAT and production endpoints for it come closer to the launch. Then the one-time CSV of the earlier sign-ups.
